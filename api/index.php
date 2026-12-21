<?php
/**
 * SHE IGNITES ACTIVE & CO — JSON API front controller.
 * Every response is { ok: true, data } or { ok: false, error, [errors] }.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once __DIR__ . '/lib.php';

api_headers();
si_session_start();

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$path = api_path();

if (Security::blocked()) {
    json_fail('Access from this network address is blocked.', 403);
}
if (Security::cfg()['api_throttle'] && !preg_match('#^(payments/(cashfree|razorpay)/webhook|cron/run|health|visit)$#', $path)) {
    $wait = Security::throttle('api', Security::cfg()['api_per_minute'], 60);
    if ($wait > 0) {
        header('Retry-After: ' . $wait);
        json_fail('Too many requests. Please wait a few seconds and try again.', 429);
    }
}
Security::sessionGuard('store');

// Read-only requests release the session lock at once so the storefront's parallel calls do not queue up.
if ($method === 'GET' && $path !== 'cart/restore' && !str_starts_with($path, 'geo/')) {
    session_write_close();
}

$routes = [
    ['GET',  '#^home$#',                               'home.php',      'home_index'],
    ['GET',  '#^layout$#',                             'home.php',      'home_layout'],
    ['GET',  '#^settings$#',                           'home.php',      'home_settings'],
    ['GET',  '#^categories$#',                         'catalog.php',   'catalog_categories'],
    ['GET',  '#^products$#',                           'catalog.php',   'catalog_products'],
    ['GET',  '#^products/([a-z0-9-]+)$#',              'catalog.php',   'catalog_product'],
    ['GET',  '#^products/([a-z0-9-]+)/related$#',      'catalog.php',   'catalog_related'],
    ['POST', '#^products/([a-z0-9-]+)/viewing$#',      'catalog.php',   'catalog_viewing'],
    ['GET',  '#^search/suggest$#',                     'catalog.php',   'catalog_suggest'],
    ['GET',  '#^coupons$#',                            'catalog.php',   'catalog_coupons'],
    ['GET',  '#^blog$#',                               'content.php',   'blog_index'],
    ['GET',  '#^blog/([a-z0-9-]+)$#',                  'content.php',   'blog_show'],
    ['GET',  '#^faqs$#',                               'content.php',   'faqs_index'],
    ['GET',  '#^sitemap$#',                            'content.php',   'sitemap_index'],
    ['GET',  '#^size-guide$#',                         'content.php',   'size_guide'],
    ['GET',  '#^reels$#',                              'reels.php',     'reels_index'],
    ['POST', '#^reels/(\d+)/like$#',                  'reels.php',     'reels_like'],
    ['POST', '#^reels/(\d+)/(event|view|click)$#',    'reels.php',     'reels_event'],
    ['GET',  '#^reels/(\d+)/comments$#',              'reels.php',     'reels_comments'],
    ['POST', '#^reels/(\d+)/comments$#',              'reels.php',     'reels_comment_create'],
    ['GET',  '#^pages$#',                              'pages.php',     'pages_index'],
    ['GET',  '#^pages/([a-z0-9-]+)$#',                 'pages.php',     'pages_show'],
    ['GET',  '#^products/([a-z0-9-]+)/reviews$#',      'reviews.php',   'reviews_index'],
    ['POST', '#^products/([a-z0-9-]+)/reviews$#',      'reviews.php',   'reviews_create'],
    ['GET',  '#^chat$#',                               'chat.php',      'chat_state'],
    ['POST', '#^chat$#',                               'chat.php',      'chat_send'],
    ['DELETE','#^chat$#',                              'chat.php',      'chat_clear'],
    ['POST', '#^chat/feedback$#',                      'chat.php',      'chat_feedback'],
    ['POST', '#^chat/event$#',                         'chat.php',      'chat_event'],
    ['POST', '#^cart/quote$#',                         'cart.php',      'cart_quote'],
    ['POST', '#^cart/sync$#',                          'cart.php',      'cart_sync'],
    ['GET',  '#^cart/restore$#',                       'cart.php',      'cart_restore'],
    ['POST', '#^shipping/shiprocket/webhook$#',        'shipping.php',  'shipping_shiprocket_webhook'],
    ['GET',  '#^pincode/(\d{6})$#',                    'cart.php',      'cart_pincode'],
    ['GET',  '#^geo/reverse$#',                        'geo.php',       'geo_reverse'],
    ['GET',  '#^geo/pincode/(\d{6})$#',                'geo.php',       'geo_pincode'],
    ['POST', '#^auth/register$#',                      'auth.php',      'auth_register'],
    ['POST', '#^auth/login$#',                         'auth.php',      'auth_login'],
    ['POST', '#^auth/logout$#',                        'auth.php',      'auth_logout'],
    ['GET',  '#^auth/me$#',                            'auth.php',      'auth_me'],
    ['POST', '#^auth/forgot$#',                        'auth.php',      'auth_forgot'],
    ['POST', '#^auth/reset$#',                         'auth.php',      'auth_reset'],
    ['POST', '#^auth/otp/request$#',                   'auth.php',      'auth_otp_request'],
    ['POST', '#^auth/otp/verify$#',                    'auth.php',      'auth_otp_verify'],
    ['GET',  '#^countries$#',                          'auth.php',      'auth_countries'],
    ['POST', '#^account/avatar$#',                     'account.php',   'account_avatar'],
    ['DELETE','#^account/avatar$#',                    'account.php',   'account_avatar_delete'],
    ['PUT',  '#^account/preferences$#',                'account.php',   'account_preferences'],
    ['PUT',  '#^account/profile$#',                    'account.php',   'account_profile'],
    ['POST', '#^account/password$#',                   'account.php',   'account_password'],
    ['GET',  '#^account/orders$#',                     'account.php',   'account_orders'],
    ['GET',  '#^account/addresses$#',                  'account.php',   'account_addresses'],
    ['POST', '#^account/addresses$#',                  'account.php',   'account_address_save'],
    ['DELETE','#^account/addresses/(\d+)$#',           'account.php',   'account_address_delete'],
    ['POST', '#^orders$#',                             'orders.php',    'orders_create'],
    ['GET',  '#^orders/([A-Z0-9]+)$#',                 'orders.php',    'orders_show'],
    ['POST', '#^orders/([A-Z0-9]+)/cancel$#',          'orders.php',    'orders_cancel'],
    ['POST', '#^orders/([A-Z0-9]+)/pay$#',             'payments.php',  'payments_retry'],
    ['GET',  '#^orders/([A-Z0-9]+)/invoice$#',         'orders.php',    'orders_invoice'],
    ['GET',  '#^orders/([A-Z0-9]+)/returns$#',         'orders.php',    'orders_return_options'],
    ['POST', '#^orders/([A-Z0-9]+)/returns$#',         'orders.php',    'orders_return_create'],
    ['POST', '#^orders/([A-Z0-9]+)/returns/([A-Z0-9]+)/cancel$#', 'orders.php', 'orders_return_cancel'],
    ['GET',  '#^orders/([A-Z0-9]+)/credit-notes/(\d+)$#', 'orders.php', 'orders_credit_note'],
    ['POST', '#^payments/cashfree/verify$#',           'payments.php',  'payments_cashfree_verify'],
    ['POST', '#^payments/razorpay/verify$#',           'payments.php',  'payments_razorpay_verify'],
    ['POST', '#^payments/cashfree/webhook$#',          'payments.php',  'payments_cashfree_webhook'],
    ['POST', '#^payments/razorpay/webhook$#',          'payments.php',  'payments_razorpay_webhook'],
    ['POST', '#^visit$#',                              'visit.php',     'visit_collect'],
    ['POST', '#^newsletter$#',                         'misc.php',      'misc_newsletter'],
    ['GET',  '#^cron/run$#',                           'misc.php',      'misc_cron'],
    ['GET',  '#^health$#',                             'misc.php',      'misc_health'],
    ['POST', '#^contact$#',                            'misc.php',      'misc_contact'],
];

try {
    foreach ($routes as [$m, $re, $file, $fn]) {
        if ($m !== $method || !preg_match($re, $path, $mm)) {
            continue;
        }
        require_once __DIR__ . '/handlers/' . $file;
        array_shift($mm);
        $result = $fn(...$mm);
        json_ok($result);
    }
    json_fail('Not found: ' . $path, 404);
} catch (ApiError $e) {
    json_fail($e->getMessage(), $e->status, $e->errors);
} catch (Throwable $e) {
    error_log('[api] ' . $method . ' /' . $path . ' — ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_fail(cfg('app.debug') ? $e->getMessage() : 'Something went wrong. Please try again.', 500);
}
