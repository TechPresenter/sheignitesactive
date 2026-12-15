<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('system');

$tab = in_array(get('tab'), ['payments', 'email', 'shipping', 'whatsapp', 'ai'], true) ? get('tab') : 'payments';
$appUrl = rtrim((string) cfg('app.url'), '/');

const INTEGRATION_SECRETS = ['pay_cashfree_secret', 'pay_razorpay_secret', 'pay_razorpay_webhook', 'smtp_password', 'shiprocket_password', 'snapkio_api_key', 'openai_api_key'];

if (is_post()) {
    $action = (string) post('action');
    $back = 'integrations.php?tab=' . $tab;

    // "Remove saved value" ticks: wipe those secrets and keep save_settings from touching them
    if (str_starts_with($action, 'save_')) {
        foreach ((array) ($_POST['clear_secret'] ?? []) as $k) {
            if (in_array($k, INTEGRATION_SECRETS, true)) {
                Settings::set($k, '');
                unset($_POST[$k]);
                audit('integration_secret_removed', 'integration', $k);
            }
        }
    }

    /* ---------------- Save ---------------- */
    if ($action === 'save_payments') {
        $_POST['pay_default'] = post('pay_default') === 'razorpay' ? 'razorpay' : 'cashfree';
        $_POST['pay_cashfree_mode'] = post('pay_cashfree_mode') === 'production' ? 'production' : 'sandbox';
        save_settings(['pay_default', 'cashfree_enabled', 'pay_cashfree_mode', 'pay_cashfree_app_id', 'pay_cashfree_secret', 'razorpay_enabled', 'pay_razorpay_key_id', 'pay_razorpay_secret', 'pay_razorpay_webhook'], INTEGRATION_SECRETS, ['cashfree_enabled', 'razorpay_enabled']);
        Settings::set('default_gateway', (string) $_POST['pay_default']);
        audit('integration_updated', 'integration', 'payments', ['default' => $_POST['pay_default'], 'cashfree_mode' => $_POST['pay_cashfree_mode']]);
        flash('Payment gateway settings saved.');
        redirect($back);
    }
    if ($action === 'save_email') {
        $_POST['smtp_encryption'] = in_array(post('smtp_encryption'), ['tls', 'ssl', 'none'], true) ? post('smtp_encryption') : 'tls';
        $_POST['smtp_port'] = (string) max(1, min(65535, (int) post('smtp_port') ?: 587));
        foreach (['smtp_from_email', 'smtp_reply_to'] as $k) {
            if ((string) post($k) !== '' && !filter_var((string) post($k), FILTER_VALIDATE_EMAIL)) {
                flash('Enter valid email addresses for the "from" and "reply-to" fields.', 'error');
                redirect($back);
            }
        }
        save_settings(['smtp_enabled', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password', 'smtp_from_email', 'smtp_from_name', 'smtp_reply_to'], INTEGRATION_SECRETS, ['smtp_enabled']);
        audit('integration_updated', 'integration', 'email', ['host' => post('smtp_host'), 'enabled' => isset($_POST['smtp_enabled'])]);
        flash('Email settings saved.');
        redirect($back);
    }
    if ($action === 'save_shipping') {
        $_POST['shiprocket_pickup_pincode'] = preg_replace('/\D/', '', (string) post('shiprocket_pickup_pincode'));
        foreach (['shiprocket_length', 'shiprocket_breadth', 'shiprocket_height'] as $k) {
            $_POST[$k] = (string) max(1, (float) post($k));
        }
        save_settings(['shiprocket_enabled', 'shiprocket_email', 'shiprocket_password', 'shiprocket_pickup_location', 'shiprocket_pickup_pincode', 'shiprocket_length', 'shiprocket_breadth', 'shiprocket_height'], INTEGRATION_SECRETS, ['shiprocket_enabled']);
        // Credentials may have changed: drop the cached login token and cached serviceability
        Settings::set('shiprocket_token', '');
        Settings::set('shiprocket_token_at', '0');
        dbq('DELETE FROM pincode_cache');
        audit('integration_updated', 'integration', 'shiprocket', ['enabled' => isset($_POST['shiprocket_enabled'])]);
        flash('Shiprocket settings saved.');
        redirect($back);
    }
    if ($action === 'regen_webhook_token') {
        Settings::set('shiprocket_webhook_token', random_token(16));
        audit('integration_updated', 'integration', 'shiprocket_webhook_token');
        flash('New webhook token generated. Update it in Shiprocket → Settings → API → Webhooks.');
        redirect($back);
    }
    if ($action === 'save_whatsapp') {
        $_POST['snapkio_language'] = preg_replace('/[^A-Za-z_]/', '', (string) post('snapkio_language')) ?: 'en';
        save_settings(['snapkio_enabled', 'snapkio_api_key', 'snapkio_phone_number_id', 'snapkio_language'], INTEGRATION_SECRETS, ['snapkio_enabled']);
        audit('integration_updated', 'integration', 'snapkio', ['enabled' => isset($_POST['snapkio_enabled'])]);
        flash('Snapkio WhatsApp settings saved.');
        redirect($back);
    }
    if ($action === 'save_ai') {
        $_POST['openai_model'] = preg_replace('/[^A-Za-z0-9._:\-]/', '', (string) post('openai_model')) ?: 'gpt-4o-mini';
        $url = rtrim((string) post('openai_base_url'), '/');
        if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !str_starts_with($url, 'https://'))) {
            flash('The API base URL must start with https://.', 'error');
            redirect($back);
        }
        $_POST['openai_base_url'] = $url ?: 'https://api.openai.com/v1';
        save_settings(['openai_api_key', 'openai_model', 'openai_base_url'], INTEGRATION_SECRETS);
        audit('integration_updated', 'integration', 'openai', ['model' => $_POST['openai_model']]);
        flash('AI settings saved.');
        redirect($back);
    }

    /* ---------------- Tests ---------------- */
    try {
        if ($action === 'test_cashfree') {
            if ((string) cfg('payments.cashfree.app_id') === '' || (string) cfg('payments.cashfree.secret_key') === '') {
                throw new RuntimeException('Save the App ID and Secret key first.');
            }
            $api = cfg('payments.cashfree.mode') === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
            $res = Http::request('GET', $api . '/orders/SI-CONNECTION-TEST', ['x-client-id: ' . cfg('payments.cashfree.app_id'), 'x-client-secret: ' . cfg('payments.cashfree.secret_key'), 'x-api-version: 2023-08-01'], null, 20);
            if (in_array($res['status'], [401, 403], true)) {
                throw new RuntimeException('Cashfree rejected the credentials (' . ($res['data']['message'] ?? 'HTTP ' . $res['status']) . '). Check the App ID, Secret key and mode.');
            }
            flash('Cashfree accepted the credentials in ' . e((string) cfg('payments.cashfree.mode')) . ' mode.');
        } elseif ($action === 'test_razorpay') {
            if ((string) cfg('payments.razorpay.key_id') === '' || (string) cfg('payments.razorpay.key_secret') === '') {
                throw new RuntimeException('Save the Key ID and Key secret first.');
            }
            $res = Http::request('GET', 'https://api.razorpay.com/v1/payments?count=1', ['Authorization: Basic ' . base64_encode(cfg('payments.razorpay.key_id') . ':' . cfg('payments.razorpay.key_secret'))], null, 20);
            if ($res['status'] !== 200) {
                throw new RuntimeException('Razorpay rejected the credentials (' . ($res['data']['error']['description'] ?? 'HTTP ' . $res['status']) . ').');
            }
            flash('Razorpay accepted the credentials' . (str_starts_with((string) cfg('payments.razorpay.key_id'), 'rzp_test') ? ' (test mode key).' : ' (live key).'));
        } elseif ($action === 'test_email') {
            $to = (string) post('test_to');
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid address to send the test to.');
            }
            Mailer::sendNow($to, 'SHE IGNITES test email', Mailer::layout('Test email', '<h2 style="margin:0 0 8px">It works.</h2><p>Your store can send email through ' . e((string) cfg('mail.host')) . '. Order confirmations and campaigns will be delivered from this address.</p>'));
            audit('integration_tested', 'integration', 'email', ['to' => $to]);
            flash('Test email sent to ' . e($to) . '. Check the inbox and the spam folder.');
        } elseif ($action === 'test_shiprocket') {
            if (!Settings::get('shiprocket_email') || !Settings::get('shiprocket_password')) {
                throw new RuntimeException('Save the Shiprocket API user email and password first.');
            }
            Shiprocket::token(true);
            flash('Shiprocket login succeeded. A fresh access token is stored.');
        } elseif ($action === 'test_snapkio') {
            if (!Settings::get('snapkio_api_key')) {
                throw new RuntimeException('Save the Snapkio API key first.');
            }
            $n = count(Snapkio::templates());
            flash('Snapkio accepted the API key. ' . $n . ' message template' . ($n === 1 ? '' : 's') . ' found in the workspace.');
        } elseif ($action === 'test_openai') {
            $key = (string) Settings::get('openai_api_key', '');
            if ($key === '') {
                throw new RuntimeException('Save an API key first.');
            }
            $model = (string) Settings::get('openai_model', 'gpt-4o-mini');
            $res = Http::request('POST', rtrim((string) Settings::get('openai_base_url', 'https://api.openai.com/v1'), '/') . '/chat/completions', ['Authorization: Bearer ' . $key],
                ['model' => $model, 'messages' => [['role' => 'user', 'content' => 'Reply with the single word: ready']], 'max_completion_tokens' => 64], 40);
            if ($res['status'] !== 200) {
                throw new RuntimeException('OpenAI returned an error: ' . ($res['data']['error']['message'] ?? 'HTTP ' . $res['status']));
            }
            flash('OpenAI responded using ' . e($model) . ' (' . (int) ($res['data']['usage']['total_tokens'] ?? 0) . ' tokens). The assistant is ready' . (Settings::bool('chat_enabled') ? '.' : ' — switch it on in <a href="chatbot.php">AI assistant</a>.'));
        }
    } catch (Throwable $ex) {
        flash('Test failed: ' . e($ex->getMessage()), 'error');
    }
    redirect($back);
}

