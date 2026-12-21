<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('settings');

$tab = in_array(get('tab'), ['store', 'tax', 'orders'], true) ? get('tab') : 'store';

const SETTINGS_STATES = ['Andaman and Nicobar Islands' => '35', 'Andhra Pradesh' => '37', 'Arunachal Pradesh' => '12', 'Assam' => '18', 'Bihar' => '10', 'Chandigarh' => '04', 'Chhattisgarh' => '22', 'Dadra and Nagar Haveli and Daman and Diu' => '26', 'Delhi' => '07', 'Goa' => '30', 'Gujarat' => '24', 'Haryana' => '06', 'Himachal Pradesh' => '02', 'Jammu and Kashmir' => '01', 'Jharkhand' => '20', 'Karnataka' => '29', 'Kerala' => '32', 'Ladakh' => '38', 'Lakshadweep' => '31', 'Madhya Pradesh' => '23', 'Maharashtra' => '27', 'Manipur' => '14', 'Meghalaya' => '17', 'Mizoram' => '15', 'Nagaland' => '13', 'Odisha' => '21', 'Puducherry' => '34', 'Punjab' => '03', 'Rajasthan' => '08', 'Sikkim' => '11', 'Tamil Nadu' => '33', 'Telangana' => '36', 'Tripura' => '16', 'Uttar Pradesh' => '09', 'Uttarakhand' => '05', 'West Bengal' => '19'];

if (is_post()) {
    $action = (string) post('action');

    if ($action === 'store') {
        $errors = [];
        $email = (string) post('store_email');
        $gstin = strtoupper(preg_replace('/\s+/', '', (string) post('gstin')));
        $phone = preg_replace('/\D/', '', (string) post('store_phone'));
        $wa = preg_replace('/\D/', '', (string) post('store_whatsapp'));
        if ((string) post('store_name') === '') { $errors[] = 'The store name is required.'; }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid support email.'; }
        if ($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)) { $errors[] = 'That GSTIN does not look right. It has 15 characters, such as 07BMSPD8073K1ZG.'; }
        if ($phone !== '' && strlen($phone) < 10) { $errors[] = 'Enter the support phone with at least 10 digits.'; }
        if ($wa !== '' && strlen($wa) < 10) { $errors[] = 'Enter the WhatsApp number with at least 10 digits.'; }
        $maps = (string) post('store_maps_url');
        if ($maps !== '' && !filter_var($maps, FILTER_VALIDATE_URL)) { $errors[] = 'The Google Maps link should start with https://.'; }
        if ($errors) {
            flash(implode(' ', $errors), 'error');
            redirect('settings.php?tab=store');
        }
        $state = isset(SETTINGS_STATES[post('store_state')]) ? (string) post('store_state') : 'Delhi';
        $_POST['gstin'] = $gstin;
        $_POST['store_state'] = $state;
        $_POST['store_state_code'] = SETTINGS_STATES[$state];
        save_settings(['store_name', 'legal_name', 'gstin', 'store_address', 'store_state', 'store_state_code', 'store_email', 'store_phone', 'store_whatsapp', 'store_maps_url', 'grievance_officer', 'support_hours']);
        audit('settings_updated', 'settings', 'store');
        flash('Store details saved.');
        redirect('settings.php?tab=store');
    }
    if ($action === 'tax') {
        $low = max(0, min(28, (float) post('gst_low_rate')));
        $high = max(0, min(28, (float) post('gst_high_rate')));
        Settings::set('gst_low_rate', (string) $low);
        Settings::set('gst_high_rate', (string) $high);
        Settings::set('gst_slab_threshold', (string) max(0, (float) post('gst_slab_threshold')));
        Settings::set('default_hsn', preg_replace('/\D/', '', (string) post('default_hsn')));
        $prefix = mb_substr(preg_replace('/[^A-Za-z0-9\/\-_]/', '', (string) post('invoice_prefix')), 0, 20);
        Settings::set('invoice_prefix', $prefix !== '' ? $prefix : 'SI/');
        $cn = mb_substr(preg_replace('/[^A-Za-z0-9\/\-_]/', '', (string) post('credit_note_prefix')), 0, 11);
        Settings::set('credit_note_prefix', $cn !== '' ? $cn : 'CN/');
        audit('settings_updated', 'settings', 'tax');
        flash('Tax and invoice settings saved.');
        redirect('settings.php?tab=tax');
    }
    if ($action === 'apply_slabs') {
        $low = Settings::float('gst_low_rate', 5);
        $high = Settings::float('gst_high_rate', 12);
        $threshold = Settings::float('gst_slab_threshold', 1000);
        $n = dbq('UPDATE products SET gst_rate = IF(price <= ?, ?, ?), updated_at = NOW()', [$threshold, $low, $high])->rowCount();
        audit('gst_slabs_applied', 'product', '', ['low' => $low, 'high' => $high, 'threshold' => $threshold, 'products' => $n]);
        flash('GST rates applied to all products: ' . $low . '% up to ' . money($threshold) . ', ' . $high . '% above. New orders use the updated rates.');
        redirect('settings.php?tab=tax');
    }
    if ($action === 'orders') {
        Settings::set('return_window_days', (string) max(0, min(60, (int) post('return_window_days'))));
        Settings::set('processing_days', mb_substr((string) post('processing_days'), 0, 12) ?: '1–2');
        Settings::set('delivery_days', mb_substr((string) post('delivery_days'), 0, 12) ?: '3–7');
        Settings::set('refund_days', mb_substr((string) post('refund_days'), 0, 12) ?: '5–7');
        Settings::set('low_stock_threshold', (string) max(0, min(500, (int) post('low_stock_threshold'))));
        audit('settings_updated', 'settings', 'orders');
        flash('Order settings saved.');
        redirect('settings.php?tab=orders');
    }
    redirect('settings.php');
}

