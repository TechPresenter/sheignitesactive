<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('system');

$adminId = (int) get('admin');
$q = get('q');
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', get('from')) ? get('from') : '';
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', get('to')) ? get('to') : '';

$where = ['1 = 1'];
$params = [];
if ($adminId) {
    $where[] = 'l.admin_id = ?';
    $params[] = $adminId;
}
if ($q !== '') {
    $where[] = '(l.action LIKE ? OR l.entity LIKE ? OR l.entity_id LIKE ? OR l.meta LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($from !== '') {
    $where[] = 'l.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 'l.created_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$w = implode(' AND ', $where);

if (get('export') === '1') {
    audit('audit_exported', 'audit');
    csv_export('activity-log', ['When', 'Team member', 'Email', 'Action', 'Entity', 'Entity ID', 'Details', 'IP'],
        db_all("SELECT l.created_at, COALESCE(a.name, 'System / deleted user') AS name, a.email, l.action, l.entity, l.entity_id, l.meta, l.ip FROM audit_log l LEFT JOIN admin_users a ON a.id = l.admin_id WHERE $w ORDER BY l.id DESC LIMIT 20000", $params));
}

$per = 40;
$total = (int) db_val("SELECT COUNT(*) FROM audit_log l WHERE $w", $params);
$rows = db_all("SELECT l.*, a.name AS admin_name FROM audit_log l LEFT JOIN admin_users a ON a.id = l.admin_id WHERE $w ORDER BY l.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
$admins = db_all('SELECT id, name FROM admin_users ORDER BY name');
$filtered = $adminId || $q !== '' || $from !== '' || $to !== '';

$tone = function (string $action): string {
    return match (true) {
        str_contains($action, 'deleted') || str_contains($action, 'purged') || str_contains($action, 'cleared') => 'red',
        str_contains($action, 'created') || str_contains($action, 'added') => 'green',
        str_contains($action, 'login') || str_contains($action, 'logout') => 'grey',
        str_contains($action, 'integration') || str_contains($action, 'code') || str_contains($action, 'password') || str_contains($action, 'team') => 'amber',
        default => 'blue',
    };
};
$link = function (?string $entity, ?string $id): ?string {
    if (!$id) {
        return null;
    }
    return match ($entity) {
        'coupon' => 'coupons.php?edit=' . (int) $id, 'banner' => 'banners.php?edit=' . (int) $id, 'page' => 'pages.php?edit=' . (int) $id,
        'automation' => 'automations.php?edit=' . (int) $id, 'product' => 'product.php?id=' . (int) $id, 'order' => 'order.php?no=' . urlencode($id),
        'customer' => 'customer.php?id=' . (int) $id, default => null,
    };
};

layout_start('Activity log', 'audit.php', [
    'subtitle' => 'A record of sign-ins and changes made in this admin panel, newest first.',
    'actions' => '<a class="btn" href="' . e(url_with(['export' => 1, 'page' => null])) . '">' . icon('download', 16) . ' Export CSV</a>',
]);
?>
<form method="get" class="filters">
  <select name="admin" data-autosubmit aria-label="Team member">
    <option value="">All team members</option>
    <?php foreach ($admins as $a): ?><option value="<?= (int) $a['id'] ?>"<?= $adminId === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
  </select>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search action or details" aria-label="Search">
  <input type="date" name="from" value="<?= e($from) ?>" aria-label="From date">
  <span class="muted">to</span>
  <input type="date" name="to" value="<?= e($to) ?>" aria-label="To date">
  <button class="btn">Filter</button>
  <?php if ($filtered): ?><a class="btn btn-ghost" href="audit.php">Clear</a><?php endif; ?>
</form>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>When</th><th>Team member</th><th>Action</th><th>On</th><th>Details</th><th>IP address</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $meta = $r['meta'] ? json_decode((string) $r['meta'], true) : null;
        $details = [];
        foreach (is_array($meta) ? $meta : [] as $k => $v) {
            $details[] = str_replace('_', ' ', (string) $k) . ': ' . (is_bool($v) ? ($v ? 'yes' : 'no') : (is_scalar($v) ? (string) $v : json_encode($v)));
        }
        $href = $link($r['entity'], $r['entity_id']);
    ?>
      <tr>
        <td class="nowrap"><?= e(dt($r['created_at'], 'd M Y')) ?><small><?= e(dt($r['created_at'], 'h:i:s A')) ?></small></td>
        <td><?= $r['admin_name'] ? e($r['admin_name']) : '<span class="muted">System</span>' ?></td>
        <td><?= badge(ucfirst(str_replace('_', ' ', (string) $r['action'])), $tone((string) $r['action'])) ?></td>
        <td><?php if ($r['entity']): ?><?= e(ucfirst(str_replace('_', ' ', $r['entity']))) ?><?= $r['entity_id'] !== null && $r['entity_id'] !== '' ? ($href ? ' <a href="' . e($href) . '">#' . e($r['entity_id']) . '</a>' : ' <span class="muted">' . e($r['entity_id']) . '</span>') : '' ?><?php else: ?><span class="muted">—</span><?php endif; ?></td>
        <td style="max-width:360px"><small style="color:inherit"><?= $details ? e(mb_strimwidth(implode(' · ', $details), 0, 160, '…')) : '<span class="muted">—</span>' ?></small></td>
        <td class="mono muted"><?= e((string) $r['ip']) ?></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="6" class="c muted" style="padding:40px"><?= $filtered ? 'No activity matches these filters.' : 'No activity recorded yet.' ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>
<?php layout_end();
