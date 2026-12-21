<?php
declare(strict_types=1);

/** Storefront customization: home sections, editable copy and feature flags (stored in settings). */
final class Storefront
{
    public const SECTIONS = [
        'main_banner'    => 'Main image banner (full width, after the header)',
        'offer_strip'    => 'Offer strip image (under the main banner)',
        'hero'           => 'Banner card carousel',
        'offers'         => 'Offer strip (coupons, shipping, COD)',
        'sale'           => 'Wide promo banner',
        'category_deals' => 'Top deals by category (tiles)',
        'new_arrivals'   => 'New arrivals (banner + product carousel)',
        'showcase'       => 'Phone slider (products inside a phone frame, with a banner)',
        'wide_banner'    => 'Slim wide image banner',
        'best_sellers'   => 'Best sellers carousel with View all',
        'reels'          => 'Shop by Reels (shoppable videos)',
        'collections'    => 'Popular this season (wide banner cards)',
        'series'         => 'The edit (series tiles + explore button)',
        'trending'       => 'Trending now (portrait tiles)',
        'categories'     => 'Need help choosing? (category tiles)',
        'activities'     => 'Shop by activity (banner + mood tiles)',
        'more'           => 'More to love (product tiles)',
        'testimonials'   => 'Customer reviews',
        'shop_all'       => 'Final product row + Shop all button',
        'newsletter'     => 'Newsletter signup',
        // Brand storytelling blocks, off by default
        'ticker'         => 'Brand strip',
        'coupons'        => 'Coupon tickets',
        'brand_band'     => 'Brand band with stats',
        'fabric'         => 'Fabric material',
        'journey'        => 'How every piece is made',
        'why'            => 'Six numbered reasons',
        'process'        => 'Service process steps',
        'reach'          => 'Delivering across India',
        'about'          => 'About us',
    ];

    /** Sections that start switched off until the owner enables them in Customize. */
    public const DEFAULT_OFF = ['ticker', 'coupons', 'brand_band', 'fabric', 'journey', 'why', 'process', 'reach', 'about'];

    /** The two storefront designs the owner can switch between in Customize → Design. */
    public const STYLES = [
        'studio' => ['Studio', 'Search bar with a menu row, large hero slider, classification tiles, sale and coupon banners, series grids and the brand story.'],
        'market' => ['Market', 'Compact header with menus, image banners and product carousels.'],
    ];

    /** Sections of the studio design, in their standard order (value: label, on by default). */
    public const STUDIO_SECTIONS = [
        'store_band'   => ['Store band (logo, name and buttons, above the menu)', false],
        'main_banner'  => ['Main image banner', false],
        'offer_strip'  => ['Offer strip image', false],
        'ticker'       => ['Red brand strip', false],
        'hero'         => ['Hero slider', true],
        'showcase'     => ['Phone slider', true],
        'brand_band'   => ['Brand band with stats', true],
        'categories'   => ['Classification (category tiles)', true],
        'sale'         => ['Sale banner', true],
        'coupons'      => ['Coupon tickets', true],
        'collections'  => ['Collection banners (between the series)', true],
        'series'       => ['Main series product grids', true],
        'wide_banner'  => ['Slim wide image banner', false],
        'best_sellers' => ['Best sellers grid', true],
        'reels'        => ['Shop by Reels (shoppable videos)', true],
        'fabric'       => ['Fabric material', true],
        'journey'      => ['Development (how every piece is made)', true],
        'why'          => ['Six numbered reasons', true],
        'process'      => ['Service process steps', true],
        'testimonials' => ['Customer reviews', true],
        'reach'        => ['Delivering across India', true],
        'about'        => ['About us', true],
    ];

    public const FEATURES = [
        'feature_guest_checkout'  => ['Guest checkout', 'Let shoppers order without creating an account.', '1'],
        'feature_wishlist'        => ['Wishlist', 'Heart icon on products and a wishlist page.', '1'],
        'feature_reviews'         => ['Product reviews', 'Ratings and reviews on product pages (moderated).', '1'],
        'feature_coupons'         => ['Coupons', 'Coupon field in the cart and coupon tickets on the home page.', '1'],
        'feature_newsletter'      => ['Newsletter signup', 'Email capture in the footer and home page.', '1'],
        'feature_whatsapp_button' => ['WhatsApp chat button', 'Floating button that opens a chat with the store number.', '1'],
        'cod_enabled'             => ['Cash on delivery', 'Offer COD at checkout (fee and limits in Shipping).', '1'],
        'chat_enabled'            => ['AI shopping assistant', 'OpenAI-powered chat widget (needs an API key in Integrations).', '0'],
        'reviews_auto_approve'    => ['Auto-approve verified reviews', 'Publish reviews from verified buyers without moderation.', '0'],
        'international_enabled'   => ['International shipping', 'Keep off until export, courier and tax setup is complete.', '0'],
        'maintenance_mode'        => ['Maintenance mode', 'Show a "back soon" screen to shoppers. Admin stays available.', '0'],
    ];

