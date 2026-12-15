<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('customers');

$where = ['1=1'];
$params = [];
if (($q = get('q')) !== '') {
    $where[] = '(c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$seg = get('segment');
$having = '';
if ($seg === 'buyers') {
    $having = 'HAVING orders > 0';
} elseif ($seg === 'repeat') {
    $having = 'HAVING orders > 1';
} elseif ($seg === 'none') {
    $having = 'HAVING orders = 0';
} elseif ($seg === 'vip') {
    $having = 'HAVING spent >= 5000';
} elseif ($seg === 'whatsapp') {
    $where[] = 'c.whatsapp_optin = 1';
} elseif ($seg === 'newsletter') {
    $where[] = 'c.newsletter = 1';
}
$sort = match (get('sort')) {
    'spent' => 'spent DESC', 'orders' => 'orders DESC', 'name' => 'c.name ASC', default => 'c.id DESC',
};
$w = implode(' AND ', $where);
$sql = "SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status NOT IN ('cancelled')) AS orders,
        (SELECT COALESCE(SUM(o.total),0) FROM orders o WHERE o.customer_id = c.id AND o.payment_status IN ('paid','cod') AND o.status NOT IN ('cancelled','returned')) AS spent,
        (SELECT MAX(o.created_at) FROM orders o WHERE o.customer_id = c.id) AS last_order
        FROM customers c WHERE $w $having";

if (get('export') === 'csv') {
    $rows = db_all("$sql ORDER BY $sort LIMIT 10000", $params);
    csv_export('customers', ['Name', 'Email', 'Phone', 'Orders', 'Spent', 'Last order', 'Newsletter', 'WhatsApp opt-in', 'Joined'],
        array_map(fn($c) => [$c['name'], $c['email'], $c['phone'], $c['orders'], $c['spent'], $c['last_order'], $c['newsletter'] ? 'yes' : 'no', $c['whatsapp_optin'] ? 'yes' : 'no', $c['created_at']], $rows));
}

$per = 25;
$total = (int) db_val("SELECT COUNT(*) FROM ($sql) x", $params);
$rows = db_all("$sql ORDER BY $sort LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);

$all = (int) db_val('SELECT COUNT(*) FROM customers');
$buyers = (int) db_val('SELECT COUNT(DISTINCT customer_id) FROM orders WHERE customer_id IS NOT NULL');
$guests = (int) db_val('SELECT COUNT(DISTINCT email) FROM orders WHERE customer_id IS NULL');
$repeat = (int) db_val('SELECT COUNT(*) FROM (SELECT email FROM orders WHERE status <> "cancelled" GROUP BY email HAVING COUNT(*) > 1) x');

layout_start('Customers', 'customers.php', [
    'subtitle' => 'Accounts, order history and lifetime value.',
    'actions' => '<a class="btn" href="' . e(url_with(['export' => 'csv', 'page' => null])) . '">' . icon('download', 16) . ' Export CSV</a>',
]);
?>
<div class="kpis">
  <?= kpi('Customer accounts', number_format($all), 'Registered on the store', 'users') ?>
  <?= kpi('Accounts that ordered', number_format($buyers), $all ? round($buyers / $all * 100) . '% of accounts' : '', 'bag') ?>
  <?= kpi('Guest buyers', number_format($guests), 'Ordered without an account', 'cart') ?>
  <?= kpi('Repeat buyers', number_format($repeat), 'More than one order', 'refresh') ?>
</div>
<div class="chips">
  <?php foreach (['' => 'Everyone', 'buyers' => 'Have ordered', 'repeat' => 'Repeat buyers', 'vip' => 'Spent ₹5,000+', 'none' => 'No orders yet', 'newsletter' => 'Newsletter', 'whatsapp' => 'WhatsApp opt-in'] as $k => $label): ?>
    <a class="chip<?= $seg === $k ? ' on' : '' ?>" href="<?= e(url_with(['segment' => $k, 'page' => null])) ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>
<form class="filters" method="get">
  <input type="hidden" name="segment" value="<?= e($seg) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email or phone">
  <select name="sort" data-autosubmit><option value="">Newest first</option><option value="spent"<?= get('sort') === 'spent' ? ' selected' : '' ?>>Highest spend</option><option value="orders"<?= get('sort') === 'orders' ? ' selected' : '' ?>>Most orders</option><option value="name"<?= get('sort') === 'name' ? ' selected' : '' ?>>Name A–Z</option></select>
  <button class="btn btn-dark">Search</button>
</form>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Customer</th><th>Phone</th><th class="c">Orders</th><th class="r">Lifetime spend</th><th>Last order</th><th>Opt-ins</th><th>Joined</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
      <tr>
        <td><div class="cell-main"><span class="avatar" style="width:36px;height:36px;flex:none"><?= e(strtoupper(mb_substr($c['name'], 0, 1))) ?></span><div><a href="customer.php?id=<?= (int) $c['id'] ?>"><b><?= e($c['name']) ?></b></a><small><?= e($c['email']) ?></small></div></div></td>
        <td><?= e((string) $c['phone']) ?: '<span class="muted">—</span>' ?></td>
        <td class="c"><?= (int) $c['orders'] ?></td>
        <td class="r"><b><?= money($c['spent']) ?></b></td>
        <td class="nowrap"><?= $c['last_order'] ? ago($c['last_order']) : '<span class="muted">Never</span>' ?></td>
        <td><?= $c['newsletter'] ? badge('Email', 'rose') : '' ?> <?= $c['whatsapp_optin'] ? badge('WhatsApp', 'green') : '' ?></td>
        <td class="nowrap muted"><?= dt($c['created_at'], 'd M Y') ?></td>
        <td class="r"><a class="btn btn-sm" href="customer.php?id=<?= (int) $c['id'] ?>">Open</a></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="8" class="c muted" style="padding:44px">No customers match this view.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>
<?php layout_end();
