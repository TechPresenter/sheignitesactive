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
[$from, $to] = date_range(0);
$STATUS_SQL = [
    'open'   => "o.status IN ('placed','confirmed','packed') AND o.payment_status IN ('paid','cod')",
    'unpaid' => "o.payment_method = 'online' AND o.payment_status IN ('pending','failed') AND o.status = 'placed'",
];
foreach (['placed', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled', 'returned'] as $st) {
    $STATUS_SQL[$st] = "o.status = '$st'";
}
$where = ['1=1'];
$params = [];
if (($q = get('q')) !== '') {
    $where[] = '(o.order_no LIKE ? OR o.name LIKE ? OR o.phone LIKE ? OR o.email LIKE ? OR o.tracking_no LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$pay = in_array(get('pay'), ['online', 'cod'], true) ? get('pay') : '';
if ($pay !== '') {
    $where[] = 'o.payment_method = ?';
    $params[] = $pay;
}
if ($from !== '') {
    $where[] = 'o.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 'o.created_at < ?';
    $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
}
$base = implode(' AND ', $where);   // everything except the status: the tab counts use it
$status = isset($STATUS_SQL[get('status')]) ? get('status') : '';
$w = $base . ($status !== '' ? ' AND ' . $STATUS_SQL[$status] : '');

if (get('export') === 'csv') {
    $rows = db_all("SELECT o.order_no, o.created_at, o.name, o.email, o.phone, o.city, o.state, o.pincode, o.status, o.payment_method, o.payment_status, o.payment_gateway, o.subtotal, o.discount, o.coupon_code, o.shipping_fee, o.cod_fee, o.tax, o.total, o.invoice_no, o.courier, o.tracking_no, (SELECT GROUP_CONCAT(CONCAT(i.name, ' [', IFNULL(i.size,''), ' ', IFNULL(i.color,''), '] x', i.qty) SEPARATOR ' | ') FROM order_items i WHERE i.order_id = o.id) AS items FROM orders o WHERE $w ORDER BY o.id DESC LIMIT 5000", $params);
    csv_export('orders', ['Order', 'Placed', 'Name', 'Email', 'Phone', 'City', 'State', 'PIN', 'Status', 'Method', 'Payment', 'Gateway', 'Subtotal', 'Discount', 'Coupon', 'Shipping', 'COD fee', 'GST', 'Total', 'Invoice', 'Courier', 'Tracking', 'Items'], $rows);
}

$per = 25;
$total = (int) db_val("SELECT COUNT(*) FROM orders o WHERE $w", $params);
$rows = db_all("SELECT o.* FROM orders o WHERE $w ORDER BY o.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);

// Items of every order on this page in one query; the product's first picture stands in when the line has none
$items = [];
if ($rows) {
    $ids = array_map(fn($o) => (int) $o['id'], $rows);
    $lines = db_all("SELECT i.order_id, i.name, i.size, i.color, i.qty, i.price, COALESCE(NULLIF(i.image, ''), (SELECT m.path FROM product_images m WHERE m.product_id = i.product_id ORDER BY m.sort, m.id LIMIT 1)) AS image FROM order_items i WHERE i.order_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY i.id', $ids);
    foreach ($lines as $l) {
        $items[(int) $l['order_id']][] = $l;
    }
}

$sums = [];
foreach (['open', 'unpaid', 'shipped', 'delivered', 'cancelled', 'returned'] as $k) {
    $sums[] = "SUM({$STATUS_SQL[$k]}) AS `$k`";
}
$counts = db_row('SELECT COUNT(*) AS `all`, ' . implode(', ', $sums) . " FROM orders o WHERE $base", $params);
$counts[''] = $counts['all'];
$chipLabels = ['' => 'All orders', 'open' => 'To fulfil', 'unpaid' => 'Awaiting payment', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'returned' => 'Returned'];

$period = match (true) {
    $to === ''    => '',
    $from === ''  => 'up to ' . dt($to, 'd M Y'),
    $from === $to => 'on ' . dt($from, 'd M Y'),
    default       => 'from ' . dt($from, 'd M Y') . ' to ' . dt($to, 'd M Y'),
};

/** Product preview cell: pictures side by side, the first product in words, and every item in a popover on hover or keyboard focus. */
$preview = function (array $items, string $id): string {
    if (!$items) {
        return '<span class="muted">No items recorded</span>';
    }
    $pic = function (?string $path): string {
        $url = media_url($path, 120);
        return '<span class="pv-pic">' . icon('bag', 16) . ($url ? '<img src="' . e($url) . '" alt="" loading="lazy" onerror="this.remove()">' : '') . '</span>';
    };
    $detail = fn(array $i): string => e(implode(' · ', array_filter([(string) $i['size'], (string) $i['color'], 'Qty ' . (int) $i['qty']], fn($v) => $v !== '')));
    $n = count($items);
    $show = $n > 4 ? 3 : $n;
    $pics = implode('', array_map(fn($i) => $pic($i['image']), array_slice($items, 0, $show)));
    $list = '';
    foreach ($items as $i) {
        $qty = (int) $i['qty'];
        $list .= '<li>' . $pic($i['image']) . '<span class="pv-what"><b>' . e($i['name']) . '</b><small>' . $detail($i) . '</small></span>'
            . '<span class="pv-price">' . ($i['price'] === null ? '—' : money((float) $i['price'] * $qty) . ($qty > 1 ? '<small>' . money($i['price']) . ' each</small>' : '')) . '</span></li>';
    }
    $units = array_sum(array_map(fn($i) => (int) $i['qty'], $items));
    return '<div class="pv"><button type="button" class="pv-open" aria-describedby="' . e($id) . '"><span class="pv-pics">' . $pics . ($n > $show ? '<em>+' . ($n - $show) . '</em>' : '') . '</span>'
        . '<span class="pv-what"><b>' . e($items[0]['name']) . '</b><small>' . $detail($items[0]) . ($n > 1 ? ' <i>+' . ($n - 1) . ' more</i>' : '') . '</small></span></button>'
        . '<div class="pv-pop" role="tooltip" id="' . e($id) . '"><div class="pv-head">' . $n . ' product' . ($n === 1 ? '' : 's') . ' · ' . $units . ' unit' . ($units === 1 ? '' : 's') . '</div><ul>' . $list . '</ul></div></div>';
};
/** Relative time with the exact date below it. */
$when = fn(?string $d): string => !$d ? '—' : (time() - strtotime($d) < 86400 * 30
    ? '<b>' . ago($d) . '</b><small>' . dt($d) . '</small>'
    : '<b>' . dt($d, 'd M Y') . '</b><small>' . dt($d, 'h:i A') . '</small>');
$avatar = fn(string $name): string => '<span class="av av-' . (crc32($name) % 4) . '" aria-hidden="true">' . e(mb_strtoupper(mb_substr(trim($name), 0, 1)) ?: '?') . '</span>';

layout_start('Orders', 'orders.php', [
    'subtitle' => 'Confirm, pack, ship and track every order.',
    'actions' => '<a class="btn" href="' . e(url_with(['export' => 'csv', 'page' => null])) . '">' . icon('download', 16) . ' Export CSV</a>',
]);
?>
<div class="mb"><?= range_picker($from, $to, true) ?></div>
<div class="chips">
  <?php foreach ($chipLabels as $k => $label): ?>
    <a class="chip<?= $status === $k ? ' on' : '' ?>" href="<?= e(url_with(['status' => $k, 'page' => null])) ?>"><?= e($label) ?> <b><?= (int) $counts[$k] ?></b></a>
  <?php endforeach; ?>
</div>
<form class="filters" method="get">
  <?php foreach (['status' => $status, 'range' => get('range'), 'from' => get('from'), 'to' => get('to')] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Order no, name, phone, email, AWB" aria-label="Search orders">
  <select name="pay" aria-label="Payment method"><option value="">Any payment method</option><option value="online"<?= $pay === 'online' ? ' selected' : '' ?>>Prepaid</option><option value="cod"<?= $pay === 'cod' ? ' selected' : '' ?>>Cash on delivery</option></select>
  <button class="btn btn-dark">Filter</button>
  <?php if ($q !== '' || $pay !== ''): ?><a class="btn btn-ghost" href="<?= e(url_with(['q' => null, 'pay' => null, 'page' => null])) ?>">Clear</a><?php endif; ?>
</form>

<form method="post" class="card flush ot">
  <?= csrf_field() ?>
  <div class="bulk">
    <label class="check"><input type="checkbox" data-check-all=".row-check"> Select all</label>
    <select name="bulk"><option value="">Bulk action…</option><option value="confirmed">Mark confirmed</option><option value="packed">Mark packed</option><option value="delivered">Mark delivered</option></select>
    <button class="btn btn-sm" data-confirm="Apply this action to the selected orders?">Apply</button>
  </div>
  <?php if ($rows): ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th class="ot-check"><span class="ot-sr">Select</span></th><th>Order</th><th>Customer</th><th>Products</th><th class="ot-dest">Destination</th><th>Status</th><th>Payment</th><th class="r">Total</th><th class="ot-go"><span class="ot-sr">Open</span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $o): $link = 'order.php?no=' . rawurlencode((string) $o['order_no']); ?>
      <tr>
        <td class="ot-check"><input type="checkbox" class="row-check" name="ids[]" value="<?= (int) $o['id'] ?>" aria-label="Select order <?= e($o['order_no']) ?>"></td>
        <td class="ot-id"><a href="<?= e($link) ?>"><?= e($o['order_no']) ?></a><div class="ot-when"><?= $when($o['created_at']) ?></div></td>
        <td class="ot-who"><div class="who"><?= $avatar((string) $o['name']) ?><span><b><?= e($o['name']) ?></b><small><?= e($o['phone']) ?></small><small title="<?= e($o['email']) ?>"><?= e($o['email']) ?></small></span></div></td>
        <td class="ot-items"><?= $preview($items[(int) $o['id']] ?? [], 'pv' . (int) $o['id']) ?></td>
        <td class="ot-dest"><?= e($o['city']) ?><small><?= e($o['state']) ?> · <?= e($o['pincode']) ?></small></td>
        <td class="ot-status"><?= status_badge($o['status']) ?><?= $o['tracking_no'] ? '<small>' . e(trim($o['courier'] . ' ' . $o['tracking_no'])) . '</small>' : '' ?></td>
        <td class="ot-pay"><?= status_badge($o['payment_status']) ?><small><?= $o['payment_method'] === 'cod' ? 'Cash on delivery' : e(ucfirst((string) ($o['payment_gateway'] ?: 'online'))) ?></small></td>
        <td class="ot-money r"><b><?= money($o['total']) ?></b><?= (float) $o['discount'] > 0 ? '<small>' . money($o['discount']) . ' off</small>' : '' ?></td>
        <td class="ot-go r"><a class="btn btn-sm" href="<?= e($link) ?>" aria-label="Open order <?= e($o['order_no']) ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?>
  <div class="ot-empty"><span><?= icon('bag', 26) ?></span><h3><?= $period !== '' && $q === '' && $pay === '' && $status === '' ? 'No orders ' . e($period) : 'No orders match these filters' ?></h3>
    <p><?= $period !== '' ? 'Showing orders placed ' . e($period) . '. Try other dates or look at all of them.' : 'Try another status, payment method or search.' ?></p>
    <div class="row"><?php if ($period !== ''): ?><a class="btn" href="<?= e(url_with(['range' => null, 'from' => null, 'to' => null, 'page' => null])) ?>">Show all dates</a><?php endif; ?><?php if ($q !== '' || $pay !== '' || $status !== ''): ?><a class="btn btn-ghost" href="<?= e(url_with(['q' => null, 'pay' => null, 'status' => null, 'page' => null])) ?>">Clear other filters</a><?php endif; ?></div></div>
  <?php endif; ?>
  <?= pagination($total, $per) ?>
</form>
<?php layout_end();
