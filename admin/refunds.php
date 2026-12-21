<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('refunds');

const REFUND_KINDS = ['cancellation' => 'Order cancelled', 'return' => 'Return', 'other' => 'Other'];
const REFUND_TABS = ['pending' => ['To pay', ['pending', 'failed']], 'processing' => ['With the gateway', ['processing']], 'done' => ['Paid', ['done']], 'all' => ['All', []]];

if (!Upgrade::ready()) {
    layout_start('Refunds', 'refunds.php');
    echo '<div class="card empty"><h3>Refunds are not set up yet</h3><p>The database could not be updated. The reason is in storage/logs/app.log, starting with [upgrade].</p></div>';
    layout_end();
    exit;
}

/* ---------- Credit note, as a page or a PDF ---------- */
if (get('credit') !== '') {
    $n = CreditNote::find((int) get('credit'));
    if (!$n) {
        http_response_code(404);
        exit('Credit note not found.');
    }
    if (get('format') === 'pdf') {
        CreditNote::download($n);
    }
    echo CreditNote::render($n);
    exit;
}

$r = (int) get('id') ? Refunds::find((int) get('id')) : null;
if ((int) get('id') && !$r) {
    flash('Refund not found.', 'error');
    redirect('refunds.php');
}

if (is_post() && $r) {
    $action = (string) post('action');
    try {
        switch ($action) {
            case 'send':
                flash(e(Refunds::send((int) $r['id'], (string) $me['email'])));
                break;
            case 'check':
                flash(e(Refunds::check((int) $r['id'], (string) $me['email'])), 'info');
                break;
            case 'record':
                if ($r['status'] === 'processing') {
                    throw new RuntimeException('The gateway is still working on this refund. Check its status first, so the customer is not paid twice.');
                }
                Refunds::markDone((int) $r['id'], (string) post('method'), (string) post('reference'), mb_substr((string) post('note'), 0, 500), (string) $me['email']);
                flash('Refund recorded. The customer has been emailed.');
                break;
            case 'note':
                db_update('refunds', ['note' => mb_substr((string) post('note'), 0, 500) ?: null, 'updated_at' => now()], 'id = ?', [$r['id']]);
                flash('Note saved.');
                break;
            default:
                throw new RuntimeException('Unknown action.');
        }
        audit('refund_' . $action, 'refund', $r['refund_no'], ['amount' => (float) $r['amount']] + ($action === 'record' ? ['method' => (string) post('method')] : []));
    } catch (Throwable $e) {
        if ($e instanceof PDOException) {
            error_log('[refunds] ' . $e->getMessage());
        }
        audit('refund_' . $action . '_failed', 'refund', $r['refund_no']);
        flash($e instanceof PDOException ? 'This could not be saved. Please try again.' : e($e->getMessage()), 'error');
    }
    redirect('refunds.php?id=' . $r['id']);
}

$css = '<link rel="stylesheet" href="assets/returns.css?v=' . (int) @filemtime(__DIR__ . '/assets/returns.css') . '">';

/* ================================================================== Detail */
if ($r):
    $o = db_row('SELECT * FROM orders WHERE id = ?', [$r['order_id']]);
    $ret = $r['return_id'] ? db_row('SELECT * FROM return_requests WHERE id = ?', [$r['return_id']]) : null;
    $note = db_row('SELECT * FROM credit_notes WHERE refund_id = ?', [$r['id']]);
    $gateway = Refunds::gatewayFor($o);
    $cod = $o['payment_method'] === 'cod';
    $methods = array_diff_key(Refunds::METHODS, $cod ? ['original' => 1] : []);
    $open = in_array($r['status'], ['pending', 'failed'], true);
    layout_start('Refund ' . $r['refund_no'], 'refunds.php', [
        'subtitle' => e(REFUND_KINDS[$r['kind']]) . ' · opened ' . dt($r['created_at']) . ' · ' . status_badge($r['status']),
        'actions' => '<a class="btn" href="refunds.php">‹ All refunds</a><a class="btn" href="order.php?no=' . e($o['order_no']) . '">' . icon('bag', 16) . ' Order ' . e($o['order_no']) . '</a>' . ($ret ? '<a class="btn" href="returns.php?no=' . e($ret['return_no']) . '">' . icon('refresh', 16) . ' Return ' . e($ret['return_no']) . '</a>' : ''),
    ]);
    echo $css;
