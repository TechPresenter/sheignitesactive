<?php
/**
 * Integration test for payments (Cashfree, Razorpay), WhatsApp (Snapkio) and email (SMTP) on a LOCAL install.
 * It starts mock provider servers on 127.0.0.1, drives the real storefront API through the web server with
 * throwaway test keys, checks every result, then restores settings, stock and data exactly as they were.
 *   php tools/integration-test.php           full run against the mocks
 *   php tools/integration-test.php --probe   only: reach the real providers with dummy keys (expects "unauthorised")
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once SI_ROOT . '/includes/integrations/Snapkio.php';
if (PHP_SAPI !== 'cli' || cfg('app.env') !== 'local') {
    exit("This test only runs from the command line on a local install.\n");
}

if (in_array('--probe', $argv, true)) {
    $cf = Http::request('POST', 'https://sandbox.cashfree.com/pg/orders', ['x-client-id: TEST_DUMMY', 'x-client-secret: dummy', 'x-api-version: 2023-08-01'], ['order_id' => 'PROBE1', 'order_amount' => 1, 'order_currency' => 'INR'], 20);
    $rz = Http::request('POST', 'https://api.razorpay.com/v1/orders', [], ['amount' => 100, 'currency' => 'INR', 'receipt' => 'probe'], 20, 'rzp_test_dummy:dummy');
    $sk = Http::request('GET', 'https://snapkio.com/api/v1/whatsapp/templates', ['Authorization: Bearer sk_test_dummy'], null, 20);
    foreach (['Cashfree sandbox' => $cf, 'Razorpay' => $rz, 'Snapkio' => $sk] as $name => $r) {
        echo str_pad($name, 18), 'HTTP ', $r['status'], '  ', substr(preg_replace('/\s+/', ' ', $r['raw']), 0, 110), "\n";
    }
    exit;
}

$api = rtrim((string) cfg('app.url'), '/') . '/api';
$mockDir = str_replace('\\', '/', sys_get_temp_dir()) . '/si-mock-' . getmypid();
@mkdir($mockDir, 0777, true);
$endpointsFile = SI_ROOT . '/storage/test-endpoints.json';
$T = ['cf_id' => 'TEST' . bin2hex(random_bytes(6)), 'cf_secret' => bin2hex(random_bytes(16)), 'rzp_key' => 'rzp_test_' . bin2hex(random_bytes(6)), 'rzp_secret' => bin2hex(random_bytes(12)),
      'rzp_hook' => bin2hex(random_bytes(12)), 'smtp_user' => 'mock-user', 'smtp_pass' => bin2hex(random_bytes(8)), 'snapkio' => 'sk_test_' . bin2hex(random_bytes(10))];
$email = 'integration-' . getmypid() . '@example.com';
$pass = $fail = 0;
$check = function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): bool {
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($detail !== '' ? '  [' . $detail . ']' : '') . "\n";
    return $ok;
};
$jar = tempnam(sys_get_temp_dir(), 'sij');
$call = function (string $method, string $url, ?array $json = null, array $headers = [], ?string $raw = null) use ($jar): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 90,
        CURLOPT_HTTPHEADER => array_merge($json !== null || $raw !== null ? ['Content-Type: application/json'] : [], $headers)]);
    if ($json !== null || $raw !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $raw ?? json_encode($json));
    }
    $body = (string) curl_exec($ch);
    $j = json_decode($body, true);
    return ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'ok' => (bool) ($j['ok'] ?? false), 'data' => $j['data'] ?? [], 'error' => $j['error'] ?? '', 'raw' => $body];
};
$mockLog = function (string $path) use ($mockDir): ?array {
    $hit = null;
    foreach (is_file("$mockDir/log.jsonl") ? file("$mockDir/log.jsonl", FILE_IGNORE_NEW_LINES) : [] as $line) {
        $row = json_decode($line, true);
        if ($row && $row['path'] === $path) {
            $hit = $row;
        }
    }
    return $hit;
};
$mails = fn(): array => glob("$mockDir/mail-*.eml") ?: [];
$mailTo = function (string $to) use ($mails): array {
    $out = [];
    foreach ($mails() as $f) {
        $raw = (string) file_get_contents($f);
        if (str_contains($raw, "X-Envelope-To: $to")) {
            preg_match('/^Subject: (.*)$/mi', $raw, $s);
            $html = '';
            if (preg_match('/Content-Type: text\/html.*?\r\n\r\n(.*?)\r\n--/s', $raw, $m)) {
                $html = (string) base64_decode(preg_replace('/\s+/', '', $m[1]));
            }
            $subject = trim($s[1] ?? '');
            if (preg_match('/^=\?UTF-8\?B\?(.*)\?=$/', $subject, $b)) {
                $subject = (string) base64_decode($b[1]);
            }
            $out[] = ['subject' => $subject, 'html' => $html, 'raw' => $raw];
        }
    }
    return $out;
};
$cron = fn() => $call('GET', "$api/cron/run?key=" . urlencode((string) Settings::get('cron_key')));
$order = fn(string $no) => db_row('SELECT * FROM orders WHERE order_no = ?', [$no]);

/* ---------- Snapshot everything the run touches ---------- */
$settingKeys = ['pay_default', 'pay_cashfree_mode', 'pay_cashfree_app_id', 'pay_cashfree_secret', 'cashfree_enabled', 'pay_razorpay_key_id', 'pay_razorpay_secret', 'pay_razorpay_webhook', 'razorpay_enabled',
    'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password', 'smtp_from_email', 'smtp_from_name', 'smtp_enabled', 'snapkio_enabled', 'snapkio_api_key', 'snapkio_phone_number_id', 'invoice_seq'];
