<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('system');

if (is_post()) {
    $action = (string) post('action');
    if ($action === 'save') {
        $in = (array) ($_POST['sec'] ?? []);
        foreach (['api_throttle', 'allow_svg', 'bind_admin_device', 'notify_admin_login', 'require_admin_2fa'] as $k) {
            $in[$k] = !empty($in[$k]);
        }
        $clean = Security::clean($in);
        $myIp = client_ip();
        if (in_array($myIp, $clean['blocked_ips'], true)) {
            $clean['blocked_ips'] = array_values(array_diff($clean['blocked_ips'], [$myIp]));
            flash('Your own address (' . e($myIp) . ') was left out of the blocked list so you do not lock yourself out.', 'warn');
        }
        if ($clean['require_admin_2fa'] && (int) db_val('SELECT totp_enabled FROM admin_users WHERE id = ?', [$me['id']]) !== 1) {
            $clean['require_admin_2fa'] = false;
            flash('Set up two-step sign-in on your own account first (My profile), then switch on “Require it for every admin”.', 'warn');
        }
        Settings::set('security', json_encode($clean));
        audit('security_settings_updated', 'settings');
        flash('Security settings saved.');
    } elseif ($action === 'signout_admins') {
        Security::signOutAll('admin');
        $_SESSION['admin_epoch'] = Security::epoch('admin');   // keep this device signed in
        audit('all_admins_signed_out', 'settings');
        flash('Every other admin session was signed out.');
    } elseif ($action === 'signout_customers') {
        Security::signOutAll('customers');
        audit('all_customers_signed_out', 'settings');
        flash('Every customer was signed out. They can sign in again as usual.');
    } elseif ($action === 'unlock') {
        Security::loginCleared((string) post('kind') === 'admin' ? 'admin' : 'customer', (string) post('identifier'));
        audit('account_unlocked', 'settings', '', ['account' => mb_substr((string) post('identifier'), 0, 120)]);
        flash('That account can sign in again.');
    }
    redirect('security.php');
}

$c = Security::cfg();
$checks = Security::checks();
$admins = db_all('SELECT id, name, email, role, active, totp_enabled, last_login_at FROM admin_users ORDER BY active DESC, id');
$with2fa = count(array_filter($admins, fn($a) => (int) $a['active'] === 1 && (int) $a['totp_enabled'] === 1));
$activeAdmins = count(array_filter($admins, fn($a) => (int) $a['active'] === 1));
$checks[] = ['Two-step sign-in', $with2fa === $activeAdmins && $activeAdmins > 0, $with2fa . ' of ' . $activeAdmins . ' active admin account' . ($activeAdmins === 1 ? '' : 's') . ' use an authenticator app.' . ($with2fa < $activeAdmins ? ' Set it up in My profile.' : '')];
$attempts = db_all('SELECT kind, identifier, COUNT(*) AS n, MAX(created_at) AS last, COUNT(DISTINCT ip) AS ips FROM login_attempts WHERE created_at > ? GROUP BY kind, identifier ORDER BY last DESC LIMIT 25', [date('Y-m-d H:i:s', time() - 86400)]);
$good = count(array_filter($checks, fn($x) => $x[1]));
$phpMax = min(Security::phpBytes('upload_max_filesize'), Security::phpBytes('post_max_size'));

layout_start('Security', 'security.php', ['subtitle' => 'Sign-in protection, automatic sign-out, request limits and upload rules for the store and this admin.']);
?>
<div class="grid-2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:18px;align-items:start">
  <div class="card">
    <div class="card-head"><div><h3>Security check</h3><p><?= $good ?> of <?= count($checks) ?> in place</p></div></div>
    <?php foreach ($checks as [$label, $ok, $detail]): ?>
      <div class="sec-check"><span class="sec-dot <?= $ok ? '' : 'no' ?>"><?= $ok ? '✓' : '!' ?></span><div><b><?= e($label) ?></b><small><?= e($detail) ?></small></div></div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="card-head"><div><h3>Sign out everywhere</h3><p>Use this if a device was lost or you suspect someone else has access.</p></div></div>
    <form method="post" data-confirm="Sign out every other admin session now? Each admin will have to sign in again." style="margin-bottom:10px"><?= csrf_field() ?><input type="hidden" name="action" value="signout_admins"><button class="btn"><?= icon('lock', 16) ?> Sign out all other admins</button></form>
    <form method="post" data-confirm="Sign out every customer on the storefront now?"><?= csrf_field() ?><input type="hidden" name="action" value="signout_customers"><button class="btn"><?= icon('users', 16) ?> Sign out all customers</button></form>
    <p class="muted" style="margin:14px 0 0;font-size:12.5px">Changing a password already signs that account out on every other device.</p>

    <div class="card-head" style="margin-top:22px"><div><h3>Two-step sign-in by admin</h3></div><a class="btn btn-sm" href="profile.php#twostep">Set up mine</a></div>
    <?php foreach ($admins as $a): if (!(int) $a['active']) { continue; } ?>
      <div class="sec-check"><span class="sec-dot <?= (int) $a['totp_enabled'] ? '' : 'no' ?>"><?= (int) $a['totp_enabled'] ? '✓' : '!' ?></span><div><b><?= e($a['name']) ?> <span class="muted" style="font-weight:400">· <?= e(ucfirst($a['role'])) ?></span></b><small><?= e($a['email']) ?> — <?= (int) $a['totp_enabled'] ? 'authenticator app on' : 'password only' ?></small></div></div>
    <?php endforeach; ?>
  </div>
</div>

