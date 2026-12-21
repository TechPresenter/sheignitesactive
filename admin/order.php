<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('orders');

$o = Orders::find(strtoupper(get('no')));
if (!$o) {
    flash('Order not found.', 'error');
    redirect('orders.php');
}
$self = 'order.php?no=' . $o['order_no'];
$paidOrCod = in_array($o['payment_status'], ['paid', 'cod'], true);

/* ---------- Actions ---------- */
if (is_post()) {
    $action = (string) post('action');
    try {
        switch ($action) {
            case 'status':
                $to = (string) post('to');
                if (in_array($to, ['confirmed', 'packed'], true) && in_array($o['status'], ['placed', 'confirmed', 'packed'], true)) {
                    if (!$paidOrCod) {
                        throw new RuntimeException('This order has not been paid yet.');
                    }
                    db_update('orders', ['status' => $to, 'updated_at' => now()], 'id = ?', [$o['id']]);
                    flash('Order marked ' . $to . '.');
                }
                break;
            case 'ship':
                $courier = (string) post('courier');
                $awb = (string) post('tracking_no');
                if ($courier === '' || $awb === '') {
                    throw new RuntimeException('Enter the courier name and tracking number.');
                }
                Orders::ship($o, $courier, $awb, (string) post('tracking_url'));
                flash('Order marked shipped. The customer has been notified.');
                break;
            case 'deliver':
                Orders::deliver($o);
                flash('Order marked delivered.');
                break;
            case 'mark_paid':
                if ($o['payment_status'] !== 'paid') {
                    Orders::markPaid($o, (string) ($o['payment_gateway'] ?: 'manual'), (string) post('reference') ?: 'manual-' . date('YmdHis'), ['by' => $me['email'], 'manual' => true]);
                    flash('Payment recorded and the order confirmed.');
                }
                break;
            case 'cancel':
                if (in_array($o['status'], ['delivered', 'cancelled'], true)) {
                    throw new RuntimeException('This order can no longer be cancelled.');
                }
                $srNote = '';
                if ($o['sr_order_id'] && Shiprocket::enabled()) {
                    try {
                        Shiprocket::cancel($o);
                    } catch (Throwable $e) {
                        $srNote = ' The courier booking was not cancelled (' . e($e->getMessage()) . '). Cancel it in Shiprocket as well.';
                    }
                }
                Orders::cancel($o, (string) post('reason') ?: 'Cancelled by store', 'store');
                flash('Order cancelled and stock restored.' . ($o['payment_status'] === 'paid' ? ' The customer has paid, so a refund is now waiting in <a href="refunds.php">Refunds</a>.' : '') . $srNote, $srNote !== '' ? 'warn' : 'success');
                break;
            case 'return':
                if (!in_array($o['status'], ['shipped', 'delivered'], true)) {
                    throw new RuntimeException('Only shipped or delivered orders can be marked returned.');
                }
                if (Upgrade::ready() && Returns::openCount((int) $o['id']) > 0) {
                    throw new RuntimeException('This order has an open return request. Finish it in Returns, so stock and refunds are counted once.');
                }
                db_update('orders', ['status' => 'returned', 'updated_at' => now()], 'id = ?', [$o['id']]);
                if (post('restock')) {
                    Orders::restoreStock((int) $o['id']);
                }
                flash('Order marked returned' . (post('restock') ? ' and stock added back.' : '.'));
                break;
            case 'refund':
                if (!can('refunds')) {
                    throw new RuntimeException('You do not have access to refunds.');
                }
                $rid = Refunds::open((int) $o['id'], (float) post('amount'), 'other', null, (string) post('note'));
                audit('refund_opened', 'refund', (string) Refunds::find($rid)['refund_no'], ['order' => $o['order_no'], 'amount' => (float) post('amount')]);
                flash('Refund opened. Send the money and record it here.');
                redirect('refunds.php?id=' . $rid);
            case 'note':
                db_update('orders', ['admin_note' => (string) post('admin_note'), 'updated_at' => now()], 'id = ?', [$o['id']]);
                flash('Note saved.');
                break;
            case 'resend':
                Automation::trigger('order_confirmed', ['order' => $o]);
                flash('Order confirmation queued again.');
                break;
            case 'sr_push':
                Shiprocket::createOrder($o, Orders::items((int) $o['id']));
                if ($o['status'] === 'placed') {
                    db_update('orders', ['status' => 'confirmed'], 'id = ?', [$o['id']]);
                }
                flash('Order pushed to Shiprocket.');
                break;
            case 'sr_awb':
                [$awb, $courier] = Shiprocket::assignAwb($o, max(0, (int) post('courier_id')));
                flash('AWB ' . e($awb) . ' assigned with ' . e($courier) . '.');
                break;
            case 'sr_pickup':
                $when = Shiprocket::requestPickup($o);
                if (in_array($o['status'], ['placed', 'confirmed'], true)) {
                    db_update('orders', ['status' => 'packed'], 'id = ?', [$o['id']]);
                }
                flash('Pickup requested (' . e($when) . ').');
                break;
            case 'sr_label':
                $url = Shiprocket::label($o);
                flash('Label ready: <a href="' . e($url) . '" target="_blank" rel="noopener">open shipping label</a>.');
                break;
            case 'sr_track':
                $t = Shiprocket::track((string) $o['tracking_no']);
                $st = (string) ($t['shipment_track'][0]['current_status'] ?? '');
                if ($st !== '') {
                    db_update('orders', ['shipping_status' => mb_substr($st, 0, 80), 'updated_at' => now()], 'id = ?', [$o['id']]);
                    $mapped = Shiprocket::mapStatus($st);
                    if ($mapped === 'delivered' && $o['status'] !== 'delivered') {
                        Orders::deliver($o);
                    } elseif ($mapped === 'shipped' && !in_array($o['status'], ['shipped', 'delivered'], true)) {
                        Orders::ship($o, (string) $o['courier'], (string) $o['tracking_no'], (string) $o['tracking_url']);
                    }
                }
                flash('Courier status: ' . e($st ?: 'no update yet') . '.', 'info');
                break;
        }
        audit('order_' . $action, 'order', $o['order_no']);
    } catch (Throwable $e) {
        flash(e($e->getMessage()), 'error');
    }
    redirect($self);
}

