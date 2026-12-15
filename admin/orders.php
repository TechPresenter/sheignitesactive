<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('orders');

/* ---------- Bulk actions ---------- */
if (is_post()) {
    $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
    $action = (string) post('bulk');
    $n = 0;
    foreach ($ids as $id) {
        $o = db_row('SELECT * FROM orders WHERE id = ?', [$id]);
        if (!$o) {
            continue;
        }
        if ($action === 'confirmed' && $o['status'] === 'placed' && in_array($o['payment_status'], ['paid', 'cod'], true)) {
            db_update('orders', ['status' => 'confirmed', 'updated_at' => now()], 'id = ?', [$id]);
            $n++;
        } elseif ($action === 'packed' && in_array($o['status'], ['placed', 'confirmed'], true) && in_array($o['payment_status'], ['paid', 'cod'], true)) {
            db_update('orders', ['status' => 'packed', 'updated_at' => now()], 'id = ?', [$id]);
            $n++;
        } elseif ($action === 'delivered' && $o['status'] === 'shipped') {
            Orders::deliver($o);
            $n++;
        }
    }
    if ($n) {
        audit('orders_bulk_' . $action, 'order', implode(',', $ids));
    }
    flash($n ? "$n order" . ($n === 1 ? '' : 's') . ' updated.' : 'No orders were eligible for that action.', $n ? 'success' : 'warn');
    redirect(url_with([]));
}

