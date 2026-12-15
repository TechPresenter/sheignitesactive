<?php
/** Seed data for SHE IGNITES ACTIVE & CO. Included by install.php. */
declare(strict_types=1);

$db = db();
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['order_items','orders','product_variants','product_images','products','categories','banners','coupons','pages','pincode_rules','settings','admin_users'] as $t) {
    $db->exec("TRUNCATE TABLE `$t`");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

/* ---------- Settings ---------- */
$settings = [
    'store_name'        => 'SHE IGNITES ACTIVE & CO',
    'store_tagline'     => 'Move. Ignite. Become.',
    'legal_name'        => 'Mahima Dubey (Proprietorship)',
    'gstin'             => '07BMSPD8073K1ZG',
    'store_address'     => 'Third Floor, Back Side, C-45B, Anand Vihar, Uttam Nagar, New Delhi, South West Delhi, Delhi – 110059',
    'store_state'       => 'Delhi',
    'store_state_code'  => '07',
    'store_email'       => '',
    'store_phone'       => '',
    'store_whatsapp'    => '',
    'store_maps_url'    => 'https://maps.app.goo.gl/KrKb77JPcvCKXvmX8',
    'announcement_text' => 'Free standard shipping on prepaid orders above ₹1,999 · 7-day easy exchange · Ships across India',
    'free_shipping_min' => '1999',
    'shipping_fee'      => '79',
    'cod_enabled'       => '1',
    'cod_fee'           => '49',
    'cod_free_shipping' => '0',
    'cod_max_order'     => '5000',
    'processing_days'   => '1–2',
    'delivery_days'     => '3–7',
    'return_window_days'=> '7',
    'international_enabled' => '0',
    'blocked_pincode_prefixes' => '',
    'default_gateway'   => 'cashfree',
    'cashfree_enabled'  => '1',
    'razorpay_enabled'  => '1',
    'invoice_prefix'    => 'SI/' . (date('n') >= 4 ? date('y') . '-' . (date('y') + 1) : (date('y') - 1) . '-' . date('y')) . '/',
    'invoice_seq'       => '0',
    'instagram_url'     => '',
    'facebook_url'      => '',
    'youtube_url'       => '',
    'about_text'        => 'SHE IGNITES ACTIVE & CO is a New Delhi-born activewear label for women who move on their own terms. We design buttery-soft, squat-proof, sweat-wicking pieces that go from studio to street — cut for Indian bodies, in colours that feel like you.',
];
foreach ($settings as $k => $v) {
    Settings::set($k, $v);
}

/* ---------- Admin ----------
 * Sign-in details come from config/seed-admin.php (see seed-admin.sample.php) or the SI_ADMIN_EMAIL / SI_ADMIN_PASSWORD
 * environment variables. With neither, a random password is made and shown once. */
$seedAdmin = is_file(__DIR__ . '/../config/seed-admin.php') ? (array) require __DIR__ . '/../config/seed-admin.php' : [];
$adminEmail = (string) ($seedAdmin['email'] ?? (getenv('SI_ADMIN_EMAIL') ?: 'admin@sheignites.in'));
$adminPass = (string) ($seedAdmin['password'] ?? (getenv('SI_ADMIN_PASSWORD') ?: ''));
if ($adminPass === '') {
    $adminPass = bin2hex(random_bytes(8));
    echo "Admin sign-in: $adminEmail / $adminPass  (shown once, change it in My profile)\n";
}
db_insert('admin_users', [
    'name' => 'Mahima Dubey', 'email' => $adminEmail,
    'password_hash' => password_hash($adminPass, PASSWORD_DEFAULT),
    'role' => 'owner', 'active' => 1, 'created_at' => now(),
]);

/* ---------- Categories ---------- */
$cats = [
    ['Sports Bras',   'sports-bras',  'bra',       'Supportive, strappy, seamless — bras built to move.'],
    ['Tops & Tees',   'tops-tees',    'tee',       'Cropped tees, tanks and long sleeves.'],
    ['Leggings',      'leggings',     'leggings',  'High-rise, squat-proof, second-skin leggings.'],
    ['Shorts',        'shorts',       'shorts',    'Biker, running and lounge shorts.'],
    ['Skirts & Skorts','skirts',      'skirt',     'Pleated tennis skirts with built-in shorts.'],
    ['Dresses',       'dresses',      'dress',     'Active dresses with built-in support.'],
    ['Jumpsuits',     'jumpsuits',    'jumpsuit',  'One-and-done unitards and jumpsuits.'],
    ['Jackets',       'jackets',      'jacket',    'Zip-ups, shrugs and layers.'],
    ['Co-ord Sets',   'sets',         'set',       'Matching sets, ready in one click.'],
];
$catId = [];
foreach ($cats as $i => [$name, $slug, $icon, $desc]) {
    $catId[$slug] = db_insert('categories', ['name' => $name, 'slug' => $slug, 'icon' => $icon, 'description' => $desc, 'sort' => $i + 1, 'show_home' => 1, 'active' => 1]);
}

/* ---------- Products ---------- */
$sizes = ['XS', 'S', 'M', 'L', 'XL'];
$palette = [
    'Navy'      => '#2f4463', 'Sky Blue' => '#a9cbe8', 'Rose'  => '#c98b8b', 'Blush' => '#e8c4c4',
    'Sage'      => '#9fb3a0', 'Lavender' => '#b8a7d9', 'Plum'  => '#5c4150', 'Black' => '#1f1f1f',
    'Cream'     => '#efe6d8', 'Cocoa'    => '#6b4f45', 'Olive' => '#6f7a56', 'Wine'  => '#7a2e3f',
];

$products = [
    // name, slug, category, series, price, mrp, colors, flags[featured,new,best], short, fabric, images
    ['Halter Contrast Co-ord Set — Shrug, Cami & Wide-leg Pant', 'halter-contrast-coord-set', 'sets', 'Set', 2899, 3999, ['Navy'], [1,1,1],
        'Three-piece set: thumbhole shrug, V-neck halter cami with built-in bra and fold-over wide-leg pants in a sky-blue contrast trim.',
        '78% Nylon, 22% Spandex · 4-way stretch · Buttery-soft brushed finish',
        ['products/halter-set-1.jpg', 'products/halter-set-2.jpg', 'products/halter-set-3.jpg', 'products/halter-set-4.jpg']],
    ['Quick-dry Breathable Yoga Dress', 'quick-dry-yoga-dress', 'dresses', 'Dress', 1799, 2499, ['Navy', 'Cream', 'Blush'], [1,1,0],
        'Scoop-neck active dress with a built-in shelf bra and attached shorts. Flared hem, hidden pocket.',
        '85% Polyamide, 15% Elastane · Quick-dry · UPF 50+', []],
    ['Cut-out Back Tennis Dress', 'cut-out-back-tennis-dress', 'dresses', 'Dress', 1899, 2699, ['Cream', 'Black', 'Lavender'], [0,1,0],
        'Square-neck tennis dress with a side slit, contrast piping and built-in shorts with a ball pocket.',
        '80% Nylon, 20% Spandex · Sweat-wicking · Anti-glare lining', []],
    ['Bubble-hem Two-piece Dress Set', 'bubble-hem-dress-set', 'dresses', 'Dress', 2099, 2899, ['Cream', 'Sage'], [0,1,0],
        'Ribbed tank with a bubble-hem skort. Sold as a set.',
        'Ribbed 92% Polyester, 8% Spandex', []],
    ['Open-back Pleated Skort Set', 'open-back-pleated-skort-set', 'skirts', 'Dress', 1999, 2799, ['Sage', 'Lavender', 'Cream'], [0,0,1],
        'Cross-back bra top with a high-waist pleated A-line skort. Built-in shorts with phone pocket.',
        '80% Nylon, 20% Spandex', []],
    ['High-waist Colour-block Pleated Skirt', 'colour-block-pleated-skirt', 'skirts', 'Dress', 1299, 1799, ['Sky Blue', 'Blush', 'Cream'], [0,0,0],
        'Knife pleats with a contrast waistband and built-in liner shorts.',
        '85% Polyester, 15% Spandex', []],
    ['Zip-front Short-sleeve Yoga Jumpsuit', 'zip-front-yoga-jumpsuit', 'jumpsuits', 'Jumpsuit', 2499, 3299, ['Navy', 'Plum', 'Sky Blue'], [1,1,0],
        'Mock-neck jumpsuit with a half zip, contour seams and a bike-short length. Built-in bra padding.',
        '75% Nylon, 25% Spandex · Compressive · Squat-proof', []],
    ['Backless Flared-leg Unitard', 'backless-flared-unitard', 'jumpsuits', 'Jumpsuit', 2299, 2999, ['Navy', 'Black', 'Cocoa'], [0,1,0],
        'Scoop-back unitard with micro-flare legs and a seamless bust panel.',
        '78% Nylon, 22% Spandex', []],
    ['Mock-neck Zip Fitness Jumpsuit', 'mock-neck-zip-fitness-jumpsuit', 'jumpsuits', 'Jumpsuit', 2599, 3399, ['Sky Blue', 'Rose'], [0,0,0],
        'Full-length zip jumpsuit with corset-style piping and thumbholes.',
        '76% Polyamide, 24% Elastane', []],
    ['Cut-out Back Scrunch Romper', 'cut-out-back-scrunch-romper', 'jumpsuits', 'Jumpsuit', 1999, 2699, ['Rose', 'Olive', 'Black'], [0,0,1],
        'Keyhole-back romper with scrunch detail and a V-waist.',
        '80% Nylon, 20% Spandex', []],
    ['Quick-dry Yoga Tee', 'quick-dry-yoga-tee', 'tops-tees', 'Set', 999, 1399, ['Plum', 'Sage', 'Cream', 'Black'], [0,0,1],
        'Slim-fit short-sleeve tee with thumbholes and a cropped length.',
        'Brushed 87% Nylon, 13% Spandex', []],
    ['Racerback Sports Tank', 'racerback-sports-tank', 'tops-tees', 'Set', 899, 1299, ['Plum', 'Navy', 'Blush'], [0,0,0],
        'I-back tank with built-in bra and a longline hem.',
        '87% Nylon, 13% Spandex', []],
    ['Long-sleeve Zip Pocket Jacket', 'long-sleeve-zip-pocket-jacket', 'jackets', 'Set', 2199, 2899, ['Plum', 'Black', 'Cream'], [1,0,0],
        'Fitted full-zip jacket with zip pockets, thumbholes and a high collar.',
        'Brushed 87% Nylon, 13% Spandex · Mid-weight', []],
    ['Halter Open-back Sports Bra', 'halter-open-back-sports-bra', 'sports-bras', 'Set', 1099, 1499, ['Plum', 'Rose', 'Navy', 'Black'], [1,0,1],
        'Medium-support halter bra with a strappy open back and removable pads.',
        '87% Nylon, 13% Spandex', []],
    ['Brushed High-rise Biker Shorts', 'brushed-high-rise-biker-shorts', 'shorts', 'Set', 1099, 1499, ['Plum', 'Black', 'Sage', 'Cocoa'], [0,0,1],
        '6" inseam, V-waist, scrunch seam and a hidden waistband pocket.',
        'Brushed 75% Nylon, 25% Spandex · Squat-proof', []],
    ['Scrunch-butt High-rise Leggings', 'scrunch-butt-high-rise-leggings', 'leggings', 'Set', 1499, 1999, ['Plum', 'Black', 'Navy', 'Wine'], [1,0,1],
        'Contour seams, 26" inseam, no front seam, side drop-in pocket.',
        'Brushed 75% Nylon, 25% Spandex · Squat-proof', []],
    ['Brushed Capri Leggings', 'brushed-capri-leggings', 'leggings', 'Set', 1299, 1799, ['Plum', 'Navy', 'Olive'], [0,0,0],
        '21" capri length with a high-rise waistband and flat-lock seams.',
        'Brushed 75% Nylon, 25% Spandex', []],
    ['Fold-over Wide-leg Lounge Pants', 'fold-over-wide-leg-pants', 'leggings', 'Set', 1699, 2299, ['Plum', 'Navy', 'Black', 'Cream'], [1,1,0],
        'Fold-over waistband, relaxed wide leg, full length. Pairs with the halter set.',
        '78% Nylon, 22% Spandex', []],
];

$seq = 1;
foreach ($products as $i => [$name, $slug, $cat, $series, $price, $mrp, $colors, $flags, $short, $fabric, $images]) {
    $pid = db_insert('products', [
        'category_id' => $catId[$cat], 'name' => $name, 'slug' => $slug, 'sku' => 'SI-' . str_pad((string) ($i + 1001), 4, '0', STR_PAD_LEFT),
        'short_desc'  => $short,
        'description' => '<p>' . e($short) . '</p><p>Designed in New Delhi for every kind of movement — yoga, pilates, gym, run or the coffee after. Four-way stretch keeps up with you, the brushed hand-feel stays soft wash after wash, and the fit is cut for Indian bodies.</p><ul><li>Squat-proof, opaque fabric</li><li>Sweat-wicking and quick-dry</li><li>Flat-lock seams, no chafing</li><li>Model is 5\'6" and wears size S</li></ul>',
        'fabric' => $fabric, 'care' => 'Machine wash cold with like colours. Do not bleach. Do not tumble dry. Dry in shade. Do not iron prints.',
        'fit_notes' => 'True to size. Size up for a relaxed fit.',
        'price' => $price, 'mrp' => $mrp, 'gst_rate' => $price > 1000 ? 12 : 5, 'hsn' => in_array($cat, ['sports-bras']) ? '6212' : '6104',
        'stock' => 0, 'featured' => $flags[0], 'new_arrival' => $flags[1], 'best_seller' => $flags[2], 'series' => $series,
        'tags' => strtolower($series . ',' . str_replace('-', ' ', $cat) . ',activewear,gym,yoga'),
        'active' => 1, 'views' => rand(40, 900), 'sold' => rand(5, 140), 'created_at' => date('Y-m-d H:i:s', time() - ($i * 86400 * 2)),
    ]);
    // images
    if (!$images) {
        $images = ['products/ph-' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT) . '.svg'];
        $seq++;
    }
    foreach ($images as $k => $path) {
        db_insert('product_images', ['product_id' => $pid, 'path' => $path, 'alt' => $name, 'sort' => $k]);
    }
    // variants
    $total = 0;
    $s = 0;
    foreach ($colors as $color) {
        foreach ($sizes as $size) {
            $stock = ($size === 'XL' && rand(0, 3) === 0) ? 0 : rand(3, 25);
            $total += $stock;
            db_insert('product_variants', [
                'product_id' => $pid, 'size' => $size, 'color' => $color, 'color_hex' => $palette[$color] ?? '#cccccc',
                'sku' => 'SI-' . ($i + 1001) . '-' . strtoupper(substr(preg_replace('/\s+/', '', $color), 0, 3)) . '-' . $size,
                'price_delta' => 0, 'stock' => $stock, 'sort' => $s++,
            ]);
        }
    }
    db_update('products', ['stock' => $total], 'id = ?', [$pid]);
}

