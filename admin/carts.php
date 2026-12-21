<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('orders');

if (is_post()) {
    $id = (int) post('id');
    $cart = db_row('SELECT * FROM carts WHERE id = ?', [$id]);
    if ($cart && post('action') === 'remind') {
        if ($cart['status'] !== 'abandoned') {
            db_update('carts', ['status' => 'abandoned', 'abandoned_at' => now()], 'id = ?', [$id]);
            $cart['status'] = 'abandoned';
        }
        $customer = $cart['customer_id'] ? db_row('SELECT * FROM customers WHERE id = ?', [$cart['customer_id']]) : null;
        $a = db_row("SELECT * FROM automations WHERE `key` = 'abandoned_cart_email_1'");
        if ($a && $cart['email']) {
            $vars = Automation::vars(null, $customer, $cart);
            $subject = Automation::render((string) $a['subject'], $vars, false);
            Mailer::queue($cart['email'], $subject, Mailer::layout($subject, Automation::render((string) $a['body_html'], $vars, true), 'abandoned_cart_email_1'), $cart['name'], 'automation:manual_cart_reminder');
            flash('Reminder email queued to ' . e($cart['email']) . '.');
        } else {
            flash('This cart has no email address to remind.', 'warn');
        }
        audit('cart_reminder', 'cart', $id);
    } elseif ($cart && post('action') === 'delete') {
        dbq('DELETE FROM carts WHERE id = ?', [$id]);
        flash('Cart removed.');
    }
    redirect(url_with([]));
}

$status = in_array(get('status'), ['active', 'abandoned', 'recovered', 'converted'], true) ? get('status') : 'abandoned';
$per = 25;
$STATUS_SQL = ['abandoned' => "c.status = 'abandoned'", 'active' => "c.status = 'active'", 'recovered' => 'c.recovered_at IS NOT NULL', 'converted' => "c.status = 'converted'"];

