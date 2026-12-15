<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
$site = rtrim((string) cfg('app.url'), '/');
$base = rtrim((string) cfg('app.base_path', '/'), '/');
echo "User-agent: *\n";
if (Settings::bool('maintenance_mode')) {
    echo "Disallow: /\n";
} else {
    foreach (['admin/', 'api/', 'cart', 'checkout', 'account', 'order/', 'wishlist'] as $p) {
        echo "Disallow: $base/$p\n";
    }
    echo "Allow: $base/\n";
}
$extra = trim((string) Settings::get('robots_extra', ''));
if ($extra !== '') {
    echo $extra . "\n";
}
echo "\nSitemap: $site/sitemap.xml\n";
