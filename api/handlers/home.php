<?php
declare(strict_types=1);

function home_settings(): array
{
    $s = Settings::publicSet();
    $s['cashfree_available'] = (bool) cfg('payments.cashfree.enabled') && cfg('payments.cashfree.app_id') !== '';
    $s['razorpay_available'] = (bool) cfg('payments.razorpay.enabled') && cfg('payments.razorpay.key_id') !== '';
    $s['razorpay_key_id'] = cfg('payments.razorpay.key_id');
    $s['cashfree_mode'] = cfg('payments.cashfree.mode');
    $s['default_gateway'] = cfg('payments.default', 'cashfree');
    $s['base_url'] = cfg('app.url');
    // On a development install, empty contact fields get obvious stand-in values so the header, footer and contact page
    // can be reviewed. They are never sent when app.env is 'production'.
    $s['demo_contact'] = false;
    if (cfg('app.env') !== 'production') {
        $preview = ['store_phone' => '+91 98XXX XXXXX', 'store_email' => 'care@yourdomain.in', 'instagram_url' => 'https://www.instagram.com/', 'facebook_url' => 'https://www.facebook.com/', 'youtube_url' => 'https://www.youtube.com/'];
        foreach ($preview as $k => $v) {
            if (empty($s[$k])) {
                $s[$k] = $v;
                $s['demo_contact'] = true;
            }
        }
    }
    $s['card'] = Design::card();
    $s['announcement_text'] = tr((string) ($s['announcement_text'] ?? ''), Settings::get('announcement_text_hi'));
    $s['lang'] = lang();
    return array_merge($s, Storefront::publicFlags());
}

/** Published page designs. index.php normally prints them into the page; this answers the development server. */
function home_layout(): array
{
    return Builder::boot();
}

