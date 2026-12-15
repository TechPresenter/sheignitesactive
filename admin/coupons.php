<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('marketing');

$cats = db_all('SELECT id, name FROM categories ORDER BY sort, name');
$dtIn = fn(string $v): ?string => $v !== '' && strtotime($v) ? date('Y-m-d H:i:s', strtotime($v)) : null;
$dtOut = fn(?string $v): string => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';

if (is_post()) {
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'toggle' && $id) {
        dbq('UPDATE coupons SET active = 1 - active WHERE id = ?', [$id]);
        audit('coupon_toggled', 'coupon', $id);
        flash('Coupon status updated.');
        redirect('coupons.php');
    }
    if ($action === 'delete' && $id) {
        $code = db_val('SELECT code FROM coupons WHERE id = ?', [$id]);
        dbq('DELETE FROM coupons WHERE id = ?', [$id]);
        audit('coupon_deleted', 'coupon', $id, ['code' => $code]);
        flash('Coupon ' . e((string) $code) . ' deleted.');
        redirect('coupons.php');
    }
    if ($action === 'save') {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) post('code')));
        $type = in_array(post('type'), ['percent', 'fixed', 'free_shipping'], true) ? (string) post('type') : 'percent';
        $value = $type === 'free_shipping' ? 0 : max(0, (float) post('value'));
        $back = $id ? 'coupons.php?edit=' . $id : 'coupons.php?new=1';
        if ($code === '' || strlen($code) < 3) {
            flash('Enter a coupon code of at least 3 letters or numbers.', 'error');
            redirect($back);
        }
        if (db_val('SELECT id FROM coupons WHERE code = ? AND id <> ?', [$code, $id])) {
            flash('Another coupon already uses the code ' . e($code) . '.', 'error');
            redirect($back);
        }
        if ($type === 'percent' && ($value <= 0 || $value > 100)) {
            flash('A percentage discount must be between 1 and 100.', 'error');
            redirect($back);
        }
        if ($type === 'fixed' && $value <= 0) {
            flash('Enter the discount amount in rupees.', 'error');
            redirect($back);
        }
        $valid = array_column($cats, 'id');
        $catIds = array_values(array_intersect(array_map('intval', (array) ($_POST['category_ids'] ?? [])), array_map('intval', $valid)));
        $data = [
            'code' => $code, 'title' => mb_substr((string) post('title'), 0, 120) ?: null, 'description' => mb_substr((string) post('description'), 0, 255) ?: null,
            'type' => $type, 'value' => $value, 'min_order' => max(0, (float) post('min_order')), 'max_discount' => max(0, (float) post('max_discount')),
            'usage_limit' => max(0, (int) post('usage_limit')), 'per_user_limit' => max(0, (int) post('per_user_limit')),
            'category_ids' => $catIds ? implode(',', $catIds) : null, 'show_on_site' => isset($_POST['show_on_site']) ? 1 : 0,
            'starts_at' => $dtIn((string) post('starts_at')), 'ends_at' => $dtIn((string) post('ends_at')), 'active' => isset($_POST['active']) ? 1 : 0,
        ];
        if ($id) {
            db_update('coupons', $data, 'id = ?', [$id]);
            audit('coupon_updated', 'coupon', $id, ['code' => $code]);
            flash('Coupon ' . e($code) . ' saved.');
        } else {
            $id = db_insert('coupons', $data + ['created_at' => now()]);
            audit('coupon_created', 'coupon', $id, ['code' => $code]);
            flash('Coupon ' . e($code) . ' created.');
        }
        redirect('coupons.php');
    }
    redirect('coupons.php');
}

$editId = (int) get('edit');
$editing = $editId ? db_row('SELECT * FROM coupons WHERE id = ?', [$editId]) : null;
$showForm = $editing || get('new') === '1';
$c = $editing ?: ['id' => 0, 'code' => '', 'title' => '', 'description' => '', 'type' => 'percent', 'value' => '', 'min_order' => '', 'max_discount' => '', 'usage_limit' => 0, 'per_user_limit' => 0, 'category_ids' => '', 'show_on_site' => 1, 'starts_at' => null, 'ends_at' => null, 'active' => 1];
$selectedCats = array_filter(array_map('intval', explode(',', (string) $c['category_ids'])));

$rows = db_all('SELECT * FROM coupons ORDER BY active DESC, id DESC');
$perf = [];
foreach (db_all("SELECT coupon_code, COUNT(*) AS n, SUM(total) AS revenue, SUM(discount) AS discount FROM orders WHERE coupon_code IS NOT NULL AND payment_status IN ('paid','cod') AND status NOT IN ('cancelled','returned') GROUP BY coupon_code") as $r) {
    $perf[$r['coupon_code']] = $r;
}
$now = date('Y-m-d H:i:s');

