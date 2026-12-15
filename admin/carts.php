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
            Mailer::queue($cart['email'], $subject, Mailer::layout($subject, Automation::render((string) $a['body_html'], $vars, true)), $cart['name'], 'automation:manual_cart_reminder');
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
$where = 'status = ?';
$params = [$status];
if ($status === 'recovered') {
    $where = 'recovered_at IS NOT NULL';
    $params = [];
}
$total = (int) db_val("SELECT COUNT(*) FROM carts WHERE $where", $params);
$rows = db_all("SELECT * FROM carts WHERE $where ORDER BY updated_at DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);

$abandonedN = (int) db_val("SELECT COUNT(*) FROM carts WHERE abandoned_at IS NOT NULL OR status = 'abandoned'");
$recoveredN = (int) db_val("SELECT COUNT(*) FROM carts WHERE recovered_at IS NOT NULL AND status = 'converted'");
$openValue = (float) db_val("SELECT COALESCE(SUM(subtotal),0) FROM carts WHERE status = 'abandoned'");
$recoveredValue = (float) db_val("SELECT COALESCE(SUM(o.total),0) FROM carts c JOIN orders o ON o.order_no = c.order_no WHERE c.recovered_at IS NOT NULL AND c.status = 'converted'");
$base = rtrim((string) cfg('app.url'), '/');

layout_start('Abandoned carts', 'carts.php', [
    'subtitle' => 'Shoppers who added items and left. Reminders go out automatically by email and WhatsApp once a cart has been idle for ' . (int) Settings::get('abandoned_after_minutes', 45) . ' minutes.',
    'actions' => '<a class="btn" href="automations.php">' . icon('bolt', 16) . ' Recovery flows</a>',
]);
?>
<div class="kpis">
  <?= kpi('Open abandoned value', money($openValue), 'Waiting to be recovered', 'cart') ?>
  <?= kpi('Carts abandoned', (string) $abandonedN, 'All time', 'alert') ?>
  <?= kpi('Carts recovered', (string) $recoveredN, $abandonedN ? round($recoveredN / $abandonedN * 100) . '% recovery rate' : 'No data yet', 'check') ?>
  <?= kpi('Recovered revenue', money($recoveredValue), 'From customers who came back', 'rupee') ?>
</div>
<div class="chips">
  <?php foreach (['abandoned' => 'Abandoned', 'active' => 'Active now', 'recovered' => 'Came back', 'converted' => 'Converted'] as $k => $label): ?>
    <a class="chip<?= $status === $k ? ' on' : '' ?>" href="carts.php?status=<?= $k ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Shopper</th><th>Items</th><th class="r">Value</th><th>Status</th><th>Last activity</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c):
        $lines = json_decode((string) $c['items'], true) ?: [];
        $names = [];
        foreach (array_slice($lines, 0, 3) as $l) {
            $n = db_val('SELECT name FROM products WHERE id = ?', [(int) ($l['product_id'] ?? 0)]);
            if ($n) {
                $names[] = e(mb_strimwidth((string) $n, 0, 38, '…')) . ' × ' . (int) ($l['qty'] ?? 1);
            }
        }
        ?>
      <tr>
        <td><b><?= e((string) ($c['name'] ?: 'Guest')) ?></b><small><?= e((string) ($c['email'] ?: 'no email')) ?><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?></small></td>
        <td><?= implode('<br>', $names) ?><?= count($lines) > 3 ? '<small>+' . (count($lines) - 3) . ' more</small>' : '' ?></td>
        <td class="r"><b><?= money($c['subtotal']) ?></b><small><?= (int) $c['item_count'] ?> unit<?= (int) $c['item_count'] === 1 ? '' : 's' ?></small></td>
        <td><?= status_badge($c['status']) ?><?= $c['order_no'] ? '<small><a href="order.php?no=' . e($c['order_no']) . '">' . e($c['order_no']) . '</a></small>' : '' ?></td>
        <td class="nowrap"><?= ago($c['updated_at']) ?></td>
        <td><div class="actions">
          <button type="button" class="btn btn-sm" data-copy="<?= e($base . '/cart?restore=' . $c['token']) ?>"><?= icon('copy', 14) ?> Recovery link</button>
          <?php if ($c['phone']): ?><a class="btn btn-sm" target="_blank" rel="noopener" href="https://wa.me/91<?= e($c['phone']) ?>?text=<?= e(rawurlencode('Hi ' . ($c['name'] ?: 'there') . ', your SHE IGNITES bag is saved. Complete your order here: ' . $base . '/cart?restore=' . $c['token'])) ?>"><?= icon('whatsapp', 14) ?></a><?php endif; ?>
          <?php if ($c['email'] && in_array($c['status'], ['abandoned', 'active'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="action" value="remind"><button class="btn btn-sm" data-confirm="Email a reminder to this shopper now?"><?= icon('send', 14) ?> Remind</button></form><?php endif; ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger" data-confirm="Remove this cart?"><?= icon('trash', 14) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="6" class="c muted" style="padding:44px">No carts in this view. Carts appear once a shopper adds items; they are flagged as abandoned when left idle with an email or phone on file.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>
<?php layout_end();
