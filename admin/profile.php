<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin();
$row = db_row('SELECT * FROM admin_users WHERE id = ?', [$me['id']]);
$issuer = 'SHE IGNITES';

if (is_post()) {
    $action = (string) post('action', 'profile');
    $pwOk = fn(): bool => password_verify((string) ($_POST['current_password'] ?? ''), (string) $row['password_hash']);

    if ($action === '2fa_start') {
        // The new key waits in this session until a code from the app proves the phone has it.
        $_SESSION['totp_setup'] = ['secret' => Totp::newSecret(), 'at' => time()];
        redirect('profile.php#twostep');
    }
    if ($action === '2fa_cancel') {
        unset($_SESSION['totp_setup']);
        redirect('profile.php#twostep');
    }
    if ($action === '2fa_confirm') {
        $setup = $_SESSION['totp_setup'] ?? null;
        if (!is_array($setup) || time() - (int) $setup['at'] > 1800) {
            unset($_SESSION['totp_setup']);
            flash('The setup timed out. Start again to get a fresh QR code.', 'error');
        } elseif (($step = Totp::verify((string) $setup['secret'], (string) ($_POST['code'] ?? ''))) === null) {
            flash('That code is not right. Enter the newest 6-digit code shown in the app.', 'error');
        } else {
            [$codes, $hashes] = Totp::backupCodes();
            db_update('admin_users', ['totp_secret' => Totp::encrypt((string) $setup['secret']), 'totp_enabled' => 1, 'totp_last_step' => $step, 'totp_backup' => json_encode($hashes), 'totp_enabled_at' => now()], 'id = ?', [$me['id']]);
            unset($_SESSION['totp_setup']);
            $_SESSION['totp_codes_once'] = $codes;
            audit('two_step_enabled', 'admin', $me['id']);
            flash('Two-step sign-in is on. Save your backup codes now.');
        }
        redirect('profile.php#twostep');
    }
    if ($action === '2fa_backup' || $action === '2fa_disable') {
        if ((int) $row['totp_enabled'] !== 1) {
            redirect('profile.php#twostep');
        }
        if (!ip_rate_ok('admin_2fa_change', 10, 900)) {
            flash('Too many attempts. Please wait a few minutes.', 'error');
        } elseif (!$pwOk()) {
            flash('Current password is incorrect.', 'error');
        } elseif (Totp::check($row, (string) ($_POST['code'] ?? '')) === '') {
            flash('That code is not right. Use the newest code from your app, or a backup code.', 'error');
        } elseif ($action === '2fa_backup') {
            [$codes, $hashes] = Totp::backupCodes();
            db_update('admin_users', ['totp_backup' => json_encode($hashes)], 'id = ?', [$me['id']]);
            $_SESSION['totp_codes_once'] = $codes;
            audit('two_step_backup_codes', 'admin', $me['id']);
            flash('New backup codes made. The old ones no longer work.');
        } elseif (Security::cfg()['require_admin_2fa']) {
            flash('Two-step sign-in is required for every admin, so it cannot be turned off here. The owner can change that in Security.', 'error');
        } else {
            db_update('admin_users', ['totp_secret' => null, 'totp_enabled' => 0, 'totp_last_step' => null, 'totp_backup' => null, 'totp_enabled_at' => null], 'id = ?', [$me['id']]);
            audit('two_step_disabled', 'admin', $me['id']);
            flash('Two-step sign-in is off. You now sign in with your password only.', 'warn');
        }
        redirect('profile.php#twostep');
    }

    $name = (string) post('name');
    $new = (string) ($_POST['new_password'] ?? '');
    if ($name === '') {
        flash('Name is required.', 'error');
    } elseif ($new !== '' && !$pwOk()) {
        flash('Current password is incorrect.', 'error');
    } elseif ($new !== '' && strlen($new) < 10) {
        flash('Use at least 10 characters for the new password.', 'error');
    } elseif ($new !== '' && $new !== (string) ($_POST['confirm_password'] ?? '')) {
        flash('The new passwords do not match.', 'error');
    } else {
        $data = ['name' => $name];
        if ($new !== '') {
            $data['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
        }
        db_update('admin_users', $data, 'id = ?', [$me['id']]);
        if (isset($data['password_hash'])) {
            $_SESSION['admin_sig'] = Security::sig($data['password_hash']);   // other devices are signed out, this one stays
        }
        audit($new !== '' ? 'password_changed' : 'profile_updated', 'admin', $me['id']);
        flash($new !== '' ? 'Profile and password updated. Other devices were signed out.' : 'Profile updated.');
    }
    redirect('profile.php');
}

$setup = is_array($_SESSION['totp_setup'] ?? null) && time() - (int) $_SESSION['totp_setup']['at'] <= 1800 ? $_SESSION['totp_setup'] : null;
$codesOnce = $_SESSION['totp_codes_once'] ?? null;
unset($_SESSION['totp_codes_once']);
$on = (int) $row['totp_enabled'] === 1;
$backupLeft = count((array) json_decode((string) $row['totp_backup'], true));
layout_start('My profile', '', ['subtitle' => 'Your sign-in details for this admin panel.']);
?>
<form method="post" class="card" style="max-width:640px">
  <?= csrf_field() ?>
  <div class="form-grid">
    <?= field('name', 'Name', $me['name'], ['required' => true]) ?>
    <?= field('email_ro', 'Email', $me['email'], ['attrs' => ['disabled' => 'disabled'], 'help' => 'Ask the owner to change your sign-in email in Team.']) ?>
    <?= field('current_password', 'Current password', '', ['type' => 'password', 'class' => 'span2', 'attrs' => ['autocomplete' => 'current-password']]) ?>
    <?= field('new_password', 'New password', '', ['type' => 'password', 'help' => 'At least 10 characters. Leave blank to keep the current one.', 'attrs' => ['autocomplete' => 'new-password']]) ?>
    <?= field('confirm_password', 'Confirm new password', '', ['type' => 'password', 'attrs' => ['autocomplete' => 'new-password']]) ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save changes</button><span class="muted">Role: <?= e(ucfirst($me['role'])) ?></span></div>
</form>

<div class="card" id="twostep" style="max-width:640px;margin-top:18px">
  <div class="card-head"><div><h3>Two-step sign-in <?= $on ? '<span class="badge badge-green">On</span>' : '<span class="badge">Off</span>' ?></h3><p>After your password, sign-in also asks for a 6-digit code from an authenticator app on your phone (Google Authenticator, Microsoft Authenticator or Authy).</p></div></div>

  <?php if ($codesOnce): ?>
  <div class="twofa-codes">
    <b>Your backup codes — shown only once</b>
    <p class="muted" style="margin:4px 0 12px">Each code signs you in one time if your phone is not with you. Keep them somewhere safe, not on the same phone.</p>
    <div class="twofa-grid"><?php foreach ($codesOnce as $c): ?><code><?= e($c) ?></code><?php endforeach; ?></div>
    <button type="button" class="btn btn-sm" style="margin-top:12px" onclick="navigator.clipboard.writeText(<?= e(json_encode(implode("\n", $codesOnce))) ?>).then(()=>{this.textContent='Copied'})">Copy all</button>
    <button type="button" class="btn btn-sm" style="margin-top:12px" onclick="window.print()">Print</button>
  </div>
  <?php endif; ?>

  <?php if ($on): ?>
    <p style="margin:4px 0 14px">Turned on <?= e(dt((string) $row['totp_enabled_at'], 'd M Y')) ?> · <?= $backupLeft ?> backup code<?= $backupLeft === 1 ? '' : 's' ?> left<?= $backupLeft <= 2 ? ' — <strong>make new ones</strong>' : '' ?>.</p>
    <form method="post">
      <?= csrf_field() ?>
      <div class="form-grid">
        <?= field('current_password', 'Current password', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password']]) ?>
        <?= field('code', 'Code from the app (or a backup code)', '', ['required' => true, 'attrs' => ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 12]]) ?>
      </div>
      <div class="form-actions">
        <button class="btn" name="action" value="2fa_backup">Make new backup codes</button>
        <button class="btn btn-danger" name="action" value="2fa_disable" data-confirm="Turn off two-step sign-in? Your account will be protected by the password only.">Turn off two-step sign-in</button>
      </div>
    </form>
  <?php elseif ($setup): ?>
    <div class="twofa-setup">
      <div class="twofa-qr"><?= QrCode::svg(Totp::uri((string) $setup['secret'], (string) $me['email'], $issuer), 208) ?></div>
      <ol>
        <li>Install <strong>Google Authenticator</strong> (or Microsoft Authenticator / Authy) on your phone.</li>
        <li>In the app tap <strong>+</strong> → <strong>Scan a QR code</strong> and point it at this code.</li>
        <li>Cannot scan? Choose “Enter a setup key”, account <code><?= e($me['email']) ?></code>, type <em>Time based</em>, key:<br><code class="twofa-key"><?= e(Totp::pretty((string) $setup['secret'])) ?></code></li>
        <li>Type the 6-digit code the app now shows:</li>
      </ol>
    </div>
    <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
      <?= csrf_field() ?><input type="hidden" name="action" value="2fa_confirm">
      <label class="field" style="margin:0;flex:1;min-width:180px"><span>6-digit code</span><input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="7" placeholder="123456" autofocus style="font-size:18px;letter-spacing:.25em;font-variant-numeric:tabular-nums"></label>
      <button class="btn btn-primary">Turn on</button>
      <button class="btn btn-ghost" name="action" value="2fa_cancel" formnovalidate>Cancel</button>
    </form>
  <?php else: ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="2fa_start"><button class="btn btn-primary"><?= icon('lock', 16) ?> Set up two-step sign-in</button></form>
  <?php endif; ?>
</div>
<?php layout_end();