?>
<div class="grid g-2-1">
  <div class="stack">
    <div class="card">
      <div class="ret-amount"><?= money($r['amount']) ?></div>
      <p class="muted" style="margin:4px 0 0">to <?= e($o['name']) ?> · order total <?= money($o['total']) ?></p>
      <?php if ($r['last_error']): ?><div class="note warn mt"><?= e($r['last_error']) ?></div><?php endif; ?>
    </div>
    <?php if ($r['status'] === 'done'): ?>
      <div class="card"><div class="card-head"><h3>Paid</h3></div>
        <dl class="dl"><dt>Sent</dt><dd><?= dt($r['done_at']) ?></dd><dt>Method</dt><dd><?= e(Refunds::METHODS[$r['method']]) ?></dd><dt>Reference</dt><dd class="mono"><?= e((string) ($r['gateway_ref'] ?: 'Not recorded')) ?></dd></dl>
      </div>
      <div class="card"><div class="card-head"><h3>Credit note</h3></div>
        <?php if ($note): ?>
          <p style="margin:0"><b><?= e($note['note_no']) ?></b> against invoice <?= e($note['invoice_no']) ?> · <?= dt($note['created_at'], 'd M Y') ?></p>
          <div class="row mt"><a class="btn" target="_blank" href="refunds.php?credit=<?= (int) $note['id'] ?>"><?= icon('print', 16) ?> View</a><a class="btn" href="refunds.php?credit=<?= (int) $note['id'] ?>&amp;format=pdf"><?= icon('download', 16) ?> PDF</a></div>
        <?php else: ?><p class="muted" style="margin:0">No credit note: <?= $o['invoice_no'] ? 'this refund was recorded before credit notes were added.' : 'this order has no tax invoice.' ?></p><?php endif; ?>
      </div>
    <?php elseif ($r['status'] === 'processing'): ?>
      <div class="card"><div class="card-head"><div><h3>With <?= e(ucfirst((string) $r['gateway'])) ?></h3><p>Sent <?= dt($r['initiated_at']) ?>. Do not pay it another way until the gateway says it failed.</p></div></div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="check"><button class="btn btn-primary"><?= icon('refresh', 16) ?> Check status</button></form>
      </div>
    <?php else: ?>
      <?php if (!$cod): ?>
        <div class="card"><div class="card-head"><div><h3>Refund through the gateway</h3><p>Goes back to the card, bank or UPI account the customer paid with.</p></div></div>
          <?php if ($gateway): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send"><button class="btn btn-primary" data-confirm="Send <?= e(money($r['amount'])) ?> back to <?= e($o['name']) ?> through <?= e(ucfirst($gateway)) ?> now? This moves real money and cannot be undone here."><?= icon('rupee', 16) ?> Refund <?= money($r['amount']) ?> with <?= e(ucfirst($gateway)) ?></button></form>
          <?php else: ?><p class="muted" style="margin:0">Not available for this payment. Refund it from the gateway dashboard or by transfer, then record it below.</p><?php endif; ?>
        </div>
      <?php endif; ?>
      <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="record">
        <div class="card-head"><div><h3>Record a refund you have already sent</h3><p><?= $cod ? 'This was a cash on delivery order. Ask the customer for their UPI ID or bank details, send the money, then record it here. Do not save their account details in the note.' : 'For a refund made in the gateway dashboard, or by UPI or bank transfer.' ?></p></div></div>
        <div class="form-grid"><?= select_field('method', 'Sent by', $methods, $r['method']) ?><?= field('reference', 'Reference', '', ['required' => true, 'placeholder' => 'Gateway refund id or UTR']) ?></div>
        <div class="mt"><?= field('note', 'Note', (string) $r['note']) ?></div>
        <div class="form-actions"><button class="btn" data-confirm="Record <?= e(money($r['amount'])) ?> as already sent? A credit note is issued and the customer is emailed.">Record as paid</button></div>
      </form>
    <?php endif; ?>
  </div>
  <div class="stack">
    <div class="card"><div class="card-head"><h3>Payment</h3></div>
      <dl class="dl"><dt>Paid by</dt><dd><?= $cod ? 'Cash on delivery' : 'Prepaid · ' . e(ucfirst((string) $o['payment_gateway'])) ?></dd><?php if ($o['gateway_payment_id']): ?><dt>Payment id</dt><dd class="mono"><?= e($o['gateway_payment_id']) ?></dd><?php endif; ?><dt>Invoice</dt><dd><?= e((string) ($o['invoice_no'] ?: '—')) ?></dd></dl></div>
    <div class="card"><div class="card-head"><h3>Customer</h3></div><p style="margin:0"><b><?= e($o['name']) ?></b><br><a href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a><br><a href="tel:<?= e($o['phone']) ?>"><?= e($o['phone']) ?></a></p></div>
    <?php if (!$open): ?><form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="note"><div class="card-head"><h3>Note</h3></div><textarea name="note" rows="2" aria-label="Note"><?= e((string) $r['note']) ?></textarea><div class="row mt"><button class="btn btn-sm">Save note</button></div></form><?php endif; ?>
    <div class="note">Target: start every approved refund within <?= e((string) Settings::get('refund_days', '5–7')) ?> business days.</div>
  </div>