layout_start('Settings', 'settings.php', [
    'subtitle' => 'Business details, tax and order defaults. Payment, email, courier and WhatsApp connections are in Integrations.',
    'actions' => '<a class="btn" href="integrations.php">' . icon('plug', 16) . ' Integrations</a>',
]);
echo tabs(['store' => 'Store', 'tax' => 'Tax & invoice', 'orders' => 'Orders & checkout'], $tab);

if ($tab === 'store'):
    $missing = array_filter(['Support email' => !Settings::get('store_email'), 'Support phone' => !Settings::get('store_phone'), 'WhatsApp number' => !Settings::get('store_whatsapp')]);
?>
<?php if ($missing): ?><div class="note warn mb">Still pending: <b><?= e(implode(', ', array_keys($missing))) ?></b>. Until these are added, policies and the contact page show "(to be updated)".</div><?php endif; ?>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="action" value="store">
  <div class="card-head"><div><h3>Business identity</h3><p>Printed on GST invoices, emails and the storefront footer.</p></div></div>
  <div class="form-grid">
    <?= field('store_name', 'Store / brand name', Settings::get('store_name', ''), ['required' => true]) ?>
    <?= field('legal_name', 'Legal business name', Settings::get('legal_name', ''), ['help' => 'The registered supplier name as on the GST certificate.']) ?>
    <?= field('gstin', 'GSTIN', Settings::get('gstin', ''), ['attrs' => ['class' => 'mono', 'maxlength' => 15, 'style' => 'text-transform:uppercase']]) ?>
    <?= select_field('store_state', 'State of registration', array_combine(array_keys(SETTINGS_STATES), array_map(fn($n, $c) => $n . ' (' . $c . ')', array_keys(SETTINGS_STATES), SETTINGS_STATES)), Settings::get('store_state', 'Delhi'), ['help' => 'Orders shipped within this state are invoiced with CGST + SGST; other states with IGST. State code ' . e((string) Settings::get('store_state_code', '07')) . '.']) ?>
    <?= textarea_field('store_address', 'Registered business address', Settings::get('store_address', ''), ['rows' => 3, 'class' => 'span-all']) ?>
  </div>
  <div class="card-head mt"><div><h3>Customer contact</h3><p>Shown on the contact page, in policies and in emails.</p></div></div>
  <div class="form-grid">
    <?= field('store_email', 'Support email', Settings::get('store_email', ''), ['type' => 'email', 'placeholder' => 'care@yourdomain.in', 'help' => 'New-order and enquiry notifications are also sent here.']) ?>
    <?= field('store_phone', 'Support phone', Settings::get('store_phone', ''), ['type' => 'tel', 'placeholder' => '98XXXXXXXX']) ?>
    <?= field('store_whatsapp', 'WhatsApp number', Settings::get('store_whatsapp', ''), ['type' => 'tel', 'placeholder' => '98XXXXXXXX', 'help' => 'Used by the floating WhatsApp button. 10 digits, or with country code.']) ?>
    <?= field('grievance_officer', 'Grievance officer', Settings::get('grievance_officer', ''), ['help' => 'Name shown in the privacy and returns policies. Defaults to the legal name.']) ?>
    <?= field('support_hours', 'Support hours', Settings::get('support_hours', 'Mon–Sat, 10 AM to 7 PM'), ['class' => 'span-all', 'help' => 'Shown in the footer next to the phone number.']) ?>
    <?= field('store_maps_url', 'Google Maps link', Settings::get('store_maps_url', ''), ['type' => 'url', 'class' => 'span-all', 'placeholder' => 'https://maps.app.goo.gl/…']) ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save store details</button></div>