    /** The design shoppers see: 'studio' or 'market'. */
    public static function style(): string
    {
        $s = (string) Settings::get('storefront_style', 'studio');
        return isset(self::STYLES[$s]) ? $s : 'studio';
    }

    /** key => [label, on by default] for the active design. */
    private static function sectionMap(): array
    {
        if (self::style() === 'studio') {
            return self::STUDIO_SECTIONS;
        }
        $map = [];
        foreach (self::SECTIONS as $k => $label) {
            $map[$k] = [$label, !in_array($k, self::DEFAULT_OFF, true)];
        }
        return $map;
    }

    /** Each design keeps its own order and on/off choices, so switching back and forth loses nothing. */
    private static function sectionsKey(): string
    {
        return self::style() === 'studio' ? 'home_sections_studio' : 'home_sections';
    }

    /** @param array<array{key:string,enabled:bool}> $rows empty = back to the standard layout */
    public static function saveSections(array $rows): void
    {
        $map = self::sectionMap();
        $out = [];
        foreach ($rows as $r) {
            if (isset($map[$r['key']]) && !isset($out[$r['key']])) {
                $out[$r['key']] = ['key' => $r['key'], 'enabled' => (bool) $r['enabled']];
            }
        }
        Settings::set(self::sectionsKey(), $out ? json_encode(array_values($out)) : '');
    }

    /** Switch one section on or off, leaving the order alone. Also updates the page saved in the visual designer. */
    public static function setSection(string $key, bool $on): void
    {
        self::saveSections(array_map(fn($s) => ['key' => $s['key'], 'enabled' => $s['key'] === $key ? $on : $s['enabled']], self::legacySections()));
        try {
            Builder::setHomeSection($key, $on);
        } catch (Throwable) {
            // designer tables not created yet
        }
    }

    /** Choices made in the older Customize screen: the starting point until a page is published in the designer. */
    public static function legacySections(): array
    {
        $map = self::sectionMap();
        $saved = json_decode((string) Settings::get(self::sectionsKey(), ''), true);
        $out = [];
        $seen = [];
        if (is_array($saved)) {
            foreach ($saved as $row) {
                $k = $row['key'] ?? '';
                if (isset($map[$k]) && !isset($seen[$k])) {
                    $out[] = ['key' => $k, 'label' => $map[$k][0], 'enabled' => !empty($row['enabled'])];
                    $seen[$k] = true;
                }
            }
        }
        // A section added after the order was saved goes to its natural place (after its neighbour), not to the end.
        $keys = array_keys($map);
        foreach ($keys as $i => $k) {
            if (isset($seen[$k])) {
                continue;
            }
            $row = ['key' => $k, 'label' => $map[$k][0], 'enabled' => $map[$k][1]];
            $at = 0;
            for ($j = $i - 1; $j >= 0; $j--) {
                $pos = array_search($keys[$j], array_column($out, 'key'), true);
                if ($pos !== false) {
                    $at = $pos + 1;
                    break;
                }
            }
            array_splice($out, $at, 0, [$row]);
            $seen[$k] = true;
        }
        return $out;
    }

    /** Types of the sections shoppers see on the home page. */
    public static function enabledSectionKeys(): array
    {
        return array_values(array_unique(array_column(array_filter(Builder::live('home')['sections'], fn($s) => !$s['hidden']), 'type')));
    }

