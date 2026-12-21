<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('returns');

const RETURN_TONES = ['requested' => 'amber', 'approved' => 'blue', 'picked_up' => 'blue', 'received' => 'amber', 'inspected' => 'amber', 'completed' => 'green', 'rejected' => 'red', 'cancelled' => 'grey'];
const RETURN_TABS = [
    'new' => ['New requests', ['requested']], 'progress' => ['On the way back', ['approved', 'picked_up']], 'check' => ['Received, to check', ['received']], 'finish' => ['Refund or replacement due', ['inspected']],
    'completed' => ['Completed', ['completed']], 'closed' => ['Rejected and cancelled', ['rejected', 'cancelled']], 'all' => ['All', []],
];

function return_badge(string $status): string
{
    return badge(['requested' => 'New', 'approved' => 'Approved', 'picked_up' => 'Picked up', 'received' => 'Received', 'inspected' => 'Checked', 'completed' => 'Completed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'][$status] ?? $status, RETURN_TONES[$status] ?? 'grey');
}

function returns_css(): void
{
    echo '<link rel="stylesheet" href="assets/returns.css?v=' . (int) @filemtime(__DIR__ . '/assets/returns.css') . '">';
}

if (!Upgrade::ready()) {
    layout_start('Returns and exchanges', 'returns.php');
    echo '<div class="card empty"><h3>Returns are not set up yet</h3><p>The database could not be updated. The reason is in storage/logs/app.log, starting with [upgrade].</p></div>';
    layout_end();
    exit;
}

$r = get('no') !== '' ? Returns::find(get('no')) : null;
if (get('no') !== '' && !$r) {
    flash('Return request not found.', 'error');
    redirect('returns.php');
}