<form method="post" class="card" style="margin-top:18px">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="card-head"><div><h3>Automatic sign-out</h3><p>Admins see a 60-second warning before they are signed out.</p></div></div>
  <div class="form-grid c3">
    <?= field('sec[admin_idle_minutes]', 'Sign admins out after no activity for (minutes)', $c['admin_idle_minutes'], ['type' => 'number', 'attrs' => ['min' => 5, 'max' => 720]]) ?>
    <?= field('sec[admin_max_hours]', 'Longest admin session (hours)', $c['admin_max_hours'], ['type' => 'number', 'attrs' => ['min' => 1, 'max' => 168], 'help' => 'Even when active, an admin signs in again after this long.']) ?>
    <?= field('sec[customer_idle_days]', 'Sign customers out after days away', $c['customer_idle_days'], ['type' => 'number', 'attrs' => ['min' => 0, 'max' => 90], 'help' => '0 keeps customers signed in until their browser forgets the session (14 days).']) ?>
  </div>

  <div class="card-head" style="margin-top:22px"><div><h3>Sign-in protection</h3><p>Applies to admin and customer password sign-in. Email codes have their own limit of 5 tries.</p></div></div>
  <div class="form-grid c3">
    <?= field('sec[login_max_attempts]', 'Wrong passwords before an account is locked', $c['login_max_attempts'], ['type' => 'number', 'attrs' => ['min' => 3, 'max' => 20]]) ?>
    <?= field('sec[login_lock_minutes]', 'Lock length (minutes)', $c['login_lock_minutes'], ['type' => 'number', 'attrs' => ['min' => 1, 'max' => 1440]]) ?>
  </div>
  <div style="display:grid;gap:10px;margin-top:14px">
    <?= toggle_field('sec[require_admin_2fa]', 'Require two-step sign-in for every admin', $c['require_admin_2fa'], 'Admins without an authenticator app are taken to My profile to set it up before they can use anything else.') ?>
    <?= toggle_field('sec[notify_admin_login]', 'Email an admin when their account signs in from a new network address', $c['notify_admin_login']) ?>
    <?= toggle_field('sec[bind_admin_device]', 'An admin session only works in the browser that signed in', $c['bind_admin_device'], 'Stops a copied session cookie from being used in another browser.') ?>
  </div>

  <div class="card-head" style="margin-top:22px"><div><h3>Request limits</h3><p>Forms such as sign-in, email codes, checkout, contact, reviews and chat each have their own stricter limit built in.</p></div></div>
  <?= toggle_field('sec[api_throttle]', 'Limit how fast one network address may call the store', $c['api_throttle'], 'Protects against scraping and automated abuse. Payment gateway callbacks are never limited.') ?>
  <div class="form-grid c3" style="margin-top:14px">
    <?= field('sec[api_per_minute]', 'Requests per minute per address', $c['api_per_minute'], ['type' => 'number', 'attrs' => ['min' => 60, 'max' => 3000], 'help' => 'A normal page uses 5–10. Keep 300 unless many shoppers share one office network.']) ?>
  </div>

  <div class="card-head" style="margin-top:22px"><div><h3>Uploads</h3><p>This server accepts up to <?= $phpMax === PHP_INT_MAX ? 'any size' : e(Security::sizeText($phpMax)) ?> per file. Reel videos upload in small parts and are not affected (limit 200 MB).</p></div></div>
  <div class="form-grid c3">
    <?= field('sec[upload_max_mb]', 'Largest image upload (MB)', $c['upload_max_mb'], ['type' => 'number', 'attrs' => ['min' => 1, 'max' => 50], 'help' => 'Bigger files are refused with a clear message before they upload.']) ?>
  </div>
  <div style="margin-top:14px"><?= toggle_field('sec[allow_svg]', 'Allow SVG images', $c['allow_svg'], 'SVG files are checked and refused if they contain scripts or outside links.') ?></div>

  <div class="card-head" style="margin-top:22px"><div><h3>Blocked network addresses</h3><p>These addresses cannot use the store API or open the admin. Your current address is <code><?= e(client_ip()) ?></code>.</p></div></div>
  <label class="field"><span>One IP address per line</span><textarea name="sec[blocked_ips]" rows="4" placeholder="203.0.113.25"><?= e(implode("\n", $c['blocked_ips'])) ?></textarea></label>

  <div class="sticky-actions"><button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> Save security settings</button></div>
</form>

<div class="card" style="margin-top:18px">
  <div class="card-head"><div><h3>Wrong sign-in attempts in the last 24 hours</h3><p>An account locks after <?= (int) $c['login_max_attempts'] ?> wrong passwords and opens again by itself after <?= (int) $c['login_lock_minutes'] ?> minutes.</p></div></div>
  <?php if (!$attempts): ?>
    <p class="muted" style="margin:0">None. No account is locked.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Account</th><th>Type</th><th class="c">Wrong tries</th><th class="c">Addresses</th><th>Last try</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($attempts as $a): $left = Security::lockedFor((string) $a['kind'], (string) $a['identifier']); ?>
      <tr>
        <td><?= e($a['identifier']) ?></td>
        <td><?= badge($a['kind'] === 'admin' ? 'Admin' : 'Customer', $a['kind'] === 'admin' ? 'rose' : 'grey') ?></td>
        <td class="c"><?= (int) $a['n'] ?></td>
        <td class="c"><?= (int) $a['ips'] ?></td>
        <td class="nowrap muted"><?= e(dt((string) $a['last'], 'd M, h:i A')) ?></td>
        <td><?= $left > 0 ? badge('Locked · ' . Security::waitText($left), 'red') : badge('Open', 'green') ?></td>
        <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="unlock"><input type="hidden" name="kind" value="<?= e($a['kind']) ?>"><input type="hidden" name="identifier" value="<?= e($a['identifier']) ?>"><button class="btn btn-sm"><?= $left > 0 ? 'Unlock now' : 'Clear' ?></button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php layout_end();
