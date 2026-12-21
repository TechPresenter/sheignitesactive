<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/stats.php';
$me = require_admin('dashboard');
require_once __DIR__ . '/includes/traffic-report.php';
$visitors = can('analytics') ? TrafficReport::brief() : null;   // [now, today]

$today = date('Y-m-d');
$t = sales_totals($today, $today);
$y = sales_totals(date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day')));
[$from, $to, $days, $rangeKey] = date_range(30);
$prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
$prevFrom = date('Y-m-d', strtotime($from . ' -' . $days . ' days'));
$cur = sales_totals($from, $to);
$prev = sales_totals($prevFrom, $prevTo);
[$labels, $rev, $ord] = sales_series($from, $to);
$span = $rangeKey === 'today' ? 'today' : ($rangeKey === 'yesterday' ? 'yesterday' : ($rangeKey === 'custom' ? ($from === $to ? dt($from, 'd M') : dt($from, 'd M') . ' – ' . dt($to, 'd M')) : $days . ' days'));
$before = $days === 1 ? 'the day before' : 'the ' . $days . ' days before';

$toShip = (int) db_val("SELECT COUNT(*) FROM orders WHERE status IN ('placed','confirmed','packed') AND payment_status IN ('paid','cod')");
$lowAt = (int) Settings::get('low_stock_threshold', 5);
$lowStock = db_all('SELECT p.id, p.name, v.size, v.color, v.stock FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1 AND v.stock <= ? ORDER BY v.stock ASC, p.name LIMIT 8', [$lowAt]);
$newCustomers = (int) db_val('SELECT COUNT(*) FROM customers WHERE DATE(created_at) BETWEEN ? AND ?', [$from, $to]);
$prevCustomers = (int) db_val('SELECT COUNT(*) FROM customers WHERE DATE(created_at) BETWEEN ? AND ?', [$prevFrom, $prevTo]);
$abandoned = db_row("SELECT COUNT(*) AS n, COALESCE(SUM(subtotal),0) AS v FROM carts WHERE status = 'abandoned'");
$statusRows = db_all('SELECT status, COUNT(*) AS n FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status', [$from, $to]);
$payRows = db_all('SELECT payment_method, COUNT(*) AS n, SUM(total) AS v FROM orders o WHERE ' . SALE_SQL . ' AND DATE(created_at) BETWEEN ? AND ? GROUP BY payment_method', [$from, $to]);
$recent = db_all('SELECT order_no, name, city, total, status, payment_status, payment_method, created_at FROM orders ORDER BY id DESC LIMIT 8');
$top = top_products($from, $to, 6);

// Setup checklist — things that still need the owner's input before going live
$todo = [];
if (!Settings::get('store_email') || !Settings::get('store_phone')) { $todo[] = ['Add support email and phone (the storefront shows stand-in values until then, on this test install only)', 'settings.php']; }
if (!Settings::get('instagram_url') && !Settings::get('facebook_url') && !Settings::get('youtube_url')) { $todo[] = ['Add your social media links', 'customize.php?tab=brand']; }
if (!Cashfree::enabled() && !Razorpay::enabled()) { $todo[] = ['Connect Cashfree or Razorpay to accept online payments', 'integrations.php?tab=payments']; }
if (!cfg('mail.enabled')) { $todo[] = ['Switch on SMTP so order emails are delivered', 'integrations.php?tab=email']; }
if (!Shiprocket::enabled()) { $todo[] = ['Connect Shiprocket for labels and live tracking', 'integrations.php?tab=shipping']; }
if (!Snapkio::enabled()) { $todo[] = ['Connect Snapkio for WhatsApp updates and campaigns', 'integrations.php?tab=whatsapp']; }
if (!ChatBot::aiEnabled()) { $todo[] = ['Add an OpenAI key to switch on the AI assistant', 'integrations.php?tab=ai']; }
if ((int) db_val("SELECT COUNT(*) FROM product_images WHERE path LIKE 'products/ph-%'") > 0) { $todo[] = ['Replace placeholder product images with studio photos', 'products.php']; }
if ((int) db_val('SELECT COUNT(*) FROM reviews WHERE customer_id IS NULL AND order_id IS NULL') > 0) { $todo[] = ['Remove the demo reviews before launch', 'reviews.php?status=demo']; }
if (!db_val("SELECT 1 FROM audit_log WHERE action = 'password_changed' AND admin_id = ? LIMIT 1", [$me['id']])) { $todo[] = ['Change the default admin password', 'profile.php']; }
$pendingReviews = (int) db_val("SELECT COUNT(*) FROM reviews WHERE status = 'pending'");
$newMessages = (int) db_val("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'");

$hour = (int) date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
layout_start('Dashboard', 'index.php', [
    'subtitle' => $greet . ', ' . e(explode(' ', $me['name'])[0]) . '. Here is how the store is doing today, ' . date('l j F') . '.',
    'actions' => ($visitors ? '<a class="btn" href="traffic.php?tab=live" title="Website traffic">' . icon('globe', 16) . ' Visitors: ' . number_format($visitors[0]) . ' now, ' . number_format($visitors[1]) . ' today</a>' : '') . '<a class="btn" href="reports.php">' . icon('report', 16) . ' Reports</a><a class="btn btn-primary" href="product.php">' . icon('plus', 16) . ' Add product</a>',
]);
echo '<div class="mb">' . range_picker($from, $to) . '</div>';
?>
<div class="kpis by3">
  <?= kpi("Today's revenue", money($t['revenue']), $t['orders'] . ' order' . ($t['orders'] === 1 ? '' : 's') . ' · yesterday ' . money($y['revenue']), 'rupee', pct_change($t['revenue'], $y['revenue'])) ?>
  <?= kpi('Revenue · ' . $span, money($cur['revenue']), 'vs ' . money($prev['revenue']) . ' ' . $before, 'chart', pct_change($cur['revenue'], $prev['revenue']), $rev) ?>
  <?= kpi('Orders · ' . $span, number_format($cur['orders']), $cur['units'] . ' units sold', 'bag', pct_change($cur['orders'], $prev['orders']), $ord) ?>
  <?= kpi('Average order value', money($cur['aov']), 'Prepaid free-shipping threshold ' . money(Settings::float('free_shipping_min', 1999)), 'tag', pct_change($cur['aov'], $prev['aov'])) ?>
  <?= kpi('To fulfil', (string) $toShip, '<a href="orders.php?status=open">Open the fulfilment queue</a>', 'truck') ?>
  <?= kpi('New customers · ' . $span, number_format($newCustomers), (int) db_val('SELECT COUNT(*) FROM customers') . ' accounts in total', 'users', pct_change($newCustomers, $prevCustomers)) ?>
</div>

<div class="grid g-2-1">
  <div class="stack">
    <div class="card">
      <div class="card-head">
        <div><h3>Revenue and orders</h3><p>Paid and COD orders, <?= e($span) ?></p></div>
        <div class="legend"><span style="--c:#ca2329">Revenue</span><span style="--c:#2f4463">Orders</span></div>
      </div>
      <?= chart('line', $labels, [['name' => 'Revenue', 'data' => $rev, 'color' => '#ca2329', 'money' => true]], 250, ['money' => true]) ?>
      <?= chart('bar', $labels, [['name' => 'Orders', 'data' => $ord, 'color' => '#182643', 'money' => false]], 110) ?>
    </div>
    <div class="card flush">
      <div class="card-head"><h3>Recent orders</h3><a href="orders.php">View all</a></div>
      <div class="table-wrap"><table class="t">
        <thead><tr><th>Order</th><th>Customer</th><th>Status</th><th>Payment</th><th class="r">Total</th><th>Placed</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $o): ?>
          <tr>
            <td><a href="order.php?no=<?= e($o['order_no']) ?>"><b><?= e($o['order_no']) ?></b></a></td>
            <td><?= e($o['name']) ?><small><?= e($o['city']) ?></small></td>
            <td><?= status_badge($o['status']) ?></td>
            <td><?= status_badge($o['payment_status']) ?></td>
            <td class="r"><b><?= money($o['total']) ?></b></td>
            <td class="nowrap muted"><?= ago($o['created_at']) ?></td>
          </tr>
        <?php endforeach; if (!$recent): ?>
          <tr><td colspan="6" class="c muted" style="padding:36px">No orders yet. They will appear here as soon as the first customer checks out.</td></tr>
        <?php endif; ?>
        </tbody>
      </table></div>
    </div>
    <div class="card flush">
      <div class="card-head"><h3>Low stock</h3><a href="inventory.php?filter=low">Manage inventory</a></div>
      <div class="table-wrap"><table class="t">
        <thead><tr><th>Product</th><th>Variant</th><th class="r">In stock</th></tr></thead>
        <tbody>
        <?php foreach ($lowStock as $v): ?>
          <tr><td><a href="product.php?id=<?= (int) $v['id'] ?>"><?= e($v['name']) ?></a></td><td><?= e(trim($v['size'] . ' · ' . $v['color'], ' ·')) ?></td><td class="r"><?= (int) $v['stock'] === 0 ? badge('Sold out', 'red') : badge((string) $v['stock'], 'amber') ?></td></tr>
        <?php endforeach; if (!$lowStock): ?><tr><td colspan="3" class="c muted" style="padding:30px">All variants are comfortably stocked.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
  <div class="stack">
    <div class="card">
      <div class="card-head"><h3>Order status</h3><a href="orders.php">All orders</a></div>
      <?php
      $order = ['placed', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled', 'returned'];
      $colors = ['#e0a63c', '#2f5f9e', '#b8a7d9', '#a9cbe8', '#2f8f5b', '#c0413f', '#8b8083'];
      $map = array_column($statusRows, 'n', 'status');
      $vals = array_map(fn($s) => (int) ($map[$s] ?? 0), $order);
      ?>
      <div class="donut-wrap">
        <?= chart('donut', $order, [['data' => $vals]], 170, ['colors' => $colors, 'center' => 'orders']) ?>
        <ul class="donut-legend">
          <?php foreach ($order as $i => $s): if ($vals[$i] === 0) { continue; } ?>
            <li><span style="--c:<?= $colors[$i] ?>"><?= ucfirst($s) ?></span><b><?= $vals[$i] ?></b></li>
          <?php endforeach; if (!array_sum($vals)): ?><li class="muted">No orders yet in this period.</li><?php endif; ?>
        </ul>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h3>Needs attention</h3></div>
      <ul class="list">
        <li><span><?= icon('truck', 16) ?> Orders to pack and ship</span><a href="orders.php?status=open"><b><?= $toShip ?></b></a></li>
        <li><span><?= icon('box', 16) ?> Low-stock variants (≤ <?= $lowAt ?>)</span><a href="inventory.php?filter=low"><b><?= count($lowStock) >= 8 ? '8+' : count($lowStock) ?></b></a></li>
        <li><span><?= icon('cart', 16) ?> Abandoned carts · <?= money($abandoned['v']) ?></span><a href="carts.php"><b><?= (int) $abandoned['n'] ?></b></a></li>
        <li><span><?= icon('star', 16) ?> Reviews awaiting approval</span><a href="reviews.php?status=pending"><b><?= $pendingReviews ?></b></a></li>
        <li><span><?= icon('mail', 16) ?> New enquiries</span><a href="messages.php"><b><?= $newMessages ?></b></a></li>
      </ul>
    </div>
    <div class="card">
      <div class="card-head"><h3>Top products · <?= e($span) ?></h3><a href="reports.php?tab=products">Report</a></div>
      <?php $maxRev = max(array_merge([1], array_map(fn($p) => (float) $p['revenue'], $top))); ?>
      <ul class="list">
        <?php foreach ($top as $p): ?>
          <li>
            <span style="flex:1;min-width:0"><b style="display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($p['name']) ?></b>
              <span class="bar" style="display:block;margin-top:6px"><i style="width:<?= round((float) $p['revenue'] / $maxRev * 100) ?>%"></i></span></span>
            <span class="r nowrap"><b><?= money($p['revenue']) ?></b><br><small class="muted"><?= (int) $p['units'] ?> sold</small></span>
          </li>
        <?php endforeach; if (!$top): ?><li class="muted">Sales by product will show here after the first orders.</li><?php endif; ?>
      </ul>
    </div>
    <div class="card">
      <div class="card-head"><h3>Payment mix · <?= e($span) ?></h3></div>
      <?php $pm = array_column($payRows, null, 'payment_method'); $pv = [(float) ($pm['online']['v'] ?? 0), (float) ($pm['cod']['v'] ?? 0)]; ?>
      <div class="donut-wrap">
        <?= chart('donut', ['Prepaid', 'COD'], [['data' => $pv]], 170, ['colors' => ['#ca2329', '#182643'], 'money' => true, 'center' => 'revenue']) ?>
        <ul class="donut-legend">
          <li><span style="--c:#ca2329">Prepaid</span><b><?= money($pv[0]) ?></b></li>
          <li><span style="--c:#2f4463">Cash on delivery</span><b><?= money($pv[1]) ?></b></li>
        </ul>
      </div>
    </div>
  </div>
</div>

<div class="card mt">
  <div class="card-head"><div><h3>Launch checklist</h3><p><?= $todo ? count($todo) . ' item' . (count($todo) === 1 ? '' : 's') . ' left before going live' : 'Everything is set up' ?></p></div></div>
  <ul class="list">
    <?php foreach ($todo as [$label, $link]): ?>
      <li><span><span class="dot warn"></span><?= e($label) ?></span><a class="btn btn-sm" href="<?= e($link) ?>">Set up</a></li>
    <?php endforeach; if (!$todo): ?><li><span><span class="dot ok"></span>Payments, email, shipping, WhatsApp and the assistant are all connected.</span></li><?php endif; ?>
  </ul>
  <p class="muted" style="margin:12px 0 0;font-size:12.5px">Background worker last ran: <b><?= Settings::get('cron_last_run') ? ago((string) Settings::get('cron_last_run')) : 'never' ?></b>. Schedule <code>cron/run.php</code> every 5 minutes for emails, WhatsApp and automations. <a href="status.php">System status</a></p>
</div>
<?php layout_end();