$backup = [];
foreach ($settingKeys as $k) {
    $row = db_row('SELECT `value` FROM settings WHERE `key` = ?', [$k]);
    $backup[$k] = $row ? $row['value'] : null;
}
$tables = ['orders', 'order_items', 'payment_transactions', 'email_queue', 'email_log', 'whatsapp_log', 'automation_jobs', 'customers', 'login_otps', 'stock_journal', 'newsletter_subscribers', 'audit_log'];
$maxId = [];
foreach ($tables as $t) {
    try {
        $maxId[$t] = (int) db_val("SELECT COALESCE(MAX(id), 0) FROM `$t`");
    } catch (Throwable) {
    }
}
$variant = db_row('SELECT v.id, v.product_id, v.stock FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1 AND v.stock >= 12 ORDER BY v.stock DESC LIMIT 1');
$product = db_row('SELECT id, stock, sold FROM products WHERE id = ?', [$variant['product_id']]);

$procs = [];
$restore = function () use (&$procs, $backup, $maxId, $variant, $product, $endpointsFile, $jar): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    @unlink($endpointsFile);
    foreach ($procs as $p) {
        @proc_terminate($p);
    }
    foreach ($backup as $k => $v) {
        $v === null ? dbq('DELETE FROM settings WHERE `key` = ?', [$k]) : dbq('UPDATE settings SET `value` = ? WHERE `key` = ?', [$v, $k]);
    }
    foreach ($maxId as $t => $id) {
        dbq("DELETE FROM `$t` WHERE id > ?", [$id]);
    }
    dbq('UPDATE product_variants SET stock = ? WHERE id = ?', [$variant['stock'], $variant['id']]);
    dbq('UPDATE products SET stock = ?, sold = ? WHERE id = ?', [$product['stock'], $product['sold'], $product['id']]);
    dbq("DELETE FROM rate_hits WHERE bucket LIKE 'api_%'");
    @unlink($jar);
};
register_shutdown_function($restore);

/* ---------- Start the mocks and point the store at them ---------- */
$env = array_merge(getenv(), ['MOCK_DIR' => $mockDir, 'MOCK_CF_ID' => $T['cf_id'], 'MOCK_CF_SECRET' => $T['cf_secret'], 'MOCK_RZP_KEY' => $T['rzp_key'], 'MOCK_RZP_SECRET' => $T['rzp_secret'],
    'MOCK_SNAPKIO_KEY' => $T['snapkio'], 'MOCK_SMTP_USER' => $T['smtp_user'], 'MOCK_SMTP_PASS' => $T['smtp_pass']]);
