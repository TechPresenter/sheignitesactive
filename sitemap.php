<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8');
$site = rtrim((string) cfg('app.url'), '/');
$urls = [[$site . '/', date('Y-m-d'), 'daily', '1.0'], [$site . '/shop', date('Y-m-d'), 'daily', '0.9'], [$site . '/about', null, 'monthly', '0.5'], [$site . '/contact', null, 'monthly', '0.5']];
foreach (db_all('SELECT slug FROM categories WHERE active = 1 ORDER BY sort') as $c) {
    $urls[] = [$site . '/shop/' . $c['slug'], date('Y-m-d'), 'daily', '0.8'];
}
foreach (db_all('SELECT slug, COALESCE(updated_at, created_at) AS m FROM products WHERE active = 1 ORDER BY id') as $p) {
    $urls[] = [$site . '/product/' . $p['slug'], substr((string) $p['m'], 0, 10), 'weekly', '0.7'];
}
$urls[] = [$site . '/faqs', null, 'monthly', '0.5'];
$urls[] = [$site . '/size-guide', null, 'monthly', '0.5'];
$urls[] = [$site . '/sitemap', null, 'weekly', '0.3'];
$urls[] = [$site . '/reels', null, 'weekly', '0.6'];
$urls[] = [$site . '/blog', date('Y-m-d'), 'weekly', '0.6'];
foreach (db_all("SELECT slug, COALESCE(updated_at, published_at) AS m FROM blog_posts WHERE status = 'published' AND published_at <= NOW() AND noindex = 0") as $p) {
    $urls[] = [$site . '/blog/' . $p['slug'], substr((string) $p['m'], 0, 10), 'monthly', '0.6'];
}
foreach (db_all('SELECT slug, updated_at FROM pages WHERE active = 1') as $p) {
    $urls[] = [$site . '/pages/' . $p['slug'], $p['updated_at'] ? substr($p['updated_at'], 0, 10) : null, 'yearly', '0.3'];
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$loc, $mod, $freq, $pri]) {
    echo '  <url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc>' . ($mod ? '<lastmod>' . $mod . '</lastmod>' : '') . '<changefreq>' . $freq . '</changefreq><priority>' . $pri . '</priority></url>' . "\n";
}
echo '</urlset>';
