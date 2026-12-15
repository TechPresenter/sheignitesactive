<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';

if (admin_user()) {
    redirect('index.php');
}

/** Password (and, when switched on, the authenticator code) checked: start the admin session. */
function finish_admin_login(array $u, string $second = ''): never
{
    Security::loginCleared('admin', (string) $u['email']);
    session_regenerate_id(true);
    Security::adminSignedIn((int) $u['id'], (string) $u['password_hash']);
    unset($_SESSION['admin_login_attempts'], $_SESSION['admin_csrf'], $_SESSION['admin_2fa']);
    // Tell the account owner when it is used from an address it has not signed in from in the last 60 days.
    try {
        if (Security::cfg()['notify_admin_login'] && db_val("SELECT COUNT(*) FROM audit_log WHERE action = 'login' AND admin_id = ?", [$u['id']]) > 0
            && !db_val("SELECT 1 FROM audit_log WHERE action = 'login' AND admin_id = ? AND ip = ? AND created_at > ? LIMIT 1", [$u['id'], client_ip(), date('Y-m-d H:i:s', time() - 60 * 86400)])) {
            Mailer::queue((string) $u['email'], 'New sign-in to your store admin', Mailer::layout('New sign-in to your store admin', '<h1 style="margin:0 0 10px;font-size:20px">New sign-in to your store admin</h1><p>Your admin account was just used to sign in from a network address it has not used recently.</p><p><strong>When:</strong> ' . e(date('d M Y, h:i A')) . '<br><strong>Address:</strong> ' . e(client_ip()) . '<br><strong>Browser:</strong> ' . e(mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 140)) . '</p><p>If this was you, nothing needs doing. If not, change your password now in Admin → My profile and use “Sign out all admins” in Admin → Security.</p>'), (string) $u['name'], 'security');
        }
    } catch (Throwable) {
        // the alert must never stop a sign-in
    }
    db_update('admin_users', ['last_login_at' => now()], 'id = ?', [$u['id']]);
    audit('login', 'admin', $u['id'], $second !== '' ? ['second_step' => $second] : []);
    if ($second === 'backup') {
        $left = count((array) json_decode((string) db_val('SELECT totp_backup FROM admin_users WHERE id = ?', [$u['id']]), true));
        flash('You signed in with a backup code. ' . $left . ' left — make new ones in My profile when you are running low.', 'warn');
    }
    $return = (string) ($_SESSION['admin_return'] ?? '');
    unset($_SESSION['admin_return']);
    redirect($return !== '' && str_contains($return, '/admin/') && !str_contains($return, 'login.php') && !str_contains($return, 'ping.php') ? $return : 'index.php');
}

$error = '';
if (get('restart') !== '') {
    unset($_SESSION['admin_2fa']);
    redirect('login.php');
}
// A password was accepted and the account uses two-step sign-in: wait (up to 5 minutes) for the code.
$pending = is_array($_SESSION['admin_2fa'] ?? null) ? $_SESSION['admin_2fa'] : null;
if ($pending && time() - (int) $pending['at'] > 300) {
    unset($_SESSION['admin_2fa']);
    $pending = null;
    $error = 'That took longer than 5 minutes. Please sign in again.';
}

