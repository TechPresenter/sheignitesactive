<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('customers');

$c = db_row('SELECT * FROM customers WHERE id = ?', [(int) get('id')]);
if (!$c) {
    flash('Customer not found.', 'error');
    redirect('customers.php');
}
$self = 'customer.php?id=' . (int) $c['id'];

if (is_post()) {
    $action = (string) post('action');
    if ($action === 'save') {
        $phone = preg_replace('/\D/', '', (string) post('phone'));
        db_update('customers', [
            'name' => (string) post('name') ?: $c['name'], 'phone' => $phone ?: null, 'notes' => (string) post('notes') ?: null,
            'tags' => (string) post('tags') ?: null, 'newsletter' => isset($_POST['newsletter']) ? 1 : 0,
            'whatsapp_optin' => isset($_POST['whatsapp_optin']) ? 1 : 0, 'active' => isset($_POST['active']) ? 1 : 0,
        ], 'id = ?', [$c['id']]);
        audit('customer_updated', 'customer', $c['id']);
        flash('Customer updated.');
    } elseif ($action === 'reset') {
        $token = random_token(24);
        db_insert('password_resets', ['customer_id' => $c['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() + 3600)]);
        $link = rtrim((string) cfg('app.url'), '/') . '/account/reset?token=' . $token;
        Mailer::queue($c['email'], 'Reset your SHE IGNITES password', Mailer::passwordReset($c['name'], $link), $c['name'], 'password_reset');
        audit('customer_reset_link', 'customer', $c['id']);
        flash('Password reset link queued to ' . e($c['email']) . '.');
    }
    redirect($self);
}

$orders = db_all('SELECT order_no, status, payment_status, payment_method, total, created_at FROM orders WHERE customer_id = ? OR email = ? ORDER BY id DESC LIMIT 50', [$c['id'], $c['email']]);
$valid = array_filter($orders, fn($o) => in_array($o['payment_status'], ['paid', 'cod'], true) && !in_array($o['status'], ['cancelled', 'returned'], true));
$spent = array_sum(array_map(fn($o) => (float) $o['total'], $valid));
$addresses = db_all('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC', [$c['id']]);
$reviews = db_all('SELECT r.*, p.name AS product FROM reviews r JOIN products p ON p.id = r.product_id WHERE r.customer_id = ? ORDER BY r.id DESC', [$c['id']]);
$favourites = db_all("SELECT i.name, SUM(i.qty) AS units FROM order_items i JOIN orders o ON o.id = i.order_id WHERE (o.customer_id = ? OR o.email = ?) AND o.status <> 'cancelled' GROUP BY i.name ORDER BY units DESC LIMIT 5", [$c['id'], $c['email']]);

layout_start($c['name'], 'customers.php', [
    'subtitle' => e($c['email']) . ' · customer since ' . dt($c['created_at'], 'd M Y') . ($c['active'] ? '' : ' · ' . badge('Blocked', 'red')),
    'actions' => '<a class="btn" href="customers.php">‹ All customers</a>' . ($c['phone'] ? '<a class="btn" target="_blank" rel="noopener" href="https://wa.me/' . e(ltrim(Countries::dial($c['whatsapp'] ? ($c['whatsapp_country'] ?: $c['phone_country']) : $c['phone_country']), '+') . ($c['whatsapp'] ?: $c['phone'])) . '">' . icon('whatsapp', 16) . ' WhatsApp</a>' : '') . '<a class="btn" href="mailto:' . e($c['email']) . '">' . icon('mail', 16) . ' Email</a>',
]);
?>
<div class="kpis">
  <?= kpi('Lifetime spend', money($spent), count($valid) . ' completed order' . (count($valid) === 1 ? '' : 's'), 'rupee') ?>
  <?= kpi('Average order', money(count($valid) ? $spent / count($valid) : 0), 'Across paid and COD orders', 'tag') ?>
  <?= kpi('Total orders', (string) count($orders), $orders ? 'Last ' . ago($orders[0]['created_at']) : 'No orders yet', 'bag') ?>
  <?= kpi('Last sign-in', $c['last_login_at'] ? ago($c['last_login_at']) : '—', 'Account activity', 'clock') ?>
</div>
<div class="grid g-2-1">
  <div class="stack">
    <div class="card flush">
      <div class="card-head"><h3>Orders</h3></div>
      <div class="table-wrap"><table class="t">
        <thead><tr><th>Order</th><th>Status</th><th>Payment</th><th class="r">Total</th><th>Placed</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
          <tr><td><a href="order.php?no=<?= e($o['order_no']) ?>"><b><?= e($o['order_no']) ?></b></a></td><td><?= status_badge($o['status']) ?></td><td><?= status_badge($o['payment_status']) ?></td><td class="r"><b><?= money($o['total']) ?></b></td><td class="nowrap"><?= dt($o['created_at'], 'd M Y') ?></td></tr>
        <?php endforeach; if (!$orders): ?><tr><td colspan="5" class="c muted" style="padding:36px">This customer has not placed an order yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
    <div class="grid g2">
      <div class="card">
        <div class="card-head"><h3>Saved addresses</h3></div>
        <?php foreach ($addresses as $a): ?>
          <p style="margin:0 0 12px"><b><?= e($a['name']) ?></b> <?= $a['is_default'] ? badge('Default', 'rose') : '' ?><br><?= e($a['address1']) ?><?= $a['address2'] ? ', ' . e($a['address2']) : '' ?><br><?= e($a['city']) ?>, <?= e($a['state']) ?> – <?= e($a['pincode']) ?><br><span class="muted"><?= e($a['phone']) ?></span></p>
        <?php endforeach; if (!$addresses): ?><p class="muted" style="margin:0">No saved addresses.</p><?php endif; ?>
      </div>
      <div class="card">
        <div class="card-head"><h3>Buys most</h3></div>
        <ul class="list">
          <?php foreach ($favourites as $f): ?><li><span><?= e($f['name']) ?></span><b><?= (int) $f['units'] ?></b></li><?php endforeach; ?>
          <?php if (!$favourites): ?><li class="muted">Nothing yet.</li><?php endif; ?>
        </ul>
        <?php if ($reviews): ?>
          <h4 style="margin:14px 0 6px;font-size:13px">Reviews written</h4>
          <?php foreach ($reviews as $r): ?><p style="margin:0 0 8px"><span class="stars"><?= str_repeat('★', (int) $r['rating']) ?></span> <?= e($r['product']) ?> <?= status_badge($r['status']) ?></p><?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="stack">
    <?php $prefs = json_decode((string) ($c['preferences'] ?? ''), true) ?: []; $sz = array_filter((array) ($prefs['sizes'] ?? [])); ?>
    <div class="card">
      <div class="card-head"><div><h3>Profile</h3><p>Filled in by the customer in My account.</p></div></div>
      <div class="row" style="flex-wrap:nowrap;gap:14px;align-items:center;margin-bottom:12px">
        <?php if (!empty($c['avatar'])): ?><img src="<?= e(upload_url($c['avatar'])) ?>" alt="" style="width:56px;height:56px;border-radius:50%;object-fit:cover">
        <?php else: ?><span style="width:56px;height:56px;border-radius:50%;background:var(--rose-soft);color:var(--rose-dark);display:grid;place-items:center;font-weight:700;font-size:20px"><?= e(mb_strtoupper(mb_substr($c['name'], 0, 1))) ?></span><?php endif; ?>
        <div><strong><?= e($c['name']) ?></strong><br><small class="muted"><?= e($c['email']) ?></small></div>
      </div>
      <ul class="list">
        <li><span>Mobile</span><b><?= $c['phone'] ? e(Countries::dial($c['phone_country']) . ' ' . $c['phone']) : '—' ?></b></li>
        <li><span>WhatsApp</span><b><?= !empty($c['whatsapp']) ? e(Countries::dial($c['whatsapp_country'] ?: $c['phone_country']) . ' ' . $c['whatsapp']) : ($c['phone'] ? 'Same as mobile' : '—') ?></b></li>
        <li><span>Gender</span><b><?= !empty($c['gender']) ? e(ucfirst($c['gender'])) : '—' ?></b></li>
        <li><span>Date of birth</span><b><?= !empty($c['dob']) ? e(dt($c['dob'], 'd M Y')) : '—' ?></b></li>
        <li><span>Sizes</span><b><?= $sz ? e(implode(' · ', array_map(fn($k, $v) => ucfirst($k) . ' ' . $v, array_keys($sz), $sz))) : '—' ?></b></li>
        <li><span>Activities</span><b><?= !empty($prefs['activities']) ? e(implode(', ', array_map('ucfirst', (array) $prefs['activities']))) : '—' ?></b></li>
        <li><span>Language</span><b><?= ($prefs['language'] ?? 'en') === 'hi' ? 'Hindi' : 'English' ?></b></li>
      </ul>
    </div>
    <form method="post" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="card-head"><h3>Details</h3></div>
      <?= field('name', 'Name', $c['name'], ['required' => true]) ?>
      <div class="mt"><?= field('phone', 'Mobile', (string) $c['phone'], ['prefix' => Countries::dial($c['phone_country'])]) ?></div>
      <div class="mt"><?= field('tags', 'Tags', (string) $c['tags'], ['placeholder' => 'vip, influencer, wholesale', 'help' => 'Comma separated. For your own segmentation.']) ?></div>
      <div class="mt"><?= textarea_field('notes', 'Internal notes', (string) $c['notes'], ['rows' => 3]) ?></div>
      <div class="mt">
        <?= toggle_field('newsletter', 'Email marketing', (bool) $c['newsletter'], 'Receives newsletters and offers by email.') ?>
        <?= toggle_field('whatsapp_optin', 'WhatsApp marketing', (bool) $c['whatsapp_optin'], 'Has agreed to offers and updates on WhatsApp.') ?>
        <?= toggle_field('active', 'Account active', (bool) $c['active'], 'Switch off to block sign-in for this account.') ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary">Save</button></div>
    </form>
    <form method="post" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="reset">
      <div class="card-head"><h3>Account access</h3></div>
      <p class="muted" style="margin-top:0">Email the customer a link to choose a new password. The link is valid for one hour.</p>
      <button class="btn" data-confirm="Send a password reset link to this customer?">Send reset link</button>
    </form>
  </div>
</div>
<?php layout_end();