$items = Orders::items((int) $o['id']);
$txns = db_all('SELECT * FROM payment_transactions WHERE order_id = ? ORDER BY id DESC', [$o['id']]);
$jobs = db_all('SELECT j.*, a.name, a.channel FROM automation_jobs j JOIN automations a ON a.id = j.automation_id WHERE j.order_id = ? ORDER BY j.id DESC', [$o['id']]);
$customerOrders = (int) db_val('SELECT COUNT(*) FROM orders WHERE email = ?', [$o['email']]);
$customerSpend = (float) db_val("SELECT COALESCE(SUM(total),0) FROM orders WHERE email = ? AND payment_status IN ('paid','cod') AND status NOT IN ('cancelled','returned')", [$o['email']]);
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
$sr = Shiprocket::enabled();
$refunds = Upgrade::ready() ? db_all('SELECT r.*, c.id AS cn_id, c.note_no FROM refunds r LEFT JOIN credit_notes c ON c.refund_id = r.id WHERE r.order_id = ? ORDER BY r.id DESC', [$o['id']]) : [];
$returns = Upgrade::ready() ? db_all('SELECT return_no, type, status, created_at FROM return_requests WHERE order_id = ? ORDER BY id DESC', [$o['id']]) : [];
$left = Upgrade::ready() ? Refunds::outstanding($o) : 0.0;
$couriers = [];
if ($sr && get('rates') === '1' && $o['sr_shipment_id'] && !$o['tracking_no']) {
    try {
        $couriers = Shiprocket::rates((string) $o['pincode'], Shiprocket::weight($items), $o['payment_method'] === 'cod');
    } catch (Throwable $e) {
        $couriers = null;
    }
}

$steps = [
    ['Placed', $o['created_at'], true],
    [$o['payment_method'] === 'cod' ? 'Confirmed' : 'Paid', $o['paid_at'] ?: (in_array($o['status'], ['confirmed', 'packed', 'shipped', 'delivered'], true) ? $o['updated_at'] : null), in_array($o['status'], ['confirmed', 'packed', 'shipped', 'delivered'], true) || $o['payment_status'] === 'paid'],
    ['Packed', null, in_array($o['status'], ['packed', 'shipped', 'delivered'], true)],
    ['Shipped', $o['shipped_at'], in_array($o['status'], ['shipped', 'delivered'], true)],
    ['Delivered', $o['delivered_at'], $o['status'] === 'delivered'],
];