if (is_post()) {
    csrf_verify();
    $attempts = array_filter($_SESSION['admin_login_attempts'] ?? [], fn($t) => $t > time() - 900);
    if (count($attempts) >= 8 || !ip_rate_ok('admin_login', 20, 900)) {
        $error = 'Too many attempts. Please wait 15 minutes and try again.';
    } elseif ($pending && post('step') === 'code') {
        $u = db_row('SELECT * FROM admin_users WHERE id = ? AND active = 1', [(int) $pending['id']]);
        $wait = $u ? Security::lockedFor('admin', (string) $u['email']) : 0;
        $how = $u && $wait <= 0 ? Totp::check($u, (string) ($_POST['code'] ?? '')) : '';
        if ($how !== '') {
            finish_admin_login($u, $how);
        }
        $_SESSION['admin_2fa']['tries'] = (int) ($pending['tries'] ?? 0) + 1;
        if ($u && $wait <= 0) {
            Security::loginFailed('admin', (string) $u['email']);
            audit('login_code_failed', 'admin', $u['id']);
        }
        if (!$u || $wait > 0 || $_SESSION['admin_2fa']['tries'] >= 5) {
            unset($_SESSION['admin_2fa']);
            $pending = null;
            $error = $wait > 0 ? 'Too many wrong codes for this account. Try again in ' . Security::waitText($wait) . '.' : 'Too many wrong codes. Please sign in again.';
        } else {
            $error = 'That code is not right. Use the newest 6-digit code from your authenticator app, or a backup code.';
        }
    } else {
        unset($_SESSION['admin_2fa']);
        $pending = null;
        $email = strtolower(trim((string) post('email')));
        $wait = Security::lockedFor('admin', $email);
        $u = $wait > 0 ? null : db_row('SELECT * FROM admin_users WHERE email = ? AND active = 1', [$email]);
        if ($wait > 0) {
            $error = 'Too many wrong passwords for this account. Try again in ' . Security::waitText($wait) . '.';
        } elseif ($u && password_verify((string) ($_POST['password'] ?? ''), $u['password_hash'])) {
            if ((int) $u['totp_enabled'] === 1 && Totp::decrypt($u['totp_secret']) !== '') {
                session_regenerate_id(true);
                $_SESSION['admin_2fa'] = ['id' => (int) $u['id'], 'at' => time(), 'tries' => 0];
                redirect('login.php');
            }
            finish_admin_login($u);
        } else {
            Security::loginFailed('admin', $email);
            audit('login_failed', 'admin', '', ['email' => mb_substr($email, 0, 120)]);
            $attempts[] = time();
            $_SESSION['admin_login_attempts'] = $attempts;
            $error = 'Incorrect email or password.';
        }
    }
}
$site = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
$outNotes = ['idle' => 'You were signed out because there was no activity for ' . Security::cfg()['admin_idle_minutes'] . ' minutes.', 'max' => 'You were signed out because the session reached its ' . Security::cfg()['admin_max_hours'] . '-hour limit. Please sign in again.', 'all' => 'All admin sessions were signed out from the Security page. Please sign in again.', 'password' => 'Your password was changed, so this device was signed out. Sign in with the new password.', 'device' => 'For safety this session was closed because the browser changed. Please sign in again.'];
$outNote = !is_post() ? ($outNotes[(string) get('out')] ?? '') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · SHE IGNITES Admin</title><meta name="robots" content="noindex">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Cormorant+Garamond:wght@600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/admin.css?v=<?= @filemtime(__DIR__ . '/assets/admin.css') ?>">
</head>
<body>
<div class="login">
  <div class="login-art">
    <div style="letter-spacing:.3em;font-size:12px;opacity:.8">SHE IGNITES ACTIVE &amp; CO</div>
    <div>
      <h2>Move. Ignite. <span>Become.</span></h2>
      <p>Orders, catalogue, inventory, marketing, automations and analytics for your activewear store — in one place.</p>
    </div>
    <div style="font-size:12px;opacity:.6">Store admin · Built by Appsgain Technologies Private Limited</div>
  </div>
  <div class="login-form">
    <form class="login-box" method="post" autocomplete="on">
      <?= csrf_field() ?>
      <img src="<?= e($site) ?>uploads/brand/logo.jpg?v=<?= (int) @filemtime(dirname(__DIR__) . '/uploads/brand/logo.jpg') ?>" alt="SHE IGNITES">
      <?php if ($pending): ?>
      <input type="hidden" name="step" value="code">
      <h1>Two-step sign-in</h1>
      <p>Open your authenticator app and enter the 6-digit code for SHE IGNITES.</p>
      <?php if ($error): ?><div class="flash flash-error"><?= icon('x', 16) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <label class="field"><span>Code</span><input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus required maxlength="12" placeholder="123 456" style="font-size:22px;letter-spacing:.3em;text-align:center;font-variant-numeric:tabular-nums"><small class="help">Lost your phone? Type one of your backup codes here instead.</small></label>
      <button class="btn btn-primary btn-lg" type="submit">Verify and sign in</button>
      <p style="margin-top:14px;text-align:center"><a href="login.php?restart=1">Use a different account</a></p>
      <?php else: ?>
      <h1>Welcome back</h1>
      <p>Sign in to manage your store.</p>
      <?php if ($outNote): ?><div class="flash flash-warn"><?= icon('clock', 16) ?><span><?= e($outNote) ?></span></div><?php endif; ?>
      <?php if ($error): ?><div class="flash flash-error"><?= icon('x', 16) ?><span><?= e($error) ?></span></div><?php endif; ?>
      <?= field('email', 'Email', post('email'), ['type' => 'email', 'required' => true, 'attrs' => ['autocomplete' => 'username', 'autofocus' => 'autofocus']]) ?>
      <?= field('password', 'Password', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password']]) ?>
      <button class="btn btn-primary btn-lg" type="submit">Sign in</button>
      <?php endif; ?>
    </form>
  </div>
</div>
<script src="assets/pw-toggle.js?v=<?= @filemtime(__DIR__ . '/assets/pw-toggle.js') ?>"></script>
</body>
</html>