/* ---------- Filters ---------- */
$where = ['1=1'];
$params = [];
$status = get('status');
if ($status === 'open') {
    $where[] = "o.status IN ('placed','confirmed','packed') AND o.payment_status IN ('paid','cod')";
} elseif ($status === 'unpaid') {
    $where[] = "o.payment_method = 'online' AND o.payment_status IN ('pending','failed') AND o.status = 'placed'";
} elseif (in_array($status, ['placed', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled', 'returned'], true)) {
    $where[] = 'o.status = ?';
    $params[] = $status;
}
if (($q = get('q')) !== '') {
    $where[] = '(o.order_no LIKE ? OR o.name LIKE ? OR o.phone LIKE ? OR o.email LIKE ? OR o.tracking_no LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array(get('pay'), ['online', 'cod'], true)) {
    $where[] = 'o.payment_method = ?';
    $params[] = get('pay');
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', get('from'))) {
    $where[] = 'DATE(o.created_at) >= ?';
    $params[] = get('from');
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', get('to'))) {
    $where[] = 'DATE(o.created_at) <= ?';
    $params[] = get('to');
}
$w = implode(' AND ', $where);

if (get('export') === 'csv') {
    $rows = db_all("SELECT o.order_no, o.created_at, o.name, o.email, o.phone, o.city, o.state, o.pincode, o.status, o.payment_method, o.payment_status, o.payment_gateway, o.subtotal, o.discount, o.coupon_code, o.shipping_fee, o.cod_fee, o.tax, o.total, o.invoice_no, o.courier, o.tracking_no, (SELECT GROUP_CONCAT(CONCAT(i.name, ' [', IFNULL(i.size,''), ' ', IFNULL(i.color,''), '] x', i.qty) SEPARATOR ' | ') FROM order_items i WHERE i.order_id = o.id) AS items FROM orders o WHERE $w ORDER BY o.id DESC LIMIT 5000", $params);
    csv_export('orders', ['Order', 'Placed', 'Name', 'Email', 'Phone', 'City', 'State', 'PIN', 'Status', 'Method', 'Payment', 'Gateway', 'Subtotal', 'Discount', 'Coupon', 'Shipping', 'COD fee', 'GST', 'Total', 'Invoice', 'Courier', 'Tracking', 'Items'], $rows);
}

$per = 25;
$total = (int) db_val("SELECT COUNT(*) FROM orders o WHERE $w", $params);
$rows = db_all("SELECT o.*, (SELECT COALESCE(SUM(qty),0) FROM order_items WHERE order_id = o.id) AS units FROM orders o WHERE $w ORDER BY o.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);

$counts = [
    ''          => (int) db_val('SELECT COUNT(*) FROM orders'),
    'open'      => (int) db_val("SELECT COUNT(*) FROM orders WHERE status IN ('placed','confirmed','packed') AND payment_status IN ('paid','cod')"),
    'unpaid'    => (int) db_val("SELECT COUNT(*) FROM orders WHERE payment_method = 'online' AND payment_status IN ('pending','failed') AND status = 'placed'"),
    'shipped'   => (int) db_val("SELECT COUNT(*) FROM orders WHERE status = 'shipped'"),
    'delivered' => (int) db_val("SELECT COUNT(*) FROM orders WHERE status = 'delivered'"),
    'cancelled' => (int) db_val("SELECT COUNT(*) FROM orders WHERE status = 'cancelled'"),
    'returned'  => (int) db_val("SELECT COUNT(*) FROM orders WHERE status = 'returned'"),
];
$chipLabels = ['' => 'All orders', 'open' => 'To fulfil', 'unpaid' => 'Awaiting payment', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'returned' => 'Returned'];

layout_start('Orders', 'orders.php', [
    'subtitle' => 'Confirm, pack, ship and track every order.',
    'actions' => '<a class="btn" href="' . e(url_with(['export' => 'csv', 'page' => null])) . '">' . icon('download', 16) . ' Export CSV</a>',
]);
?>
<div class="chips">
  <?php foreach ($chipLabels as $k => $label): ?>
    <a class="chip<?= $status === $k ? ' on' : '' ?>" href="<?= e(url_with(['status' => $k, 'page' => null])) ?>"><?= e($label) ?> <b><?= $counts[$k] ?></b></a>
  <?php endforeach; ?>
</div>
<form class="filters" method="get">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Order no, name, phone, email, AWB">
  <select name="pay"><option value="">Any payment method</option><option value="online"<?= get('pay') === 'online' ? ' selected' : '' ?>>Prepaid</option><option value="cod"<?= get('pay') === 'cod' ? ' selected' : '' ?>>Cash on delivery</option></select>
  <input type="date" name="from" value="<?= e(get('from')) ?>" title="From date">
  <input type="date" name="to" value="<?= e(get('to')) ?>" title="To date">
  <button class="btn btn-dark">Filter</button>
  <?php if ($q !== '' || get('pay') !== '' || get('from') !== '' || get('to') !== ''): ?><a class="btn btn-ghost" href="orders.php<?= $status !== '' ? '?status=' . e($status) : '' ?>">Clear</a><?php endif; ?>
</form>

<form method="post" class="card flush">
  <?= csrf_field() ?>
  <div class="bulk">
    <label class="check"><input type="checkbox" data-check-all=".row-check"> Select all</label>
    <select name="bulk"><option value="">Bulk action…</option><option value="confirmed">Mark confirmed</option><option value="packed">Mark packed</option><option value="delivered">Mark delivered</option></select>
    <button class="btn btn-sm" data-confirm="Apply this action to the selected orders?">Apply</button>
  </div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th style="width:36px"></th><th>Order</th><th>Customer</th><th>Destination</th><th class="c">Units</th><th>Status</th><th>Payment</th><th class="r">Total</th><th>Placed</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o): ?>
      <tr>
        <td><input type="checkbox" class="row-check" name="ids[]" value="<?= (int) $o['id'] ?>"></td>
        <td><a href="order.php?no=<?= e($o['order_no']) ?>"><b><?= e($o['order_no']) ?></b></a><?= $o['tracking_no'] ? '<small>' . e((string) $o['courier']) . ' · ' . e($o['tracking_no']) . '</small>' : '' ?></td>
        <td><?= e($o['name']) ?><small><?= e($o['phone']) ?></small></td>
        <td><?= e($o['city']) ?><small><?= e($o['state']) ?> · <?= e($o['pincode']) ?></small></td>
        <td class="c"><?= (int) $o['units'] ?></td>
        <td><?= status_badge($o['status']) ?></td>
        <td><?= status_badge($o['payment_status']) ?><small><?= $o['payment_method'] === 'cod' ? 'COD' : e(ucfirst((string) ($o['payment_gateway'] ?: 'online'))) ?></small></td>
        <td class="r"><b><?= money($o['total']) ?></b></td>
        <td class="nowrap"><?= dt($o['created_at'], 'd M, h:i A') ?></td>
        <td class="r"><a class="btn btn-sm" href="order.php?no=<?= e($o['order_no']) ?>">Open</a></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="10" class="c muted" style="padding:44px">No orders match these filters.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</form>
<?php layout_end();