/* ---------- Banners ---------- */
$banners = [
    ['hero', 'Move. Ignite. Become.', 'Buttery-soft, squat-proof activewear designed in New Delhi for every kind of movement.', 'New season · Winter 2026', 'Shop new arrivals', '/shop?sort=new', 'products/halter-set-1.jpg', '#2f4463', 1],
    ['hero', 'The Co-ord Edit', 'Matching sets that go from mat to street in one click.', 'Sets from ₹1,899', 'Shop co-ord sets', '/shop/sets', 'products/halter-set-3.jpg', '#5c4150', 2],
    ['sale', 'Festive Season Sale', 'Up to 30% off selected styles · Use code IGNITE10 for an extra 10% on your first order', 'Limited time', 'Shop the sale', '/shop?sale=1', null, '#b76e79', 1],
    ['collection', 'Skirts & Skorts', 'Pleated, practical, pocketed. The tennis-core edit.', 'Summer collection · Skirt series', 'Explore skirts', '/shop/skirts', 'products/ph-05.svg', '#e8c4c4', 1],
    ['collection', 'Jumpsuits, reimagined', 'One piece. Zero fuss. Lean, trendy and ready to train.', 'New jumpsuits', 'Shop jumpsuits', '/shop/jumpsuits', 'products/ph-06.svg', '#2f4463', 2],
    ['collection', 'Colour selection', 'Plum, navy, sage, blush — build a set in your shade.', 'Set collection', 'Shop sets', '/shop/sets', 'products/halter-set-2.jpg', '#9fb3a0', 3],
];
foreach ($banners as [$pos, $title, $sub, $eyebrow, $cta, $link, $img, $bg, $sort]) {
    db_insert('banners', ['position' => $pos, 'title' => $title, 'subtitle' => $sub, 'eyebrow' => $eyebrow, 'cta_text' => $cta, 'link' => $link, 'image' => $img, 'bg_color' => $bg, 'sort' => $sort, 'active' => 1]);
}