</form>

<?php elseif ($tab === 'tax'):
    $low = Settings::float('gst_low_rate', 5);
    $high = Settings::float('gst_high_rate', 12);
    $threshold = Settings::float('gst_slab_threshold', 1000);
    $seq = (int) Settings::get('invoice_seq', 0);
    $prefix = (string) Settings::get('invoice_prefix', 'SI/');
    $cnPrefix = (string) Settings::get('credit_note_prefix', 'CN/');
    $cnSeq = (int) Settings::get('credit_note_seq', 0);
    $rates = db_all('SELECT gst_rate, COUNT(*) AS n FROM products GROUP BY gst_rate ORDER BY gst_rate');
    $mismatch = (int) db_val('SELECT COUNT(*) FROM products WHERE gst_rate <> IF(price <= ?, ?, ?)', [$threshold, $low, $high]);
    $noHsn = (int) db_val("SELECT COUNT(*) FROM products WHERE hsn IS NULL OR hsn = ''");
?>
<div class="note warn mb"><b>Confirm with your accountant.</b> The GSTIN, HSN codes and GST rates here are starting values, not tax advice, and have not been verified. Have them checked for each product, including inter-state sales, shipping charges and credit notes, before you rely on these invoices.</div>
<div class="grid g-3-2">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="tax">
    <div class="card-head"><div><h3>GST</h3><p>Prices on the store include GST. The tax inside each price is worked out at checkout and shown on the invoice.</p></div></div>
    <div class="form-grid c3">
      <?= field('gst_low_rate', 'Lower rate', $low, ['type' => 'number', 'suffix' => '%', 'attrs' => ['step' => '0.01', 'min' => '0', 'max' => '28']]) ?>
      <?= field('gst_slab_threshold', 'Applies up to selling price', $threshold, ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '1', 'min' => '0']]) ?>
      <?= field('gst_high_rate', 'Higher rate above that', $high, ['type' => 'number', 'suffix' => '%', 'attrs' => ['step' => '0.01', 'min' => '0', 'max' => '28']]) ?>
    </div>
    <div class="form-grid mt">
      <?= field('default_hsn', 'Default HSN code', Settings::get('default_hsn', '6104'), ['attrs' => ['class' => 'mono', 'maxlength' => 8], 'help' => 'Suggested for new products. Each product keeps its own HSN.']) ?>
    </div>
    <div class="card-head mt"><div><h3>Invoice numbering</h3><p>A tax invoice number is issued when an order is paid or placed as COD.</p></div></div>
    <div class="form-grid">
      <?= field('invoice_prefix', 'Invoice prefix', $prefix, ['attrs' => ['class' => 'mono', 'maxlength' => 20], 'help' => 'Usually includes the financial year, for example <code>SI/26-27/</code>. Update it every 1 April.']) ?>
      <?= field('invoice_seq_ro', 'Last number issued', str_pad((string) $seq, 5, '0', STR_PAD_LEFT), ['attrs' => ['disabled' => 'disabled', 'class' => 'mono'], 'help' => 'Read-only so the series stays continuous. Next invoice: <code>' . e($prefix . str_pad((string) ($seq + 1), 5, '0', STR_PAD_LEFT)) . '</code>']) ?>
      <?= field('credit_note_prefix', 'Credit note prefix', $cnPrefix, ['attrs' => ['class' => 'mono', 'maxlength' => 11], 'help' => 'Credit notes have their own series. Update it every 1 April too.']) ?>
      <?= field('credit_note_seq_ro', 'Last credit note issued', str_pad((string) $cnSeq, 5, '0', STR_PAD_LEFT), ['attrs' => ['disabled' => 'disabled', 'class' => 'mono'], 'help' => 'Issued when a refund on an invoiced order is recorded. Next: <code>' . e($cnPrefix . str_pad((string) ($cnSeq + 1), 5, '0', STR_PAD_LEFT)) . '</code>']) ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save tax settings</button></div>
  </form>
  <div class="stack">
    <div class="card">
      <div class="card-head"><h3>How tax is shown</h3></div>
      <ul class="list">
        <li><span>Prices are GST-inclusive everywhere on the store.</span></li>
        <li><span>Delivery within <?= e((string) Settings::get('store_state', 'Delhi')) ?>: invoice shows CGST + SGST.</span></li>
        <li><span>Delivery to any other state: invoice shows IGST.</span></li>
        <li><span>Each invoice lists HSN, taxable value and tax per item.</span></li>
      </ul>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Rates on your products</h3><p><?= $mismatch ? $mismatch . ' product' . ($mismatch === 1 ? ' differs' : 's differ') . ' from the slab rule above.' : 'All products follow the slab rule above.' ?></p></div></div>
      <ul class="list">
        <?php foreach ($rates as $r): ?>
          <li><span>GST <?= e(rtrim(rtrim((string) $r['gst_rate'], '0'), '.')) ?>%</span><b><?= (int) $r['n'] ?> product<?= (int) $r['n'] === 1 ? '' : 's' ?></b></li>
        <?php endforeach; if (!$rates): ?><li class="muted">No products yet.</li><?php endif; ?>
        <?php if ($noHsn): ?><li><span style="color:var(--amber)">Products without an HSN code</span><b><?= $noHsn ?></b></li><?php endif; ?>
      </ul>
      <form method="post" class="mt" data-confirm="Set the GST rate on every product from the slab rule? Rates you changed by hand on individual products will be overwritten.">
        <?= csrf_field() ?><input type="hidden" name="action" value="apply_slabs">
        <button class="btn"><?= icon('refresh', 16) ?> Apply slab rates to all products</button>
        <small class="help">Uses the saved values: <?= e((string) $low) ?>% up to <?= money($threshold) ?>, <?= e((string) $high) ?>% above. Save changes on the left first.</small>
      </form>
    </div>
  </div>