/** Masked text input for a stored secret. Leaving it untouched keeps the saved value. */
$secret = function (string $key, string $label, string $help = ''): string {
    $has = (string) Settings::get($key, '') !== '';
    return field($key, $label, mask_secret((string) Settings::get($key, '')), [
        'attrs' => ['autocomplete' => 'off', 'spellcheck' => 'false', 'class' => 'mono', 'data-secret' => '1'],
        'placeholder' => 'Not set',
        'help' => ($has ? 'Saved. Type a new value to replace it.' : 'Not saved yet.') . ($help ? ' ' . $help : ''),
    ]) . ($has ? '<label class="check" style="margin-top:6px;font-size:12.5px"><input type="checkbox" name="clear_secret[]" value="' . e($key) . '"> Remove the saved value</label>' : '');
};
$copyRow = fn(string $label, string $url): string => '<dt>' . e($label) . '</dt><dd><span class="mono">' . e($url) . '</span> <button type="button" class="link-btn" data-copy="' . e($url) . '" aria-label="Copy">' . icon('copy', 14) . '</button></dd>';
$status = fn(bool $ok, string $on, string $off): string => '<span class="badge badge-' . ($ok ? 'green' : 'grey') . '"><span class="dot ' . ($ok ? 'ok' : 'off') . '"></span>' . e($ok ? $on : $off) . '</span>';
$testForm = fn(string $action, string $label): string => '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="' . e($action) . '"><button class="btn btn-sm">' . icon('refresh', 14) . ' ' . e($label) . '</button></form>';