/* ---------- Coupons ---------- */
$coupons = [
    ['IGNITE10', 'First order', '10% off your first order', 'percent', 10, 999, 500, 1],
    ['FREESHIP', 'Free shipping', 'Free shipping on any prepaid order', 'free_shipping', 0, 0, 0, 1],
    ['SET200', 'Co-ord sets', '₹200 off sets above ₹2,499', 'fixed', 200, 2499, 0, 1],
];
foreach ($coupons as [$code, $title, $desc, $type, $value, $min, $max, $show]) {
    db_insert('coupons', ['code' => $code, 'title' => $title, 'description' => $desc, 'type' => $type, 'value' => $value, 'min_order' => $min, 'max_discount' => $max, 'usage_limit' => 0, 'per_user_limit' => 0, 'show_on_site' => $show, 'active' => 1, 'created_at' => now()]);
}

/* ---------- Pincode rules (all-India at launch; remote zones with longer ETA) ---------- */
$rules = [
    ['Delhi NCR', 110000, 110099, 1, 1, '2–4'],
    ['Delhi NCR (Gurugram/Faridabad/Noida/Ghaziabad)', 121000, 122999, 1, 1, '2–4'],
    ['Noida / Ghaziabad', 201000, 201999, 1, 1, '2–4'],
    ['North-East', 780000, 799999, 1, 0, '7–10'],
    ['Jammu & Kashmir / Ladakh', 180000, 194999, 1, 0, '7–10'],
    ['Andaman & Nicobar', 744000, 744999, 0, 0, null],
    ['Lakshadweep', 682550, 682559, 0, 0, null],
];
foreach ($rules as [$label, $from, $to, $serv, $cod, $eta]) {
    db_insert('pincode_rules', ['label' => $label, 'pin_from' => $from, 'pin_to' => $to, 'serviceable' => $serv, 'cod' => $cod, 'eta_days' => $eta]);
}