function home_index(): array
{
    $now = date('Y-m-d H:i:s');
    $banners = db_all('SELECT * FROM banners WHERE active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY position, sort, id', [$now, $now]);
    $byPos = [];
    foreach ($banners as $b) {
        $fullWidth = str_starts_with((string) $b['position'], 'home_');
        $b['image'] = media_url($b['image'], $fullWidth ? 2000 : 1200);
        $b['image_mobile'] = media_url($b['image_mobile'] ?? null, 900);
        $b['show_text'] = (bool) (int) ($b['show_text'] ?? 1);
        $byPos[$b['position']][] = $b;
    }

    $categories = db_all('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.active = 1) AS product_count,
        (SELECT MIN(p.price) FROM products p WHERE p.category_id = c.id AND p.active = 1) AS min_price,
        (SELECT MAX(ROUND(100 - p.price / p.mrp * 100)) FROM products p WHERE p.category_id = c.id AND p.active = 1 AND p.mrp > p.price) AS max_discount,
        (SELECT i.path FROM product_images i JOIN products p ON p.id = i.product_id WHERE p.category_id = c.id AND p.active = 1 ORDER BY (i.path LIKE "products/ph-%"), p.sold DESC, i.sort LIMIT 1) AS cover
        FROM categories c WHERE c.active = 1 AND c.show_home = 1 ORDER BY c.sort, c.name');
    foreach ($categories as &$c) {
        $c['image'] = media_url($c['image'], 600);
        $c['cover'] = $c['image'] ?: media_url($c['cover'], 600);
        $c['product_count'] = (int) $c['product_count'];
        $c['name_en'] = $c['name'];
        $c['name'] = tr((string) $c['name'], $c['name_hi'] ?? null);
        $c['min_price'] = $c['min_price'] !== null ? (float) $c['min_price'] : null;
        $c['max_discount'] = (int) ($c['max_discount'] ?? 0);
    }
    unset($c);

    $new = array_map('product_card', db_all(PRODUCT_CARD_SQL . ' WHERE p.active = 1 AND p.new_arrival = 1 ORDER BY p.created_at DESC LIMIT 10'));
    $featured = array_map('product_card', db_all(PRODUCT_CARD_SQL . ' WHERE p.active = 1 AND p.featured = 1 ORDER BY p.sold DESC LIMIT 8'));
    $best = array_map('product_card', db_all(PRODUCT_CARD_SQL . ' WHERE p.active = 1 AND p.best_seller = 1 ORDER BY p.sold DESC LIMIT 8'));

    $seriesRows = db_all('SELECT DISTINCT series FROM products WHERE active = 1 AND series IS NOT NULL AND series <> "" ORDER BY series');
    $series = [];
    foreach ($seriesRows as $r) {
        $series[] = [
            'name'     => $r['series'],
            'products' => array_map('product_card', db_all(PRODUCT_CARD_SQL . ' WHERE p.active = 1 AND p.series = ? ORDER BY p.featured DESC, p.sold DESC LIMIT 8', [$r['series']])),
        ];
    }

    $coupons = db_all('SELECT code, title, description, type, value, min_order FROM coupons WHERE active = 1 AND show_on_site = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY id LIMIT 4', [$now, $now]);

    $testimonials = db_all('SELECT r.name, r.rating, r.title, r.body, p.name AS product_name, p.slug AS product_slug FROM reviews r JOIN products p ON p.id = r.product_id WHERE r.status = "approved" AND r.rating >= 4 AND r.body IS NOT NULL AND r.id IN (SELECT MAX(id) FROM reviews WHERE status = "approved" GROUP BY name, body) ORDER BY r.created_at DESC LIMIT 6');
    foreach ($testimonials as &$t) {
        $t['rating'] = (int) $t['rating'];
    }
    unset($t);

    // Offer strip: store-wide perks first, then public coupons
    $offers = [];
    $freeMin = Settings::float('free_shipping_min', 1999);
    if ($freeMin > 0) {
        $offers[] = ['badge' => tr('FREE SHIPPING', 'फ्री शिपिंग'), 'title' => tr('Free shipping on prepaid orders above ' . money($freeMin), money($freeMin) . ' से ऊपर के प्रीपेड ऑर्डर पर फ्री शिपिंग'), 'code' => null, 'link' => '/shop'];
    }
    foreach ($coupons as $cp) {
        $value = $cp['type'] === 'percent' ? (float) $cp['value'] . '% off' : ($cp['type'] === 'fixed' ? money($cp['value']) . ' off' : 'Free shipping');
        $valueHi = $cp['type'] === 'percent' ? (float) $cp['value'] . '% की छूट' : ($cp['type'] === 'fixed' ? money($cp['value']) . ' की छूट' : 'फ्री शिपिंग');
        $offers[] = ['badge' => $cp['code'], 'title' => tr('Extra ' . $value . ((float) $cp['min_order'] > 0 ? ' on orders above ' . money($cp['min_order']) : '') . ' with code ' . $cp['code'], 'कोड ' . $cp['code'] . ' से ' . ((float) $cp['min_order'] > 0 ? money($cp['min_order']) . ' से ऊपर के ऑर्डर पर ' : '') . 'अतिरिक्त ' . $valueHi), 'code' => $cp['code'], 'link' => '/shop'];
    }
    if (Settings::bool('cod_enabled', true)) {
        $offers[] = ['badge' => 'COD', 'title' => tr('Cash on delivery available across India', 'पूरे भारत में कैश ऑन डिलीवरी उपलब्ध'), 'code' => null, 'link' => '/pages/shipping-delivery-policy'];
    }
    $offers[] = ['badge' => tr('EXCHANGE', 'एक्सचेंज'), 'title' => tr('Easy ' . Settings::get('return_window_days', '7') . '-day size exchange', Settings::get('return_window_days', '7') . ' दिन में आसान साइज़ एक्सचेंज'), 'code' => null, 'link' => '/pages/return-exchange-refund-policy'];

    return [
        'settings'   => home_settings(),
        'offers'     => $offers,
        'sections'   => Storefront::enabledSectionKeys(),
        'content'    => Storefront::content(),
        'testimonials' => $testimonials,
        'banners'    => $byPos,
        'categories' => $categories,
        'new_arrivals' => $new,
        'featured'   => $featured,
        'best_sellers' => $best,
        'shelf_banners' => Design::shelfBannersPublic(),
        'reels'      => home_reels(),
        'showcase'   => home_showcase($byPos['home_showcase'][0] ?? null),
        'series'     => $series,
        'coupons'    => $coupons,
        'stats'      => [
            ['value' => '4-way', 'label' => 'Stretch fabrics'],
            ['value' => '100%', 'label' => 'Squat-proof promise'],
            ['value' => (string) Settings::get('return_window_days', '7') . '-day', 'label' => 'Easy exchange'],
            ['value' => 'Pan-India', 'label' => 'Shipping'],
        ],
    ];
}

/** Shop by Reels block: design plus the first reels, only while the section is switched on. */
function home_reels(): ?array
{
    if (empty($_GET['all']) && !Builder::uses('reels')) {
        return null;
    }
    require_once __DIR__ . '/reels.php';
    $design = Reels::design();
    return ['design' => $design, 'items' => reels_items($design['home_limit'])];
}

/** Phone slider: products that slide through a phone frame, with an optional banner above or below. */
function home_showcase(?array $banner): ?array
{
    if (empty($_GET['all']) && !Builder::uses('showcase')) {
        return null;
    }
    $d = Design::showcase();
    $where = ['new_arrivals' => 'p.new_arrival = 1', 'best_sellers' => 'p.best_seller = 1', 'featured' => 'p.featured = 1', 'latest' => '1'][$d['source']];
    $order = $d['source'] === 'best_sellers' ? 'p.sold DESC' : 'p.created_at DESC, p.id DESC';
    // Real photos first, so drawn placeholders never lead the slider
    $rows = db_all(PRODUCT_CARD_SQL . " WHERE p.active = 1 AND $where ORDER BY ((SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) LIKE 'products/ph-%'), $order LIMIT " . (int) $d['limit']);
    return ['design' => $d, 'banner' => $d['banner_place'] === 'none' ? null : $banner, 'items' => array_map('product_card', $rows)];
}