$live = [
    'payments' => Cashfree::enabled() || Razorpay::enabled(),
    'email'    => (bool) cfg('mail.enabled') && (string) cfg('mail.host') !== '',
    'shipping' => Shiprocket::enabled(),
    'whatsapp' => Snapkio::enabled(),
    'ai'       => (string) Settings::get('openai_api_key', '') !== '',
];
$dot = fn(string $k): string => '<span class="dot ' . ($live[$k] ? 'ok' : 'off') . '"></span>';

layout_start('Integrations', 'integrations.php', [
    'subtitle' => 'Connect payments, email, courier, WhatsApp and AI. Secret keys are stored on the server and never shown in full.',
]);
echo tabs([
    'payments' => $dot('payments') . 'Payments', 'email' => $dot('email') . 'Email', 'shipping' => $dot('shipping') . 'Shipping',
    'whatsapp' => $dot('whatsapp') . 'WhatsApp', 'ai' => $dot('ai') . 'AI',
], $tab);

if ($tab === 'payments'):
    $cfOk = Cashfree::enabled();
    $rzOk = Razorpay::enabled();
?>
<?php if (!$cfOk && !$rzOk): ?><div class="note warn mb">No payment gateway is connected, so the store can only take cash-on-delivery orders. Add the keys for at least one gateway below.</div><?php endif; ?>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="save_payments">
  <div class="card">
    <div class="card-head"><div><h3>Default gateway</h3><p>Used first at checkout. If it is unavailable, the other one is offered automatically.</p></div></div>
    <div class="form-grid"><?= select_field('pay_default', 'Preferred gateway', ['cashfree' => 'Cashfree Payments', 'razorpay' => 'Razorpay'], (string) cfg('payments.default', 'cashfree')) ?></div>
  </div>
  <div class="grid g2 mt">
    <div class="card">
      <div class="card-head"><div class="integration"><span class="logo">CF</span><div><h3>Cashfree Payments</h3><p>UPI, cards, net banking and wallets.</p></div></div><?= $status($cfOk, 'Connected', 'Not connected') ?></div>
      <?= toggle_field('cashfree_enabled', 'Enable Cashfree', (bool) cfg('payments.cashfree.enabled')) ?>
      <div class="form-grid mt">
        <?= select_field('pay_cashfree_mode', 'Mode', ['sandbox' => 'Sandbox (testing)', 'production' => 'Production (live payments)'], (string) cfg('payments.cashfree.mode', 'sandbox'), ['class' => 'span-all', 'help' => 'Sandbox and production use different keys.']) ?>
        <?= field('pay_cashfree_app_id', 'App ID', Settings::get('pay_cashfree_app_id', ''), ['class' => 'span-all', 'attrs' => ['class' => 'mono', 'autocomplete' => 'off']]) ?>
        <div class="span-all"><?= $secret('pay_cashfree_secret', 'Secret key') ?></div>
      </div>
      <dl class="dl mt"><?= $copyRow('Webhook URL', $appUrl . '/api/payments/cashfree/webhook') ?></dl>
      <small class="help">Add this in Cashfree → Developers → Webhooks so payments are confirmed even if the shopper closes the page.</small>
    </div>
    <div class="card">
      <div class="card-head"><div class="integration"><span class="logo">RZ</span><div><h3>Razorpay</h3><p>Alternative gateway and checkout popup.</p></div></div><?= $status($rzOk, 'Connected', 'Not connected') ?></div>
      <?= toggle_field('razorpay_enabled', 'Enable Razorpay', (bool) cfg('payments.razorpay.enabled')) ?>
      <div class="form-grid mt">
        <?= field('pay_razorpay_key_id', 'Key ID', Settings::get('pay_razorpay_key_id', ''), ['class' => 'span-all', 'attrs' => ['class' => 'mono', 'autocomplete' => 'off'], 'placeholder' => 'rzp_test_… or rzp_live_…']) ?>
        <div class="span-all"><?= $secret('pay_razorpay_secret', 'Key secret') ?></div>
        <div class="span-all"><?= $secret('pay_razorpay_webhook', 'Webhook secret', 'The secret you choose when creating the webhook in Razorpay.') ?></div>
      </div>
      <dl class="dl mt"><?= $copyRow('Webhook URL', $appUrl . '/api/payments/razorpay/webhook') ?></dl>
      <small class="help">Add in Razorpay → Settings → Webhooks with events <code>payment.captured</code> and <code>payment.failed</code>.</small>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary">Save payment settings</button></div>