/* ---------- Pages ---------- */
require __DIR__ . '/pages_seed.php';
foreach ($pages as $i => [$slug, $title, $body]) {
    db_insert('pages', ['slug' => $slug, 'title' => $title, 'body' => $body, 'show_footer' => 1, 'sort' => $i + 1, 'active' => 1, 'updated_at' => now()]);
}

echo "Seeded: " . count($products) . " products, " . count($cats) . " categories, " . count($banners) . " banners, " . count($coupons) . " coupons, " . count($pages) . " pages.\n";

/* ---------- Phase 2: automations, feature flags, sample reviews ---------- */
foreach (['reviews', 'automation_jobs', 'automations', 'carts', 'chat_messages', 'chat_sessions', 'whatsapp_log', 'pincode_cache', 'stock_journal', 'campaigns'] as $t) {
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    $db->exec("TRUNCATE TABLE `$t`");
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
}
Automation::seedDefaults();
foreach (Storefront::FEATURES as $key => [, , $default]) {
    if (Settings::get($key) === null) {
        Settings::set($key, $default);
    }
}
foreach ([
    'chat_enabled' => '1', 'theme_accent' => '#ca2329', 'theme_accent_dark' => '#a81f21', 'chat_name' => 'Ignite Assistant',
    'chat_greeting' => 'Hi! I am your SHE IGNITES assistant. Ask me about sizes, products, offers or your order.',
    'openai_model' => 'gpt-4o-mini', 'recovery_coupon' => 'IGNITE10', 'abandoned_after_minutes' => '45',
    'seo_title' => 'SHE IGNITES ACTIVE & CO — Activewear for Women | Leggings, Sports Bras, Co-ord Sets',
    'seo_description' => 'Shop squat-proof leggings, supportive sports bras, tennis dresses, jumpsuits and co-ord sets. Designed in New Delhi. Free shipping above ₹1,999, COD and 7-day easy exchange.',
    'seo_keywords' => 'activewear for women, gym wear, yoga leggings, sports bra, co-ord set, tennis dress, SHE IGNITES',
    'tax_inclusive' => '1', 'gst_low_rate' => '5', 'gst_high_rate' => '12', 'gst_slab_threshold' => '1000', 'default_hsn' => '6104',
    'shiprocket_pickup_pincode' => '110059', 'shiprocket_pickup_location' => 'Primary', 'shiprocket_webhook_token' => random_token(16),
    'snapkio_language' => 'en', 'low_stock_threshold' => '5', 'cron_key' => random_token(20), 'support_hours' => 'Mon–Sat, 10 AM to 7 PM',
] as $k => $v) {
    Settings::set($k, $v);
}

