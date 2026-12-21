<?php
declare(strict_types=1);

function catalog_categories(): array
{
    $rows = db_all('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.active = 1) AS product_count FROM categories c WHERE c.active = 1 ORDER BY c.sort, c.name');
    foreach ($rows as &$c) {
        $c['image'] = media_url($c['image'], 600);
        $c['product_count'] = (int) $c['product_count'];
        $c['name_en'] = $c['name'];
        $c['name'] = tr((string) $c['name'], $c['name_hi'] ?? null);
    }
    return $rows;
}

function catalog_products(): array
{
    $where = ['p.active = 1'];
    $params = [];
    $category = null;

    if (($slug = trim((string) ($_GET['category'] ?? ''))) !== '') {
        $category = db_row('SELECT * FROM categories WHERE slug = ? AND active = 1', [$slug]);
        if (!$category) {
            throw new ApiError('Category not found.', 404);
        }
        $where[] = 'p.category_id = ?';
        $params[] = $category['id'];
    }
    if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') {
        $where[] = '(p.name LIKE ? OR p.short_desc LIKE ? OR p.tags LIKE ? OR p.sku LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if (($series = trim((string) ($_GET['series'] ?? ''))) !== '') {
        $where[] = 'p.series = ?';
        $params[] = $series;
    }
    // products chosen by hand in the visual designer
    $slugs = array_slice(array_filter(explode(',', (string) ($_GET['slugs'] ?? '')), fn($s) => preg_match('/^[a-z0-9-]{1,190}$/', $s)), 0, 24);
    if ($slugs) {
        $where[] = 'p.slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')';
        array_push($params, ...array_values($slugs));
    }
    if (!empty($_GET['new'])) {
        $where[] = 'p.new_arrival = 1';
    }
    if (!empty($_GET['best'])) {
        $where[] = 'p.best_seller = 1';
    }
    if (!empty($_GET['sale'])) {
        $where[] = 'p.mrp > p.price';
    }
    if (!empty($_GET['in_stock'])) {
        $where[] = 'p.stock > 0';
    }
    if (is_numeric($_GET['min'] ?? null)) {
        $where[] = 'p.price >= ?';
        $params[] = (float) $_GET['min'];
    }
    if (is_numeric($_GET['max'] ?? null)) {
        $where[] = 'p.price <= ?';
        $params[] = (float) $_GET['max'];
    }
    if (($size = trim((string) ($_GET['size'] ?? ''))) !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = ? AND v.stock > 0)';
        $params[] = $size;
    }
    if (($color = trim((string) ($_GET['color'] ?? ''))) !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.color = ?)';
        $params[] = $color;
    }

    $sort = match ($_GET['sort'] ?? 'featured') {
        'new'        => 'p.created_at DESC',
        'price_asc'  => 'p.price ASC',
        'price_desc' => 'p.price DESC',
        'popular'    => 'p.sold DESC, p.views DESC',
        'discount'   => '(p.mrp - p.price) / p.mrp DESC',
        default      => 'p.featured DESC, p.new_arrival DESC, p.sold DESC',
    };
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per  = min(48, max(6, (int) ($_GET['per_page'] ?? 24)));
    $w = implode(' AND ', $where);

    $total = (int) db_val("SELECT COUNT(*) FROM products p WHERE $w", $params);
    $rows = db_all(PRODUCT_CARD_SQL . " WHERE $w ORDER BY $sort LIMIT $per OFFSET " . (($page - 1) * $per), $params);

    // Facets for the filter rail
    $sizes  = db_all('SELECT v.size, COUNT(DISTINCT v.product_id) AS n FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1 AND v.size IS NOT NULL GROUP BY v.size ORDER BY FIELD(v.size, "XS","S","M","L","XL","XXL"), v.size');
    $colors = db_all('SELECT v.color, v.color_hex, COUNT(DISTINCT v.product_id) AS n FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1 AND v.color IS NOT NULL GROUP BY v.color, v.color_hex ORDER BY n DESC');
    $range  = db_row('SELECT MIN(price) AS min, MAX(price) AS max FROM products WHERE active = 1');

    return [
        'category' => $category ? ['id' => (int) $category['id'], 'name' => tr((string) $category['name'], $category['name_hi'] ?? null), 'slug' => $category['slug'], 'description' => $category['description'], 'image' => media_url($category['image'], 900)] : null,
        'products' => array_map('product_card', $rows),
        'total'    => $total,
        'page'     => $page,
        'per_page' => $per,
        'pages'    => (int) ceil($total / $per),
        'facets'   => [
            'sizes'  => array_map(fn($r) => ['value' => $r['size'], 'count' => (int) $r['n']], $sizes),
            'colors' => array_map(fn($r) => ['value' => $r['color'], 'hex' => $r['color_hex'], 'count' => (int) $r['n']], $colors),
            'price'  => ['min' => (float) ($range['min'] ?? 0), 'max' => (float) ($range['max'] ?? 0)],
        ],
    ];
}

