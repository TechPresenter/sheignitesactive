<?php
/**
 * Local stand-in for Cashfree, Razorpay and Snapkio, used only by tools/integration-test.php.
 *   php -S 127.0.0.1:8899 tools/mock-providers.php
 * It checks the credentials and the request shape the real services expect, and logs every call.
 */
declare(strict_types=1);
$dir = getenv('MOCK_DIR') ?: sys_get_temp_dir() . '/si-mock';
@mkdir($dir, 0777, true);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$raw = file_get_contents('php://input') ?: '';
$body = json_decode($raw, true) ?: [];
$hdr = [];
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'HTTP_')) {
        $hdr[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $hdr['content-type'] = $_SERVER['CONTENT_TYPE'];
}
$state = fn(string $name) => is_file("$dir/$name.json") ? json_decode((string) file_get_contents("$dir/$name.json"), true) : null;
$save = fn(string $name, array $data) => file_put_contents("$dir/$name.json", json_encode($data));
$reply = function (int $code, array $data) use ($dir, $method, $path, $hdr, $body): never {
    file_put_contents("$dir/log.jsonl", json_encode(['method' => $method, 'path' => $path, 'headers' => $hdr, 'body' => $body, 'status' => $code]) . "\n", FILE_APPEND);
    http_response_code($code);
    header('Content-Type: application/json');
    exit(json_encode($data));
};

/* ---------------- Cashfree PG (2023-08-01) ---------------- */
if (str_starts_with($path, '/cashfree/')) {
    if (($hdr['x-client-id'] ?? '') !== getenv('MOCK_CF_ID') || ($hdr['x-client-secret'] ?? '') !== getenv('MOCK_CF_SECRET')) {
        $reply(401, ['message' => 'authentication Failed', 'code' => 'request_failed', 'type' => 'authentication_error']);
    }
    if (($hdr['x-api-version'] ?? '') !== '2023-08-01') {
        $reply(400, ['message' => 'x-api-version is missing or unsupported', 'type' => 'invalid_request_error']);
    }
    if ($method === 'POST' && $path === '/cashfree/orders') {
        $c = $body['customer_details'] ?? [];
        foreach ([[!empty($body['order_id']), 'order_id is required'], [is_numeric($body['order_amount'] ?? null) && $body['order_amount'] >= 1, 'order_amount must be at least 1'],
                  [($body['order_currency'] ?? '') === 'INR', 'order_currency must be INR'], [!empty($c['customer_id']) && preg_match('/^[A-Za-z0-9_-]{3,50}$/', $c['customer_id']), 'customer_id is invalid'],
                  [preg_match('/^[6-9]\d{9}$/', (string) ($c['customer_phone'] ?? '')), 'customer_phone must be a 10 digit number'],
                  [str_starts_with((string) ($body['order_meta']['return_url'] ?? ''), 'http'), 'return_url is invalid']] as [$ok, $msg]) {
            if (!$ok) {
                $reply(400, ['message' => $msg, 'code' => 'request_invalid', 'type' => 'invalid_request_error']);
            }
        }
        $o = ['cf_order_id' => (string) random_int(2100000000, 2199999999), 'order_id' => $body['order_id'], 'order_amount' => (float) $body['order_amount'], 'order_currency' => 'INR',
              'order_status' => 'ACTIVE', 'payment_session_id' => 'session_' . bin2hex(random_bytes(20))];
        $save('cf-' . $body['order_id'], $o);
        $reply(200, $o);
    }
    if ($method === 'GET' && preg_match('#^/cashfree/orders/([A-Z0-9]+)(/payments)?$#', $path, $m)) {
        $o = $state('cf-' . $m[1]);
        if (!$o) {
            $reply(404, ['message' => 'Order not found', 'code' => 'order_not_found', 'type' => 'invalid_request_error']);
        }
        if (empty($m[2])) {
            $reply(200, $o);
        }
        $reply(200, $o['order_status'] === 'PAID' ? [['cf_payment_id' => $o['cf_payment_id'], 'order_id' => $o['order_id'], 'payment_status' => 'SUCCESS', 'payment_amount' => $o['order_amount'], 'payment_group' => 'upi']] : []);
    }
    $reply(404, ['message' => 'Unknown Cashfree route']);
}

/* ---------------- Razorpay ---------------- */
if (str_starts_with($path, '/razorpay/')) {
    if (($hdr['authorization'] ?? '') !== 'Basic ' . base64_encode(getenv('MOCK_RZP_KEY') . ':' . getenv('MOCK_RZP_SECRET'))) {
        $reply(401, ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Authentication failed']]);
    }
    if ($method === 'POST' && $path === '/razorpay/orders') {
        if (!is_int($body['amount'] ?? null) || $body['amount'] < 100 || ($body['currency'] ?? '') !== 'INR' || empty($body['receipt']) || strlen($body['receipt']) > 40) {
            $reply(400, ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'amount must be an integer in paise, currency INR, receipt up to 40 characters']]);
        }
        $o = ['id' => 'order_' . substr(bin2hex(random_bytes(10)), 0, 14), 'entity' => 'order', 'amount' => $body['amount'], 'currency' => 'INR', 'receipt' => $body['receipt'], 'status' => 'created'];
        $save('rzp-' . $o['id'], $o);
        $reply(200, $o);
    }
    if ($method === 'GET' && preg_match('#^/razorpay/payments/(pay_[A-Za-z0-9]+)$#', $path, $m)) {
        $p = $state('rzp-' . $m[1]);
        $reply($p ? 200 : 400, $p ?: ['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'The id provided does not exist']]);
    }
    $reply(404, ['error' => ['description' => 'Unknown Razorpay route']]);
}

/* ---------------- Snapkio WhatsApp ---------------- */
if (str_starts_with($path, '/snapkio/')) {
    if (($hdr['authorization'] ?? '') !== 'Bearer ' . getenv('MOCK_SNAPKIO_KEY')) {
        $reply(401, ['error' => ['code' => 'unauthorized', 'message' => 'Invalid API key']]);
    }
    if ($method === 'POST' && $path === '/snapkio/whatsapp/messages') {
        foreach ([[!empty($body['phoneNumberId']), 'phoneNumberId is required'], [preg_match('/^\+[1-9]\d{7,14}$/', (string) ($body['to'] ?? '')), 'to must be an E.164 number'],
                  [($body['type'] ?? '') === 'template', 'type must be template outside the 24-hour window'], [!empty($body['name']), 'template name is required'], [!empty($body['language']), 'language is required'],
                  [!isset($body['params']) || (is_array($body['params']['body'] ?? null) && array_is_list($body['params']['body'])), 'params.body must be a list']] as [$ok, $msg]) {
            if (!$ok) {
                $reply(400, ['error' => ['code' => 'invalid_request', 'message' => $msg]]);
            }
        }
        if ($body['name'] === 'missing_template') {
            $reply(404, ['error' => ['code' => 'template_not_found', 'message' => 'Template is not approved in this workspace']]);
        }
        $reply(201, ['id' => 'msg_' . bin2hex(random_bytes(8)), 'status' => 'queued']);
    }
    if ($method === 'GET' && $path === '/snapkio/whatsapp/templates') {
        $reply(200, ['items' => [['name' => 'order_confirmed', 'language' => 'en', 'status' => 'APPROVED'], ['name' => 'order_shipped', 'language' => 'en', 'status' => 'APPROVED']]]);
    }
    if ($method === 'POST' && $path === '/snapkio/contacts') {
        $reply(200, ['id' => 'ct_' . bin2hex(random_bytes(6))]);
    }
    $reply(404, ['error' => ['message' => 'Unknown Snapkio route']]);
}

/* ---------------- Test controls ---------------- */
if ($path === '/_control/cashfree-pay' && ($o = $state('cf-' . ($_GET['order'] ?? '')))) {
    $o['order_status'] = 'PAID';
    $o['cf_payment_id'] = (string) random_int(5100000000, 5199999999);
    if (isset($_GET['amount'])) {
        $o['order_amount'] = (float) $_GET['amount'];
    }
    $save('cf-' . $o['order_id'], $o);
    $reply(200, $o);
}
if ($path === '/_control/razorpay-pay') {
    $p = ['id' => 'pay_' . substr(bin2hex(random_bytes(10)), 0, 14), 'entity' => 'payment', 'order_id' => $_GET['order'] ?? '', 'amount' => (int) ($_GET['amount'] ?? 0), 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi'];
    $save('rzp-' . $p['id'], $p);
    $reply(200, $p);
}
$reply(404, ['message' => 'Unknown mock route ' . $path]);
