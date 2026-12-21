<?php
/**
 * Everything the visual designer can edit: one entry per section type with its fields and built-in values.
 * The same list drives the editor's forms, the storefront's defaults and the cleaning of what is saved.
 *
 * Field keys: k = key, l = label, t = input type, d = default, tr = has a Hindi twin ("<key>_hi"),
 *             o = options, f = fields of a list item, if = [other key, "value|value"], g = heading above it.
 */
declare(strict_types=1);

$c = Storefront::content();

/* ---- field helpers ---- */
$text  = fn(string $k, string $l, string $d = '', array $o = []) => ['k' => $k, 'l' => $l, 't' => 'text', 'd' => $d, 'tr' => 1] + $o;
$area  = fn(string $k, string $l, string $d = '', array $o = []) => ['k' => $k, 'l' => $l, 't' => 'area', 'd' => $d, 'tr' => 1] + $o;
$plain = fn(string $k, string $l, string $d = '', array $o = []) => $o + ['k' => $k, 'l' => $l, 't' => 'text', 'd' => $d];
$image = fn(string $k, string $l, string $d = '', array $o = []) => ['k' => $k, 'l' => $l, 't' => 'image', 'd' => $d] + $o;
$link  = fn(string $k, string $l, string $d = '', array $o = []) => ['k' => $k, 'l' => $l, 't' => 'link', 'd' => $d] + $o;
$sel   = fn(string $k, string $l, array $opts, string $d, array $o = []) => ['k' => $k, 'l' => $l, 't' => 'select', 'o' => $opts, 'd' => $d] + $o;
$col   = fn(string $k, string $l, string $d = '', array $o = []) => ['k' => $k, 'l' => $l, 't' => 'color', 'd' => $d] + $o;
$num   = fn(string $k, string $l, int $min, int $max, ?int $d, string $unit = '', array $o = []) => ['k' => $k, 'l' => $l, 't' => 'range', 'min' => $min, 'max' => $max, 'd' => $d, 'u' => $unit] + $o;
$on    = fn(string $k, string $l, bool $d = true, array $o = []) => ['k' => $k, 'l' => $l, 't' => 'toggle', 'd' => $d] + $o;
$icon  = fn(string $k, string $l, string $d = '', array $o = []) => ['k' => $k, 'l' => $l, 't' => 'icon', 'd' => $d] + $o;
$list  = fn(string $k, string $l, array $f, array $d = [], array $o = []) => ['k' => $k, 'l' => $l, 't' => 'items', 'f' => $f, 'd' => $d] + $o;
$when  = fn(string $k, string $l, array $o = []) => ['k' => $k, 'l' => $l, 't' => 'datetime', 'd' => ''] + $o;
$note  = fn(string $text, string $href = '', string $label = '') => ['k' => '_' . substr(md5($text), 0, 6), 'l' => $text, 't' => 'note', 'href' => $href, 'label' => $label];
$buttons = fn(array $d = [], int $max = 3) => $list('buttons', 'Buttons', [
    $text('label', 'Text on the button', 'Shop now'), $link('link', 'Opens', '/shop'),
    $sel('style', 'Style', ['solid' => 'Filled', 'outline' => 'Outline', 'text' => 'Text only'], 'solid'),
], $d, ['max' => $max, 'name' => 'label', 'one' => 'button']);
$titles = fn(string $title, string $sub = '') => [$text('title', 'Headline', $title), $text('sub', 'Line under the headline', $sub)];
$pageHead = fn(string $label, string $desc, string $title, string $sub = '') => [
    'label' => $label, 'desc' => $desc, 'icon' => 'edit', 'core' => 1,
    'fields' => [$text('title', 'Page title', $title), $area('text', 'Line under the title', $sub)],
];
$block = fn(string $label, string $desc, string $icon, array $fields = []) => ['label' => $label, 'desc' => $desc, 'icon' => $icon, 'core' => 1, 'fields' => $fields];

/* ---- values taken over from the store's own data ---- */
$slides = fn(string $pos) => array_map(fn($b) => [
    'title' => (string) $b['title'], 'subtitle' => (string) ($b['subtitle'] ?? ''), 'eyebrow' => (string) ($b['eyebrow'] ?? ''),
    'cta_text' => (string) ($b['cta_text'] ?? ''), 'link' => (string) ($b['link'] ?? ''), 'image' => (string) ($b['image'] ?? ''), 'bg_color' => (string) ($b['bg_color'] ?? ''),
], db_all('SELECT * FROM banners WHERE active = 1 AND position = ? ORDER BY sort, id LIMIT 8', [$pos]));
$sale = $slides('sale')[0] ?? ['title' => 'Season sale', 'subtitle' => '', 'eyebrow' => 'Limited time', 'cta_text' => 'Shop the sale', 'link' => '/shop?sale=1', 'image' => '', 'bg_color' => ''];
$slideFields = [
    $text('title', 'Headline (the last word is highlighted)'), $area('subtitle', 'Text'), $text('eyebrow', 'Small label'),
    $text('cta_text', 'Button text', 'Shop now'), $link('link', 'Button opens', '/shop'), $image('image', 'Picture'), $col('bg_color', 'Tint behind the picture'),
];
$stat = [$plain('value', 'Number or word'), $text('label', 'Label')];
$freeMin = money(Settings::float('free_shipping_min', 1999));
$policies = db_all('SELECT slug, title FROM pages WHERE active = 1 AND show_footer = 1 ORDER BY sort, title');
$care = fn($p) => (bool) preg_match('/shipping|delivery|return|refund|cancel/i', $p['slug']);
$menuLink = [$text('label', 'Name'), $link('link', 'Opens', '/')];
$anims = ['' => 'Standard', 'none' => 'No movement', 'fade' => 'Fade in', 'up' => 'Slide up', 'down' => 'Slide down', 'left' => 'From the left', 'right' => 'From the right', 'zoom' => 'Zoom in', 'blur' => 'Out of blur', 'flip' => 'Flip up'];
$pagesOpt = ['all' => 'Every page', 'home' => 'Home page', 'shop' => 'Shop and categories', 'product' => 'Product pages', 'blog' => 'Blog', 'cart' => 'Bag'];