$reviewers = [
    ['Ananya S.', 5, 'Buttery soft and fully squat-proof', 'Wore these for a 90-minute hot yoga class and they did not move or go sheer. The waistband sits flat and does not roll.'],
    ['Priya M.', 5, 'Finally a set that fits Indian hips', 'The fold-over waist is so flattering. I am 5\'3 and the S length worked with a small hem fold. Colour is exactly as shown.'],
    ['Ritika K.', 4, 'Great support, runs slightly snug', 'Lovely fabric and the back detail is gorgeous. I would size up if you are between sizes.'],
    ['Sneha R.', 5, 'My new favourite for pilates', 'Stretchy without losing shape after washes. Delivery to Bengaluru took four days.'],
    ['Tanvi D.', 5, 'Looks premium, worth it', 'Stitching and trims feel like much pricier brands. Got compliments at the gym on day one.'],
    ['Meera J.', 4, 'Comfortable all day', 'I have worn it to brunch and to the studio. Wish there were more colours.'],
    ['Kavya N.', 5, 'Perfect fit and quick delivery', 'Ordered on Monday, arrived Thursday in Pune. The size guide was accurate.'],
    ['Ishita B.', 5, 'Soft, opaque, flattering', 'No front seam and no see-through. Exactly what I was looking for.'],
];
$pids = array_column(db_all('SELECT id FROM products ORDER BY id'), 'id');
$n = 0;
foreach ($pids as $i => $pid) {
    $howMany = $i === 0 ? 5 : ($i % 3 === 0 ? 3 : ($i % 2 === 0 ? 2 : 1));
    for ($k = 0; $k < $howMany; $k++) {
        $r = $reviewers[($i + $k * 3) % count($reviewers)];
        db_insert('reviews', ['product_id' => $pid, 'customer_id' => null, 'name' => $r[0], 'rating' => $r[1], 'title' => $r[2], 'body' => $r[3], 'verified' => 1, 'status' => 'approved', 'created_at' => date('Y-m-d H:i:s', time() - rand(2, 60) * 86400)]);
        $n++;
    }
}
echo "Seeded: " . db_val('SELECT COUNT(*) FROM automations') . " automations, $n sample reviews (demo content — remove before launch).\n";