</div>
<?php layout_end();
    exit;
endif;

/* ================================================================== List */
$tab = isset(REFUND_TABS[get('tab')]) ? get('tab') : 'pending';
$counts = [];
$sums = [];
foreach (db_all('SELECT status, COUNT(*) AS n, SUM(amount) AS s FROM refunds GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['n'];
    $sums[$c['status']] = (float) $c['s'];
}
$countOf = fn(string $k): int => REFUND_TABS[$k][1] ? array_sum(array_intersect_key($counts, array_flip(REFUND_TABS[$k][1]))) : array_sum($counts);
$where = ['1'];
$args = [];
if (REFUND_TABS[$tab][1]) {
    $where[] = 'r.status IN (' . implode(',', array_fill(0, count(REFUND_TABS[$tab][1]), '?')) . ')';
    array_push($args, ...REFUND_TABS[$tab][1]);
}
$q = get('q');
if ($q !== '') {
    $where[] = '(r.refund_no LIKE ? OR r.gateway_ref LIKE ? OR o.order_no LIKE ? OR o.name LIKE ? OR o.email LIKE ? OR o.phone LIKE ?)';
    array_push($args, ...array_fill(0, 6, '%' . addcslashes($q, '%_\\') . '%'));
}
$W = implode(' AND ', $where);
$per = 25;
$total = (int) db_val("SELECT COUNT(*) FROM refunds r JOIN orders o ON o.id = r.order_id WHERE $W", $args);
$rows = db_all("SELECT r.*, o.order_no, o.name, o.phone, o.payment_method, o.payment_gateway, c.id AS cn_id, c.note_no FROM refunds r JOIN orders o ON o.id = r.order_id LEFT JOIN credit_notes c ON c.refund_id = r.id WHERE $W ORDER BY r.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $args);

layout_start('Refunds', 'refunds.php', [
    'subtitle' => 'Money owed to customers for cancelled prepaid orders and checked returns. Nothing is sent until you press the button on a refund.',
    'actions' => can('analytics') ? '<a class="btn" href="reports.php?tab=tax&amp;view=credit">' . icon('report', 16) . ' Credit notes</a>' : '',
]);
echo $css;
echo '<div class="kpis">' . kpi('To pay', money(($sums['pending'] ?? 0) + ($sums['failed'] ?? 0)), $countOf('pending') . ' refund' . ($countOf('pending') === 1 ? '' : 's'), 'rupee')
    . kpi('With the gateway', money($sums['processing'] ?? 0), $countOf('processing') . ' in progress', 'clock') . kpi('Paid so far', money($sums['done'] ?? 0), $countOf('done') . ' recorded', 'check') . '</div>';
?>
<div class="chips"><?php foreach (REFUND_TABS as $k => [$label]): ?><a class="chip<?= $tab === $k ? ' on' : '' ?>" href="refunds.php?tab=<?= $k ?>"><?= e($label) ?> <b><?= $countOf($k) ?></b></a><?php endforeach; ?></div>
<form class="filters" method="get"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search refund, reference, order or customer"><button class="btn btn-dark">Search</button></form>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Refund</th><th>Order</th><th>Customer</th><th>Why</th><th>Paid by</th><th class="r">Amount</th><th>Status</th><th>Credit note</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $x): ?>
      <tr>
        <td><a href="refunds.php?id=<?= (int) $x['id'] ?>"><b><?= e($x['refund_no']) ?></b></a><small><?= e(ago($x['created_at'])) ?></small></td>
        <td><a href="order.php?no=<?= e($x['order_no']) ?>"><?= e($x['order_no']) ?></a></td>
        <td><?= e($x['name']) ?><small><?= e($x['phone']) ?></small></td>
        <td><?= e(REFUND_KINDS[$x['kind']]) ?></td>
        <td><?= $x['payment_method'] === 'cod' ? 'COD' : e(ucfirst((string) ($x['payment_gateway'] ?: 'Online'))) ?></td>
        <td class="r nowrap"><b><?= money($x['amount']) ?></b></td>
        <td><?= status_badge($x['status']) ?></td>
        <td><?= $x['cn_id'] ? '<a class="nowrap" target="_blank" href="refunds.php?credit=' . (int) $x['cn_id'] . '">' . e($x['note_no']) . '</a>' : '<span class="muted">—</span>' ?></td>
        <td><div class="actions"><a class="btn btn-sm<?= in_array($x['status'], ['pending', 'failed'], true) ? ' btn-primary' : '' ?>" href="refunds.php?id=<?= (int) $x['id'] ?>">Open</a></div></td>
      </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="c muted" style="padding:48px"><?= $tab === 'pending' ? 'Nothing to pay.' : 'No refunds here.' ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>
<?php layout_end();