</form>
<div class="card">
  <div class="card-head"><div><h3>Test the saved credentials</h3><p>Makes a read-only request to the gateway. No payment is created.</p></div><div class="row"><?= $testForm('test_cashfree', 'Test Cashfree') ?><?= $testForm('test_razorpay', 'Test Razorpay') ?></div></div>
</div>

<?php elseif ($tab === 'email'):
    $held = (int) db_val("SELECT COUNT(*) FROM email_queue WHERE status IN ('pending','retry')");
?>
<?php if (!$live['email']): ?><div class="note warn mb">Email sending is off. <?= $held ?> message<?= $held === 1 ? ' is' : 's are' ?> waiting in the <a href="emails.php">queue</a> and will be delivered once SMTP is enabled.</div><?php endif; ?>
<div class="grid g-3-2">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_email">
    <div class="card-head"><div class="integration"><span class="logo"><?= icon('mail', 20) ?></span><div><h3>SMTP mail server</h3><p>Order confirmations, shipping updates, automations and campaigns are sent through this mailbox.</p></div></div><?= $status($live['email'], 'Sending', 'Off') ?></div>
    <?= toggle_field('smtp_enabled', 'Send emails', (bool) cfg('mail.enabled'), 'When off, emails are queued and held, never lost.') ?>
    <div class="form-grid c4 mt">
      <?= field('smtp_host', 'SMTP host', Settings::get('smtp_host', (string) cfg('mail.host')), ['class' => 'span2', 'attrs' => ['class' => 'mono'], 'placeholder' => 'smtp.hostinger.com']) ?>
      <?= field('smtp_port', 'Port', Settings::get('smtp_port', (string) cfg('mail.port', 587)), ['type' => 'number']) ?>
      <?= select_field('smtp_encryption', 'Encryption', ['tls' => 'STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => 'None'], Settings::get('smtp_encryption', (string) cfg('mail.encryption', 'tls'))) ?>
      <?= field('smtp_username', 'Username', Settings::get('smtp_username', ''), ['class' => 'span2', 'attrs' => ['autocomplete' => 'off'], 'placeholder' => 'orders@yourdomain.in']) ?>
      <div class="span2"><?= $secret('smtp_password', 'Password') ?></div>
      <?= field('smtp_from_email', 'From address', Settings::get('smtp_from_email', ''), ['type' => 'email', 'class' => 'span2', 'placeholder' => 'orders@yourdomain.in', 'help' => 'Should be a mailbox on your own domain.']) ?>
      <?= field('smtp_from_name', 'From name', Settings::get('smtp_from_name', (string) cfg('mail.from_name', 'SHE IGNITES')), ['class' => 'span2']) ?>
      <?= field('smtp_reply_to', 'Reply-to address', Settings::get('smtp_reply_to', ''), ['type' => 'email', 'class' => 'span2', 'help' => 'Optional. Where customer replies go.']) ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save email settings</button></div>
  </form>
  <div class="stack">
    <form method="post" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="test_email">
      <div class="card-head"><div><h3>Send a test email</h3><p>Uses the saved settings and reports the mail server's exact reply if it fails.</p></div></div>
      <?= field('test_to', 'Send to', $me['email'], ['type' => 'email', 'required' => true]) ?>
      <div class="form-actions"><button class="btn"><?= icon('send', 16) ?> Send test email</button></div>
    </form>
    <div class="card">
      <div class="card-head"><h3>Deliverability tips</h3></div>
      <ul class="list">
        <li><span>Use a mailbox on your own domain rather than Gmail.</span></li>
        <li><span>Ask your host to set up SPF and DKIM records for the domain.</span></li>
        <li><span>Schedule <code>cron/run.php</code> every 5 minutes so the queue keeps moving.</span></li>
        <li><span>Failed messages are retried up to <?= (int) cfg('mail.max_attempts', 5) ?> times. See the <a href="emails.php">email log</a>.</span></li>
      </ul>
    </div>
  </div>
</div>

<?php elseif ($tab === 'shipping'): ?>
<div class="grid g-3-2">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_shipping">
    <div class="card-head"><div class="integration"><span class="logo"><?= icon('truck', 20) ?></span><div><h3>Shiprocket</h3><p>Live PIN-code serviceability, shipment creation, AWB, pickup, labels and tracking.</p></div></div><?= $status($live['shipping'], 'Connected', 'Not connected') ?></div>
    <?= toggle_field('shiprocket_enabled', 'Enable Shiprocket', Settings::bool('shiprocket_enabled')) ?>
    <div class="form-grid mt">
      <?= field('shiprocket_email', 'API user email', Settings::get('shiprocket_email', ''), ['type' => 'email', 'attrs' => ['autocomplete' => 'off'], 'help' => 'Create an API user in Shiprocket → Settings → API → Configure. This is different from your login.']) ?>
      <div><?= $secret('shiprocket_password', 'API user password') ?></div>
      <?= field('shiprocket_pickup_location', 'Pickup location name', Settings::get('shiprocket_pickup_location', 'Primary'), ['help' => 'Exactly as named in Shiprocket → Settings → Pickup addresses.']) ?>
      <?= field('shiprocket_pickup_pincode', 'Pickup PIN code', Settings::get('shiprocket_pickup_pincode', '110059'), ['attrs' => ['class' => 'mono', 'maxlength' => 6, 'inputmode' => 'numeric']]) ?>
    </div>
    <div class="card-head mt"><div><h3>Default parcel size</h3><p>Sent with each shipment. Weight comes from the products in the order.</p></div></div>
    <div class="form-grid c3">
      <?= field('shiprocket_length', 'Length', Settings::get('shiprocket_length', '30'), ['type' => 'number', 'suffix' => 'cm', 'attrs' => ['step' => '0.5', 'min' => '1']]) ?>
      <?= field('shiprocket_breadth', 'Breadth', Settings::get('shiprocket_breadth', '25'), ['type' => 'number', 'suffix' => 'cm', 'attrs' => ['step' => '0.5', 'min' => '1']]) ?>
      <?= field('shiprocket_height', 'Height', Settings::get('shiprocket_height', '5'), ['type' => 'number', 'suffix' => 'cm', 'attrs' => ['step' => '0.5', 'min' => '1']]) ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save Shiprocket settings</button></div>
  </form>
  <div class="stack">
    <div class="card">
      <div class="card-head"><div><h3>Test connection</h3><p>Signs in to Shiprocket with the saved API user.</p></div><?= $testForm('test_shiprocket', 'Test login') ?></div>
      <p class="muted" style="margin:0;font-size:12.5px">Access token last refreshed: <b><?= (int) Settings::get('shiprocket_token_at', 0) > 0 ? e(ago(date('Y-m-d H:i:s', (int) Settings::get('shiprocket_token_at')))) : 'never' ?></b></p>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Tracking webhook</h3><p>Lets Shiprocket mark orders shipped and delivered automatically.</p></div></div>
      <dl class="dl">
        <?= $copyRow('URL', $appUrl . '/api/shipping/shiprocket/webhook') ?>
        <?= $copyRow('Token', (string) Settings::get('shiprocket_webhook_token', '')) ?>
      </dl>
      <small class="help">In Shiprocket → Settings → API → Webhooks, paste the URL and put the token in the <code>x-api-key</code> field.</small>
      <form method="post" class="mt" data-confirm="Generate a new token? The old one stops working until you update it in Shiprocket."><?= csrf_field() ?><input type="hidden" name="action" value="regen_webhook_token"><button class="btn btn-sm"><?= icon('refresh', 14) ?> Regenerate token</button></form>
    </div>
  </div>
</div>

<?php elseif ($tab === 'whatsapp'): ?>
<div class="grid g-3-2">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_whatsapp">
    <div class="card-head"><div class="integration"><span class="logo"><?= icon('whatsapp', 20) ?></span><div><h3>Snapkio WhatsApp</h3><p>Order updates, cart reminders and campaigns on the official WhatsApp Business API.</p></div></div><?= $status($live['whatsapp'], 'Connected', 'Not connected') ?></div>
    <?= toggle_field('snapkio_enabled', 'Enable WhatsApp sending', Settings::bool('snapkio_enabled')) ?>
    <div class="form-grid mt">
      <div class="span-all"><?= $secret('snapkio_api_key', 'API key', 'Starts with <code>sk_live_</code>. Needs the <code>inbox.reply</code> and <code>templates.view</code> scopes; add <code>contacts.create</code> for contact sync.') ?></div>
      <?= field('snapkio_phone_number_id', 'Sending number ID', Settings::get('snapkio_phone_number_id', ''), ['attrs' => ['class' => 'mono', 'autocomplete' => 'off'], 'placeholder' => '0193a4f2-5d2e-7a10-…', 'help' => 'The ID of your connected WhatsApp number in Snapkio (a UUID, not the phone number).']) ?>
      <?= field('snapkio_language', 'Default template language', Settings::get('snapkio_language', 'en'), ['placeholder' => 'en', 'help' => 'Language code of your approved templates, for example <code>en</code> or <code>hi</code>.']) ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save WhatsApp settings</button><a class="btn" href="https://snapkio.com/app/developer" target="_blank" rel="noopener"><?= icon('external', 16) ?> Get keys in Snapkio</a></div>
  </form>
  <div class="stack">
    <div class="card">
      <div class="card-head"><div><h3>Test connection</h3><p>Reads your approved templates with the saved key.</p></div><?= $testForm('test_snapkio', 'Test API key') ?></div>
    </div>
    <div class="card">
      <div class="card-head"><h3>Setting up</h3></div>
      <ul class="list">
        <li><span>1. Connect your WhatsApp Business number in Snapkio.</span></li>
        <li><span>2. Create an API key under Developer → API keys.</span></li>
        <li><span>3. Get templates such as <code>order_confirmation</code> and <code>order_shipped</code> approved.</span></li>
        <li><span>4. Switch on the matching flows in <a href="automations.php">Automations</a>.</span></li>
        <li><span>5. Send campaigns from <a href="whatsapp.php">WhatsApp</a>.</span></li>
      </ul>
      <small class="help">Test keys (<code>sk_test_</code>) are read-only and cannot send messages.</small>
    </div>
  </div>
</div>

<?php else: ?>
<div class="grid g-3-2">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_ai">
    <div class="card-head"><div class="integration"><span class="logo"><?= icon('spark', 20) ?></span><div><h3>OpenAI</h3><p>Powers the AI shopping assistant on the storefront.</p></div></div><?= $status($live['ai'], 'Key saved', 'No key') ?></div>
    <div class="form-grid">
      <div class="span-all"><?= $secret('openai_api_key', 'API key', 'Create one at platform.openai.com → API keys. Usage is billed to your OpenAI account.') ?></div>
      <label class="field"><span>Model</span>
        <input type="text" name="openai_model" value="<?= e((string) Settings::get('openai_model', 'gpt-4o-mini')) ?>" list="aiModels" class="mono">
        <datalist id="aiModels"><?php foreach (['gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini', 'gpt-4.1', 'gpt-5-mini', 'gpt-5'] as $m): ?><option value="<?= $m ?>"></option><?php endforeach; ?></datalist>
        <small class="help">Must support tool calling. Mini models are the best value for store chat.</small></label>
      <?= field('openai_base_url', 'API base URL', Settings::get('openai_base_url', 'https://api.openai.com/v1'), ['type' => 'url', 'attrs' => ['class' => 'mono'], 'help' => 'Leave as is unless you use an OpenAI-compatible provider.']) ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save AI settings</button><a class="btn" href="chatbot.php"><?= icon('spark', 16) ?> Assistant settings</a></div>
  </form>
  <div class="stack">
    <div class="card">
      <div class="card-head"><div><h3>Test connection</h3><p>Sends one short message to the model with the saved key.</p></div><?= $testForm('test_openai', 'Test OpenAI') ?></div>
      <p style="margin:0"><span class="dot <?= ChatBot::enabled() ? 'ok' : 'off' ?>"></span><?= ChatBot::enabled() ? 'The assistant is live on the storefront.' : ($live['ai'] ? 'Key saved. The assistant is switched off — turn it on in <a href="chatbot.php">AI assistant</a>.' : 'The assistant stays hidden until a key is saved.') ?></p>
    </div>
    <div class="note">The key is used only on the server. Shoppers' messages, the relevant product and policy details, and order status (after verification) are sent to OpenAI to produce each reply.</div>
  </div>
</div>
<?php endif; ?>
<script>
/* Clear a masked secret when the field is focused so a new value can be typed or pasted cleanly */
document.querySelectorAll('input[data-secret]').forEach(function (i) {
  var masked = i.value;
  i.addEventListener('focus', function () { if (i.value === masked && masked.indexOf('•') !== -1) i.value = ''; });
  i.addEventListener('blur', function () { if (i.value === '') i.value = masked; });
});
</script>
<?php layout_end();