layout_start('Order ' . $o['order_no'], 'orders.php', [
    'subtitle' => 'Placed ' . dt($o['created_at']) . ' · ' . status_badge($o['status']) . ' ' . status_badge($o['payment_status']) . ($o['shipping_status'] ? ' ' . badge((string) $o['shipping_status'], 'rose') : ''),
    'actions' => '<a class="btn" href="orders.php">‹ All orders</a><a class="btn" target="_blank" href="invoice.php?no=' . e($o['order_no']) . '">' . icon('print', 16) . ' ' . ($o['invoice_no'] ? 'Tax invoice' : 'Proforma') . '</a><a class="btn" href="invoice.php?no=' . e($o['order_no']) . '&format=pdf">' . icon('download', 16) . ' PDF</a><a class="btn" target="_blank" href="invoice.php?no=' . e($o['order_no']) . '&slip=1">' . icon('box', 16) . ' Packing slip</a>',
]);
?>
<div class="grid g-2-1">
  <div class="stack">
    <div class="card flush">
      <div class="card-head"><h3>Items</h3><span class="muted"><?= count($items) ?> line<?= count($items) === 1 ? '' : 's' ?></span></div>
      <div class="table-wrap"><table class="t">
        <thead><tr><th>Product</th><th>SKU</th><th class="c">Qty</th><th class="r">Price</th><th class="r">GST</th><th class="r">Total</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><div class="cell-main"><?php if ($it['image']): ?><img class="thumb" src="<?= e(upload_url($it['image'])) ?>" alt=""><?php endif; ?><div><b><?= e($it['name']) ?></b><small><?= e(trim(($it['size'] ?? '') . ' · ' . ($it['color'] ?? ''), ' ·')) ?></small></div></div></td>
            <td class="mono"><?= e((string) $it['sku']) ?><small>HSN <?= e((string) $it['hsn']) ?></small></td>
            <td class="c"><?= (int) $it['qty'] ?></td>
            <td class="r"><?= money($it['price']) ?></td>
            <td class="r"><?= (float) $it['gst_rate'] ?>%<small><?= money($it['tax']) ?></small></td>
            <td class="r"><b><?= money($it['total']) ?></b></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <div style="padding:14px 20px 18px;display:flex;justify-content:flex-end">
        <dl class="dl" style="grid-template-columns:170px 110px;text-align:right">
          <dt>Subtotal</dt><dd><?= money($o['subtotal']) ?></dd>
          <?php if ((float) $o['discount'] > 0): ?><dt>Discount <?= $o['coupon_code'] ? '(' . e($o['coupon_code']) . ')' : '' ?></dt><dd>-<?= money($o['discount']) ?></dd><?php endif; ?>
          <dt>Shipping</dt><dd><?= (float) $o['shipping_fee'] > 0 ? money($o['shipping_fee']) : 'Free' ?></dd>
          <?php if ((float) $o['cod_fee'] > 0): ?><dt>COD fee</dt><dd><?= money($o['cod_fee']) ?></dd><?php endif; ?>
          <?php if ((float) ($o['express_fee'] ?? 0) > 0): ?><dt>Express delivery</dt><dd><?= money($o['express_fee']) ?></dd><?php endif; ?>
          <?php if ((float) ($o['handling_fee'] ?? 0) > 0): ?><dt>Special handling</dt><dd><?= money($o['handling_fee']) ?></dd><?php endif; ?>
          <dt>GST included</dt><dd><?= money($o['tax']) ?></dd>
          <dt style="font-weight:700;color:var(--ink);font-size:16px">Total</dt><dd style="font-weight:700;font-size:16px"><?= money($o['total']) ?></dd>
          <?php if ($o['refund_amount']): ?><dt>Refunded</dt><dd style="color:var(--red)">-<?= money($o['refund_amount']) ?></dd><?php endif; ?>
        </dl>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><div><h3>Fulfilment</h3><p><?= $sr ? 'Shiprocket is connected — push the order, assign an AWB and print the label from here.' : 'Enter the courier and tracking number by hand, or connect Shiprocket in Integrations.' ?></p></div></div>
      <?php if ($o['status'] === 'cancelled'): ?>
        <div class="note">Cancelled <?= dt($o['cancelled_at']) ?> — <?= e((string) $o['cancel_reason']) ?></div>
      <?php elseif (!$paidOrCod && $o['payment_status'] !== 'refunded'): ?>
        <div class="note warn">Payment is <?= e($o['payment_status']) ?>. Do not ship until it is paid. Unpaid online orders are cancelled automatically after 2 hours.</div>
        <form method="post" class="row mt"><?= csrf_field() ?><input type="hidden" name="action" value="mark_paid"><input type="text" name="reference" placeholder="Payment reference (UTR / gateway id)" style="max-width:300px"><button class="btn" data-confirm="Record this order as paid?">Record payment manually</button></form>
      <?php else: ?>
        <div class="row mb">
          <?php if ($o['status'] === 'placed'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="confirmed"><button class="btn btn-primary"><?= icon('check', 16) ?> Confirm order</button></form><?php endif; ?>
          <?php if (in_array($o['status'], ['placed', 'confirmed'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="packed"><button class="btn"><?= icon('box', 16) ?> Mark packed</button></form><?php endif; ?>
          <?php if ($o['status'] === 'shipped'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="deliver"><button class="btn btn-primary" data-confirm="Mark this order delivered?"><?= icon('check', 16) ?> Mark delivered</button></form><?php endif; ?>
        </div>

        <?php if ($sr && in_array($o['status'], ['placed', 'confirmed', 'packed', 'shipped'], true)): ?>
          <div class="note mb">
            <b>Shiprocket</b> ·
            <?= $o['sr_shipment_id'] ? 'Shipment ' . e($o['sr_shipment_id']) : 'not pushed yet' ?>
            <?= $o['tracking_no'] ? ' · AWB ' . e($o['tracking_no']) : '' ?>
            <div class="row" style="margin-top:10px">
              <?php if (!$o['sr_shipment_id']): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sr_push"><button class="btn btn-dark btn-sm">1 · Push order</button></form>
              <?php else: ?>
                <?php if (!$o['tracking_no']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sr_awb"><button class="btn btn-dark btn-sm">2 · Assign courier &amp; AWB</button></form>
                <?php if (!$couriers): ?><a class="btn btn-sm" href="<?= e($self) ?>&amp;rates=1">Compare courier rates</a><?php endif; ?><?php endif; ?>
                <?php if ($o['tracking_no']): ?>
                  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sr_pickup"><button class="btn btn-sm">3 · Request pickup</button></form>
                  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sr_label"><button class="btn btn-sm"><?= icon('print', 14) ?> Shipping label</button></form>
                  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sr_track"><button class="btn btn-sm"><?= icon('refresh', 14) ?> Refresh tracking</button></form>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($o['label_url']): ?><a class="btn btn-sm" target="_blank" rel="noopener" href="<?= e($o['label_url']) ?>">Open last label</a><?php endif; ?>
            </div>
            <?php if ($couriers): ?>
              <form method="post" class="row" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="sr_awb">
                <select name="courier_id" aria-label="Courier" style="max-width:420px"><?php foreach ($couriers as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?> · <?= money($c['rate']) ?><?= $c['days'] !== '' ? ' · ' . e($c['days']) . ' days' : '' ?></option><?php endforeach; ?></select>
                <button class="btn btn-dark btn-sm">Assign this courier</button>
              </form>
            <?php elseif (get('rates') === '1' && !$o['tracking_no']): ?><p style="margin:10px 0 0">Shiprocket returned no courier rates for PIN <?= e($o['pincode']) ?>. Check the connection in Integrations.</p><?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if (in_array($o['status'], ['placed', 'confirmed', 'packed', 'shipped'], true)): ?>
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="ship">
            <div class="form-grid c3">
              <?= field('courier', 'Courier', (string) $o['courier'], ['placeholder' => 'Delhivery, Blue Dart, DTDC…']) ?>
              <?= field('tracking_no', 'Tracking / AWB number', (string) $o['tracking_no']) ?>
              <?= field('tracking_url', 'Tracking link', (string) $o['tracking_url'], ['type' => 'url', 'placeholder' => 'https://']) ?>
            </div>
            <div class="row mt"><button class="btn <?= $o['status'] === 'shipped' ? '' : 'btn-primary' ?>"><?= icon('truck', 16) ?> <?= $o['status'] === 'shipped' ? 'Update tracking' : 'Mark shipped and notify customer' ?></button></div>
          </form>
        <?php elseif ($o['tracking_no']): ?>
          <dl class="dl"><dt>Courier</dt><dd><?= e((string) $o['courier']) ?></dd><dt>Tracking</dt><dd><?= e($o['tracking_no']) ?> <?= $o['tracking_url'] ? '· <a target="_blank" rel="noopener" href="' . e($o['tracking_url']) . '">track</a>' : '' ?></dd></dl>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="grid g2">
      <div class="card">
        <div class="card-head"><h3>Cancel or return</h3></div>
        <?php foreach ($returns as $r): ?><p style="margin:0 0 8px"><a href="returns.php?no=<?= e($r['return_no']) ?>"><b><?= e($r['return_no']) ?></b></a> <?= e(ucfirst($r['type'])) ?> · <?= e(Returns::STATUSES[$r['status']]) ?> · <?= dt($r['created_at'], 'd M Y') ?></p><?php endforeach; ?>
        <?php if (!in_array($o['status'], ['delivered', 'cancelled', 'returned'], true)): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel">
            <?= field('reason', 'Reason', '', ['placeholder' => 'Customer request, out of stock…']) ?>
            <button class="btn btn-danger mt" data-confirm="Cancel this order and put the stock back?">Cancel order</button>
          </form>
        <?php endif; ?>
        <?php if (in_array($o['status'], ['shipped', 'delivered'], true)): ?>
          <form method="post" class="mt"><?= csrf_field() ?><input type="hidden" name="action" value="return">
            <label class="check"><input type="checkbox" name="restock" value="1" checked> Add the items back to stock</label>
            <div class="mt"><button class="btn btn-danger" data-confirm="Mark this order as returned?">Mark returned / RTO</button></div>
          </form>
        <?php endif; ?>
        <?php if (in_array($o['status'], ['cancelled', 'returned'], true) && !in_array($o['status'], ['shipped', 'delivered'], true)): ?><p class="muted">This order is <?= e($o['status']) ?>.</p><?php endif; ?>
      </div>
      <div class="card">
        <div class="card-head"><h3>Refund</h3></div>
        <?php foreach ($refunds as $r): ?>
          <p style="margin:0 0 8px"><a href="refunds.php?id=<?= (int) $r['id'] ?>"><b><?= e($r['refund_no']) ?></b></a> <?= money($r['amount']) ?> <?= status_badge($r['status']) ?><?php if ($r['cn_id']): ?><br><a target="_blank" href="refunds.php?credit=<?= (int) $r['cn_id'] ?>">Credit note <?= e($r['note_no']) ?></a><?php endif; ?></p>
        <?php endforeach; ?>
        <?php if ($left > 0 && can('refunds')): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="refund">
            <div class="form-grid">
              <?= field('amount', 'Amount', (string) $left, ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '0.01', 'min' => '0.01', 'max' => (string) $left]]) ?>
              <?= field('note', 'Reason', '', ['placeholder' => 'Goodwill, price correction…']) ?>
            </div>
            <button class="btn mt">Open a refund</button>
            <small class="help">This does not send money. It adds the refund to the Refunds list, where you pay it and record the reference. For items coming back, use the customer's return request instead.</small>
          </form>
        <?php elseif (!$refunds): ?><p class="muted">Nothing to refund: this order is <?= e($o['payment_status']) ?>.</p><?php endif; ?>
      </div>
    </div>

    <div class="card flush">
      <div class="card-head"><h3>Payment activity</h3></div>
      <div class="table-wrap"><table class="t">
        <thead><tr><th>When</th><th>Gateway</th><th>Event</th><th>Status</th><th>Reference</th><th class="r">Amount</th></tr></thead>
        <tbody>
        <?php foreach ($txns as $t): ?>
          <tr><td class="nowrap"><?= dt($t['created_at'], 'd M, h:i A') ?></td><td><?= e(ucfirst($t['gateway'])) ?></td><td><?= e(str_replace('_', ' ', $t['event'])) ?></td><td><?= status_badge($t['status']) ?></td><td class="mono"><?= e((string) $t['gateway_ref']) ?></td><td class="r"><?= $t['amount'] !== null ? money($t['amount']) : '' ?></td></tr>
        <?php endforeach; if (!$txns): ?><tr><td colspan="6" class="c muted" style="padding:26px"><?= $o['payment_method'] === 'cod' ? 'Cash on delivery — collected by the courier.' : 'No gateway activity recorded yet.' ?></td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <div class="stack">
    <div class="card">
      <div class="card-head"><h3>Progress</h3></div>
      <ul class="timeline">
        <?php foreach ($steps as [$label, $at, $done]): ?>
          <li class="<?= $done ? 'done' : '' ?>"><b><?= e($label) ?></b><small><?= $at ? dt($at) : ($done ? 'Done' : 'Pending') ?></small></li>
        <?php endforeach; ?>
        <?php if ($o['status'] === 'cancelled'): ?><li class="done"><b>Cancelled</b><small><?= dt($o['cancelled_at']) ?></small></li><?php endif; ?>
        <?php if ($o['status'] === 'returned'): ?><li class="done"><b>Returned</b><small><?= dt($o['updated_at']) ?></small></li><?php endif; ?>
      </ul>
    </div>
    <div class="card">
      <div class="card-head"><h3>Customer</h3><?php if ($o['customer_id']): ?><a href="customer.php?id=<?= (int) $o['customer_id'] ?>">Profile</a><?php endif; ?></div>
      <p style="margin:0 0 10px"><b><?= e($o['name']) ?></b><br><a href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a><br><a href="tel:<?= e($o['phone']) ?>"><?= e($o['phone']) ?></a>
        · <a target="_blank" rel="noopener" href="https://wa.me/91<?= e($o['phone']) ?>">WhatsApp</a></p>
      <p class="muted" style="margin:0 0 12px"><?= $customerOrders ?> order<?= $customerOrders === 1 ? '' : 's' ?> · <?= money($customerSpend) ?> lifetime · <?= $o['customer_id'] ? 'Account' : 'Guest checkout' ?> · WhatsApp updates <?= (int) $o['whatsapp_optin'] ? 'on' : 'off' ?></p>
      <h4 style="font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin-bottom:6px">Ship to</h4>
      <p style="margin:0"><?= e($o['name']) ?><br><?= e($o['address1']) ?><?= $o['address2'] ? '<br>' . e($o['address2']) : '' ?><?= $o['landmark'] ? '<br>Landmark: ' . e($o['landmark']) : '' ?><br><?= e($o['city']) ?>, <?= e($o['state']) ?> – <b><?= e($o['pincode']) ?></b></p>
      <?php if ($o['customer_note']): ?><div class="note mt"><b>Customer note:</b> <?= e($o['customer_note']) ?></div><?php endif; ?>
    </div>
    <div class="card">
      <div class="card-head"><h3>Payment</h3></div>
      <dl class="dl">
        <dt>Method</dt><dd><?= $o['payment_method'] === 'cod' ? 'Cash on delivery' : 'Prepaid · ' . e(ucfirst((string) $o['payment_gateway'])) ?></dd>
        <dt>Status</dt><dd><?= status_badge($o['payment_status']) ?></dd>
        <?php if ($o['gateway_payment_id']): ?><dt>Payment id</dt><dd class="mono"><?= e($o['gateway_payment_id']) ?></dd><?php endif; ?>
        <?php if ($o['paid_at']): ?><dt>Paid</dt><dd><?= dt($o['paid_at']) ?></dd><?php endif; ?>
        <dt>Invoice</dt><dd><?= e((string) ($o['invoice_no'] ?: 'Issued on payment')) ?></dd>
        <dt>Place of supply</dt><dd><?= e((string) $o['place_of_supply']) ?></dd>
      </dl>
    </div>
    <div class="card">
      <div class="card-head"><h3>Internal note</h3></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="note">
        <textarea name="admin_note" rows="3" placeholder="Visible to the team only"><?= e((string) $o['admin_note']) ?></textarea>
        <div class="row mt"><button class="btn btn-sm">Save note</button></div>
      </form>
    </div>
    <div class="card">
      <div class="card-head"><h3>Messages sent</h3>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><button class="link-btn" data-confirm="Send the order confirmation again?">Resend confirmation</button></form></div>
      <ul class="list">
        <?php foreach ($jobs as $j): ?>
          <li><span><?= icon($j['channel'] === 'whatsapp' ? 'whatsapp' : 'mail', 15) ?> <?= e($j['name']) ?><br><small class="muted"><?= $j['status'] === 'pending' ? 'Scheduled for ' . dt($j['run_at'], 'd M, h:i A') : e((string) $j['result']) ?></small></span><?= status_badge($j['status']) ?></li>
        <?php endforeach; if (!$jobs): ?><li class="muted">No automated messages yet.</li><?php endif; ?>
      </ul>
      <p style="margin:10px 0 0"><a target="_blank" href="<?= e($base) ?>track?order=<?= e($o['order_no']) ?>&amp;email=<?= e(urlencode($o['email'])) ?>"><?= icon('external', 14) ?> Customer tracking page</a></p>
    </div>
  </div>
</div>
<?php layout_end();