function catalog_product(string $slug): array
{
    $p = db_row(PRODUCT_CARD_SQL . ' WHERE p.slug = ? AND p.active = 1', [$slug]);
    if (!$p) {
        throw new ApiError('Product not found.', 404);
    }
    dbq('UPDATE products SET views = views + 1 WHERE id = ?', [$p['id']]);
    $images = db_all('SELECT id, path, alt FROM product_images WHERE product_id = ? ORDER BY sort, id', [$p['id']]);
    $variants = db_all('SELECT id, size, color, color_hex, sku, price_delta, stock FROM product_variants WHERE product_id = ? ORDER BY sort, id', [$p['id']]);

    $card = product_card($p);
    return $card + [
        'short_desc'  => $p['short_desc'],
        'description' => $p['description'],
        'fabric'      => $p['fabric'],
        'care'        => $p['care'],
        'fit_notes'   => $p['fit_notes'],
        'gst_rate'    => (float) $p['gst_rate'],
        'hsn'         => $p['hsn'],
        'stock'       => (int) $p['stock'],
        'images'      => array_map(fn($i) => ['id' => (int) $i['id'], 'url' => media_url($i['path'], 1200), 'thumb' => media_url($i['path'], 200), 'zoom' => media_url($i['path'], 1600), 'alt' => $i['alt'] ?: $p['name']], $images),
        'variants'    => array_map(fn($v) => [
            'id' => (int) $v['id'], 'size' => $v['size'], 'color' => $v['color'], 'color_hex' => $v['color_hex'],
            'sku' => $v['sku'], 'price' => (float) $p['price'] + (float) $v['price_delta'], 'stock' => (int) $v['stock'],
        ], $variants),
        'sizes'  => array_values(array_unique(array_filter(array_column($variants, 'size')))),
        'shipping' => [
            'free_min'  => Settings::float('free_shipping_min', 1999),
            'fee'       => Settings::float('shipping_fee', 79),
            'cod'       => Settings::bool('cod_enabled', true),
            'processing'=> Settings::get('processing_days', '1–2'),
            'delivery'  => Settings::get('delivery_days', '3–7'),
            'returns'   => Settings::get('return_window_days', '7'),
        ],
    ];
}

function catalog_related(string $slug): array
{
    $p = db_row('SELECT id, category_id, series FROM products WHERE slug = ? AND active = 1', [$slug]);
    if (!$p) {
        return [];
    }
    $rows = db_all(PRODUCT_CARD_SQL . ' WHERE p.active = 1 AND p.id <> ? AND (p.category_id = ? OR p.series = ?) ORDER BY (p.category_id = ?) DESC, p.sold DESC LIMIT 8', [$p['id'], $p['category_id'], $p['series'], $p['category_id']]);
    return array_map('product_card', $rows);
}

function catalog_suggest(): array
{
    $q = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($q) < 2) {
        return ['products' => [], 'categories' => []];
    }
    $like = '%' . $q . '%';
    return [
        'products'   => array_map('product_card', db_all(PRODUCT_CARD_SQL . ' WHERE p.active = 1 AND (p.name LIKE ? OR p.tags LIKE ?) ORDER BY p.sold DESC LIMIT 6', [$like, $like])),
        'categories' => db_all('SELECT name, slug FROM categories WHERE active = 1 AND name LIKE ? LIMIT 4', [$like]),
    ];
}

function catalog_coupons(): array
{
    $now = date('Y-m-d H:i:s');
    return db_all('SELECT code, title, description, type, value, min_order, max_discount FROM coupons WHERE active = 1 AND show_on_site = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY id', [$now, $now]);
}

/**
 * POST /products/{slug}/viewing — the open product page calls this every 25 seconds.
 * It records that this visitor still has the page open and returns how many visitors do. Real numbers only.
 */
function catalog_viewing(string $slug): array
{
    $cfg = Design::viewers();
    if (!$cfg['enabled']) {
        return ['enabled' => false];
    }
    $id = (int) db_val('SELECT id FROM products WHERE slug = ? AND active = 1', [$slug]);
    if (!$id) {
        throw new ApiError('Product not found.', 404);
    }
    $vid = strtolower(str_input('vid'));
    if (preg_match('/^[a-f0-9]{16,40}$/', $vid) && ip_rate_ok('viewing', 120, 60)) {
        // one entry per browser; the network address is mixed in so a made-up id cannot stand in for another visitor
        $visitor = sha1(client_ip() . '|' . $vid);
        if (input('leaving')) {
            dbq('DELETE FROM product_viewers WHERE product_id = ? AND visitor = ?', [$id, $visitor]);
        } else {
            dbq('INSERT INTO product_viewers (product_id, visitor, seen_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE seen_at = VALUES(seen_at)', [$id, $visitor, date('Y-m-d H:i:s')]);
        }
        if (random_int(1, 30) === 1) {
            dbq('DELETE FROM product_viewers WHERE seen_at < ?', [date('Y-m-d H:i:s', time() - 600)]);
        }
    }
    return ['enabled' => true, 'count' => Design::viewerCount($id), 'min' => $cfg['min'], 'style' => $cfg['style'], 'color' => $cfg['color']];
}
