<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/stats.php';
$me = require_admin('analytics');

[$from, $to, $days] = date_range(30);
$prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
$prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($days - 1) . ' days'));
$cur = sales_totals($from, $to);
$prev = sales_totals($prevFrom, $prevTo);
[$labels, $rev, $ord] = sales_series($from, $to);
$R = [$from, $to];

$newCustomers = (int) db_val('SELECT COUNT(*) FROM customers WHERE DATE(created_at) BETWEEN ? AND ?', $R);
$prevNew = (int) db_val('SELECT COUNT(*) FROM customers WHERE DATE(created_at) BETWEEN ? AND ?', [$prevFrom, $prevTo]);
$returning = (int) db_val('SELECT COUNT(*) FROM (SELECT o.email FROM orders o WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? AND EXISTS (SELECT 1 FROM orders x WHERE x.email = o.email AND x.created_at < o.created_at AND x.status <> "cancelled") GROUP BY o.email) t', $R);
$cancelled = (int) db_val("SELECT COUNT(*) FROM orders WHERE status = 'cancelled' AND DATE(created_at) BETWEEN ? AND ?", $R);
$allOrders = (int) db_val('SELECT COUNT(*) FROM orders WHERE DATE(created_at) BETWEEN ? AND ?', $R);
$returned = (int) db_val("SELECT COUNT(*) FROM orders WHERE status = 'returned' AND DATE(created_at) BETWEEN ? AND ?", $R);

// Cart funnel
$carts = db_row("SELECT COUNT(*) AS created, SUM(abandoned_at IS NOT NULL OR status = 'abandoned') AS abandoned, SUM(status = 'converted') AS converted, SUM(recovered_at IS NOT NULL AND status = 'converted') AS recovered FROM carts WHERE DATE(created_at) BETWEEN ? AND ?", $R);
$cartsCreated = (int) $carts['created'];
$views = (int) db_val('SELECT COALESCE(SUM(views),0) FROM products');