// Dates go by the cart's last activity
[$from, $to] = date_range(0);
$dates = '1=1';
$params = [];
if ($from !== '') {
    $dates .= ' AND c.updated_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $dates .= ' AND c.updated_at < ?';
    $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
}
$where = $dates . ' AND ' . $STATUS_SQL[$status];
$total = (int) db_val("SELECT COUNT(*) FROM carts c WHERE $where", $params);
$rows = db_all("SELECT c.* FROM carts c WHERE $where ORDER BY c.updated_at DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);

// Products of every cart on this page in one query: one row per product and chosen variant
$lines = $pids = $vids = $found = [];
foreach ($rows as $c) {
    $decoded = json_decode((string) $c['items'], true);
    $lines[(int) $c['id']] = array_values(array_filter(is_array($decoded) ? $decoded : [], 'is_array'));
    foreach ($lines[(int) $c['id']] as $l) {
        $pids[(int) ($l['product_id'] ?? 0)] = true;
        $vids[(int) ($l['variant_id'] ?? 0)] = true;
    }
}
if ($pids) {
    $marks = fn(array $a): string => implode(',', array_fill(0, count($a), '?'));
    $found = db_all("SELECT p.id, p.name, p.price, v.id AS vid, v.size, v.color, v.price_delta, (SELECT m.path FROM product_images m WHERE m.product_id = p.id ORDER BY m.sort, m.id LIMIT 1) AS image FROM products p LEFT JOIN product_variants v ON v.product_id = p.id AND v.id IN ({$marks($vids)}) WHERE p.id IN ({$marks($pids)})", [...array_keys($vids), ...array_keys($pids)]);
}
$products = $variants = [];
foreach ($found as $f) {
    $products[(int) $f['id']] = $f;
    $variants[(int) $f['id'] . ':' . (int) $f['vid']] = $f;
}
$cartItems = fn(array $c): array => array_map(function (array $l) use ($products, $variants): array {
    $pid = (int) ($l['product_id'] ?? 0);
    $p = $products[$pid] ?? null;
    $v = $variants[$pid . ':' . (int) ($l['variant_id'] ?? 0)] ?? null;
    return [
        'name'  => $p['name'] ?? 'Product no longer available',
        'image' => $p['image'] ?? null,
        'size'  => $v['size'] ?? '',
        'color' => $v['color'] ?? '',
        'qty'   => max(1, (int) ($l['qty'] ?? 1)),
        'price' => $p ? (float) $p['price'] + (float) ($v['price_delta'] ?? 0) : null,
    ];
}, $lines[(int) $c['id']] ?? []);

$sum = db_row("SELECT SUM(c.status = 'abandoned') AS abandoned, SUM(c.status = 'active') AS active, SUM(c.recovered_at IS NOT NULL) AS recovered, SUM(c.status = 'converted') AS converted,
    SUM(c.abandoned_at IS NOT NULL OR c.status = 'abandoned') AS ever, SUM(c.recovered_at IS NOT NULL AND c.status = 'converted') AS won, SUM(IF(c.status = 'abandoned', c.subtotal, 0)) AS open_value FROM carts c WHERE $dates", $params);
$abandonedN = (int) $sum['ever'];
$recoveredN = (int) $sum['won'];
$openValue = (float) $sum['open_value'];
$recoveredValue = (float) db_val("SELECT COALESCE(SUM(o.total),0) FROM carts c JOIN orders o ON o.order_no = c.order_no WHERE c.recovered_at IS NOT NULL AND c.status = 'converted' AND $dates", $params);
$base = rtrim((string) cfg('app.url'), '/');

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

layout_start('Abandoned carts', 'carts.php', [
    'subtitle' => 'Shoppers who added items and left. Reminders go out automatically by email and WhatsApp once a cart has been idle for ' . (int) Settings::get('abandoned_after_minutes', 45) . ' minutes.',
    'actions' => '<a class="btn" href="automations.php">' . icon('bolt', 16) . ' Recovery flows</a>',
]);
?>
<div class="mb"><?= range_picker($from, $to, true) ?></div>
<div class="kpis">
  <?= kpi('Open abandoned value', money($openValue), 'Waiting to be recovered', 'cart') ?>
  <?= kpi('Carts abandoned', (string) $abandonedN, $period !== '' ? 'Last active ' . e($period) : 'All time', 'alert') ?>
  <?= kpi('Carts recovered', (string) $recoveredN, $abandonedN ? round($recoveredN / $abandonedN * 100) . '% recovery rate' : 'No data yet', 'check') ?>
  <?= kpi('Recovered revenue', money($recoveredValue), 'From customers who came back', 'rupee') ?>
</div>
<div class="chips">
  <?php foreach (['abandoned' => 'Abandoned', 'active' => 'Active now', 'recovered' => 'Came back', 'converted' => 'Converted'] as $k => $label): ?>
    <a class="chip<?= $status === $k ? ' on' : '' ?>" href="<?= e(url_with(['status' => $k, 'page' => null])) ?>"><?= $label ?> <b><?= (int) $sum[$k] ?></b></a>
  <?php endforeach; ?>
</div>
<div class="card flush ot ot-carts">
  <?php if ($rows): ?>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Shopper</th><th>Products</th><th>Status</th><th>Last activity</th><th class="r">Value</th><th><span class="ot-sr">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
      <tr>
        <td class="ot-who"><div class="who"><?= $avatar((string) ($c['name'] ?: 'Guest')) ?><span><b><?= e((string) ($c['name'] ?: 'Guest')) ?></b><?= $c['phone'] ? '<small>' . e($c['phone']) . '</small>' : '' ?><small title="<?= e((string) $c['email']) ?>"><?= e((string) ($c['email'] ?: 'No email')) ?></small></span></div></td>
        <td class="ot-items"><?= $preview($cartItems($c), 'pv' . (int) $c['id']) ?></td>
        <td class="ot-status"><?= status_badge($c['status']) ?><?= $c['order_no'] ? '<small><a href="order.php?no=' . e(rawurlencode((string) $c['order_no'])) . '">' . e($c['order_no']) . '</a></small>' : '' ?></td>
        <td class="ot-when"><?= $when($c['updated_at']) ?></td>
        <td class="ot-money r"><b><?= money($c['subtotal']) ?></b><small><?= (int) $c['item_count'] ?> unit<?= (int) $c['item_count'] === 1 ? '' : 's' ?></small></td>
        <td class="ot-go"><div class="actions">
          <button type="button" class="btn btn-sm" data-copy="<?= e($base . '/cart?restore=' . $c['token']) ?>"><?= icon('copy', 14) ?> Recovery link</button>
          <?php if ($c['phone']): ?><a class="btn btn-sm" target="_blank" rel="noopener" title="WhatsApp" aria-label="Message on WhatsApp" href="https://wa.me/91<?= e($c['phone']) ?>?text=<?= e(rawurlencode('Hi ' . ($c['name'] ?: 'there') . ', your SHE IGNITES bag is saved. Complete your order here: ' . $base . '/cart?restore=' . $c['token'])) ?>"><?= icon('whatsapp', 14) ?></a><?php endif; ?>
          <?php if ($c['email'] && in_array($c['status'], ['abandoned', 'active'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="action" value="remind"><button class="btn btn-sm" data-confirm="Email a reminder to this shopper now?"><?= icon('send', 14) ?> Remind</button></form><?php endif; ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger" title="Remove" aria-label="Remove cart" data-confirm="Remove this cart?"><?= icon('trash', 14) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?>
  <div class="ot-empty"><span><?= icon('cart', 26) ?></span><h3>No carts in this view<?= $period !== '' ? ' ' . e($period) : '' ?></h3>
    <p>Carts appear once a shopper adds items; they are flagged as abandoned when left idle with an email or phone on file.</p>
    <?php if ($period !== ''): ?><div class="row"><a class="btn" href="<?= e(url_with(['range' => null, 'from' => null, 'to' => null, 'page' => null])) ?>">Show all dates</a></div><?php endif; ?></div>
  <?php endif; ?>
  <?= pagination($total, $per) ?>
</div>
<?php layout_end();