layout_start('Coupons', 'coupons.php', [
    'subtitle' => 'Discount codes shoppers apply in the cart. Codes marked "show on site" appear as tickets on the home page.',
    'actions' => '<a class="btn btn-primary" href="coupons.php?new=1">' . icon('plus', 16) . ' New coupon</a>',
]);
?>
<?php if ($showForm): ?>
<form method="post" class="card mb">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
  <div class="card-head"><div><h3><?= $editing ? 'Edit coupon ' . e($c['code']) : 'New coupon' ?></h3><p>Shoppers type the code in the cart; the discount is validated on the server at checkout.</p></div><a class="btn btn-sm" href="coupons.php">Cancel</a></div>
  <div class="form-grid c4">
    <?= field('code', 'Code', $c['code'], ['required' => true, 'placeholder' => 'IGNITE10', 'attrs' => ['style' => 'text-transform:uppercase', 'maxlength' => 40], 'help' => 'Letters, numbers, dash or underscore.']) ?>
    <?= field('title', 'Title', $c['title'], ['placeholder' => 'First order']) ?>
    <?= field('description', 'Description shown to shoppers', $c['description'], ['class' => 'span2', 'placeholder' => '10% off your first order']) ?>
    <?= select_field('type', 'Discount type', ['percent' => 'Percentage off', 'fixed' => 'Fixed amount off (₹)', 'free_shipping' => 'Free shipping'], $c['type']) ?>
    <?= field('value', 'Value', $c['value'], ['type' => 'number', 'attrs' => ['step' => '0.01', 'min' => '0'], 'help' => 'Percent or rupees. Ignored for free shipping.']) ?>
    <?= field('min_order', 'Minimum order', $c['min_order'], ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '1', 'min' => '0'], 'help' => '0 = no minimum.']) ?>
    <?= field('max_discount', 'Maximum discount', $c['max_discount'], ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '1', 'min' => '0'], 'help' => 'Cap for percentage coupons. 0 = no cap.']) ?>
    <?= field('usage_limit', 'Total uses allowed', $c['usage_limit'], ['type' => 'number', 'attrs' => ['min' => '0'], 'help' => '0 = unlimited.']) ?>
    <?= field('per_user_limit', 'Uses per customer', $c['per_user_limit'], ['type' => 'number', 'attrs' => ['min' => '0'], 'help' => '0 = unlimited.']) ?>
    <?= field('starts_at', 'Starts', $dtOut($c['starts_at']), ['type' => 'datetime-local', 'help' => 'Optional.']) ?>
    <?= field('ends_at', 'Ends', $dtOut($c['ends_at']), ['type' => 'datetime-local', 'help' => 'Optional.']) ?>
    <label class="field span-all"><span>Limit to categories</span>
      <div class="row">
        <?php foreach ($cats as $cat): ?>
          <label class="check"><input type="checkbox" name="category_ids[]" value="<?= (int) $cat['id'] ?>"<?= in_array((int) $cat['id'], $selectedCats, true) ? ' checked' : '' ?>> <?= e($cat['name']) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="help">Leave all unticked to apply the coupon to the whole cart.</small>
    </label>
  </div>
  <div class="grid g2 mt">
    <div><?= toggle_field('active', 'Active', (bool) $c['active'], 'Inactive coupons are rejected at checkout.') ?></div>
    <div><?= toggle_field('show_on_site', 'Show on site', (bool) $c['show_on_site'], 'List this code in the cart and as a ticket on the home page.') ?></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary"><?= $editing ? 'Save coupon' : 'Create coupon' ?></button><a class="btn btn-ghost" href="coupons.php">Cancel</a></div>
</form>
<?php endif; ?>

<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Code</th><th>Discount</th><th>Conditions</th><th class="r">Used</th><th class="r">Revenue</th><th>Validity</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $p = $perf[$r['code']] ?? null;
        $state = !$r['active'] ? ['Inactive', 'grey'] : ($r['ends_at'] && $r['ends_at'] < $now ? ['Expired', 'red'] : ($r['starts_at'] && $r['starts_at'] > $now ? ['Scheduled', 'blue'] : ((int) $r['usage_limit'] > 0 && (int) $r['used_count'] >= (int) $r['usage_limit'] ? ['Used up', 'amber'] : ['Active', 'green'])));
        $discount = $r['type'] === 'percent' ? rtrim(rtrim((string) $r['value'], '0'), '.') . '% off' : ($r['type'] === 'fixed' ? money($r['value']) . ' off' : 'Free shipping');
    ?>
      <tr>
        <td><b class="mono"><?= e($r['code']) ?></b><small><?= e((string) ($r['title'] ?: $r['description'])) ?></small></td>
        <td><?= e($discount) ?><?= (float) $r['max_discount'] > 0 ? '<small>up to ' . money($r['max_discount']) . '</small>' : '' ?></td>
        <td><?= (float) $r['min_order'] > 0 ? 'Min. ' . money($r['min_order']) : 'No minimum' ?><small><?= $r['category_ids'] ? 'Selected categories' : 'All categories' ?><?= $r['show_on_site'] ? ' · shown on site' : ' · hidden code' ?></small></td>
        <td class="r"><?= (int) $r['used_count'] ?><?= (int) $r['usage_limit'] > 0 ? ' / ' . (int) $r['usage_limit'] : '' ?></td>
        <td class="r"><b><?= money($p['revenue'] ?? 0) ?></b><small><?= (int) ($p['n'] ?? 0) ?> orders · <?= money($p['discount'] ?? 0) ?> given</small></td>
        <td class="nowrap"><?= $r['starts_at'] || $r['ends_at'] ? e(($r['starts_at'] ? dt($r['starts_at'], 'd M Y') : 'Now') . ' → ' . ($r['ends_at'] ? dt($r['ends_at'], 'd M Y') : 'No end')) : '<span class="muted">Always</span>' ?></td>
        <td><?= badge($state[0], $state[1]) ?></td>
        <td><div class="actions">
          <a class="btn btn-sm" href="coupons.php?edit=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm"><?= $r['active'] ? 'Disable' : 'Enable' ?></button></form>
          <form method="post" data-confirm="Delete coupon <?= e($r['code']) ?>? Past orders keep their discount."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash', 14) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="8" class="c muted" style="padding:40px">No coupons yet. Create one to offer a first-order discount or free shipping.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php layout_end();
