<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('settings');

$tab = in_array(get('tab'), ['rates', 'pincodes'], true) ? get('tab') : 'rates';

if (is_post()) {
    $action = (string) post('action');

    if ($action === 'rates') {
        Settings::set('shipping_fee', (string) max(0, (float) post('shipping_fee')));
        Settings::set('free_shipping_min', (string) max(0, (float) post('free_shipping_min')));
        Settings::set('cod_fee', (string) max(0, (float) post('cod_fee')));
        Settings::set('cod_max_order', (string) max(0, (float) post('cod_max_order')));
        $prefixes = array_values(array_unique(array_filter(array_map(fn($p) => preg_replace('/\D/', '', $p), explode(',', (string) post('blocked_pincode_prefixes'))), fn($p) => $p !== '' && strlen($p) <= 6)));
        Settings::set('blocked_pincode_prefixes', implode(',', $prefixes));
        save_settings(['cod_enabled', 'cod_free_shipping', 'international_enabled'], [], ['cod_enabled', 'cod_free_shipping', 'international_enabled']);
        audit('shipping_updated', 'settings', 'rates');
        flash('Shipping rates saved.');
        redirect('shipping.php?tab=rates');
    }
    if ($action === 'rule_save') {
        $id = (int) post('id');
        $from = (int) preg_replace('/\D/', '', (string) post('pin_from'));
        $to = (int) preg_replace('/\D/', '', (string) post('pin_to')) ?: $from;
        $label = mb_substr((string) post('label'), 0, 80);
        if ($label === '' || $from < 100000 || $from > 999999 || $to < 100000 || $to > 999999) {
            flash('Enter a name and 6-digit PIN codes for the start and end of the range.', 'error');
            redirect('shipping.php?tab=pincodes' . ($id ? '&edit=' . $id : ''));
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $data = ['label' => $label, 'pin_from' => $from, 'pin_to' => $to, 'serviceable' => isset($_POST['serviceable']) ? 1 : 0, 'cod' => isset($_POST['cod']) ? 1 : 0, 'eta_days' => mb_substr((string) post('eta_days'), 0, 20) ?: null];
        if ($id) {
            db_update('pincode_rules', $data, 'id = ?', [$id]);
            audit('pincode_rule_updated', 'pincode_rule', $id);
            flash('PIN-code rule saved.');
        } else {
            $id = db_insert('pincode_rules', $data);
            audit('pincode_rule_created', 'pincode_rule', $id);
            flash('PIN-code rule added.');
        }
        redirect('shipping.php?tab=pincodes');
    }
    if ($action === 'rule_delete') {
        dbq('DELETE FROM pincode_rules WHERE id = ?', [(int) post('id')]);
        audit('pincode_rule_deleted', 'pincode_rule', (int) post('id'));
        flash('PIN-code rule deleted.');
        redirect('shipping.php?tab=pincodes');
    }
    if ($action === 'clear_cache') {
        $n = dbq('DELETE FROM pincode_cache')->rowCount();
        audit('pincode_cache_cleared', 'settings', '', ['rows' => $n]);
        flash('Courier serviceability cache cleared (' . $n . ' PIN code' . ($n === 1 ? '' : 's') . ').');
        redirect('shipping.php?tab=pincodes');
    }
    redirect('shipping.php');
}

$srLive = Shiprocket::enabled();

layout_start('Shipping', 'shipping.php', [
    'subtitle' => 'Delivery charges, cash on delivery and where you deliver. Launch region: India only.',
    'actions' => '<a class="btn" href="integrations.php?tab=shipping">' . icon('truck', 16) . ' Shiprocket connection</a>',
]);
echo tabs(['rates' => 'Rates & COD', 'pincodes' => 'PIN-code rules'], $tab);

if ($tab === 'rates'):
    $fee = Settings::float('shipping_fee', 79);
    $free = Settings::float('free_shipping_min', 1999);
?>
<div class="grid g-3-2">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="rates">
    <div class="card-head"><div><h3>Delivery charges</h3><p>Shown at checkout before payment.</p></div></div>
    <div class="form-grid">
      <?= field('shipping_fee', 'Standard shipping fee', $fee, ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '1', 'min' => '0'], 'help' => 'Charged per order. 0 = always free.']) ?>
      <?= field('free_shipping_min', 'Free shipping above', $free, ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '1', 'min' => '0'], 'help' => 'Order value after discounts. 0 = no free-shipping offer.']) ?>
    </div>
    <div class="card-head mt"><div><h3>Cash on delivery</h3><p>COD orders cost more to deliver and are returned more often, so a fee and a limit are common.</p></div></div>
    <?= toggle_field('cod_enabled', 'Offer cash on delivery', Settings::bool('cod_enabled', true), 'Shoppers can pay the courier in cash when the parcel arrives.') ?>
    <div class="form-grid mt">
      <?= field('cod_fee', 'COD handling fee', Settings::float('cod_fee', 49), ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '1', 'min' => '0']]) ?>
      <?= field('cod_max_order', 'Maximum COD order value', Settings::float('cod_max_order', 0), ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '1', 'min' => '0'], 'help' => '0 = no limit.']) ?>
    </div>
    <?= toggle_field('cod_free_shipping', 'Free shipping also applies to COD orders', Settings::bool('cod_free_shipping'), 'When off, free shipping is a prepaid-only benefit.') ?>
    <div class="card-head mt"><div><h3>Delivery area</h3><p>Fine-tune individual regions in PIN-code rules.</p></div></div>
    <?= field('blocked_pincode_prefixes', 'Block PIN codes starting with', Settings::get('blocked_pincode_prefixes', ''), ['attrs' => ['class' => 'mono'], 'placeholder' => '744, 6825', 'help' => 'Comma-separated prefixes. Orders to these PIN codes are refused at checkout.']) ?>
    <div class="mt"><?= toggle_field('international_enabled', 'International shipping', Settings::bool('international_enabled'), 'Keep this off at launch. Enable only after courier and export setup, customs and tax handling, and payment configuration are confirmed.') ?></div>
    <div class="form-actions"><button class="btn btn-primary">Save shipping</button></div>
  </form>
  <div class="stack">
    <div class="card">
      <div class="card-head"><h3>What shoppers pay</h3></div>
      <ul class="list">
        <li><span>Prepaid order below <?= money($free) ?></span><b><?= $fee > 0 ? money($fee) : 'Free' ?></b></li>
        <li><span>Prepaid order of <?= money($free) ?> or more</span><b><?= $free > 0 ? 'Free' : ($fee > 0 ? money($fee) : 'Free') ?></b></li>
        <li><span>COD order</span><b><?= Settings::bool('cod_enabled', true) ? ($fee > 0 && !Settings::bool('cod_free_shipping') ? money($fee) . ' + ' : '') . money(Settings::float('cod_fee', 49)) . ' fee' : 'Not offered' ?></b></li>
      </ul>
    </div>
    <div class="note warn"><b>Provisional rates.</b> Confirm live Shiprocket pricing, weight slabs, COD and return fees before launch, and check that the free-shipping threshold leaves enough margin.</div>
    <div class="card">
      <div class="card-head"><h3>Courier</h3></div>
      <p style="margin:0"><span class="dot <?= $srLive ? 'ok' : 'warn' ?>"></span><?= $srLive ? 'Shiprocket is connected. Serviceability, labels and tracking are live.' : 'Shiprocket is not connected yet. Deliverability is decided by the PIN-code rules, and tracking details are entered by hand on each order.' ?></p>
    </div>
  </div>