    public static function defaultContent(): array
    {
        return [
            'ticker' => ['FREE SHIPPING on prepaid orders above ₹1,999', 'SQUAT-PROOF · 4-WAY STRETCH', '7-DAY EASY EXCHANGE', 'DESIGNED IN NEW DELHI', 'COD AVAILABLE', 'NEW DROPS EVERY MONTH'],
            'brand' => [
                'eyebrow' => 'The SHE IGNITES promise',
                'title'   => 'Made to move. Built to last.',
                'text'    => 'Buttery-soft fabrics, flattering high-rise cuts and colours that feel like you — designed in New Delhi for the way Indian women train, stretch and live.',
                'stats'   => [['value' => '4-way', 'label' => 'Stretch fabric'], ['value' => '100%', 'label' => 'Squat-proof'], ['value' => '7-day', 'label' => 'Easy exchange'], ['value' => 'Pan-India', 'label' => 'Delivery']],
            ],
            'fabric' => [
                'title' => 'Fabric that works as hard as you do',
                'text'  => 'Every piece is cut from performance knits chosen for hand-feel, opacity and recovery.',
                'items' => [
                    ['name' => 'Brushed Nylon-Spandex', 'desc' => 'Peach-skin soft with a second-skin fit. Zero see-through in a deep squat.'],
                    ['name' => 'Quick-dry Polyamide', 'desc' => 'Wicks sweat away and dries fast through hot yoga and humid runs.'],
                    ['name' => 'Ribbed Seamless Knit', 'desc' => 'Sculpting compression with no chafing seams.'],
                    ['name' => 'Smooth-lock Zips & Trims', 'desc' => 'Flat-lock seams, bonded hems and zips that stay put.'],
                ],
            ],
            'highlights' => [
                ['title' => 'New drops', 'text' => 'Every month'],
                ['title' => 'Cash on delivery', 'text' => 'Pay at your door'],
                ['title' => 'Easy exchange', 'text' => 'Within 7 days'],
                ['title' => 'Free shipping', 'text' => 'Prepaid ₹1,999+'],
            ],
            'journey' => [
                ['label' => 'Step 01', 'title' => 'Designed in New Delhi', 'text' => 'Every silhouette starts as a sketch built around how Indian women train, stretch and commute.'],
                ['label' => 'Step 02', 'title' => 'Fabric first', 'text' => 'We pick performance knits for hand-feel, opacity and stretch recovery before a single piece is cut.'],
                ['label' => 'Step 03', 'title' => 'Fit trials', 'text' => 'Samples are tried across sizes XS to XL and adjusted until the waistband stays put in a deep squat.'],
                ['label' => 'Step 04', 'title' => 'Quality check', 'text' => 'Seams, zips and trims are checked piece by piece before packing.'],
                ['label' => 'Step 05', 'title' => 'Packed and shipped', 'text' => 'Orders leave in 1–2 business days with live tracking across India.'],
            ],
            'why' => [
                ['title' => 'Squat-proof', 'text' => 'Opaque in every stretch'],
                ['title' => 'Four-way stretch', 'text' => 'Moves in every direction'],
                ['title' => 'Sweat-wicking', 'text' => 'Dries fast, stays fresh'],
                ['title' => 'Cut for Indian bodies', 'text' => 'High rise, flattering fit'],
                ['title' => 'Flat-lock seams', 'text' => 'No chafing, no digging'],
                ['title' => 'Studio to street', 'text' => 'Styled to wear all day'],
            ],
            'reach' => [
                'title' => 'Delivering across India',
                'text'  => 'Serviceable PIN codes nationwide through our courier network.',
                'stats' => [['value' => '28', 'label' => 'States covered'], ['value' => '3–7', 'label' => 'Days to deliver'], ['value' => '7', 'label' => 'Day easy exchange'], ['value' => '100%', 'label' => 'Secure payments']],
            ],
            'process' => [
                ['title' => 'Browse', 'desc' => 'Find your style'],
                ['title' => 'Pick your size', 'desc' => 'Use the size guide'],
                ['title' => 'Checkout', 'desc' => 'UPI, cards or COD'],
                ['title' => 'Order confirmed', 'desc' => 'Email and WhatsApp update'],
                ['title' => 'Packed', 'desc' => 'Within 1–2 days'],
                ['title' => 'Shipped', 'desc' => 'Live tracking'],
                ['title' => 'Delivered', 'desc' => 'Love it or exchange it'],
            ],
            'trending_searches' => ['High waist leggings', 'Sports bra', 'Co-ord set', 'Tennis dress', 'Yoga jumpsuit', 'Biker shorts'],
            'activities' => [
                ['title' => 'Yoga', 'text' => 'Soft, stretchy, stays put'],
                ['title' => 'Gym', 'text' => 'Squat-proof and supportive'],
                ['title' => 'Run', 'text' => 'Light, quick-dry layers'],
                ['title' => 'Lounge', 'text' => 'Easy fits for rest days'],
            ],
            'about' => [
                'title' => 'About SHE IGNITES',
                'text'  => (string) Settings::get('about_text', 'SHE IGNITES ACTIVE & CO is a New Delhi-born activewear label for women who move on their own terms.'),
            ],
        ];
    }

    public static function content(): array
    {
        $saved = json_decode((string) Settings::get('home_content', ''), true);
        $def = self::defaultContent();
        if (!is_array($saved)) {
            return $def;
        }
        foreach ($def as $k => $v) {
            if (isset($saved[$k]) && $saved[$k] !== '' && $saved[$k] !== []) {
                $def[$k] = is_array($v) && is_array($saved[$k]) && !array_is_list($v) ? array_merge($v, $saved[$k]) : $saved[$k];
            }
        }
        return $def;
    }

    /** Feature flags and theme values exposed to the storefront. */
    public static function publicFlags(): array
    {
        $out = [];
        foreach (self::FEATURES as $key => [, , $default]) {
            if (in_array($key, ['reviews_auto_approve'], true)) {
                continue;
            }
            $out[$key] = (string) Settings::get($key, $default);
        }
        $out['chat_enabled'] = ChatBot::enabled() ? '1' : '0';
        $out['chat_name'] = (string) Settings::get('chat_name', 'Ignite Assistant');
        $out['theme_accent'] = (string) Settings::get('theme_accent', '#ca2329');
        $out['theme_accent_dark'] = (string) Settings::get('theme_accent_dark', '#a81f21');
        $out['maintenance_message'] = (string) Settings::get('maintenance_message', 'We are refreshing the store and will be back shortly.');
        return $out;
    }
}
