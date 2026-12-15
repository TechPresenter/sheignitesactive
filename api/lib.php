<?php
declare(strict_types=1);

final class ApiError extends RuntimeException
{
    public function __construct(string $message, public int $status = 400, public array $errors = [])
    {
        parent::__construct($message);
    }
}

function api_headers(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    // Allow the Vite dev server during development only.
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (cfg('app.env') === 'local' && preg_match('#^http://(localhost|127\.0\.0\.1):\d+$#', $origin)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Headers: Content-Type, X-Requested-With, X-Lang');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Vary: Origin');
    }
}

/** Path after ".../api/", without query string. */
function api_path(): string
{
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
    $uri = rawurldecode($uri);
    $pos = strpos($uri, '/api/');
    $path = $pos === false ? '' : substr($uri, $pos + 5);
    return trim($path, '/');
}

function json_ok(mixed $data = null, int $status = 200): never
{
    http_response_code($status);
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_fail(string $error, int $status = 400, array $errors = []): never
{
    http_response_code($status);
    $out = ['ok' => false, 'error' => $error];
    if ($errors) {
        $out['errors'] = $errors;
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Parsed JSON body (or form fields). */
function body(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $raw = file_get_contents('php://input') ?: '';
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($ct, 'application/json')) {
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }
    } else {
        $data = $_POST;
    }
    return $data;
}

function input(string $key, mixed $default = null): mixed
{
    $b = body();
    return array_key_exists($key, $b) ? $b[$key] : ($_GET[$key] ?? $default);
}

function str_input(string $key, string $default = ''): string
{
    $v = input($key, $default);
    return is_scalar($v) ? trim((string) $v) : $default;
}

function require_fields(array $rules): array
{
    $errors = [];
    $out = [];
    foreach ($rules as $key => $rule) {
        $v = str_input($key);
        $out[$key] = $v;
        if (($rule['required'] ?? false) && $v === '') {
            $errors[$key] = ($rule['label'] ?? ucfirst($key)) . ' is required.';
            continue;
        }
        if ($v === '') {
            continue;
        }
        if (isset($rule['max']) && mb_strlen($v) > $rule['max']) {
            $errors[$key] = ($rule['label'] ?? ucfirst($key)) . ' is too long.';
        }
        if (($rule['type'] ?? '') === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $errors[$key] = 'Enter a valid email address.';
        }
        if (($rule['type'] ?? '') === 'phone' && !is_valid_phone($v)) {
            $errors[$key] = 'Enter a valid 10-digit mobile number.';
        }
        if (($rule['type'] ?? '') === 'pincode' && !is_valid_pincode($v)) {
            $errors[$key] = 'Enter a valid 6-digit PIN code.';
        }
    }
    if ($errors) {
        throw new ApiError('Please correct the highlighted fields.', 422, $errors);
    }
    return $out;
}

function current_customer(): ?array
{
    static $c = false;
    if ($c !== false) {
        return $c;
    }
    $id = (int) ($_SESSION['customer_id'] ?? 0);
    $c = $id > 0 ? db_row('SELECT * FROM customers WHERE id = ? AND active = 1', [$id]) : null;
    // A password change anywhere ends the sessions that signed in with the old one.
    if ($c && isset($_SESSION['customer_sig']) && !hash_equals((string) $_SESSION['customer_sig'], Security::sig($c['password_hash'] ?? ''))) {
        Security::customerSignOut();
        $c = null;
    }
    return $c;
}

/** The signed-in customer as the storefront sees it (never the password hash or admin notes). */
function customer_public(?array $c = null, bool $fresh = true): ?array
{
    $id = (int) ($c['id'] ?? $_SESSION['customer_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    if ($fresh || $c === null) {
        $c = db_row('SELECT * FROM customers WHERE id = ? AND active = 1', [$id]);
        if (!$c) {
            return null;
        }
    }
    $prefs = json_decode((string) ($c['preferences'] ?? ''), true);
    $same = empty($c['whatsapp']) || ($c['whatsapp'] === $c['phone'] && ($c['whatsapp_country'] ?: $c['phone_country']) === $c['phone_country']);
    return [
        'id' => (int) $c['id'], 'name' => $c['name'], 'email' => $c['email'],
        'phone' => $c['phone'], 'phone_country' => $c['phone_country'] ?: 'IN', 'phone_code' => Countries::dial($c['phone_country']),
        'whatsapp' => $same ? $c['phone'] : $c['whatsapp'], 'whatsapp_country' => $same ? ($c['phone_country'] ?: 'IN') : $c['whatsapp_country'],
        'whatsapp_code' => Countries::dial($same ? $c['phone_country'] : $c['whatsapp_country']), 'whatsapp_same' => $same,
        'avatar' => $c['avatar'] ? upload_url((string) $c['avatar']) : null,
        'gender' => (string) ($c['gender'] ?? ''), 'dob' => $c['dob'] ?: null,
        'newsletter' => (bool) $c['newsletter'], 'whatsapp_optin' => (bool) $c['whatsapp_optin'],
        'has_password' => ($c['password_hash'] ?? '') !== '',
        'can_set_password' => (int) ($_SESSION['otp_login_at'] ?? 0) > time() - 900,
        'preferences' => clean_preferences(is_array($prefs) ? $prefs : []),
        'created_at' => $c['created_at'],
    ];
}

/** Validate the preferences object saved from My account. */
function clean_preferences(array $in): array
{
    $sizes = ['', 'XS', 'S', 'M', 'L', 'XL', 'XXL'];
    $size = fn(string $k) => in_array($in['sizes'][$k] ?? '', $sizes, true) ? (string) ($in['sizes'][$k] ?? '') : '';
    $n = is_array($in['notify'] ?? null) ? $in['notify'] : [];
    $flag = fn(string $k, bool $default) => array_key_exists($k, $n) ? (bool) $n[$k] : $default;
    $slugs = array_values(array_unique(array_filter(array_map(fn($s) => is_string($s) && preg_match('/^[a-z0-9-]{1,60}$/', $s) ? $s : null, array_slice((array) ($in['categories'] ?? []), 0, 20)))));
    return [
        'sizes' => ['top' => $size('top'), 'bottom' => $size('bottom'), 'bra' => $size('bra')],
        'activities' => array_values(array_intersect(['yoga', 'gym', 'running', 'tennis', 'dance', 'everyday'], (array) ($in['activities'] ?? []))),
        'categories' => $slugs,
        'language' => ($in['language'] ?? 'en') === 'hi' ? 'hi' : 'en',
        'theme' => in_array($in['theme'] ?? '', ['light', 'dark', 'system'], true) ? $in['theme'] : 'system',
        'notify' => ['order_whatsapp' => $flag('order_whatsapp', true), 'offers_email' => $flag('offers_email', false), 'offers_whatsapp' => $flag('offers_whatsapp', false), 'back_in_stock' => $flag('back_in_stock', true), 'review_reminders' => $flag('review_reminders', true)],
    ];
}

/** Read and validate a phone field with its country. Returns [digits, iso] or records an error. */
function phone_input(string $field, string $countryField, array &$errors, bool $required): array
{
    $iso = Countries::iso(input($countryField, 'IN'));
    $digits = Countries::digits(str_input($field), $iso);
    if ($digits === '') {
        if ($required) {
            $errors[$field] = 'Mobile number is required.';
        }
    } elseif (!Countries::valid($digits, $iso)) {
        $errors[$field] = Countries::error($iso);
    }
    return [$digits, $iso];
}
function require_customer(): array
{
    $c = current_customer();
    if (!$c) {
        throw new ApiError('Please sign in to continue.', 401);
    }
    return $c;
}

/** Simple per-IP rate limit using the session (good enough behind Apache on one host). */
function rate_limit(string $bucket, int $max, int $windowSeconds): void
{
    $key = 'rl_' . $bucket;
    $now = time();
    $hits = array_filter($_SESSION[$key] ?? [], fn($t) => $t > $now - $windowSeconds);
    if (count($hits) >= $max) {
        header('Retry-After: ' . max(1, min($hits) + $windowSeconds - $now));
        throw new ApiError('Too many attempts. Please wait a moment and try again.', 429);
    }
    $hits[] = $now;
    $_SESSION[$key] = array_values($hits);
    // A fresh session does not reset the allowance: the same limit applies per IP address (with headroom for shared networks).
    if (!ip_rate_ok('api_' . $bucket, $max * 4, $windowSeconds)) {
        throw new ApiError('Too many attempts from this network. Please wait a moment and try again.', 429);
    }
}

/** Shape a product row for the storefront. */
function product_card(array $p): array
{
    return [
        'id'          => (int) $p['id'],
        'name'        => $p['name'],
        'slug'        => $p['slug'],
        'price'       => (float) $p['price'],
        'mrp'         => (float) $p['mrp'],
        'discount_pct'=> (float) $p['mrp'] > (float) $p['price'] ? (int) round(100 - ((float) $p['price'] / (float) $p['mrp']) * 100) : 0,
        'image'       => media_url($p['image'] ?? null, 600),
        'image2'      => media_url($p['image2'] ?? null, 600),
        'category'    => isset($p['category_name']) ? tr((string) $p['category_name'], $p['category_name_hi'] ?? null) : null,
        'category_slug'=> $p['category_slug'] ?? null,
        'series'      => $p['series'] ?? null,
        'sku'         => $p['sku'] ?? null,
        'new_arrival' => (bool) ($p['new_arrival'] ?? 0),
        'best_seller' => (bool) ($p['best_seller'] ?? 0),
        'in_stock'    => (int) ($p['stock'] ?? 0) > 0,
        'rating'      => isset($p['rating']) && $p['rating'] !== null ? (float) $p['rating'] : null,
        'review_count'=> (int) ($p['review_count'] ?? 0),
        'colors'      => isset($p['colors']) && $p['colors'] ? array_map(function ($c) { [$n, $h] = array_pad(explode(':', $c, 2), 2, ''); return ['name' => $n, 'hex' => $h ?: null]; }, array_values(array_unique(array_filter(explode('|', $p['colors']))))) : [],
    ];
}

const PRODUCT_CARD_SQL = 'SELECT p.*, c.name AS category_name, c.name_hi AS category_name_hi, c.slug AS category_slug,
    (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image,
    (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1 OFFSET 1) AS image2,
    (SELECT GROUP_CONCAT(DISTINCT CONCAT(color, ":", IFNULL(color_hex, "")) SEPARATOR "|") FROM product_variants WHERE product_id = p.id) AS colors,
    (SELECT ROUND(AVG(rating), 1) FROM reviews WHERE product_id = p.id AND status = "approved") AS rating,
    (SELECT COUNT(*) FROM reviews WHERE product_id = p.id AND status = "approved") AS review_count
    FROM products p JOIN categories c ON c.id = p.category_id';