/* ---------- Customer photos: private files, readable only here ---------- */
if ($r && isset($_GET['photo'])) {
    $file = Returns::photos($r)[(int) get('photo')] ?? null;
    $path = $file ? Returns::photoDir() . '/' . $file : '';
    if ($path === '' || !is_file($path)) {
        http_response_code(404);
        exit('Photo not found.');
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

/* ---------- Actions ---------- */
if (is_post() && $r) {
    $action = (string) post('action');
    $o = db_row('SELECT * FROM orders WHERE id = ?', [$r['order_id']]);
    try {
        switch ($action) {
            case 'approve':
                Returns::approve($r, (string) post('message'), post('return_shipping', null) === null ? null : (float) post('return_shipping'));
                flash('Request approved. The customer has been told by email.');
                break;
            case 'reject':
                Returns::reject($r, (string) post('message'));
                flash('Request rejected. The customer has been told by email.');
                break;
            case 'picked_up':
                Returns::pickedUp($r);
                flash('Marked picked up.');
                break;
            case 'receive':
                Returns::receive($r);
                flash('Marked received. Check the items and record the result below.');
                break;
            case 'inspect':
                flash(e(Returns::inspect($r, array_map('intval', (array) ($_POST['accepted'] ?? [])), isset($_POST['restock']), mb_substr((string) post('note'), 0, 1000))));
                break;
            case 'dispatch':
                Returns::dispatch($r, (string) post('courier'), (string) post('tracking_no'), (string) post('tracking_url'));
                flash('Exchange completed. The customer has the tracking details.');
                break;
            case 'to_refund':
                flash(e(Returns::toRefund($r)));
                break;
            case 'note':
                db_update('return_requests', ['admin_note' => mb_substr((string) post('admin_note'), 0, 4000) ?: null, 'updated_at' => now()], 'id = ?', [$r['id']]);
                flash('Note saved.');
                break;
            case 'sr_create':
            case 'sr_book':
            case 'sr_track':
            case 'sr_cancel':
                if (!Shiprocket::enabled()) {
                    throw new RuntimeException('Shiprocket is not connected. Add its API login in Integrations, or arrange the pickup yourself and use “Mark picked up”.');
                }
                if ($action === 'sr_create') {
                    if ($r['status'] !== 'approved' || $r['sr_order_id']) {
                        throw new RuntimeException('A reverse pickup can be created once, for an approved request.');
                    }
                    Shiprocket::createReturn($o, $r, Returns::items((int) $r['id']));
                    flash('Return order created in Shiprocket. Now book the courier.');
                } elseif ($action === 'sr_book') {
                    if ($r['status'] !== 'approved' || !$r['sr_shipment_id']) {
                        throw new RuntimeException('Create the return order first.');
                    }
                    flash(e(Shiprocket::bookReturn($r, max(0, (int) post('courier_id')))));
                } elseif ($action === 'sr_cancel') {
                    if ($r['status'] !== 'approved') {
                        throw new RuntimeException('The parcel is already on its way.');
                    }
                    Shiprocket::cancel($r);
                    db_update('return_requests', ['sr_order_id' => null, 'sr_shipment_id' => null, 'awb' => null, 'courier' => null, 'tracking_url' => null, 'pickup_status' => null, 'updated_at' => now()], 'id = ?', [$r['id']]);
                    flash('Reverse pickup cancelled.');
                } else {
                    $t = Shiprocket::track((string) $r['awb']);
                    $st = (string) ($t['shipment_track'][0]['current_status'] ?? '');
                    if ($st !== '') {
                        Shiprocket::returnStatus($r, $st);
                    }
                    flash('Courier status: ' . e($st ?: 'no update yet') . '.', 'info');
                }
                break;
            default:
                throw new RuntimeException('Unknown action.');
        }
        audit('return_' . $action, 'return', $r['return_no'], ['order' => $o['order_no']]);
    } catch (Throwable $e) {
        if ($e instanceof PDOException) {
            error_log('[returns] ' . $e->getMessage());
        }
        flash($e instanceof PDOException ? 'This could not be saved. Please try again.' : e($e->getMessage()), 'error');
    }
    redirect('returns.php?no=' . $r['return_no']);
}

/* ================================================================== Detail */
if ($r):
    $o = db_row('SELECT * FROM orders WHERE id = ?', [$r['order_id']]);
    $items = Returns::items((int) $r['id']);
    $photos = Returns::photos($r);
    $refund = db_row('SELECT * FROM refunds WHERE return_id = ?', [$r['id']]);
    $note = $refund ? db_row('SELECT * FROM credit_notes WHERE refund_id = ?', [$refund['id']]) : null;
    $sr = Shiprocket::enabled();
    $ex = $r['type'] === 'exchange';
    $st = $r['status'];
    $couriers = [];
    if ($sr && $st === 'approved' && $r['sr_shipment_id'] && !$r['awb'] && get('rates') === '1') {
        try {
            $couriers = Shiprocket::rates((string) $o['pincode'], Shiprocket::weight($items), false, max(1, (float) array_sum(array_map(fn($i) => (float) $i['price'] * (int) $i['qty'], $items))));
        } catch (Throwable) {
        }
    }
    $form = fn(string $action, string $label, string $cls = 'btn', string $confirm = ''): string => '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><button class="' . $cls . '"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . $label . '</button></form>';

    layout_start(($ex ? 'Exchange ' : 'Return ') . $r['return_no'], 'returns.php', [
        'subtitle' => 'Requested ' . dt($r['created_at']) . ' · ' . return_badge($st) . ' ' . ((int) $r['store_fault'] ? badge('Our responsibility', 'red') : badge('Change of mind', 'grey')),
        'actions' => '<a class="btn" href="returns.php">‹ All requests</a><a class="btn" href="order.php?no=' . e($o['order_no']) . '">' . icon('bag', 16) . ' Order ' . e($o['order_no']) . '</a>',
    ]);
    returns_css();
    $steps = ['Requested' => $r['created_at'], 'Approved' => $r['approved_at'], 'Picked up' => $r['picked_up_at'], 'Received' => $r['received_at'], 'Checked' => $r['inspected_at'], ($ex ? 'Replacement sent' : 'Refunded') => $r['completed_at']];
    if ($st === 'rejected' || $st === 'cancelled') {
        $steps = array_filter($steps) + [ucfirst($st) => $r[$st . '_at']];
    }
?>
<div class="grid g-2-1">
  <div class="stack">
    <div class="card">
      <div class="card-head"><div><h3><?= e(Returns::reason($r['reason'])) ?></h3><p>What the customer told us</p></div></div>
      <p class="ret-words"><?= $r['details'] ? nl2br(e($r['details'])) : '<span class="muted">No further details.</span>' ?></p>
      <?php if ($photos): ?><div class="ret-photos"><?php foreach ($photos as $i => $_): ?><a href="returns.php?no=<?= e($r['return_no']) ?>&amp;photo=<?= $i ?>" target="_blank"><img src="returns.php?no=<?= e($r['return_no']) ?>&amp;photo=<?= $i ?>" alt="Customer photo <?= $i + 1 ?>" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
    </div>

    <?php if ($st === 'received'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="inspect"><?php endif; ?>
    <div class="card flush">
      <div class="card-head"><h3>Items</h3></div>
      <div class="table-wrap"><table class="t">
        <thead><tr><th>Product</th><th class="c">Requested</th><?php if ($ex): ?><th>Exchange for</th><?php endif; ?><th class="c"><?= $st === 'received' ? 'Units accepted' : 'Accepted' ?></th><?php if (!$ex): ?><th class="r">Refund value</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><div class="cell-main"><?php if ($it['image']): ?><img class="thumb" src="<?= e(upload_url($it['image'])) ?>" alt=""><?php endif; ?><div><b><?= e($it['name']) ?></b><small><?= e(trim($it['size'] . ' · ' . $it['color'], ' ·')) ?> · <?= e((string) $it['sku']) ?></small></div></div></td>
            <td class="c"><?= (int) $it['qty'] ?> of <?= (int) $it['ordered_qty'] ?></td>
            <?php if ($ex): ?><td><b><?= e(trim($it['exchange_size'] . ' · ' . $it['exchange_color'], ' ·')) ?></b></td><?php endif; ?>
            <td class="c"><?php if ($st === 'received'): ?><input class="ret-qty" type="number" name="accepted[<?= (int) $it['id'] ?>]" value="<?= (int) $it['qty'] ?>" min="0" max="<?= (int) $it['qty'] ?>" aria-label="Units accepted"><?php else: ?><?= $it['accepted_qty'] === null ? '—' : (int) $it['accepted_qty'] ?><?php endif; ?></td>
            <?php if (!$ex): ?><td class="r"><?= money($it['refund_amount']) ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if (!$ex): ?>
        <div class="ret-sum"><dl class="dl">
          <dt>Items, after their share of the discount</dt><dd><?= money($r['refund_goods']) ?></dd>
          <?php if ((float) $r['refund_charges'] > 0): ?><dt>Delivery charges, whole order returned</dt><dd><?= money($r['refund_charges']) ?></dd><?php endif; ?>
          <?php if ((float) $r['return_shipping'] > 0): ?><dt>Less return shipping</dt><dd>-<?= money($r['return_shipping']) ?></dd><?php endif; ?>
          <dt><b><?= $r['inspected_at'] ? 'Refund' : 'Expected refund' ?></b></dt><dd><b><?= money($refund['amount'] ?? Returns::amount($r)) ?></b></dd>
        </dl></div>
      <?php endif; ?>
    </div>

    <?php if ($st === 'received'): ?>
      <div class="card mt">
        <div class="card-head"><div><h3>Record the check</h3><p>Change-of-mind items must be unused, unworn and unwashed, with tags, labels and packaging, and free of stains, odour, makeup, deodorant or perfume marks.</p></div></div>
        <label class="check"><input type="checkbox" name="restock" value="1"<?= (int) $r['store_fault'] ? '' : ' checked' ?>> Put the accepted units back in stock</label>
        <div class="mt"><?= textarea_field('note', 'Note for the team', '', ['rows' => 2, 'placeholder' => 'Condition, anything missing']) ?></div>
        <div class="form-actions"><button class="btn btn-primary" data-confirm="Save this check? The accepted units and stock are recorded once.">Save the check</button><span class="muted"><?= $ex ? 'Next: send the replacement.' : 'This opens a pending refund. No money is sent yet.' ?></span></div>
      </div>
      </form>
    <?php endif; ?>

    <?php if ($st === 'requested'): ?>
      <div class="grid g2">
        <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="approve">
          <div class="card-head"><h3>Approve</h3></div>
          <?= textarea_field('message', 'Message to the customer', '', ['rows' => 3, 'placeholder' => 'Pickup day, or the address to send the parcel to']) ?>
          <?php if ((float) $r['return_shipping'] > 0): ?><div class="mt"><?= field('return_shipping', 'Return shipping to deduct', $r['return_shipping'], ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '0.01', 'min' => '0', 'max' => $r['return_shipping']], 'help' => 'The customer agreed to ' . money($r['return_shipping']) . '. You can lower it, not raise it.']) ?></div><?php endif; ?>
          <div class="form-actions"><button class="btn btn-primary">Approve and email</button></div>
          <?php if ($ex): ?><small class="help">Approving reserves the replacement in stock.</small><?php endif; ?>
        </form>
        <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="reject">
          <div class="card-head"><h3>Reject</h3></div>
          <?= textarea_field('message', 'Reason, sent to the customer', '', ['rows' => 3]) ?>
          <div class="form-actions"><button class="btn btn-danger" data-confirm="Reject this request and email the customer?">Reject and email</button></div>
          <?php if ((int) $r['store_fault']): ?><small class="help">The customer reports a problem that the law may require you to put right. Check the photos first.</small><?php endif; ?>
        </form>
      </div>
    <?php endif; ?>

    <?php if (in_array($st, ['approved', 'picked_up'], true)): ?>
      <div class="card">
        <div class="card-head"><div><h3>Getting the parcel back</h3><p><?= $sr ? 'Book a reverse pickup with Shiprocket, or arrange it yourself.' : 'Shiprocket is not connected, so arrange the pickup yourself and record each step here.' ?></p></div></div>
        <?php if ($r['sr_order_id'] || $r['awb']): ?>
          <dl class="dl mb"><dt>Shiprocket order</dt><dd><?= e((string) $r['sr_order_id']) ?></dd><?php if ($r['awb']): ?><dt>Courier</dt><dd><?= e((string) $r['courier']) ?></dd><dt>AWB</dt><dd class="mono"><a target="_blank" rel="noopener" href="<?= e((string) $r['tracking_url']) ?>"><?= e($r['awb']) ?></a></dd><?php endif; ?><dt>Courier status</dt><dd><?= e((string) ($r['pickup_status'] ?: '—')) ?></dd></dl>
        <?php endif; ?>
        <div class="row">
          <?php if ($st === 'approved'): ?>
            <?php if ($sr && !$r['sr_order_id']): ?><?= $form('sr_create', 'Create reverse pickup', 'btn btn-dark') ?><?php endif; ?>
            <?php if ($sr && $r['sr_shipment_id'] && $r['pickup_status'] !== 'Pickup scheduled'): ?><?= $form('sr_book', 'Book courier and pickup', 'btn btn-dark') ?><?php if (!$r['awb']): ?><a class="btn" href="returns.php?no=<?= e($r['return_no']) ?>&amp;rates=1">Compare courier rates</a><?php endif; ?><?php endif; ?>
            <?php if ($sr && $r['sr_order_id']): ?><?= $form('sr_cancel', 'Cancel pickup', 'btn', 'Cancel the reverse pickup in Shiprocket?') ?><?php endif; ?>
          <?php endif; ?>
          <?php if ($sr && $r['awb']): ?><?= $form('sr_track', icon('refresh', 14) . ' Refresh tracking') ?><?php endif; ?>
          <?php if ($st === 'approved'): ?><?= $form('picked_up', 'Mark picked up') ?><?php endif; ?>
          <?= $form('receive', icon('check', 16) . ' Mark received', 'btn btn-primary') ?>
        </div>
        <?php if ($couriers): ?><form method="post" class="row mt"><?= csrf_field() ?><input type="hidden" name="action" value="sr_book"><select name="courier_id" aria-label="Courier" style="max-width:420px"><?php foreach ($couriers as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?> · <?= money($c['rate']) ?><?= $c['days'] !== '' ? ' · ' . e($c['days']) . ' days' : '' ?></option><?php endforeach; ?></select><button class="btn btn-dark btn-sm">Book this courier</button></form>
        <?php elseif (get('rates') === '1' && $st === 'approved' && !$r['awb']): ?><p class="muted mt">Shiprocket returned no reverse-pickup rates for PIN <?= e($o['pincode']) ?>.</p><?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($ex && $st === 'inspected'): ?>
      <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="dispatch">
        <div class="card-head"><div><h3>Send the replacement</h3><p>Send it to the address on the order, then add the tracking. The customer is emailed.</p></div></div>
        <div class="form-grid c3"><?= field('courier', 'Courier', '', ['required' => true]) ?><?= field('tracking_no', 'Tracking number', '', ['required' => true]) ?><?= field('tracking_url', 'Tracking link', '', ['type' => 'url', 'placeholder' => 'https://']) ?></div>
        <div class="form-actions"><button class="btn btn-primary"><?= icon('truck', 16) ?> Mark replacement sent</button></div>
      </form>
    <?php endif; ?>

    <?php if ($refund): ?>
      <div class="card">
        <div class="card-head"><h3>Refund</h3><?= status_badge($refund['status']) ?></div>
        <p style="margin:0"><b><?= money($refund['amount']) ?></b> · <?= e($refund['refund_no']) ?> · <?= $refund['status'] === 'done' ? 'sent ' . dt($refund['done_at']) : 'waiting to be paid' ?></p>
        <div class="row mt"><?php if (can('refunds')): ?><a class="btn<?= $refund['status'] === 'done' ? '' : ' btn-primary' ?>" href="refunds.php?id=<?= (int) $refund['id'] ?>">Open refund</a><?php endif; ?><?php if ($note && can('refunds')): ?><a class="btn" href="refunds.php?credit=<?= (int) $note['id'] ?>&amp;format=pdf"><?= icon('download', 16) ?> Credit note <?= e($note['note_no']) ?></a><?php endif; ?></div>
      </div>
    <?php endif; ?>
    <?php if ($r['exchange_tracking_no']): ?><div class="card"><div class="card-head"><h3>Replacement</h3></div><dl class="dl"><dt>Courier</dt><dd><?= e($r['exchange_courier']) ?></dd><dt>Tracking</dt><dd><?= e($r['exchange_tracking_no']) ?></dd></dl></div><?php endif; ?>
  </div>

  <div class="stack">
    <div class="card"><div class="card-head"><h3>Progress</h3></div>
      <ul class="timeline"><?php foreach ($steps as $label => $at): ?><li class="<?= $at ? 'done' : '' ?>"><b><?= e($label) ?></b><small><?= $at ? dt($at) : ($label === 'Picked up' && $r['received_at'] ? 'Not recorded' : 'Pending') ?></small></li><?php endforeach; ?></ul>
      <?php if ($r['customer_message']): ?><div class="note mt"><b>Message sent:</b> <?= nl2br(e($r['customer_message'])) ?></div><?php endif; ?>
    </div>
    <div class="card"><div class="card-head"><h3>Customer</h3></div>
      <p style="margin:0"><b><?= e($o['name']) ?></b><br><a href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a><br><a href="tel:<?= e($o['phone']) ?>"><?= e($o['phone']) ?></a></p>
      <p class="muted" style="margin:10px 0 0"><?= e($o['address1']) ?><?= $o['address2'] ? '<br>' . e($o['address2']) : '' ?><br><?= e($o['city']) ?>, <?= e($o['state']) ?> – <?= e($o['pincode']) ?></p>
      <p class="muted" style="margin:10px 0 0">Delivered <?= dt($o['delivered_at'], 'd M Y') ?> · <?= $o['payment_method'] === 'cod' ? 'Cash on delivery' : 'Prepaid' ?></p>
    </div>
    <?php if ($ex && in_array($st, Returns::ACTIVE, true) && $st !== 'requested'): ?>
      <div class="card"><div class="card-head"><h3>Cannot send a replacement?</h3></div><p class="muted" style="margin:0 0 12px">Agree it with the customer first, then refund instead.</p><?= $form('to_refund', 'Change to a refund', 'btn', 'Change this exchange to a refund? The reserved stock is released.') ?></div>
    <?php endif; ?>
    <?php if ($st === 'approved' || $st === 'received'): ?>
      <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="reject">
        <div class="card-head"><h3>Reject after all</h3></div><?= textarea_field('message', 'Reason, sent to the customer', '', ['rows' => 2]) ?>
        <button class="btn btn-danger mt" data-confirm="Reject this request and email the customer?">Reject and email</button></form>
    <?php endif; ?>
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="note"><div class="card-head"><h3>Team note</h3></div>
      <textarea name="admin_note" rows="3" aria-label="Team note" placeholder="Visible to the team only"><?= e((string) $r['admin_note']) ?></textarea><div class="row mt"><button class="btn btn-sm">Save note</button></div></form>
  </div>
</div>
<?php layout_end();
    exit;
endif;

/* ================================================================== List */
$tab = isset(RETURN_TABS[get('tab')]) ? get('tab') : '';
$counts = [];
foreach (db_all('SELECT status, COUNT(*) AS n FROM return_requests GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
}
$countOf = fn(string $k): int => RETURN_TABS[$k][1] ? array_sum(array_intersect_key($counts, array_flip(RETURN_TABS[$k][1]))) : array_sum($counts);
$tab = $tab ?: ($countOf('new') ? 'new' : 'all');
$where = ['1'];
$args = [];
if (RETURN_TABS[$tab][1]) {
    $where[] = 'r.status IN (' . implode(',', array_fill(0, count(RETURN_TABS[$tab][1]), '?')) . ')';
    array_push($args, ...RETURN_TABS[$tab][1]);
}
$q = get('q');
if ($q !== '') {
    $where[] = '(r.return_no LIKE ? OR o.order_no LIKE ? OR o.name LIKE ? OR o.email LIKE ? OR o.phone LIKE ?)';
    array_push($args, ...array_fill(0, 5, '%' . addcslashes($q, '%_\\') . '%'));
}
$W = implode(' AND ', $where);
$per = 25;
$total = (int) db_val("SELECT COUNT(*) FROM return_requests r JOIN orders o ON o.id = r.order_id WHERE $W", $args);
$rows = db_all("SELECT r.*, o.order_no, o.name, o.phone, (SELECT SUM(qty) FROM return_items WHERE return_id = r.id) AS units, (SELECT COALESCE(SUM(i.qty), 0) FROM order_items i WHERE i.order_id = o.id) AS ordered
    FROM return_requests r JOIN orders o ON o.id = r.order_id WHERE $W ORDER BY r.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $args);

layout_start('Returns and exchanges', 'returns.php', ['subtitle' => 'Requests customers send within ' . Returns::windowDays() . ' days of delivery. Approve, get the parcel back, check it, then refund or replace.']);
returns_css();
?>
<div class="chips">
  <?php foreach (RETURN_TABS as $k => [$label]): ?><a class="chip<?= $tab === $k ? ' on' : '' ?>" href="returns.php?tab=<?= $k ?>"><?= e($label) ?> <b><?= $countOf($k) ?></b></a><?php endforeach; ?>
</div>
<form class="filters" method="get"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search request, order, customer or phone"><button class="btn btn-dark">Search</button></form>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Request</th><th>Order</th><th>Customer</th><th>Reason</th><th class="c">Units</th><th class="r">Expected refund</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $x): ?>
      <tr>
        <td><a href="returns.php?no=<?= e($x['return_no']) ?>"><b><?= e($x['return_no']) ?></b></a><small><?= e(ucfirst($x['type'])) ?> · <?= e(ago($x['created_at'])) ?></small></td>
        <td><a href="order.php?no=<?= e($x['order_no']) ?>"><?= e($x['order_no']) ?></a></td>
        <td><?= e($x['name']) ?><small><?= e($x['phone']) ?></small></td>
        <td><?= e(Returns::reason($x['reason'])) ?><?php if ($n = count(Returns::photos($x))): ?><small><?= $n ?> photo<?= $n === 1 ? '' : 's' ?></small><?php endif; ?></td>
        <td class="c"><?= (int) $x['units'] ?> of <?= (int) $x['ordered'] ?></td>
        <td class="r nowrap"><?= $x['type'] === 'return' ? money(Returns::amount($x)) : '—' ?></td>
        <td><?= return_badge($x['status']) ?></td>
        <td><div class="actions"><a class="btn btn-sm" href="returns.php?no=<?= e($x['return_no']) ?>">Open</a></div></td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="c muted" style="padding:48px">No requests here.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>
<?php layout_end();