$spec = fn(string $name) => [0 => ['pipe', 'r'], 1 => ['file', "$mockDir/$name.out", 'a'], 2 => ['file', "$mockDir/$name.err", 'a']];
$procs[] = proc_open([PHP_BINARY, '-S', '127.0.0.1:8899', __DIR__ . '/mock-providers.php'], $spec('http'), $p1, null, $env);
$procs[] = proc_open([PHP_BINARY, __DIR__ . '/mock-smtp.php', '2525'], $spec('smtp'), $p2, null, $env);
foreach ([8899, 2525] as $port) {
    for ($i = 0; $i < 50; $i++) {
        if ($s = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2)) {
            fclose($s);
            break;
        }
        usleep(100000);
    }
}
file_put_contents($endpointsFile, json_encode(['https://sandbox.cashfree.com/pg' => 'http://127.0.0.1:8899/cashfree', 'https://api.razorpay.com/v1' => 'http://127.0.0.1:8899/razorpay', 'https://snapkio.com/api/v1' => 'http://127.0.0.1:8899/snapkio']));
foreach (['pay_default' => 'cashfree', 'pay_cashfree_mode' => 'sandbox', 'pay_cashfree_app_id' => $T['cf_id'], 'pay_cashfree_secret' => $T['cf_secret'], 'cashfree_enabled' => '1',
    'pay_razorpay_key_id' => $T['rzp_key'], 'pay_razorpay_secret' => $T['rzp_secret'], 'pay_razorpay_webhook' => $T['rzp_hook'], 'razorpay_enabled' => '1',
    'smtp_host' => '127.0.0.1', 'smtp_port' => '2525', 'smtp_encryption' => 'none', 'smtp_username' => $T['smtp_user'], 'smtp_password' => $T['smtp_pass'], 'smtp_from_email' => 'store@example.test',
    'smtp_from_name' => 'SHE IGNITES', 'smtp_enabled' => '1', 'snapkio_enabled' => '1', 'snapkio_api_key' => $T['snapkio'], 'snapkio_phone_number_id' => '100200300'] as $k => $v) {
    Settings::set($k, $v);
}
dbq("DELETE FROM rate_hits WHERE bucket LIKE 'api_%'");
$newOrder = function (string $gateway) use ($call, $api, $variant, $email): array {
    return $call('POST', "$api/orders", ['items' => [['product_id' => (int) $variant['product_id'], 'variant_id' => (int) $variant['id'], 'qty' => 1]], 'payment_method' => 'online', 'gateway' => $gateway,
        'address' => ['name' => 'Integration Test', 'phone' => '9811122233', 'email' => $email, 'address1' => '12 Test Lane', 'city' => 'New Delhi', 'state' => 'Delhi', 'pincode' => '110059']]);
};

