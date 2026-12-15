<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
require_admin('orders');

$o = Orders::find(strtoupper(get('no')));
if (!$o) {
    http_response_code(404);
    exit('Order not found.');
}
$items = Orders::items((int) $o['id']);

if (get('slip') === '') {
    if (get('format') === 'pdf') {
        Invoice::download($o, $items);
    }
    echo Invoice::render($o, $items);
    exit;
}

// Packing slip: no prices, big address block, pick list with checkboxes
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
$logoFile = dirname(__DIR__) . '/uploads/brand/logo.jpg';
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Packing slip <?= e($o['order_no']) ?></title>
<style>
body{font-family:Helvetica,Arial,sans-serif;color:#222;font-size:13px;margin:0;padding:28px;max-width:820px}
.top{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #ca2329;padding-bottom:14px;margin-bottom:18px}
.brand{color:#ca2329;font-size:22px;letter-spacing:.2em;font-weight:700}.muted{color:#777}
.ship{border:2px solid #222;border-radius:10px;padding:16px 18px;font-size:16px;line-height:1.5;margin-bottom:18px}
.ship b{font-size:19px}.pin{font-size:24px;font-weight:700;letter-spacing:.08em}
table{width:100%;border-collapse:collapse}th,td{border:1px solid #ddd;padding:9px 10px;text-align:left;vertical-align:top}
th{background:#f7f7f7;font-size:11px;text-transform:uppercase;letter-spacing:.06em}.c{text-align:center}
.box{display:inline-block;width:16px;height:16px;border:1.5px solid #222;border-radius:3px}
.cod{background:#222;color:#fff;padding:8px 14px;border-radius:8px;font-size:17px;font-weight:700;display:inline-block}
@media print{body{padding:0}.noprint{display:none}}
</style></head><body>
<div class="top">
  <div style="display:flex;gap:14px;align-items:center"><?php if (is_file($logoFile)): ?><img src="<?= e($base) ?>uploads/brand/logo.jpg?v=<?= @filemtime($logoFile) ?>" alt="" style="width:74px;height:74px;border-radius:50%"><?php endif; ?><div><div class="brand">SHE IGNITES</div><div class="muted"><?= e((string) Settings::get('store_address', '')) ?><br>GSTIN <?= e((string) Settings::get('gstin', '')) ?></div></div></div>
  <div style="text-align:right"><h1 style="margin:0;font-size:20px;letter-spacing:.14em">PACKING SLIP</h1>Order <b><?= e($o['order_no']) ?></b><br><?= dt($o['created_at'], 'd M Y') ?><?= $o['tracking_no'] ? '<br>AWB ' . e($o['tracking_no']) : '' ?></div>
</div>
<div class="ship">
  <span class="muted" style="font-size:12px;text-transform:uppercase;letter-spacing:.1em">Deliver to</span><br>
  <b><?= e($o['name']) ?></b><br><?= e($o['address1']) ?><?= $o['address2'] ? ', ' . e($o['address2']) : '' ?><?= $o['landmark'] ? '<br>Landmark: ' . e($o['landmark']) : '' ?><br>
  <?= e($o['city']) ?>, <?= e($o['state']) ?> – <span class="pin"><?= e($o['pincode']) ?></span><br>Phone: <b><?= e($o['phone']) ?></b>
  <div style="margin-top:10px"><?= $o['payment_method'] === 'cod' ? '<span class="cod">COD · Collect ' . money($o['total']) . '</span>' : '<span class="cod" style="background:#2f8f5b">PREPAID</span>' ?></div>
</div>
<table><thead><tr><th class="c" style="width:44px">Pick</th><th>Item</th><th>SKU</th><th>Size</th><th>Colour</th><th class="c">Qty</th></tr></thead><tbody>
<?php foreach ($items as $it): ?>
  <tr><td class="c"><span class="box"></span></td><td><?= e($it['name']) ?></td><td><?= e((string) $it['sku']) ?></td><td><b><?= e((string) $it['size']) ?></b></td><td><?= e((string) $it['color']) ?></td><td class="c"><b><?= (int) $it['qty'] ?></b></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php if ($o['customer_note']): ?><p><b>Customer note:</b> <?= e($o['customer_note']) ?></p><?php endif; ?>
<p class="muted" style="margin-top:22px">Thank you for moving with SHE IGNITES. Easy exchange within <?= e((string) Settings::get('return_window_days', '7')) ?> days of delivery — keep the tags on until you are sure of the fit.</p>
<p class="noprint"><button onclick="window.print()" style="padding:10px 18px;border:0;background:#ca2329;color:#fff;border-radius:999px;cursor:pointer">Print</button></p>
</body></html>