</div>

<?php else: ?>
<form method="post" class="card" style="max-width:860px">
  <?= csrf_field() ?><input type="hidden" name="action" value="orders">
  <div class="card-head"><div><h3>Promises shown to shoppers</h3><p>Used on product pages, at checkout, in emails, in the policies and by the AI assistant.</p></div></div>
  <div class="form-grid c3">
    <?= field('processing_days', 'Processing time', Settings::get('processing_days', '1–2'), ['suffix' => 'business days', 'help' => 'From order to dispatch, for example 1–2.']) ?>
    <?= field('delivery_days', 'Delivery estimate', Settings::get('delivery_days', '3–7'), ['suffix' => 'business days', 'help' => 'After dispatch. An estimate, not a guarantee.']) ?>
    <?= field('return_window_days', 'Return / exchange window', Settings::get('return_window_days', '7'), ['type' => 'number', 'suffix' => 'days', 'attrs' => ['min' => '0', 'max' => '60'], 'help' => 'Counted from the delivery date. Customers can request a return online until the end of the last day.']) ?>
    <?= field('refund_days', 'Refund started within', Settings::get('refund_days', '5–7'), ['suffix' => 'business days', 'help' => 'After the returned item is received and checked.']) ?>
  </div>
  <div class="card-head mt"><div><h3>Inventory alerts</h3><p>Controls the low-stock badge in the menu and on the dashboard.</p></div></div>
  <div class="form-grid c3">
    <?= field('low_stock_threshold', 'Low-stock level', Settings::get('low_stock_threshold', '5'), ['type' => 'number', 'suffix' => 'units or fewer', 'attrs' => ['min' => '0', 'max' => '500']]) ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save order settings</button><span class="muted">Shipping fees and cash on delivery are in <a href="shipping.php">Shipping</a>; guest checkout is in <a href="features.php">Features</a>.</span></div>
</form>
<?php endif; ?>
<?php layout_end();