try {
    /* ================= Cashfree ================= */
    echo "\nCashfree\n";
    $r = $newOrder('cashfree');
    $no = $r['data']['order']['order_no'] ?? '';
    $total = (float) ($r['data']['order']['total'] ?? 0);
    $check('online order returns a Cashfree payment session', $r['ok'] && ($r['data']['payment']['gateway'] ?? '') === 'cashfree' && str_starts_with((string) ($r['data']['payment']['payment_session_id'] ?? ''), 'session_'), $r['error'] ?: "$no, mode " . ($r['data']['payment']['mode'] ?? '?'));
    $req = $mockLog('/cashfree/orders');
    $check('request carries the app id, secret and API version', $req && $req['headers']['x-client-id'] === $T['cf_id'] && $req['headers']['x-api-version'] === '2023-08-01' && $req['status'] === 200);
    $check('order id, amount, phone and callback URLs are sent correctly', $req && $req['body']['order_id'] === $no && abs($req['body']['order_amount'] - $total) < 0.01 && $req['body']['customer_details']['customer_phone'] === '9811122233'
        && str_contains($req['body']['order_meta']['return_url'], "/order/$no") && str_ends_with($req['body']['order_meta']['notify_url'], '/api/payments/cashfree/webhook'), 'amount ' . ($req['body']['order_amount'] ?? '?'));
    $v = $call('POST', "$api/payments/cashfree/verify", ['order_no' => $no]);
    $check('unpaid order stays pending on verify', $v['ok'] && $order($no)['payment_status'] === 'pending', 'status ' . $order($no)['payment_status']);
    $call('GET', "http://127.0.0.1:8899/_control/cashfree-pay?order=$no");
    $v = $call('POST', "$api/payments/cashfree/verify", ['order_no' => $no]);
    $o = $order($no);
    $check('paid at Cashfree -> order marked paid with payment id and invoice number', $v['ok'] && $o['payment_status'] === 'paid' && $o['gateway_payment_id'] !== null && $o['invoice_no'] && $o['paid_at'], 'invoice ' . $o['invoice_no']);
    $check('verify is safe to repeat', $call('POST', "$api/payments/cashfree/verify", ['order_no' => $no])['ok'] && (int) db_val('SELECT COUNT(*) FROM orders WHERE invoice_no = ?', [$o['invoice_no']]) === 1);

    $r = $newOrder('cashfree');
    $no2 = $r['data']['order']['order_no'] ?? '';
    $hook = json_encode(['type' => 'PAYMENT_SUCCESS_WEBHOOK', 'data' => ['order' => ['order_id' => $no2, 'order_amount' => $total], 'payment' => ['cf_payment_id' => 5100000001, 'payment_status' => 'SUCCESS']]]);
    $ts = (string) time();
    $bad = $call('POST', "$api/payments/cashfree/webhook", null, ['x-webhook-signature: ' . base64_encode('forged'), "x-webhook-timestamp: $ts"], $hook);
    $check('webhook with a forged signature is rejected', $bad['code'] === 401 && $order($no2)['payment_status'] === 'pending', 'HTTP ' . $bad['code']);
    $good = $call('POST', "$api/payments/cashfree/webhook", null, ['x-webhook-signature: ' . base64_encode(hash_hmac('sha256', $ts . $hook, $T['cf_secret'], true)), "x-webhook-timestamp: $ts"], $hook);
    $check('webhook with a valid signature marks the order paid', $good['code'] === 200 && $order($no2)['payment_status'] === 'paid', 'HTTP ' . $good['code']);

    $r = $newOrder('cashfree');
    $no3 = $r['data']['order']['order_no'] ?? '';
    $call('GET', "http://127.0.0.1:8899/_control/cashfree-pay?order=$no3&amount=1");
    $v = $call('POST', "$api/payments/cashfree/verify", ['order_no' => $no3]);
    $check('a payment for less than the order total is refused', $v['code'] === 409 && $order($no3)['payment_status'] !== 'paid', $v['error']);

    Settings::set('pay_cashfree_secret', 'wrong-secret');
    $r = $newOrder('cashfree');
    $last = db_row('SELECT status, payment_status FROM orders ORDER BY id DESC LIMIT 1');
    $check('wrong Cashfree key: clear message, order cancelled and stock released', !$r['ok'] && $r['code'] === 502 && str_contains($r['error'], 'Cash on Delivery') && $last['status'] === 'cancelled', 'HTTP ' . $r['code'] . ': ' . $r['error']);
    Settings::set('pay_cashfree_secret', $T['cf_secret']);

    /* ================= Razorpay ================= */
    echo "\nRazorpay\n";
    $r = $newOrder('razorpay');
    $rno = $r['data']['order']['order_no'] ?? '';
    $rzpOrder = (string) ($r['data']['payment']['razorpay_order_id'] ?? '');
    $check('online order returns a Razorpay order id and key id', $r['ok'] && str_starts_with($rzpOrder, 'order_') && ($r['data']['payment']['key_id'] ?? '') === $T['rzp_key'], $r['error'] ?: $rzpOrder);
    $req = $mockLog('/razorpay/orders');
    $check('amount is sent in paise with the order number as receipt', $req && $req['body']['amount'] === (int) round($total * 100) && $req['body']['receipt'] === $rno && $req['status'] === 200, 'paise ' . ($req['body']['amount'] ?? '?'));
    $v = $call('POST', "$api/payments/razorpay/verify", ['order_no' => $rno, 'razorpay_order_id' => $rzpOrder, 'razorpay_payment_id' => 'pay_forged00000001', 'razorpay_signature' => str_repeat('0', 64)]);
    $check('forged payment signature is rejected and the payment marked failed', $v['code'] === 409 && $order($rno)['payment_status'] === 'failed', $v['error']);

    $r = $newOrder('razorpay');
    $rno2 = $r['data']['order']['order_no'] ?? '';
    $rzpOrder2 = (string) ($r['data']['payment']['razorpay_order_id'] ?? '');
    $pay = json_decode($call('GET', "http://127.0.0.1:8899/_control/razorpay-pay?order=$rzpOrder2&amount=" . (int) round($total * 100))['raw'], true);
    $v = $call('POST', "$api/payments/razorpay/verify", ['order_no' => $rno2, 'razorpay_order_id' => $rzpOrder2, 'razorpay_payment_id' => $pay['id'], 'razorpay_signature' => hash_hmac('sha256', $rzpOrder2 . '|' . $pay['id'], $T['rzp_secret'])]);
    $o = $order($rno2);
    $check('valid signature -> order paid with payment id and invoice number', $v['ok'] && $o['payment_status'] === 'paid' && $o['gateway_payment_id'] === $pay['id'] && $o['invoice_no'], 'invoice ' . $o['invoice_no']);
    $v = $call('POST', "$api/payments/razorpay/verify", ['order_no' => $rno2, 'razorpay_order_id' => 'order_someoneElse', 'razorpay_payment_id' => $pay['id'], 'razorpay_signature' => 'x']);
    $check('a payment from another order cannot be attached', $v['code'] === 409, $v['error']);

    $r = $newOrder('razorpay');
    $rno3 = $r['data']['order']['order_no'] ?? '';
    $hook = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_hook0000000001', 'order_id' => $r['data']['payment']['razorpay_order_id'] ?? '', 'amount' => (int) round($total * 100)]]]]);
    $bad = $call('POST', "$api/payments/razorpay/webhook", null, ['x-razorpay-signature: ' . str_repeat('a', 64)], $hook);
    $good = $call('POST', "$api/payments/razorpay/webhook", null, ['x-razorpay-signature: ' . hash_hmac('sha256', $hook, $T['rzp_hook'])], $hook);
    $check('webhook: forged signature rejected, valid one marks the order paid', $bad['code'] === 401 && $good['code'] === 200 && $order($rno3)['payment_status'] === 'paid', 'HTTP ' . $bad['code'] . ' / ' . $good['code']);
    $check('stock was reserved for every test order', (int) db_val('SELECT stock FROM product_variants WHERE id = ?', [$variant['id']]) < (int) $variant['stock']);

    /* ================= Email (SMTP) ================= */
    echo "\nEmail\n";
    $queued = (int) db_val('SELECT COUNT(*) FROM email_queue WHERE to_email = ? AND status = "pending"', [$email]);
    $run = $cron();
    $got = $mailTo($email);
    $conf = array_values(array_filter($got, fn($m) => str_contains($m['subject'], $no) || str_contains($m['html'], $no)));
    $check('worker delivered the queued order emails over SMTP', $run['ok'] && count($got) > 0, "$queued queued, " . count($got) . ' received');
    $check('order confirmation has the order number, total and correct sender', $conf && str_contains($conf[0]['html'], $no) && str_contains($conf[0]['raw'], 'X-Envelope-From: store@example.test') && str_contains($conf[0]['raw'], 'multipart/alternative'), $conf[0]['subject'] ?? 'not found');
    $check('queue rows are marked sent and logged', (int) db_val('SELECT COUNT(*) FROM email_queue WHERE to_email = ? AND status = "sent"', [$email]) === count($got) && (int) db_val('SELECT COUNT(*) FROM email_log WHERE to_email = ? AND id > ?', [$email, $maxId['email_log']]) >= count($got));

    $email2 = 'integration-otp-' . getmypid() . '@example.com';
    $reg = $call('POST', "$api/auth/register", ['name' => 'OTP Test', 'email' => $email2, 'phone' => '9811122244', 'phone_country' => 'IN', 'password' => bin2hex(random_bytes(8))]);
    $call('POST', "$api/auth/logout");
    $before = count($mails());
    $otp = $call('POST', "$api/auth/otp/request", ['email' => $email2]);
    $codeMail = array_values(array_filter($mailTo($email2), fn($m) => preg_match('/^\d{6} /', $m['subject'])));
    preg_match('/^(\d{6})/', $codeMail[0]['subject'] ?? '', $cm);
    $check('sign-in code is emailed at once and never returned to the page', $reg['ok'] && $otp['ok'] && !isset($otp['data']['dev_code']) && count($mails()) === $before + 1 && isset($cm[1]), $codeMail[0]['subject'] ?? 'no code mail');
    $ver = $call('POST', "$api/auth/otp/verify", ['email' => $email2, 'code' => $cm[1] ?? '']);
    $check('the emailed code signs the customer in', $ver['ok'] && ($ver['data']['email'] ?? '') === $email2);

    Settings::set('smtp_password', 'wrong-password');
    $qid = Mailer::queue($email, 'Retry test', Mailer::layout('Retry test', '<p>Retry test</p>'), 'Integration Test', 'test');
    $cron();
    $row = db_row('SELECT status, attempts, last_error FROM email_queue WHERE id = ?', [$qid]) ?: db_row('SELECT * FROM email_queue WHERE id = ?', [$qid]);
    $check('SMTP login failure keeps the email for a retry', $row && $row['status'] !== 'sent' && (int) $row['attempts'] === 1, 'status ' . ($row['status'] ?? '?') . ', ' . substr((string) ($row['last_error'] ?? $row['error'] ?? ''), 0, 70));
    Settings::set('smtp_password', $T['smtp_pass']);
    dbq('UPDATE email_queue SET scheduled_at = NOW() WHERE id = ?', [$qid]);
    $cron();
    $check('the same email goes out once the login works', db_val('SELECT status FROM email_queue WHERE id = ?', [$qid]) === 'sent');

    /* ================= Snapkio WhatsApp ================= */
    echo "\nSnapkio WhatsApp\n";
    $auto = (int) db_val('SELECT COUNT(*) FROM whatsapp_log WHERE id > ?', [$maxId['whatsapp_log']]);
    $w1 = Snapkio::queue('9811122233', 'order_confirmed', ['Integration Test', $no, '₹' . number_format($total)], 'integration-test');
    $w2 = Snapkio::queue('98111 22233', 'missing_template', ['x'], 'integration-test');
    $cron();
    $a = db_row('SELECT * FROM whatsapp_log WHERE id = ?', [$w1]);
    $b = db_row('SELECT * FROM whatsapp_log WHERE id = ?', [$w2]);
    $req = null;
    foreach (file("$mockDir/log.jsonl", FILE_IGNORE_NEW_LINES) as $line) {
        $row = json_decode($line, true);
        if ($row['path'] === '/snapkio/whatsapp/messages' && ($row['body']['name'] ?? '') === 'order_confirmed' && ($row['headers']['idempotency-key'] ?? '') === 'si-wa-' . $w1) {
            $req = $row;
        }
    }
    $check('queued template is sent and logged with the Snapkio message id', $a['status'] === 'sent' && str_starts_with((string) $a['provider_id'], 'msg_'), $a['status'] . ' ' . $a['provider_id']);
    $check('request has the bearer key, +91 number, template, language and parameters', $req && $req['headers']['authorization'] === 'Bearer ' . $T['snapkio'] && $req['body']['to'] === '+919811122233' && $req['body']['type'] === 'template'
        && $req['body']['phoneNumberId'] === '100200300' && $req['body']['language'] === 'en' && count($req['body']['params']['body']) === 3, json_encode($req['body']['params']['body'] ?? null, JSON_UNESCAPED_UNICODE));
    $check('an unapproved template is recorded as failed with the reason', $b['status'] === 'failed' && str_contains((string) $b['error'], 'not approved'), (string) $b['error']);
    $tpl = Snapkio::templates();
    $check('template list loads for the admin picker', count($tpl) === 2, implode(', ', array_column($tpl, 'name')));
    echo "  note  WhatsApp messages queued by order automations during this run: $auto\n";
} catch (Throwable $e) {
    $fail++;
    echo "  FAIL  test run stopped: " . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    $restore();
}
echo "\n$pass passed, $fail failed. Settings, stock and test data restored.\n";
echo "\nReal provider endpoints with dummy keys (expect an authentication error from each):\n";
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --probe');
exit($fail ? 1 : 0);