return [
    /* ================================================================ sections of the home page (usable on any page) */
    'hero' => ['label' => 'Start banner', 'desc' => 'Large sliding banner with headline, picture and button', 'icon' => 'star', 'group' => 'Banners', 'any' => 1, 'name' => 'slides.0.title', 'fields' => [
        $list('slides', 'Slides', $slideFields, $slides('hero'), ['max' => 8, 'name' => 'title', 'one' => 'slide']),
        $num('seconds', 'Seconds per slide', 2, 20, 6, 's'), $num('height', 'Height', 320, 860, 528, 'px'),
        $sel('side', 'Picture side', ['right' => 'Right', 'left' => 'Left', 'full' => 'Behind the text'], 'right'),
    ]],
    'main_banner' => ['label' => 'Artwork slider', 'desc' => 'Full-width pictures from Marketing → Banners', 'icon' => 'zoom', 'group' => 'Banners', 'any' => 1, 'fields' => [$note('These pictures are managed in Banners (place: main banner).', 'banners.php', 'Open Banners')]],
    'offer_strip' => ['label' => 'Offer picture strip', 'desc' => 'Thin offer picture from Marketing → Banners', 'icon' => 'tag', 'group' => 'Banners', 'any' => 1, 'fields' => [$note('These pictures are managed in Banners (place: offer strip).', 'banners.php', 'Open Banners')]],
    'wide_banner' => ['label' => 'Wide picture banner', 'desc' => 'Slim rounded banner from Marketing → Banners', 'icon' => 'zoom', 'group' => 'Banners', 'any' => 1, 'fields' => [$note('These pictures are managed in Banners (place: wide banner).', 'banners.php', 'Open Banners')]],
    'ticker' => ['label' => 'Brand strip', 'desc' => 'Logo, one line and four short promises', 'icon' => 'bolt', 'group' => 'Banners', 'any' => 1, 'fields' => [
        $text('title', 'Line', 'Performance activewear for women · Designed in New Delhi'), $text('tagline', 'Spaced line under it', ''),
        $list('items', 'Promises', [$text('text', 'Text')], array_map(fn($x) => ['text' => $x], array_slice($c['ticker'], 0, 4)), ['max' => 6, 'name' => 'text', 'one' => 'promise']),
    ]],
    'showcase' => ['label' => 'Phone slider', 'desc' => 'Products sliding through a phone', 'icon' => 'phone', 'group' => 'Products', 'any' => 1, 'single' => 1, 'fields' => [$note('Products, speed and phone look are set in Product design → Phone slider.', 'design.php?tab=showcase', 'Open Phone slider')]],
    'brand_band' => ['label' => 'Brand promise', 'desc' => 'Dark band with headline, numbers and four highlights', 'icon' => 'spark', 'group' => 'Story', 'any' => 1, 'fields' => [
        $text('title', 'Headline', $c['brand']['title']), $text('eyebrow', 'Line under the headline', $c['brand']['eyebrow']), $area('text', 'Text', $c['brand']['text']),
        $image('image', 'Picture behind'), $text('cta', 'Link text', 'About us'), $link('link', 'Link opens', '/about'),
        $list('stats', 'Numbers', $stat, $c['brand']['stats'], ['max' => 4, 'name' => 'value', 'one' => 'number']),
        $list('highlights', 'Highlights', [$icon('icon', 'Icon', 'check'), $text('title', 'Title'), $text('text', 'Text')], array_map(fn($h, $i) => ['icon' => ['bag', 'cash', 'refresh', 'truck'][$i % 4]] + $h, $c['highlights'], array_keys($c['highlights'])), ['max' => 4, 'name' => 'title', 'one' => 'highlight']),
    ]],
    'categories' => ['label' => 'Categories', 'desc' => 'Five shortcuts and one tile per category', 'icon' => 'grid', 'group' => 'Products', 'any' => 1, 'fields' => [
        ...$titles('Classification', 'Shop by category'), $image('image', 'Picture behind the shortcuts'), $on('shortcuts', 'Show the row of shortcuts'),
        $list('links', 'Shortcuts', [$text('title', 'Title'), $text('label', 'Small label'), $link('link', 'Opens', '/shop')], [
            ['title' => 'New Arrival', 'label' => 'Latest drop', 'link' => '/shop?new=1'], ['title' => 'Hot Selling', 'label' => 'Best Sellers', 'link' => '/shop?best=1'],
            ['title' => 'Fabric', 'label' => 'Materials', 'link' => '/#fabric'], ['title' => 'Category', 'label' => 'All products', 'link' => '/shop'], ['title' => 'Sale', 'label' => 'Offers', 'link' => '/shop?sale=1'],
        ], ['max' => 6, 'name' => 'title', 'one' => 'shortcut', 'if' => ['shortcuts', '1']]),
    ]],
    'sale' => ['label' => 'Sale banner', 'desc' => 'White card on a patterned sale background', 'icon' => 'tag', 'group' => 'Offers', 'any' => 1, 'fields' => [
        $text('big', 'Big word', 'SALE'), $text('title', 'Headline', $sale['title']), $area('subtitle', 'Text', $sale['subtitle']), $text('eyebrow', 'Ribbon', $sale['eyebrow'] ?: 'Limited time'),
        $text('cta_text', 'First button', $sale['cta_text'] ?: 'Shop the sale'), $text('cta_small', 'Small line on it', 'Selected styles'), $link('link', 'First button opens', $sale['link'] ?: '/shop?sale=1'),
        $text('cta2', 'Second button', 'Shop best sellers'), $text('cta2_small', 'Small line on it', 'Most loved'), $link('link2', 'Second button opens', '/shop?best=1'),
        $on('pattern', 'Repeating words in the background'),
    ]],
    'coupons' => ['label' => 'Coupons', 'desc' => 'Your live coupon codes as tickets', 'icon' => 'gift', 'group' => 'Offers', 'any' => 1, 'fields' => [
        ...$titles('Coupons', 'Collect first, shop after'), $num('limit', 'How many', 1, 4, 3),
        $note('Codes come from Coupons (switch on “Show on site”). The ticket look is under Offers → Coupon tickets.', 'coupons.php', 'Open Coupons'),
    ]],
    'collections' => ['label' => 'Collection banners', 'desc' => 'Wide banners with a picture in the middle', 'icon' => 'zoom', 'group' => 'Banners', 'any' => 1, 'fields' => [
        $list('slides', 'Banners', $slideFields, $slides('collection'), ['max' => 8, 'name' => 'title', 'one' => 'banner']),
    ]],
    'series' => ['label' => 'Main series', 'desc' => 'One product grid per series, with banners between them', 'icon' => 'set', 'group' => 'Products', 'any' => 1, 'single' => 1, 'fields' => [
        $text('title', 'Headline of each grid', 'Main series'), $text('more', 'Button text', 'Explore more'), $num('limit', 'Products per series', 2, 8, 8),
        $on('banners', 'Collection banners between the grids'),
        $list('slides', 'Banners', $slideFields, $slides('collection'), ['max' => 8, 'name' => 'title', 'one' => 'banner', 'if' => ['banners', '1']]),
    ]],
    'best_sellers' => ['label' => 'Best sellers', 'desc' => 'Grid of your best selling products', 'icon' => 'heart', 'group' => 'Products', 'any' => 1, 'fields' => [
        ...$titles('Best Sellers', 'Most loved right now'), $num('limit', 'Products', 2, 8, 8), $text('more', 'Button text', 'Shop all best sellers'), $link('link', 'Button opens', '/shop?best=1'),
    ]],
    'reels' => ['label' => 'Shop by Reels', 'desc' => 'Shoppable short videos', 'icon' => 'reel', 'group' => 'Products', 'any' => 1, 'single' => 1, 'fields' => [$note('Videos, headline and colours are set in Marketing → Reels.', 'reels.php', 'Open Reels')]],
    'fabric' => ['label' => 'Fabric', 'desc' => 'Knitted band and fabric swatches', 'icon' => 'leaf', 'group' => 'Story', 'any' => 1, 'fields' => [
        $text('head', 'Headline', 'Fabric material'), $on('year', 'Show the year before it'), $text('brand', 'Text in the first box', 'She Ignites'), $image('image', 'Picture behind the headline'),
        $list('items', 'Fabrics', [$text('name', 'Name'), $area('desc', 'Text'), $col('color', 'Colour'), $image('image', 'Picture')], $c['fabric']['items'], ['max' => 7, 'name' => 'name', 'one' => 'fabric']),
        $text('title', 'Line at the end', $c['fabric']['title']),
    ]],
    'journey' => ['label' => 'Development steps', 'desc' => 'Timeline of how every piece is made', 'icon' => 'locate', 'group' => 'Story', 'any' => 1, 'fields' => [
        ...$titles('Development', 'How every piece is made'),
        $list('items', 'Steps', [$icon('icon', 'Icon'), $text('label', 'Small label'), $text('title', 'Title'), $area('text', 'Text')], $c['journey'], ['max' => 8, 'name' => 'title', 'one' => 'step']),
    ]],
    'why' => ['label' => 'Reasons', 'desc' => 'Numbers and numbered cards', 'icon' => 'shield', 'group' => 'Story', 'any' => 1, 'fields' => [
        $text('big', 'Large word behind the numbers', 'SHE IGNITES'), $list('stats', 'Numbers', $stat, $c['reach']['stats'] ?: $c['brand']['stats'], ['max' => 4, 'name' => 'value', 'one' => 'number']),
        $list('items', 'Cards', [$icon('icon', 'Icon'), $text('title', 'Title'), $text('text', 'Text'), $image('image', 'Picture'), $link('link', 'Opens', '/about')], array_map(fn($x) => $x + ['link' => '/about'], $c['why']), ['max' => 9, 'name' => 'title', 'one' => 'card']),
    ]],
    'process' => ['label' => 'Service process', 'desc' => 'Dark intro and the ordering steps', 'icon' => 'package', 'group' => 'Story', 'any' => 1, 'fields' => [
        $text('intro', 'Intro headline', 'Made for every move'), $area('intro_text', 'Intro text', 'From the first stretch to the last rep, every piece is built to stay put, stay opaque and stay soft.'),
        $area('intro_small', 'Smaller text', 'Pick your size, check out securely and follow your order to your door with live tracking.'), $image('image', 'Picture behind the intro'),
        ...$titles('Service process', 'How ordering works'),
        $list('items', 'Steps', [$icon('icon', 'Icon'), $text('title', 'Title'), $text('desc', 'Text')], $c['process'], ['max' => 8, 'name' => 'title', 'one' => 'step']),
        $text('cta', 'Button text', 'Contact us'), $link('link', 'Button opens', '/contact'),
    ]],
    'testimonials' => ['label' => 'Customer reviews', 'desc' => 'Approved product reviews', 'icon' => 'chat', 'group' => 'Story', 'any' => 1, 'fields' => [
        ...$titles('Reviews', 'What customers say'), $num('limit', 'How many', 1, 9, 6), $note('Reviews come from approved customer reviews.', 'reviews.php', 'Open Reviews'),
    ]],
    'reach' => ['label' => 'Delivery across India', 'desc' => 'Dotted globe, numbers and payment names', 'icon' => 'globe', 'group' => 'Story', 'any' => 1, 'fields' => [
        $text('title', 'Headline', $c['reach']['title']), $text('text', 'Line under the headline', $c['reach']['text']), $on('globe', 'Show the globe'), $on('show_stats', 'Show numbers', false),
        $list('stats', 'Numbers', $stat, $c['reach']['stats'], ['max' => 4, 'name' => 'value', 'one' => 'number', 'if' => ['show_stats', '1']]),
        $on('marks', 'Show payment and service names'), $text('foot', 'Line under them', 'Ways to pay and how your order reaches you'),
    ]],
    'about' => ['label' => 'About us', 'desc' => 'Dark band with your story', 'icon' => 'user', 'group' => 'Story', 'any' => 1, 'fields' => [
        $text('title', 'Headline', 'About us'), $text('sub', 'Line under the headline', 'Our story'), $area('text', 'Text', $c['about']['text']), $image('image', 'Picture behind'),
        $text('cta', 'Button text', 'Contact us'), $link('link', 'Button opens', '/contact'), $on('brush', 'Brush stroke along the bottom'),
    ]],

    /* ================================================================ building blocks for any page */
    'text' => ['label' => 'Text', 'desc' => 'Headline, paragraphs and buttons', 'icon' => 'edit', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        $text('eyebrow', 'Small label'), $text('title', 'Headline', 'Your headline'), $area('text', 'Text. An empty line starts a new paragraph', 'Write your text here.'), $buttons(),
    ]],
    'image_text' => ['label' => 'Picture and text', 'desc' => 'Picture on one side, text on the other', 'icon' => 'stretch', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        $image('image', 'Picture'), $sel('side', 'Picture side', ['left' => 'Left', 'right' => 'Right'], 'left'), $sel('ratio', 'Picture shape', ['1/1' => 'Square', '4/5' => 'Tall', '4/3' => 'Wide', '16/9' => 'Extra wide'], '4/3'),
        $text('eyebrow', 'Small label'), $text('title', 'Headline', 'Tell one clear story'), $area('text', 'Text', 'Use a strong picture and a few lines about a product, a fabric or your team.'),
        $list('points', 'Points', [$text('text', 'Text')], [], ['max' => 8, 'name' => 'text', 'one' => 'point']), $buttons([['label' => 'Shop now', 'link' => '/shop', 'style' => 'solid']]),
    ]],
    'banner' => ['label' => 'Picture banner', 'desc' => 'Headline and buttons over a picture', 'icon' => 'zoom', 'group' => 'Banners', 'any' => 1, 'fields' => [
        $image('image', 'Picture'), $image('image_mobile', 'Picture for phones (optional)'), $text('eyebrow', 'Small label'), $text('title', 'Headline', 'New season, new energy'), $area('text', 'Text'),
        $buttons([['label' => 'Shop now', 'link' => '/shop', 'style' => 'solid']]), $num('height', 'Height', 200, 800, 420, 'px'), $num('height_m', 'Height on phones', 200, 800, 420, 'px'),
        $sel('place', 'Text position', ['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'], 'left'), $num('shade', 'Darken the picture', 0, 90, 40, '%'),
    ]],
    'products' => ['label' => 'Products', 'desc' => 'Grid or slider of any products you choose', 'icon' => 'bag', 'group' => 'Products', 'any' => 1, 'fields' => [
        ...$titles('Picked for you', ''), $sel('source', 'Which products', ['new' => 'New arrivals', 'best' => 'Best sellers', 'sale' => 'On sale', 'latest' => 'Latest added', 'category' => 'One category', 'series' => 'One series', 'pick' => 'Choose by hand'], 'new'),
        ['k' => 'category', 'l' => 'Category', 't' => 'category', 'd' => '', 'if' => ['source', 'category']], ['k' => 'series', 'l' => 'Series', 't' => 'series', 'd' => '', 'if' => ['source', 'series']],
        ['k' => 'picks', 'l' => 'Products', 't' => 'products', 'd' => [], 'if' => ['source', 'pick']],
        $num('limit', 'How many', 1, 24, 8, '', ['if' => ['source', 'new|best|sale|latest|category|series']]),
        $sel('layout', 'Layout', ['grid' => 'Grid', 'slider' => 'Slider'], 'grid', ['g' => 'Design']), $num('columns', 'Products in a row', 2, 6, 4), $num('columns_m', 'In a row on phones', 1, 3, 2), $num('gap', 'Space between', 0, 48, 16, 'px'),
        $sel('card', 'Card style', ['store' => 'Store card (Product design)', 'catalogue' => 'Catalogue card', 'plain' => 'Picture only'], 'store'),
        $text('more', 'Button text', 'View all'), $link('link', 'Button opens', '/shop'),
    ]],
    'cards' => ['label' => 'Cards', 'desc' => 'Icon or picture cards in columns', 'icon' => 'grid', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        ...$titles('Why you will love it', ''), $num('columns', 'Cards in a row', 1, 5, 3), $num('columns_m', 'In a row on phones', 1, 2, 1), $sel('style', 'Card style', ['filled' => 'Filled', 'border' => 'Border', 'plain' => 'No card'], 'filled'),
        $list('items', 'Cards', [$icon('icon', 'Icon', 'spark'), $image('image', 'Picture instead of the icon'), $text('title', 'Title'), $area('text', 'Text'), $link('link', 'Opens')], [
            ['icon' => 'stretch', 'title' => 'Four-way stretch', 'text' => 'Moves with you in every direction.'], ['icon' => 'shield', 'title' => 'Squat-proof', 'text' => 'Stays opaque through every stretch.'], ['icon' => 'refresh', 'title' => 'Easy exchange', 'text' => 'Swap sizes within the return window.'],
        ], ['max' => 12, 'name' => 'title', 'one' => 'card']),
    ]],
    'numbers' => ['label' => 'Numbers', 'desc' => 'Row of large numbers with labels', 'icon' => 'bolt', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        $text('title', 'Headline'), $list('items', 'Numbers', [$icon('icon', 'Icon'), ...$stat], $c['brand']['stats'], ['max' => 6, 'name' => 'value', 'one' => 'number']),
    ]],
    'gallery' => ['label' => 'Gallery', 'desc' => 'Grid of pictures', 'icon' => 'zoom', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        ...$titles('', ''), $num('columns', 'Pictures in a row', 2, 6, 4), $num('columns_m', 'In a row on phones', 1, 3, 2), $num('gap', 'Space between', 0, 40, 8, 'px'), $sel('ratio', 'Picture shape', ['1/1' => 'Square', '4/5' => 'Tall', '4/3' => 'Wide'], '1/1'),
        $list('items', 'Pictures', [$image('image', 'Picture'), $text('caption', 'Caption'), $link('link', 'Opens')], [], ['max' => 24, 'name' => 'caption', 'one' => 'picture']),
    ]],
    'video' => ['label' => 'Video', 'desc' => 'YouTube or an uploaded MP4', 'icon' => 'play', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        ...$titles('', ''), $plain('url', 'YouTube link or MP4 address'), $image('poster', 'Cover picture'), $sel('ratio', 'Shape', ['16/9' => 'Wide', '1/1' => 'Square', '9/16' => 'Tall'], '16/9'),
    ]],
    'faq' => ['label' => 'Questions', 'desc' => 'Questions that open to show the answer', 'icon' => 'chat', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        ...$titles('Good to know', ''), $list('items', 'Questions', [$text('q', 'Question'), $area('a', 'Answer')], [['q' => 'How do I find my size?', 'a' => 'Open the size guide and compare your bust, waist and hip measurements with the chart.']], ['max' => 20, 'name' => 'q', 'one' => 'question']),
    ]],
    'logos' => ['label' => 'Logos', 'desc' => 'Row of logos you upload', 'icon' => 'shield', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        ...$titles('', ''), $on('grey', 'Show in grey until hovered'), $num('height', 'Logo height', 20, 120, 44, 'px'), $list('items', 'Logos', [$image('image', 'Logo'), $plain('alt', 'Name'), $link('link', 'Opens')], [], ['max' => 20, 'name' => 'alt', 'one' => 'logo']),
    ]],
    'cta' => ['label' => 'Call to action', 'desc' => 'Coloured band with one message', 'icon' => 'bolt', 'group' => 'Building blocks', 'any' => 1, 'fields' => [
        $text('title', 'Headline', 'Ready to move?'), $area('text', 'Text', 'Find the set that stays put through every rep.'), $buttons([['label' => 'Shop the collection', 'link' => '/shop', 'style' => 'solid']]),
    ]],
    'newsletter' => ['label' => 'Newsletter', 'desc' => 'Email sign-up', 'icon' => 'mail', 'group' => 'Offers', 'any' => 1, 'fields' => [
        $text('title', 'Headline', 'Be first to know'), $area('text', 'Text', 'New drops, restocks and members-only offers.'), $text('button', 'Button text', 'Subscribe'), $text('thanks', 'Message after signing up', 'Thank you! You are on the list.'),
    ]],
    'countdown' => ['label' => 'Countdown', 'desc' => 'Offer with a running clock', 'icon' => 'clock', 'group' => 'Offers', 'any' => 1, 'fields' => [
        $text('title', 'Headline', 'Offer ends soon'), $area('text', 'Text'), $when('ends', 'Ends on'), $plain('code', 'Coupon code (optional)'), $buttons([['label' => 'Shop the offer', 'link' => '/shop?sale=1', 'style' => 'solid']]), $on('hide', 'Hide the section when it ends'),
    ]],
    'marquee' => ['label' => 'Moving text', 'desc' => 'Text running across the page', 'icon' => 'arrow-right', 'group' => 'Banners', 'any' => 1, 'fields' => [
        $list('items', 'Texts', [$text('text', 'Text')], [['text' => 'New season drop'], ['text' => 'Free shipping above ' . $freeMin], ['text' => '7-day easy exchange']], ['max' => 12, 'name' => 'text', 'one' => 'text']), $num('speed', 'Seconds for one round', 6, 60, 24, 's'), $num('size', 'Text size', 12, 90, 22, 'px'),
    ]],
    'spacer' => ['label' => 'Space or line', 'desc' => 'Empty space with an optional line', 'icon' => 'minus', 'group' => 'Building blocks', 'any' => 1, 'fields' => [$num('height', 'Height', 0, 240, 48, 'px'), $on('line', 'Draw a line', false)]],

    /* ================================================================ market home page */
    'm_hero' => $block('Banner cards', 'Row of banner cards', 'star', [$note('Cards come from Banners (places: hero and collection).', 'banners.php', 'Open Banners')]),
    'm_offers' => $block('Offer strip', 'Offers and coupon codes', 'tag'), 'm_sale' => $block('Sale banner', 'Sale call-out from Banners', 'tag', [$note('Text comes from Banners (place: sale).', 'banners.php', 'Open Banners')]),
    'm_category_deals' => $block('Category deals', 'Categories with their best discount', 'grid'), 'm_new_arrivals' => $block('New arrivals', 'Product slider with its banner', 'spark', [$note('The banner beside it is set in Product design.', 'design.php', 'Open Product design')]),
    'm_best_sellers' => $block('Bestsellers', 'Product slider with its banner', 'heart', [$note('The banner beside it is set in Product design.', 'design.php', 'Open Product design')]),
    'm_collections' => $block('Popular collections', 'Collection banners', 'zoom'), 'm_series' => $block('The edit', 'Series tiles', 'set'), 'm_trending' => $block('Trending', 'Featured products', 'bolt'),
    'm_categories' => $block('Help choosing', 'Category circles', 'grid'),
    'm_activities' => $block('Shop by activity', 'Activity cards', 'stretch', [$list('items', 'Activities', [$text('title', 'Title'), $text('text', 'Text')], $c['activities'], ['max' => 4, 'name' => 'title', 'one' => 'activity'])]),
    'm_more' => $block('More products', 'Remaining products', 'bag'), 'm_testimonials' => $block('Customer reviews', 'Approved product reviews', 'chat'), 'm_shop_all' => $block('Shop all', 'Last slider and button', 'bag'),

    /* ================================================================ inner pages */
    'about_head' => $pageHead('Page title', 'Title and path', 'Our story'),
    'about_intro' => $block('Intro', 'Your story next to a picture', 'user', [
        $text('eyebrow', 'Small label', (string) Settings::get('store_tagline', 'Move. Ignite. Become.')), $text('title', 'Headline', $c['about']['title']), $area('text', 'Text', $c['about']['text']),
        $area('text2', 'Second text', 'Activewear should not ride up, go sheer or lose its shape after a few washes. So we obsess over fabric, fit and finish until every piece earns its place in your week.'),
        $image('image', 'Picture'), $buttons([['label' => 'Shop the collection', 'link' => '/shop', 'style' => 'solid'], ['label' => 'Talk to us', 'link' => '/contact', 'style' => 'outline']]),
    ]),
    'about_stats' => $block('Numbers', 'Four numbers', 'bolt', [$list('items', 'Numbers', $stat, $c['brand']['stats'], ['max' => 4, 'name' => 'value', 'one' => 'number'])]),
    'about_values' => $block('What we stand for', 'Coloured cards', 'heart', [$text('title', 'Headline', 'What we stand for'), $list('items', 'Cards', [$icon('icon', 'Icon'), $text('title', 'Title'), $area('text', 'Text'), $col('color', 'Card colour')], [
        ['icon' => 'stretch', 'title' => 'Fit first', 'text' => 'Every style is tried across sizes and adjusted before it reaches you.', 'color' => '#fde2e4'], ['icon' => 'shield', 'title' => 'Squat-proof, always', 'text' => 'Dense performance knits chosen to stay opaque through every stretch.', 'color' => '#fff1d6'],
        ['icon' => 'leaf', 'title' => 'Made to last', 'text' => 'Fabrics picked to keep their shape, colour and softness wash after wash.', 'color' => '#dff1ff'], ['icon' => 'heart', 'title' => 'For every woman', 'text' => 'Designed to feel strong and comfortable, whatever your pace.', 'color' => '#e4f5e6'],
    ], ['max' => 8, 'name' => 'title', 'one' => 'card'])]),
    'about_journey' => $block('How it is made', 'Numbered steps', 'locate', [$text('title', 'Headline', 'How every piece is made'), $list('items', 'Steps', [$icon('icon', 'Icon'), $text('title', 'Title'), $area('text', 'Text')], $c['journey'], ['max' => 10, 'name' => 'title', 'one' => 'step'])]),
    'about_why' => $block('Details', 'Checked list of details', 'check', [$text('title', 'Headline', 'The details that matter'), $list('items', 'Details', [$text('title', 'Title'), $text('text', 'Text')], $c['why'], ['max' => 12, 'name' => 'title', 'one' => 'detail'])]),
    'about_promises' => $block('Service promises', 'Delivery, exchange and payment', 'truck', [$on('legal', 'Show the legal name and GSTIN'), $list('items', 'Promises', [$icon('icon', 'Icon'), $text('title', 'Title'), $area('text', 'Text')], [
        ['icon' => 'truck', 'title' => 'Shipping across India', 'text' => 'Dispatched in ' . Settings::get('processing_days', '1–2') . ' business days. Free on prepaid orders above ' . $freeMin . '.'],
        ['icon' => 'refresh', 'title' => Settings::get('return_window_days', '7') . '-day easy exchange', 'text' => 'Not the right fit? Request an exchange or return from your order page.'],
        ['icon' => 'lock', 'title' => 'Secure payments', 'text' => 'UPI, cards and net banking through trusted Indian payment gateways.'],
    ], ['max' => 6, 'name' => 'title', 'one' => 'promise'])]),
    'contact_head' => $pageHead('Page title', 'Title, text and path', 'Contact us', 'Questions about sizing, an order or a collaboration? Send us a note and we will reply within one business day.'),
    'contact_main' => $block('Form and contact details', 'Message form, phone, email and address', 'mail', [$text('form_title', 'Headline of the form', 'Send us a message'), $text('button', 'Button text', 'Send message'), $sel('side', 'Contact details', ['right' => 'On the right', 'left' => 'On the left', 'hide' => 'Hidden'], 'right'), $text('hours_note', 'Text after the opening hours', '. We reply to every message within one business day.'), $note('Phone, email and address are set in Settings.', 'settings.php', 'Open Settings')]),
    'faqs_head' => $pageHead('Page title', 'Title, text and path', 'Frequently asked questions', 'Quick answers about orders, delivery, sizing, returns and payments.'),
    'faqs_list' => $block('Questions', 'Search, topics and answers', 'chat', [$on('search', 'Show the search field'), $note('Questions are managed in FAQs.', 'chatbot.php?tab=knowledge', 'Open FAQs')]),
    'faqs_help' => $block('Help box', 'Contact buttons at the end', 'phone', [$text('title', 'Headline', 'Still need help?'), $area('text', 'Text', 'Our team is happy to help with sizing, orders and anything else.')]),
    'track_head' => $pageHead('Page title', 'Title, text and path', 'Track your order', ''),
    'track_main' => $block('Tracking form', 'Order number form and order status', 'truck', [$text('button', 'Button text', 'Track order')]),
    'track_tips' => $block('Tips', 'Three short hints', 'mail', [$list('items', 'Hints', [$icon('icon', 'Icon'), $text('title', 'Title'), $area('text', 'Text')], [
        ['icon' => 'mail', 'title' => 'Check your inbox', 'text' => 'Your order number is in the confirmation email we sent.'], ['icon' => 'truck', 'title' => 'Tracking updates', 'text' => 'Courier scans can take a few hours to appear after dispatch.'], ['icon' => 'refresh', 'title' => 'Changed your mind?', 'text' => 'You can cancel here until the order is shipped.'],
    ], ['max' => 6, 'name' => 'title', 'one' => 'hint'])]),
    'size_head' => $pageHead('Page title', 'Title, text and path', 'Size guide', 'Three measurements and two minutes are all you need to find the size that stays put.'),
    'size_main' => $block('Size guide', 'How to measure, size chart and fit tips', 'ruler', [$text('measure', 'Headline: measuring', 'How to measure'), $text('chart', 'Headline: chart', 'Size chart'), $text('tips', 'Headline: tips', 'Fit tips'), $on('article', 'Show the link to the fit article'), $note('Measurements are set in Product design → Size guide.', 'design.php?tab=size', 'Open Size guide')]),
    'shop_head' => $block('Page title', 'Title, number of products and path', 'edit', [$text('title', 'Title of the shop page', ''), $area('text', 'Line under the title', '')]),
    'shop_list' => $block('Filters and products', 'Filter column and product grid', 'filter', [$sel('filters', 'Filters on computers', ['left' => 'On the left', 'right' => 'On the right', 'hide' => 'Hidden'], 'left'), $note('Cards, columns and the add-to-bag button are set in Product design.', 'design.php', 'Open Product design')]),
    'blog_hero' => $block('Start of the blog', 'Headline and search', 'edit', [$text('eyebrow', 'Small label', 'The journal'), $text('title', 'Headline', 'Stories on fit, fabric and movement'), $area('text', 'Text', 'Fit guides, fabric care and ideas for every kind of workout, written by the SHE IGNITES team.'), $on('search', 'Show the search field')]),
    'blog_list' => $block('Articles', 'Featured stories, list and side column', 'grid', [$on('featured', 'Show featured stories'), $on('side', 'Show the side column'), $note('Articles are written in Blog.', 'blog.php', 'Open Blog')]),
    'page_main' => $block('Page content', 'The page itself', 'grid', [$note('This part is filled by the store. Change its look here and add sections above or below it.')]),

    /* ================================================================ product page */
    'p_main' => $block('Pictures and buy box', 'Gallery, price, sizes and buttons', 'bag', [
        $sel('side', 'Pictures', ['left' => 'On the left', 'right' => 'On the right'], 'left'), $num('split', 'Width of the pictures', 35, 65, 52, '%'), $on('sticky', 'Buy box stays in view while scrolling', false), $on('crumbs', 'Show the path at the top'),
        $list('parts', 'Parts of the buy box (drag to reorder)', [
            $sel('part', 'Part', ['category' => 'Category', 'title' => 'Name', 'meta' => 'Rating and SKU', 'price' => 'Price', 'viewers' => 'People viewing now', 'short' => 'Short description', 'offers' => 'Coupons', 'variants' => 'Colour and size', 'stock' => 'Low stock note', 'qty' => 'Quantity', 'buttons' => 'Buttons', 'pincode' => 'Delivery check', 'assurances' => 'Service promises', 'share' => 'Share buttons', 'text' => 'Own text'], 'text'),
            $on('on', 'Show it'), $area('text', 'Text', '', ['if' => ['part', 'text']]),
        ], array_map(fn($p) => ['part' => $p, 'on' => !in_array($p, ['offers', 'share'], true)], ['category', 'title', 'meta', 'price', 'viewers', 'short', 'offers', 'variants', 'stock', 'qty', 'buttons', 'pincode', 'assurances', 'share']), ['max' => 24, 'name' => 'part', 'one' => 'part']),
        $text('add', 'Add-to-bag text', 'Add to bag', ['g' => 'Buttons']), $text('buy', 'Buy-now text', 'Buy now'), $on('buy_on', 'Show the buy-now button'), $sel('shape', 'Button shape', ['' => 'Standard', 'square' => 'Square', 'round' => 'Rounded', 'pill' => 'Pill'], ''), $num('btn_h', 'Button height', 40, 68, 52, 'px'), $num('price_size', 'Price size', 18, 48, null, 'px'),
        $list('assurances', 'Service promises', [$icon('icon', 'Icon'), $text('title', 'Title'), $text('text', 'Text')], [], ['max' => 6, 'name' => 'title', 'one' => 'promise', 'help' => 'Leave empty to use delivery, exchange and payment from Settings.']),
    ]),
    'p_tabs' => $block('Description', 'Description, fabric, care and shipping', 'edit', [$sel('style', 'Layout', ['tabs' => 'Tabs', 'stack' => 'One below the other', 'fold' => 'Folding rows'], 'tabs')]),
    'p_reviews' => $block('Reviews', 'Rating summary and reviews', 'star', []),
    'p_related' => $block('Related products', 'You may also like', 'heart', [$text('title', 'Headline', 'You may also like'), $sel('layout', 'Layout', ['slider' => 'Slider', 'grid' => 'Grid'], 'slider'), $num('limit', 'How many', 2, 12, 8)]),

    /* ================================================================ header */
    'strip' => $block('Top strip', 'Announcement, contact, language and theme', 'bell', [
        $list('items', 'Announcements (several take turns)', [$text('text', 'Text'), $link('link', 'Opens')], array_values(array_map(fn($en, $hi) => ['text' => (string) $en, 'text_hi' => (string) $hi, 'link' => ''], $p1 = array_values(array_filter(array_map('trim', preg_split('/\s+·\s+/u', (string) Settings::get('announcement_text', 'New season drops are live. Free shipping on prepaid orders.'))))), array_pad(count($p2 = array_values(array_filter(array_map('trim', preg_split('/\s+·\s+/u', (string) Settings::get('announcement_text_hi', '')))))) === count($p1) ? $p2 : [], count($p1), ''))), ['max' => 8, 'name' => 'text', 'one' => 'announcement']),
        $num('seconds', 'Seconds per announcement', 2, 15, 4, 's'), $on('contact', 'Show email and phone'), $on('socials', 'Show social icons'), $on('lang', 'Show the language switch'), $on('theme', 'Show the light and dark switch'),
    ]),
    'bar' => $block('Logo and search', 'Logo, search field and icons', 'search', [
        $image('logo', 'Own logo picture (optional)'), $num('logo_size', 'Logo size', 60, 160, 100, '%'), $on('tagline', 'Show the text beside the emblem'),
        $on('search', 'Show the search field'), $text('placeholder', 'Text in the search field', 'Search leggings, sets, dresses…'),
        $on('track', 'Show Track'), $on('wishlist', 'Show Wishlist'), $on('account', 'Show Account'), $on('sticky', 'Stays at the top while scrolling'),
        $list('trending', 'Popular searches', [$plain('text', 'Text')], array_map(fn($x) => ['text' => $x], $c['trending_searches']), ['max' => 10, 'name' => 'text', 'one' => 'search']),
    ]),
    'band' => $block('Store band', 'Logo, store name and two buttons (home page)', 'user', [
        $text('title', 'Name', (string) Settings::get('store_name', 'SHE IGNITES ACTIVE & CO')), $list('chips', 'Labels', [$text('text', 'Text')], [['text' => 'GST registered'], ['text' => 'Designed in New Delhi'], ['text' => 'Ships across India']], ['max' => 5, 'name' => 'text', 'one' => 'label']), $text('tagline', 'Quiet text', (string) Settings::get('store_tagline', 'Move. Ignite. Become.')),
    ]),
    'tabs' => $block('Menu row', 'Colours and text of the menu', 'menu', [$sel('align', 'Position', ['left' => 'Left', 'center' => 'Centre', 'spread' => 'Spread out'], 'left'), $num('size', 'Text size', 12, 20, 14, 'px'), $on('upper', 'Capital letters', false), $num('height', 'Height', 36, 72, 50, 'px'), $on('sticky', 'Stays in view while scrolling'), $note('Names and links are under Menu.')]),

    /* ================================================================ menu */
    'main_menu' => $block('Main menu', 'Menu row and phone menu', 'menu', [
        $list('items', 'Menu points', [
            $text('label', 'Name', 'New point'), $link('link', 'Opens', '/shop'), $text('badge', 'Small badge'), $on('accent', 'Highlight in the brand colour', false),
            $sel('panel', 'Panel below it', ['none' => 'None', 'categories' => 'All categories', 'links' => 'Own links'], 'none'),
            $list('links', 'Links in the panel', $menuLink, [], ['max' => 14, 'name' => 'label', 'one' => 'link', 'if' => ['panel', 'links']]), $image('image', 'Picture in the panel', '', ['if' => ['panel', 'links']]),
        ], [
            ['label' => 'Store Picks', 'link' => '/'], ['label' => 'All Products', 'link' => '/shop', 'panel' => 'categories'], ['label' => 'New Arrivals', 'link' => '/shop?new=1'], ['label' => 'Best Sellers', 'link' => '/shop?best=1'], ['label' => 'Offers', 'link' => '/shop?sale=1'],
            ['label' => 'Reels', 'link' => '/reels'], ['label' => 'Blog', 'link' => '/blog'], ['label' => 'Our Story', 'link' => '/about'], ['label' => 'FAQs', 'link' => '/faqs'], ['label' => 'Contact', 'link' => '/contact'],
        ], ['max' => 14, 'name' => 'label', 'one' => 'menu point']),
    ]),
    'phone_extra' => $block('Phone menu: more links', 'Extra links in the phone menu', 'phone', [$list('items', 'Links', $menuLink, [['label' => 'Size Guide', 'link' => '/size-guide'], ['label' => 'Track Order', 'link' => '/track']], ['max' => 12, 'name' => 'label', 'one' => 'link'])]),
    'phone_bar' => $block('Phone bar', 'Icons along the bottom of phones', 'phone', [
        $list('items', 'Icons', [$icon('icon', 'Icon', 'home'), $text('label', 'Name'), $sel('action', 'What it does', ['link' => 'Opens a page', 'menu' => 'Opens the menu', 'bag' => 'Opens the bag', 'search' => 'Opens the search'], 'link'), $link('link', 'Page', '/', ['if' => ['action', 'link']])], [
            ['icon' => 'home', 'label' => 'Home', 'action' => 'link', 'link' => '/'], ['icon' => 'grid', 'label' => 'Categories', 'action' => 'menu'], ['icon' => 'tag', 'label' => 'Offers', 'action' => 'link', 'link' => '/shop?sale=1'], ['icon' => 'heart', 'label' => 'Wishlist', 'action' => 'link', 'link' => '/wishlist'], ['icon' => 'user', 'label' => 'Account', 'action' => 'link', 'link' => '/account'],
        ], ['max' => 5, 'name' => 'label', 'one' => 'icon']),
    ]),

    /* ================================================================ footer */
    'f_trust' => $block('Service strip', 'Icons with short promises', 'truck', [$list('items', 'Promises', [$icon('icon', 'Icon', 'check'), $text('title', 'Title'), $text('text', 'Text')], array_values(array_filter([
        ['icon' => 'truck', 'title' => 'Free shipping', 'text' => 'Prepaid orders above ' . $freeMin], ['icon' => 'refresh', 'title' => 'Easy returns', 'text' => Settings::get('return_window_days', '7') . '-day exchange'], ['icon' => 'lock', 'title' => 'Secure payments', 'text' => 'UPI, cards, net banking'],
        Settings::bool('cod_enabled', true) ? ['icon' => 'cash', 'title' => 'Cash on delivery', 'text' => 'Pay at your door'] : null, ['icon' => 'shield', 'title' => 'GST invoice', 'text' => 'On every order'],
    ])), ['max' => 6, 'name' => 'title', 'one' => 'promise'])]),
    'f_news' => $block('Newsletter card', 'Email sign-up above the footer', 'mail', [$text('title', 'Headline (empty = best coupon)', ''), $area('text', 'Text', ''), $text('placeholder', 'Text in the field', 'Enter your email address')]),
    'f_brand' => $block('Brand and contact', 'Logo, text, social icons and contact', 'user', [$area('text', 'Text', 'Performance activewear for women who move on their own terms. Soft, squat-proof and designed in New Delhi.'), $text('follow', 'Headline: social icons', 'Follow us'), $text('contact', 'Headline: contact', 'Contact us'), $on('socials', 'Show social icons'), $note('Contact details and social links are set in Settings and Customize.', 'customize.php?tab=brand', 'Open Brand & social')]),
    'f_links' => $block('Link columns', 'Columns of links', 'menu', [
        $list('columns', 'Columns', [$text('title', 'Headline'), $sel('source', 'Links', ['links' => 'Own links', 'categories' => 'All categories', 'policies' => 'Policy pages'], 'links'), $list('links', 'Links', $menuLink, [], ['max' => 20, 'name' => 'label', 'one' => 'link'])], [
            ['title' => 'Shop by category', 'source' => 'categories', 'links' => [['label' => 'New arrivals', 'link' => '/shop?new=1'], ['label' => 'Offers', 'link' => '/shop?sale=1']]],
            ['title' => 'Company', 'source' => 'links', 'links' => [['label' => 'About us', 'link' => '/about'], ['label' => 'Contact us', 'link' => '/contact'], ['label' => 'Blog', 'link' => '/blog'], ['label' => 'FAQs', 'link' => '/faqs'], ['label' => 'Reels', 'link' => '/reels'], ['label' => 'Size guide', 'link' => '/size-guide'], ['label' => 'Sitemap', 'link' => '/sitemap']]],
            ['title' => 'Customer care', 'source' => 'links', 'links' => [['label' => 'Track order', 'link' => '/track'], ['label' => 'My account', 'link' => '/account'], ['label' => 'My orders', 'link' => '/account/orders'], ['label' => 'Wishlist', 'link' => '/wishlist'], ...array_values(array_map(fn($p) => ['label' => $p['title'], 'link' => '/pages/' . $p['slug']], array_filter($policies, $care)))]],
            ['title' => 'Policies', 'source' => 'links', 'links' => array_values(array_map(fn($p) => ['label' => $p['title'], 'link' => '/pages/' . $p['slug']], array_filter($policies, fn($p) => !$care($p))))],
        ], ['max' => 5, 'name' => 'title', 'one' => 'column']),
    ]),
    'f_prefs' => $block('Theme and language', 'Switches and small social icons', 'sun', [$on('socials', 'Show social icons')]),
    'f_mark' => $block('Large name', 'Brand name rising from the bottom', 'spark', [$plain('word', 'Word', 'SHE IGNITES'), $text('tag', 'Small line', (string) Settings::get('store_tagline', 'Move. Ignite. Become.'))]),
    'f_bottom' => $block('Last line', 'Copyright and payment names', 'lock', [$text('copy', 'Copyright text (empty = standard)', ''), $on('legal', 'Show the legal name and GSTIN'), $text('secure', 'Text before the payment names', '100% secure payments'), $list('marks', 'Payment names', [$plain('text', 'Name')], array_map(fn($x) => ['text' => $x], array_filter(['UPI', 'VISA', 'Mastercard', 'RuPay', 'Net Banking', Settings::bool('cod_enabled', true) ? 'COD' : ''])), ['max' => 10, 'name' => 'text', 'one' => 'name'])]),

    /* ================================================================ offers */
    'offer_bar' => ['label' => 'Offer bar', 'desc' => 'Bar at the top or bottom with code and clock', 'icon' => 'tag', 'group' => 'Offers', 'doc' => 'offers', 'fields' => [
        $text('text', 'Text', 'Extra 10% off your first order'), $plain('code', 'Coupon code (tap to copy)'), $text('button', 'Button text', 'Shop now'), $link('link', 'Button opens', '/shop'), $when('ends', 'Countdown until (optional)'),
        $sel('place', 'Position', ['top' => 'Above the header', 'bottom' => 'Bottom of the screen'], 'bottom', ['g' => 'Where']), $sel('pages', 'Show on', $pagesOpt, 'all'), $on('close', 'Visitors can close it'),
    ]],
    'coupon_style' => $block('Coupon tickets', 'Look of the coupon tickets everywhere', 'gift', [
        $sel('shape', 'Shape', ['ticket' => 'Ticket with holes', 'card' => 'Rounded card', 'dashed' => 'Dashed border'], 'ticket'), $col('bg', 'Colour'), $col('bg2', 'Second colour (gradient)'), $col('text', 'Text colour'), $num('radius', 'Corner radius', 0, 28, 4, 'px'), $on('barcode', 'Show the barcode'), $text('get', 'Word on the right', 'GET'),
    ]),
    'product_offers' => $block('Coupons on product pages', 'Box with live coupon codes', 'tag', [$text('title', 'Headline', 'Offers for you'), $num('limit', 'How many', 1, 4, 3), $note('Switch the part “Coupons” on in Product page → Pictures and buy box.')]),
    'sale_badge' => $block('Discount badge', 'Badge on product pictures', 'bolt', [$sel('shape', 'Shape', ['' => 'Standard', 'square' => 'Square', 'pill' => 'Pill', 'ribbon' => 'Ribbon', 'circle' => 'Circle'], ''), $col('bg', 'Colour'), $col('text', 'Text colour'), $num('size', 'Text size', 9, 18, null, 'px')]),

    /* ================================================================ popups */
    'popup' => ['label' => 'Popup', 'desc' => 'Message that opens over the page', 'icon' => 'spark', 'group' => 'Popups', 'doc' => 'popups', 'name' => 'title', 'fields' => [
        $sel('layout', 'Layout', ['left' => 'Picture left', 'right' => 'Picture right', 'top' => 'Picture on top', 'behind' => 'Picture behind', 'none' => 'No picture', 'picture' => 'Picture only'], 'left'), $image('image', 'Picture'),
        $text('eyebrow', 'Small label', 'Welcome'), $text('title', 'Headline', 'Get 10% off your first order'), $area('text', 'Text', 'Join our list for new drops and members-only offers.'),
        $on('email', 'Ask for an email address'), $text('email_button', 'Button text', 'Subscribe', ['if' => ['email', '1']]), $text('thanks', 'Message after signing up', 'Thank you! Your code is ready.', ['if' => ['email', '1']]),
        $plain('code', 'Coupon code'), $on('code_after', 'Show the code only after signing up', false, ['if' => ['email', '1']]), $buttons([], 2), $text('dismiss', 'Text to close it', 'No, thanks'),
        $sel('trigger', 'Open', ['delay' => 'After some seconds', 'scroll' => 'After scrolling', 'exit' => 'When the visitor wants to leave', 'click' => 'From a link to #popup'], 'delay', ['g' => 'When and where']), $num('delay', 'Seconds', 0, 90, 8, 's', ['if' => ['trigger', 'delay']]), $num('scroll', 'Part of the page scrolled', 5, 100, 50, '%', ['if' => ['trigger', 'scroll']]),
        $sel('repeat', 'Show again', ['visit' => 'Once per visit', 'day' => 'After one day', 'week' => 'After one week', 'month' => 'After one month', 'never' => 'Never again', 'always' => 'On every page view'], 'week'), $sel('pages', 'Show on', $pagesOpt, 'all'),
        $sel('place', 'Position', ['center' => 'Centre', 'left' => 'Bottom left', 'right' => 'Bottom right', 'bottom' => 'Bar at the bottom'], 'center'), $num('width', 'Width', 280, 960, 720, 'px'), $col('overlay', 'Colour behind the popup', '#000000'), $num('overlay_o', 'Strength', 0, 90, 55, '%'),
    ]],

    /* ================================================================ emails */
    'mail_head' => $block('Email header', 'Logo and background of every email', 'mail', [$image('logo', 'Logo (empty = store logo)'), $num('logo_w', 'Logo width', 60, 320, 136, 'px'), $on('round', 'Round logo'), $col('bg', 'Background', '#fdf9f0'), $col('line', 'Line below', '#efe6d8')]),
    'mail_style' => $block('Email design', 'Colours, font and buttons of every email', 'sun', [
        $col('page', 'Around the email', '#f3f4f6'), $col('card', 'Email background', '#ffffff'), $col('text', 'Text', '#2b2b2b'), $col('soft', 'Quiet text', '#6b5f5a'), $col('accent', 'Buttons and links', (string) Settings::get('theme_accent', '#ca2329')), $col('btn_text', 'Text on buttons', '#ffffff'),
        $num('btn_radius', 'Button corners', 0, 40, 40, 'px'), $num('radius', 'Email corners', 0, 32, 14, 'px'), $num('size', 'Text size', 13, 19, 15, 'px'), $num('width', 'Width', 480, 720, 600, 'px'),
        $sel('font', 'Font', ['Helvetica,Arial,sans-serif' => 'Helvetica', 'Georgia,serif' => 'Georgia', "'Trebuchet MS',Arial,sans-serif" => 'Trebuchet', 'Verdana,Arial,sans-serif' => 'Verdana', "'Times New Roman',serif" => 'Times'], 'Helvetica,Arial,sans-serif'),
    ]),
    ...MailDesign::types($plain, fn($k, $l, $d, $o = []) => $plain($k, $l, $d, ['t' => 'area'] + $o), $image, $sel, $on, $note),
    'mail_reset' => $block('New password', 'Sent when a password is forgotten', 'lock', [$plain('title', 'Headline', 'Reset your password'), $plain('text', 'Text', 'Hi {{name}}, click the button below to choose a new password. The link is valid for 1 hour.', ['t' => 'area']), $plain('button', 'Button text', 'Choose new password'), $plain('foot', 'Small text at the end', 'If you did not request this, you can ignore this email.', ['t' => 'area'])]),
    'mail_code' => $block('Sign-in code', 'Sent when signing in by email', 'shield', [$plain('title', 'Headline', 'Your sign-in code'), $plain('text', 'Text', 'Hi {{name}}, use this code to sign in to your account. It is valid for {{minutes}} minutes and works once.', ['t' => 'area']), $plain('foot', 'Small text at the end', 'Never share this code with anyone. Our team will never ask for it. If you did not try to sign in, you can ignore this email and your account stays safe.', ['t' => 'area'])]),
    'mail_block' => ['label' => 'Extra part', 'desc' => 'Picture, text and button added to emails', 'icon' => 'plus', 'group' => 'Emails', 'doc' => 'emails', 'name' => 'title', 'fields' => [
        $sel('on', 'Add to', ['all' => 'All customer emails', 'campaign' => 'Email campaigns'] + array_combine(array_column(MailDesign::messages(), 'key'), array_column(MailDesign::messages(), 'name')), 'all'), $image('image', 'Picture'), $plain('title', 'Headline', 'Complete the look'), $plain('text', 'Text', '', ['t' => 'area']), $plain('button', 'Button text', 'Shop now'), $link('link', 'Button opens', '/shop'), $col('bg', 'Background'),
    ]],
    'mail_foot' => $block('Email footer', 'Last lines of every email', 'minus', [$plain('text', 'Own text (empty = store name and address)', '', ['t' => 'area']), $on('gstin', 'Show the GSTIN'), $on('socials', 'Show social links', false), $col('bg', 'Background', '#f7f7f7'), $col('color', 'Text', '#9b8b85')]),

    /* ================================================================ shared tabs: Look, Visibility, Motion; page and site design */
    '_look' => ['fields' => [
        $sel('bg', 'Background', ['' => 'Standard', 'color' => 'One colour', 'gradient' => 'Gradient', 'image' => 'Picture'], '', ['g' => 'Colours']),
        $col('bg1', 'Colour', '', ['if' => ['bg', 'color|gradient']]), $col('bg2', 'Second colour', '', ['if' => ['bg', 'gradient']]), $num('angle', 'Direction', 0, 360, 135, '°', ['if' => ['bg', 'gradient']]),
        $image('bg_image', 'Picture', '', ['if' => ['bg', 'image']]), $col('shade', 'Colour over the picture', '', ['if' => ['bg', 'image']]), $num('shade_o', 'Strength', 0, 95, 45, '%', ['if' => ['bg', 'image']]),
        $col('heading', 'Headlines'), $col('text', 'Text'), $col('accent', 'Accent'), $col('card', 'Cards'), $col('btn', 'Buttons'), $col('btn_text', 'Text on buttons'),
        ['k' => 'font_h', 'l' => 'Font of headlines', 't' => 'font', 'd' => '', 'g' => 'Font'], ['k' => 'font_b', 'l' => 'Font of text', 't' => 'font', 'd' => ''],
        $num('h_size', 'Headline size', 14, 120, null, 'px'), $num('h_size_m', 'Headline size on phones', 14, 80, null, 'px'), $sel('h_weight', 'Headline weight', ['' => 'Standard', '300' => 'Light', '400' => 'Normal', '500' => 'Medium', '600' => 'Semi-bold', '700' => 'Bold', '800' => 'Extra bold'], ''),
        $sel('h_case', 'Headline letters', ['' => 'Standard', 'none' => 'As written', 'uppercase' => 'CAPITALS', 'capitalize' => 'First Letters'], ''), $sel('h_style', 'Headline slant', ['' => 'Standard', 'normal' => 'Upright', 'italic' => 'Italic'], ''), $num('h_space', 'Space between letters', -5, 30, null, '‰'), $num('t_size', 'Text size', 70, 160, null, '%'),
        $sel('align', 'Alignment', ['' => 'Standard', 'left' => 'Left', 'center' => 'Centre', 'right' => 'Right'], ''),
        $num('pt', 'Space above', 0, 240, null, 'px', ['g' => 'Space and shape']), $num('pb', 'Space below', 0, 240, null, 'px'), $num('pt_m', 'Space above on phones', 0, 160, null, 'px'), $num('pb_m', 'Space below on phones', 0, 160, null, 'px'),
        $num('mt', 'Gap to the section before', 0, 160, null, 'px'), $num('mb', 'Gap to the section after', 0, 160, null, 'px'), $sel('width', 'Width', ['' => 'Standard', 'wide' => 'Wide', 'medium' => 'Medium', 'narrow' => 'Narrow'], ''), $num('radius', 'Corner radius', 0, 60, null, 'px'),
        $num('border', 'Border', 0, 8, null, 'px'), $col('border_c', 'Border colour'), $sel('shadow', 'Shadow', ['' => 'None', 'soft' => 'Soft', 'strong' => 'Strong'], ''), $num('btn_r', 'Button corners', 0, 40, null, 'px'),
    ]],
    '_show' => ['fields' => [
        $on('desktop', 'Computers', true, ['g' => 'Devices']), $on('tablet', 'Tablets'), $on('phone', 'Phones'), $sel('who', 'Visitors', ['' => 'Everyone', 'guest' => 'Not signed in', 'member' => 'Signed in'], '', ['g' => 'Who and when']), $sel('lang', 'Language', ['' => 'All', 'en' => 'English', 'hi' => 'Hindi'], ''), $when('from', 'Show from'), $when('to', 'Show until'),
    ]],
    '_motion' => ['fields' => [$sel('in', 'When it appears', $anims, ''), $num('speed', 'Speed', 200, 2000, 700, 'ms'), $num('delay', 'Wait before', 0, 1500, 0, 'ms'), $on('again', 'Play every time it scrolls into view', false), $sel('hover', 'Cards and pictures on hover', ['' => 'Standard', 'lift' => 'Lift', 'zoom' => 'Zoom', 'glow' => 'Glow', 'none' => 'None'], '')]],
    '_page' => ['fields' => [$col('bg', 'Page background', '', ['g' => 'Colours']), $col('heading', 'Headlines'), $col('text', 'Text'), $col('accent', 'Accent'), $col('btn', 'Buttons'), $col('btn_text', 'Text on buttons'), ['k' => 'font_h', 'l' => 'Font of headlines', 't' => 'font', 'd' => '', 'g' => 'Font'], ['k' => 'font_b', 'l' => 'Font of text', 't' => 'font', 'd' => ''], $num('t_size', 'Text size', 70, 160, null, '%'), $num('btn_r', 'Button corners', 0, 40, null, 'px', ['g' => 'Shape'])]],
    '_site' => ['fields' => [
        $col('accent', 'Brand colour', (string) Settings::get('theme_accent', '#ca2329'), ['g' => 'Colours']), $col('accent2', 'Brand colour on hover', (string) Settings::get('theme_accent_dark', '#a81f21')), $col('outer', 'Background around the page'), $col('surface', 'Page background'), $col('heading', 'Headlines'), $col('text', 'Text'), $col('btn', 'Buttons'), $col('btn_text', 'Text on buttons'),
        ['k' => 'font_h', 'l' => 'Font of headlines', 't' => 'font', 'd' => '', 'g' => 'Font'], ['k' => 'font_b', 'l' => 'Font of text', 't' => 'font', 'd' => ''], $num('base', 'Size of all text', 85, 120, 100, '%'), $sel('h_case', 'Headline letters', ['' => 'Standard', 'none' => 'As written', 'uppercase' => 'CAPITALS'], ''),
        $num('btn_r', 'Button corners', 0, 40, null, 'px', ['g' => 'Shape']), $num('radius', 'Card corners', 0, 32, null, 'px'), $num('width', 'Page width', 1080, 1680, 1280, 'px'),
    ]],
];
