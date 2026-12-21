<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('system');

const TEAM_ROLES = ['owner' => 'Owner', 'manager' => 'Manager', 'staff' => 'Staff'];
const TEAM_AREA_LABELS = [
    'dashboard' => 'Dashboard', 'analytics' => 'Analytics and reports', 'orders' => 'Orders and abandoned carts', 'returns' => 'Returns and exchanges', 'refunds' => 'Refunds', 'customers' => 'Customers', 'reviews' => 'Reviews',
    'messages' => 'Enquiries', 'catalog' => 'Products and categories', 'inventory' => 'Inventory', 'marketing' => 'Coupons, banners, campaigns, WhatsApp, automations, SEO',
    'storefront' => 'Customize, features, pages, AI assistant', 'settings' => 'Settings, shipping, email log', 'system' => 'Integrations, custom code, team, activity log',
];

$activeOwners = fn(): int => (int) db_val("SELECT COUNT(*) FROM admin_users WHERE role = 'owner' AND active = 1");

if (is_post()) {
    $action = (string) post('action');
    $id = (int) post('id');
    $target = $id ? db_row('SELECT * FROM admin_users WHERE id = ?', [$id]) : null;

    if ($action === 'save') {
        $back = $id ? 'team.php?edit=' . $id : 'team.php?new=1';
        $name = mb_substr((string) post('name'), 0, 120);
        $email = strtolower((string) post('email'));
        $role = isset(TEAM_ROLES[post('role')]) ? (string) post('role') : 'staff';
        $active = isset($_POST['active']) ? 1 : 0;
        $password = (string) ($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Enter a name and a valid email address.', 'error');
            redirect($back);
        }
        if (db_val('SELECT id FROM admin_users WHERE email = ? AND id <> ?', [$email, $id])) {
            flash('Another team member already signs in with ' . e($email) . '.', 'error');
            redirect($back);
        }
        if (!$id && $password === '') {
            flash('Set a password for the new team member.', 'error');
            redirect($back);
        }
        if ($password !== '' && strlen($password) < 10) {
            flash('Passwords need at least 10 characters.', 'error');
            redirect($back);
        }
        if ($target) {
            if ((int) $target['id'] === (int) $me['id'] && (!$active || $role !== $target['role'])) {
                flash('You cannot change your own role or deactivate your own account. Ask another owner.', 'error');
                redirect($back);
            }
            $losingOwner = $target['role'] === 'owner' && (int) $target['active'] === 1 && ($role !== 'owner' || !$active);
            if ($losingOwner && $activeOwners() <= 1) {
                flash('The store needs at least one active owner.', 'error');
                redirect($back);
            }
        }
        $data = ['name' => $name, 'email' => $email, 'role' => $role, 'active' => $active];
        if ($password !== '') {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        if ($id && $target) {
            db_update('admin_users', $data, 'id = ?', [$id]);
            if (isset($data['password_hash']) && (int) $id === (int) ($_SESSION['admin_id'] ?? 0)) {
                $_SESSION['admin_sig'] = Security::sig($data['password_hash']);
            }
            audit('team_member_updated', 'admin', $id, ['role' => $role, 'active' => $active, 'password_reset' => $password !== '']);
            flash(e($name) . ' updated' . ($password !== '' ? ' and password reset.' : '.'));
        } else {
            $id = db_insert('admin_users', $data + ['created_at' => now()]);
            audit('team_member_created', 'admin', $id, ['role' => $role, 'email' => $email]);
            flash(e($name) . ' added as ' . strtolower(TEAM_ROLES[$role]) . '. Share the sign-in details with them privately.');
        }
        redirect('team.php');
    }
    if ($action === 'reset_2fa' && $target) {
        // For a team member who lost their phone: they sign in with the password alone and can set it up again.
        db_update('admin_users', ['totp_secret' => null, 'totp_enabled' => 0, 'totp_last_step' => null, 'totp_backup' => null, 'totp_enabled_at' => null], 'id = ?', [$target['id']]);
        audit('two_step_reset', 'admin', $target['id']);
        flash('Two-step sign-in was reset for ' . e($target['name']) . '. They can set it up again from My profile.');
        redirect('team.php');
    }
    if ($action === 'toggle' && $target) {
        if ((int) $target['id'] === (int) $me['id']) {
            flash('You cannot deactivate your own account.', 'error');
        } elseif ($target['role'] === 'owner' && (int) $target['active'] === 1 && $activeOwners() <= 1) {
            flash('The store needs at least one active owner.', 'error');
        } else {
            dbq('UPDATE admin_users SET active = 1 - active WHERE id = ?', [$id]);
            audit('team_member_toggled', 'admin', $id, ['active' => !(int) $target['active']]);
            flash(e($target['name']) . ((int) $target['active'] ? ' can no longer sign in.' : ' can sign in again.'));
        }
        redirect('team.php');
    }
    if ($action === 'delete' && $target) {
        if ((int) $target['id'] === (int) $me['id']) {
            flash('You cannot delete your own account.', 'error');
        } elseif ($target['role'] === 'owner' && (int) $target['active'] === 1 && $activeOwners() <= 1) {
            flash('The store needs at least one active owner.', 'error');
        } else {
            dbq('DELETE FROM admin_users WHERE id = ?', [$id]);
            audit('team_member_deleted', 'admin', $id, ['email' => $target['email']]);
            flash(e($target['name']) . ' removed from the team.');
        }
        redirect('team.php');
    }
    redirect('team.php');
}

$editId = (int) get('edit');
$editing = $editId ? db_row('SELECT * FROM admin_users WHERE id = ?', [$editId]) : null;
$showForm = $editing || get('new') === '1';
$u = $editing ?: ['id' => 0, 'name' => '', 'email' => '', 'role' => 'staff', 'active' => 1];
$isSelf = $editing && (int) $editing['id'] === (int) $me['id'];
$rows = db_all('SELECT * FROM admin_users ORDER BY active DESC, FIELD(role, "owner", "manager", "staff"), name');

layout_start('Team', 'team.php', [
    'subtitle' => 'People who can sign in to this admin panel, and what each of them can open.',
    'actions' => '<a class="btn btn-primary" href="team.php?new=1">' . icon('plus', 16) . ' Add team member</a>',
]);
?>
<?php if ($showForm): ?>
<form method="post" class="card mb" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
  <div class="card-head"><div><h3><?= $editing ? 'Edit ' . e($u['name']) : 'Add a team member' ?></h3><p><?= $isSelf ? 'This is your own account. Change your password in My profile.' : 'They sign in at the admin address with this email and password.' ?></p></div><a class="btn btn-sm" href="team.php">Cancel</a></div>
  <div class="form-grid c4">
    <?= field('name', 'Name', $u['name'], ['required' => true]) ?>
    <?= field('email', 'Sign-in email', $u['email'], ['type' => 'email', 'required' => true, 'attrs' => ['autocomplete' => 'off']]) ?>
    <?= select_field('role', 'Role', TEAM_ROLES, $u['role'], ['help' => $isSelf ? 'You cannot change your own role.' : 'See what each role can open below.']) ?>
    <?= field('password', $editing ? 'Reset password' : 'Password', '', ['type' => 'password', 'attrs' => ['autocomplete' => 'new-password', 'minlength' => 10], 'help' => $editing ? 'Leave empty to keep the current password.' : 'At least 10 characters.']) ?>
  </div>
  <div class="mt"><?= toggle_field('active', 'Can sign in', (bool) $u['active'], 'Switch off to block access without deleting the account or its history.') ?></div>
  <div class="form-actions"><button class="btn btn-primary"><?= $editing ? 'Save changes' : 'Add team member' ?></button><a class="btn btn-ghost" href="team.php">Cancel</a></div>
</form>
<?php endif; ?>

<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Team member</th><th>Role</th><th>Status</th><th>Two-step</th><th>Last sign-in</th><th>Added</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $self = (int) $r['id'] === (int) $me['id']; ?>
      <tr>
        <td><div class="cell-main"><span class="avatar"><?= e(strtoupper(mb_substr($r['name'], 0, 1))) ?></span><span><b><?= e($r['name']) ?><?= $self ? ' <span class="muted" style="font-weight:400">(you)</span>' : '' ?></b><small><?= e($r['email']) ?></small></span></div></td>
        <td><?= badge(TEAM_ROLES[$r['role']] ?? $r['role'], ['owner' => 'rose', 'manager' => 'blue', 'staff' => 'grey'][$r['role']] ?? 'grey') ?></td>
        <td><?= $r['active'] ? badge('Active', 'green') : badge('Deactivated', 'red') ?></td>
        <td><?= (int) ($r['totp_enabled'] ?? 0) === 1 ? badge('On', 'green') : badge('Off', 'grey') ?></td>
        <td class="nowrap muted"><?= $r['last_login_at'] ? e(ago($r['last_login_at'])) : 'Never' ?></td>
        <td class="nowrap muted"><?= e(dt($r['created_at'], 'd M Y')) ?></td>
        <td><div class="actions">
          <a class="btn btn-sm" href="team.php?edit=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a>
          <?php if (!$self && (int) ($r['totp_enabled'] ?? 0) === 1): ?>
            <form method="post" data-confirm="Reset two-step sign-in for <?= e($r['name']) ?>? They will sign in with the password only until they set it up again."><?= csrf_field() ?><input type="hidden" name="action" value="reset_2fa"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm">Reset two-step</button></form>
          <?php endif; ?>
          <?php if (!$self): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm"><?= $r['active'] ? 'Deactivate' : 'Reactivate' ?></button></form>
            <form method="post" data-confirm="Remove <?= e($r['name']) ?> from the team? Their past activity stays in the log."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash', 14) ?></button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="7" class="c muted" style="padding:40px">No team members found.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</div>

<div class="card mt">
  <div class="card-head"><div><h3>What each role can open</h3><p>Owners can open everything, including integrations, custom code and this page.</p></div></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Area</th><th class="c">Owner</th><th class="c">Manager</th><th class="c">Staff</th></tr></thead>
    <tbody>
    <?php foreach (TEAM_AREA_LABELS as $area => $label): ?>
      <tr>
        <td><?= e($label) ?></td>
        <td class="c" style="color:var(--green)"><?= icon('check', 16) ?></td>
        <?php foreach (['manager', 'staff'] as $role): $ok = in_array($area, ROLE_AREAS[$role] ?? [], true); ?>
          <td class="c" style="color:<?= $ok ? 'var(--green)' : '#c9bdb6' ?>"><?= icon($ok ? 'check' : 'x', 16) ?></td>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php layout_end();