$byCategory = db_all('SELECT c.name, SUM(i.total) AS revenue, SUM(i.qty) AS units FROM order_items i JOIN orders o ON o.id = i.order_id JOIN products p ON p.id = i.product_id JOIN categories c ON c.id = p.category_id WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY c.id, c.name ORDER BY revenue DESC', $R);
$byState = db_all('SELECT o.state, COUNT(*) AS orders, SUM(o.total) AS revenue FROM orders o WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.state ORDER BY revenue DESC LIMIT 8', $R);
$byCity = db_all('SELECT o.city, COUNT(*) AS orders, SUM(o.total) AS revenue FROM orders o WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.city ORDER BY revenue DESC LIMIT 8', $R);
$byPay = db_all("SELECT CASE WHEN o.payment_method = 'cod' THEN 'Cash on delivery' ELSE CONCAT('Prepaid · ', COALESCE(o.payment_gateway, 'online')) END AS label, COUNT(*) AS orders, SUM(o.total) AS revenue FROM orders o WHERE " . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY label ORDER BY revenue DESC', $R);
$bySize = db_all('SELECT COALESCE(i.size, "—") AS size, SUM(i.qty) AS units FROM order_items i JOIN orders o ON o.id = i.order_id WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY size ORDER BY FIELD(size,"XS","S","M","L","XL","XXL"), units DESC', $R);
$byColor = db_all('SELECT COALESCE(i.color, "—") AS color, SUM(i.qty) AS units FROM order_items i JOIN orders o ON o.id = i.order_id WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY color ORDER BY units DESC LIMIT 8', $R);
$hourRows = array_column(db_all('SELECT HOUR(o.created_at) AS h, COUNT(*) AS n FROM orders o WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY h', $R), 'n', 'h');
$dowRows = array_column(db_all('SELECT DAYOFWEEK(o.created_at) AS d, SUM(o.total) AS v FROM orders o WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY d', $R), 'v', 'd');
$coupons = db_all('SELECT o.coupon_code, COUNT(*) AS orders, SUM(o.discount) AS discount, SUM(o.total) AS revenue FROM orders o WHERE ' . SALE_SQL . ' AND o.coupon_code IS NOT NULL AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.coupon_code ORDER BY revenue DESC LIMIT 6', $R);
$top = top_products($from, $to, 8);
$viewed = db_all('SELECT p.id, p.name, p.views, p.sold, p.stock FROM products p WHERE p.active = 1 ORDER BY p.views DESC LIMIT 8');

$hours = [];
$hourVals = [];
for ($h = 0; $h < 24; $h++) {
    $hours[] = ($h % 12 ?: 12) . ($h < 12 ? 'a' : 'p');
    $hourVals[] = (int) ($hourRows[$h] ?? 0);
}
$dowLabels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
$dowVals = [];
for ($d = 1; $d <= 7; $d++) {
    $dowVals[] = round((float) ($dowRows[$d] ?? 0));
}
$palette = ['#ca2329', '#182643', '#9fb3a0', '#e0a63c', '#b8a7d9', '#6b4f45', '#a9cbe8', '#5c4150', '#c98b8b'];

layout_start('Analytics', 'analytics.php', [
    'subtitle' => 'Sales performance from ' . dt($from, 'd M Y') . ' to ' . dt($to, 'd M Y') . ', compared with the ' . ($days === 1 ? 'day' : $days . ' days') . ' before.',
    'actions' => range_picker($from, $to),
]);
?>
<div class="kpis">
  <?= kpi('Revenue', money($cur['revenue']), 'Previous period ' . money($prev['revenue']), 'rupee', pct_change($cur['revenue'], $prev['revenue']), $rev) ?>
  <?= kpi('Orders', number_format($cur['orders']), $cur['units'] . ' units · ' . ($cur['orders'] ? number_format($cur['units'] / $cur['orders'], 1) : '0') . ' per order', 'bag', pct_change($cur['orders'], $prev['orders']), $ord) ?>
  <?= kpi('Average order value', money($cur['aov']), 'Previous ' . money($prev['aov']), 'tag', pct_change($cur['aov'], $prev['aov'])) ?>
  <?= kpi('New customers', number_format($newCustomers), $returning . ' returning buyer' . ($returning === 1 ? '' : 's'), 'users', pct_change($newCustomers, $prevNew)) ?>
  <?= kpi('Discounts given', money($cur['discount']), $cur['revenue'] > 0 ? round($cur['discount'] / ($cur['revenue'] + $cur['discount']) * 100, 1) . '% of gross sales' : '', 'ticket') ?>
  <?= kpi('Cancelled / returned', $cancelled . ' / ' . $returned, $allOrders ? round(($cancelled + $returned) / $allOrders * 100, 1) . '% of all orders placed' : 'No orders in range', 'x') ?>
</div>

<div class="card">
  <div class="card-head"><div><h3>Revenue over time</h3><p><?= $days > 120 ? 'Monthly' : 'Daily' ?> totals for paid and COD orders</p></div><a class="btn btn-sm" href="reports.php?tab=sales&amp;from=<?= e($from) ?>&amp;to=<?= e($to) ?>">Open sales report</a></div>
  <?= chart('line', $labels, [['name' => 'Revenue', 'data' => $rev, 'color' => '#ca2329', 'money' => true]], 280, ['money' => true]) ?>
  <?= chart('bar', $labels, [['name' => 'Orders', 'data' => $ord, 'color' => '#182643', 'money' => false]], 120) ?>
</div>

<div class="grid g3 mt">
  <div class="card">
    <div class="card-head"><h3>Sales by category</h3></div>
    <div class="donut-wrap">
      <?= chart('donut', array_column($byCategory, 'name'), [['data' => array_map(fn($r) => round((float) $r['revenue']), $byCategory)]], 170, ['colors' => $palette, 'money' => true, 'center' => 'revenue']) ?>
      <ul class="donut-legend">
        <?php foreach ($byCategory as $i => $r): ?><li><span style="--c:<?= $palette[$i % count($palette)] ?>"><?= e($r['name']) ?></span><b><?= money($r['revenue']) ?></b></li><?php endforeach; ?>
        <?php if (!$byCategory): ?><li class="muted">No sales in this period.</li><?php endif; ?>
      </ul>
    </div>
  </div>
  <div class="card">
    <div class="card-head"><h3>Payment methods</h3></div>
    <div class="donut-wrap">
      <?= chart('donut', array_column($byPay, 'label'), [['data' => array_map(fn($r) => (int) $r['orders'], $byPay)]], 170, ['colors' => ['#ca2329', '#182643', '#9fb3a0', '#e0a63c'], 'center' => 'orders']) ?>
      <ul class="donut-legend">
        <?php foreach ($byPay as $i => $r): ?><li><span style="--c:<?= ['#ca2329', '#182643', '#9fb3a0', '#e0a63c'][$i % 4] ?>"><?= e(ucwords($r['label'])) ?></span><b><?= (int) $r['orders'] ?> · <?= money($r['revenue']) ?></b></li><?php endforeach; ?>
        <?php if (!$byPay): ?><li class="muted">No sales in this period.</li><?php endif; ?>
      </ul>
    </div>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Cart funnel</h3><p>Carts started in this period</p></div></div>
    <?php $f = [['Carts started', $cartsCreated], ['Left idle (abandoned)', (int) $carts['abandoned']], ['Converted to an order', (int) $carts['converted']], ['Recovered after a reminder', (int) $carts['recovered']]]; ?>
    <?php foreach ($f as [$label, $n]): ?>
      <div style="margin-bottom:10px"><div class="split"><span><?= $label ?></span><b><?= $n ?><?= $cartsCreated ? ' <span class="muted" style="font-weight:400">· ' . round($n / $cartsCreated * 100) . '%</span>' : '' ?></b></div><div class="bar" style="margin-top:5px"><i style="width:<?= $cartsCreated ? round($n / $cartsCreated * 100) : 0 ?>%"></i></div></div>
    <?php endforeach; ?>
    <p class="muted" style="margin:8px 0 0;font-size:12.5px">Cart-to-order rate: <b><?= $cartsCreated ? round((int) $carts['converted'] / $cartsCreated * 100, 1) . '%' : '—' ?></b></p>
  </div>
</div>

<div class="grid g2 mt">
  <div class="card">
    <div class="card-head"><h3>Orders by hour of day</h3><span class="muted">India time</span></div>
    <?= chart('bar', $hours, [['name' => 'Orders', 'data' => $hourVals, 'color' => '#ca2329', 'money' => false]], 200) ?>
  </div>
  <div class="card">
    <div class="card-head"><h3>Revenue by weekday</h3></div>
    <?= chart('bar', $dowLabels, [['name' => 'Revenue', 'data' => $dowVals, 'color' => '#182643', 'money' => true]], 200, ['money' => true]) ?>
  </div>
</div>

<div class="grid g2 mt">
  <div class="card flush">
    <div class="card-head"><h3>Top products</h3><a href="reports.php?tab=products&amp;from=<?= e($from) ?>&amp;to=<?= e($to) ?>">Full report</a></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Product</th><th class="c">Units</th><th class="r">Revenue</th><th style="width:26%">Share</th></tr></thead>
      <tbody>
      <?php foreach ($top as $p): ?>
        <tr><td><a href="product.php?id=<?= (int) $p['product_id'] ?>"><?= e($p['name']) ?></a></td><td class="c"><?= (int) $p['units'] ?></td><td class="r"><b><?= money($p['revenue']) ?></b></td><td><div class="row" style="flex-wrap:nowrap"><div class="bar" style="flex:1"><i style="width:<?= $top ? round((float) $p['revenue'] / max(1, (float) $top[0]['revenue']) * 100) : 0 ?>%"></i></div><small class="muted" style="width:36px;text-align:right"><?= $cur['revenue'] > 0 ? round((float) $p['revenue'] / $cur['revenue'] * 100) : 0 ?>%</small></div></td></tr>
      <?php endforeach; if (!$top): ?><tr><td colspan="4" class="c muted" style="padding:30px">No sales in this period.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card flush">
    <div class="card-head"><div><h3>Most viewed products</h3><p><?= number_format($views) ?> product page views in total</p></div></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Product</th><th class="c">Views</th><th class="c">Sold</th><th class="c">View-to-sale</th><th class="c">Stock</th></tr></thead>
      <tbody>
      <?php foreach ($viewed as $p): $rate = (int) $p['views'] > 0 ? (int) $p['sold'] / (int) $p['views'] * 100 : 0; ?>
        <tr><td><a href="product.php?id=<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a></td><td class="c"><?= number_format((int) $p['views']) ?></td><td class="c"><?= (int) $p['sold'] ?></td>
          <td class="c"><?= badge(number_format($rate, 1) . '%', $rate >= 10 ? 'green' : ($rate >= 3 ? 'amber' : 'grey')) ?></td><td class="c"><?= (int) $p['stock'] ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</div>

<div class="grid g4 mt">
  <div class="card">
    <div class="card-head"><h3>Top states</h3></div>
    <ul class="list"><?php foreach ($byState as $r): ?><li><span><?= e($r['state']) ?><br><small class="muted"><?= (int) $r['orders'] ?> orders</small></span><b><?= money($r['revenue']) ?></b></li><?php endforeach; if (!$byState): ?><li class="muted">No data.</li><?php endif; ?></ul>
  </div>
  <div class="card">
    <div class="card-head"><h3>Top cities</h3></div>
    <ul class="list"><?php foreach ($byCity as $r): ?><li><span><?= e($r['city']) ?><br><small class="muted"><?= (int) $r['orders'] ?> orders</small></span><b><?= money($r['revenue']) ?></b></li><?php endforeach; if (!$byCity): ?><li class="muted">No data.</li><?php endif; ?></ul>
  </div>
  <div class="card">
    <div class="card-head"><h3>Sizes sold</h3></div>
    <?php $maxS = max(array_merge([1], array_map(fn($r) => (int) $r['units'], $bySize))); foreach ($bySize as $r): ?>
      <div class="row" style="margin-bottom:8px;flex-wrap:nowrap"><b style="width:34px"><?= e($r['size']) ?></b><span class="bar" style="flex:1"><i style="width:<?= round((int) $r['units'] / $maxS * 100) ?>%"></i></span><span class="muted" style="width:30px;text-align:right"><?= (int) $r['units'] ?></span></div>
    <?php endforeach; if (!$bySize): ?><p class="muted" style="margin:0">No data.</p><?php endif; ?>
    <h3 style="font-size:14px;margin:16px 0 8px">Colours sold</h3>
    <?php foreach ($byColor as $r): ?><span class="chip" style="margin:0 6px 6px 0"><?= e($r['color']) ?> <b><?= (int) $r['units'] ?></b></span><?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-head"><h3>Coupons used</h3><a href="coupons.php">Manage</a></div>
    <ul class="list"><?php foreach ($coupons as $r): ?><li><span><b class="mono"><?= e($r['coupon_code']) ?></b><br><small class="muted"><?= (int) $r['orders'] ?> orders · <?= money($r['discount']) ?> given</small></span><b><?= money($r['revenue']) ?></b></li><?php endforeach; if (!$coupons): ?><li class="muted">No coupons redeemed in this period.</li><?php endif; ?></ul>
  </div>
</div>
<?php layout_end();