/* ---------- Full-width image banners (placeholder artwork; replace in Admin → Banners) ---------- */
$phpBin = PHP_BINARY ?: 'php';
@exec(escapeshellarg($phpBin) . ' ' . escapeshellarg(__DIR__ . '/make_banners.php'));
if (is_file(dirname(__DIR__) . '/uploads/banners/main-banner.jpg')) {
    foreach ([
        ['home_main', 'New season — Move. Ignite. Become. Up to 30% off', '/shop?sort=new', 'banners/main-banner.jpg', 'banners/main-banner-mobile.jpg', 1],
        ['home_main', 'The co-ord edit — matching sets, ready in one click', '/shop/sets', 'banners/wide-banner.jpg', null, 2],
        ['home_strip', 'Extra 10% off with code IGNITE10 · Free shipping above ₹1,999 · 7-day easy exchange', '/shop', 'banners/offer-strip.jpg', null, 1],
        ['home_wide', 'The co-ord edit — matching sets, ready in one click', '/shop/sets', 'banners/wide-banner.jpg', null, 1],
    ] as [$pos, $title, $link, $img, $mob, $sort]) {
        db_insert('banners', ['position' => $pos, 'title' => $title, 'link' => $link, 'image' => $img, 'image_mobile' => $mob, 'show_text' => 0, 'sort' => $sort, 'active' => 1]);
    }
    echo "Seeded image banners.\n";
}
/* ---------- Starter journal articles and FAQs ---------- */
require __DIR__ . '/content_seed.php';