</div>

<?php else:
    $editId = (int) get('edit');
    $rule = $editId ? db_row('SELECT * FROM pincode_rules WHERE id = ?', [$editId]) : null;
    $r0 = $rule ?: ['id' => 0, 'label' => '', 'pin_from' => '', 'pin_to' => '', 'serviceable' => 1, 'cod' => 1, 'eta_days' => ''];
    $rules = db_all('SELECT * FROM pincode_rules ORDER BY pin_from, pin_to');
    $testPin = preg_replace('/\D/', '', get('test'));
    $test = $testPin !== '' ? Pricing::checkPincode($testPin) : null;
    $cached = (int) db_val('SELECT COUNT(*) FROM pincode_cache');
?>
<?php if ($srLive): ?>
  <div class="note mb"><span class="dot ok"></span><b>Shiprocket is connected</b>, so live courier serviceability decides whether a PIN code can be delivered and overrides the rules below. Results are remembered for 24 hours (<?= $cached ?> cached).
    <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="clear_cache"><button class="link-btn">Clear cache</button></form></div>
<?php else: ?>
  <div class="note mb">All 6-digit Indian PIN codes are accepted unless a rule below says otherwise. Once Shiprocket is connected, live courier serviceability takes over and these rules become the fallback.</div>
<?php endif; ?>
<div class="grid g-2-1">
  <div class="card flush">
    <div class="card-head" style="padding-bottom:14px"><div><h3>Rules</h3><p>When ranges overlap, the narrowest range wins.</p></div></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Region</th><th>PIN range</th><th>Delivery</th><th>COD</th><th>Estimate</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rules as $r): ?>
        <tr>
          <td><b><?= e($r['label']) ?></b></td>
          <td class="mono nowrap"><?= (int) $r['pin_from'] ?><?= (int) $r['pin_to'] !== (int) $r['pin_from'] ? ' – ' . (int) $r['pin_to'] : '' ?></td>
          <td><?= $r['serviceable'] ? badge('Delivered', 'green') : badge('Not delivered', 'red') ?></td>
          <td><?= !$r['serviceable'] ? '<span class="muted">—</span>' : ($r['cod'] ? badge('Allowed', 'green') : badge('Prepaid only', 'amber')) ?></td>
          <td><?= $r['eta_days'] ? e($r['eta_days']) . ' days' : '<span class="muted">Default</span>' ?></td>
          <td><div class="actions">
            <a class="btn btn-sm" href="shipping.php?tab=pincodes&amp;edit=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a>
            <form method="post" data-confirm="Delete the rule for <?= e($r['label']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="rule_delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash', 14) ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; if (!$rules): ?>
        <tr><td colspan="6" class="c muted" style="padding:36px">No rules. Every valid PIN code is delivered with the default estimate.</td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="stack">
    <form method="post" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="rule_save"><input type="hidden" name="id" value="<?= (int) $r0['id'] ?>">
      <div class="card-head"><h3><?= $rule ? 'Edit rule' : 'Add a rule' ?></h3><?php if ($rule): ?><a class="btn btn-sm" href="shipping.php?tab=pincodes">Cancel</a><?php endif; ?></div>
      <?= field('label', 'Region name', $r0['label'], ['required' => true, 'placeholder' => 'North-East']) ?>
      <div class="form-grid mt">
        <?= field('pin_from', 'PIN from', $r0['pin_from'], ['required' => true, 'attrs' => ['inputmode' => 'numeric', 'maxlength' => 6, 'class' => 'mono'], 'placeholder' => '780000']) ?>
        <?= field('pin_to', 'PIN to', $r0['pin_to'], ['attrs' => ['inputmode' => 'numeric', 'maxlength' => 6, 'class' => 'mono'], 'placeholder' => '799999', 'help' => 'Leave empty for a single PIN.']) ?>
      </div>
      <div class="mt"><?= field('eta_days', 'Delivery estimate', $r0['eta_days'], ['suffix' => 'business days', 'placeholder' => '7–10', 'help' => 'Leave empty to use the store default.']) ?></div>
      <?= toggle_field('serviceable', 'We deliver here', (bool) $r0['serviceable']) ?>
      <?= toggle_field('cod', 'Cash on delivery allowed', (bool) $r0['cod']) ?>
      <div class="form-actions"><button class="btn btn-primary"><?= $rule ? 'Save rule' : 'Add rule' ?></button></div>
    </form>
    <div class="card">
      <div class="card-head"><div><h3>Test a PIN code</h3><p>See exactly what a shopper would be told.</p></div></div>
      <form method="get" class="row">
        <input type="hidden" name="tab" value="pincodes">
        <input type="text" name="test" value="<?= e($testPin) ?>" placeholder="110059" inputmode="numeric" maxlength="6" class="mono" style="width:140px" aria-label="PIN code">
        <button class="btn">Check</button>
      </form>
      <?php if ($test): ?>
        <div class="note mt" style="border-style:solid">
          <p style="margin:0 0 6px"><?= $test['serviceable'] ? badge('Deliverable', 'green') : badge('Not deliverable', 'red') ?> <?= $test['serviceable'] ? (!empty($test['cod']) ? badge('COD available', 'green') : badge('Prepaid only', 'amber')) : '' ?></p>
          <?= e((string) $test['message']) ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>
<?php layout_end();
