<?php
declare(strict_types=1);

/** Admin-designable product card / grid / add-to-cart settings, and the editable size guide. */
final class Design
{
    public const CARD_STYLES = ['classic' => 'Classic (image, text below)', 'bordered' => 'Bordered card', 'shadow' => 'Soft shadow card', 'minimal' => 'Minimal', 'overlay' => 'Text over image'];
    public const CART_STYLES = ['hover_bar' => 'Bar that slides up on hover', 'button' => 'Button under the price', 'icon' => 'Round bag icon on the image', 'none' => 'No button'];
    public const FONTS = ['Inter', 'Poppins', 'Outfit', 'Manrope', 'DM Sans'];

    public static function cardDefaults(): array
    {
        return [
            'columns_desktop' => 4, 'columns_tablet' => 3, 'columns_mobile' => 2, 'gap' => 16,
            'style' => 'bordered', 'ratio' => '4/5', 'radius' => 12, 'hover' => 'zoom', 'align' => 'left',
            'show' => ['rating' => true, 'colors' => true, 'category' => true, 'discount_badge' => true, 'wishlist' => true, 'sku' => false],
            'font' => 'Inter', 'name_size' => 14, 'name_weight' => 500, 'name_lines' => 2, 'name_color' => '#1c1c1e',
            'price_size' => 15, 'price_color' => '#1c1c1e', 'mrp_color' => '#7b7f89', 'discount_color' => '#008945',
            'badge_bg' => '#ca2329', 'badge_color' => '#ffffff',
            'cart' => ['style' => 'hover_bar', 'label' => 'Add to bag', 'shape' => 'pill', 'fill' => 'solid', 'bg' => '#ca2329', 'color' => '#ffffff', 'size' => 'md', 'full_width' => true],
        ];
    }

    /** Stored settings merged over the defaults and validated. */
    public static function card(): array
    {
        $saved = json_decode((string) Settings::get('card_design', ''), true);
        return self::cleanCard(is_array($saved) ? $saved : []);
    }

    /** Validate raw input (from the admin form or storage) into a safe, complete structure. */
    public static function cleanCard(array $in): array
    {
        $d = self::cardDefaults();
        $int = fn(string $k, int $min, int $max, ?array $src = null) => max($min, min($max, (int) (($src ?? $in)[$k] ?? ($src === null ? $d[$k] : $d['cart'][$k] ?? 0))));
        $pick = fn(mixed $v, array $allowed, mixed $default) => in_array($v, $allowed, true) ? $v : $default;
        $hex = fn(mixed $v, string $default) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $default;
        $cart = is_array($in['cart'] ?? null) ? $in['cart'] : [];
        $show = is_array($in['show'] ?? null) ? $in['show'] : [];
        return [
            'columns_desktop' => $pick((int) ($in['columns_desktop'] ?? $d['columns_desktop']), [3, 4, 5], 4),
            'columns_tablet'  => $pick((int) ($in['columns_tablet'] ?? $d['columns_tablet']), [2, 3], 3),
            'columns_mobile'  => $pick((int) ($in['columns_mobile'] ?? $d['columns_mobile']), [1, 2], 2),
            'gap'             => $int('gap', 4, 40),
            'style'           => $pick($in['style'] ?? '', array_keys(self::CARD_STYLES), $d['style']),
            'ratio'           => $pick($in['ratio'] ?? '', ['4/5', '3/4', '1/1'], $d['ratio']),
            'radius'          => $int('radius', 0, 28),
            'hover'           => $pick($in['hover'] ?? '', ['zoom', 'swap', 'none'], $d['hover']),
            'align'           => $pick($in['align'] ?? '', ['left', 'center'], $d['align']),
            'show'            => array_map(fn($k) => array_key_exists($k, $show) ? (bool) $show[$k] : $d['show'][$k], array_combine(array_keys($d['show']), array_keys($d['show']))),
            'font'            => $pick($in['font'] ?? '', self::FONTS, $d['font']),
            'name_size'       => $int('name_size', 11, 20),
            'name_weight'     => $pick((int) ($in['name_weight'] ?? $d['name_weight']), [400, 500, 600, 700], 500),
            'name_lines'      => $pick((int) ($in['name_lines'] ?? $d['name_lines']), [1, 2, 3], 2),
            'name_color'      => $hex($in['name_color'] ?? null, $d['name_color']),
            'price_size'      => $int('price_size', 12, 22),
            'price_color'     => $hex($in['price_color'] ?? null, $d['price_color']),
            'mrp_color'       => $hex($in['mrp_color'] ?? null, $d['mrp_color']),
            'discount_color'  => $hex($in['discount_color'] ?? null, $d['discount_color']),
            'badge_bg'        => $hex($in['badge_bg'] ?? null, $d['badge_bg']),
            'badge_color'     => $hex($in['badge_color'] ?? null, $d['badge_color']),
            'cart' => [
                'style'      => $pick($cart['style'] ?? '', array_keys(self::CART_STYLES), $d['cart']['style']),
                'label'      => mb_substr(trim((string) ($cart['label'] ?? $d['cart']['label'])), 0, 24) ?: $d['cart']['label'],
                'shape'      => $pick($cart['shape'] ?? '', ['pill', 'rounded', 'square'], $d['cart']['shape']),
                'fill'       => $pick($cart['fill'] ?? '', ['solid', 'outline', 'soft'], $d['cart']['fill']),
                'bg'         => $hex($cart['bg'] ?? null, $d['cart']['bg']),
                'color'      => $hex($cart['color'] ?? null, $d['cart']['color']),
                'size'       => $pick($cart['size'] ?? '', ['sm', 'md', 'lg'], $d['cart']['size']),
                'full_width' => array_key_exists('full_width', $cart) ? (bool) $cart['full_width'] : $d['cart']['full_width'],
            ],
        ];
    }

    /* ---------------------------------------------------------- Live viewers on the product page */
    public static function viewersDefaults(): array
    {
        return ['enabled' => true, 'min' => 1, 'style' => 'pill', 'color' => '#ca2329'];
    }

    public static function viewers(): array
    {
        $saved = json_decode((string) Settings::get('live_viewers', ''), true);
        return self::cleanViewers(is_array($saved) ? $saved : []);
    }

    public static function cleanViewers(array $in): array
    {
        $d = self::viewersDefaults();
        return [
            'enabled' => array_key_exists('enabled', $in) ? !empty($in['enabled']) : $d['enabled'],
            'min' => max(1, min(50, (int) ($in['min'] ?? $d['min']))),
            'style' => in_array($in['style'] ?? null, ['pill', 'plain'], true) ? $in['style'] : $d['style'],
            'color' => is_string($in['color'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $in['color']) ? strtolower($in['color']) : $d['color'],
        ];
    }

    /** People with this product open right now: visitors whose page sent a heartbeat in the last 70 seconds. */
    public static function viewerCount(int $productId): int
    {
        return (int) db_val('SELECT COUNT(*) FROM product_viewers WHERE product_id = ? AND seen_at >= ?', [$productId, date('Y-m-d H:i:s', time() - 70)]);
    }

    public static function sizeGuideDefaults(): array
    {
        return [
            'unit' => 'in',
            'rows' => [
                ['size' => 'XS', 'bust' => '30–32', 'waist' => '24–26', 'hip' => '33–35'],
                ['size' => 'S',  'bust' => '32–34', 'waist' => '26–28', 'hip' => '35–37'],
                ['size' => 'M',  'bust' => '34–36', 'waist' => '28–30', 'hip' => '37–39'],
                ['size' => 'L',  'bust' => '36–38', 'waist' => '30–33', 'hip' => '39–42'],
                ['size' => 'XL', 'bust' => '38–41', 'waist' => '33–36', 'hip' => '42–45'],
            ],
            'how_to' => [
                ['title' => 'Bust', 'text' => 'Measure around the fullest part of your bust, keeping the tape level across your back.'],
                ['title' => 'Waist', 'text' => 'Measure around the narrowest part of your torso, usually just above the navel.'],
                ['title' => 'Hip', 'text' => 'Stand with your feet together and measure around the fullest part of your seat.'],
            ],
            'tips' => [
                'Our fits are true to size.',
                'Between two sizes? Go down for compression, up for comfort.',
                'For leggings and shorts choose by your hip measurement; for sports bras choose by your bust.',
            ],
            'note' => 'Measurements are body measurements, not garment measurements.',
        ];
    }

    public static function sizeGuide(): array
    {
        $saved = json_decode((string) Settings::get('size_guide', ''), true);
        $d = self::sizeGuideDefaults();
        if (!is_array($saved) || empty($saved['rows'])) {
            return $d;
        }
        return [
            'unit'   => ($saved['unit'] ?? 'in') === 'cm' ? 'cm' : 'in',
            'rows'   => array_values(array_filter(array_map(fn($r) => is_array($r) && trim((string) ($r['size'] ?? '')) !== '' ? [
                'size' => mb_substr(trim((string) $r['size']), 0, 10), 'bust' => mb_substr(trim((string) ($r['bust'] ?? '')), 0, 20),
                'waist' => mb_substr(trim((string) ($r['waist'] ?? '')), 0, 20), 'hip' => mb_substr(trim((string) ($r['hip'] ?? '')), 0, 20),
            ] : null, (array) $saved['rows']))),
            'how_to' => array_values(array_filter(array_map(fn($r) => is_array($r) && trim((string) ($r['title'] ?? '')) !== '' ? ['title' => mb_substr(trim((string) $r['title']), 0, 60), 'text' => mb_substr(trim((string) ($r['text'] ?? '')), 0, 400)] : null, (array) ($saved['how_to'] ?? $d['how_to'])))),
            'tips'   => array_values(array_filter(array_map(fn($t) => mb_substr(trim((string) $t), 0, 240), (array) ($saved['tips'] ?? $d['tips'])))),
            'note'   => mb_substr(trim((string) ($saved['note'] ?? $d['note'])), 0, 300),
        ];
    }
    public static function showcaseDefaults(): array
    {
        return ['source' => 'new_arrivals', 'limit' => 10, 'tag_left' => '#New product', 'tag_right' => '#New Arrival', 'phone_title' => 'New Arrival', 'label_left' => 'LOOKBOOK', 'label_right' => 'NEW',
            'show_date' => false, 'autoplay' => true, 'interval' => 3500, 'bg' => '#ffffff', 'frame_color' => '#111111', 'text_color' => '#1c1c1e', 'accent' => '#ca2329', 'banner_place' => 'above'];
    }

    public static function showcase(): array
    {
        $saved = json_decode((string) Settings::get('showcase_design', ''), true);
        return self::cleanShowcase(is_array($saved) ? $saved : []);
    }

    public static function cleanShowcase(array $in): array
    {
        $d = self::showcaseDefaults();
        $txt = fn(string $k, int $max) => array_key_exists($k, $in) ? mb_substr(trim(strip_tags((string) $in[$k])), 0, $max) : $d[$k];
        $hex = fn(string $k) => is_string($in[$k] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $in[$k]) ? strtolower($in[$k]) : $d[$k];
        $bool = fn(string $k) => array_key_exists($k, $in) ? !empty($in[$k]) : $d[$k];
        $pick = fn(string $k, array $ok) => in_array($in[$k] ?? null, $ok, false) ? $in[$k] : $d[$k];
        return [
            'source' => $pick('source', ['new_arrivals', 'best_sellers', 'featured', 'latest']), 'limit' => (int) $pick('limit', [6, 8, 10, 12]),
            'tag_left' => $txt('tag_left', 30), 'tag_right' => $txt('tag_right', 30), 'phone_title' => $txt('phone_title', 30), 'label_left' => $txt('label_left', 20), 'label_right' => $txt('label_right', 20),
            'show_date' => $bool('show_date'), 'autoplay' => $bool('autoplay'), 'interval' => (int) $pick('interval', [2500, 3500, 5000, 7000]),
            'bg' => $hex('bg'), 'frame_color' => $hex('frame_color'), 'text_color' => $hex('text_color'), 'accent' => $hex('accent'),
            'banner_place' => $pick('banner_place', ['above', 'below', 'none']),
        ];
    }
    /* ---------------- Section banners (the band above a product shelf on the home page) ---------------- */

    public const SHELVES = ['new_arrivals' => 'New arrivals', 'best_sellers' => 'Best sellers'];

    /** Ready-made looks the owner can apply in one click and then fine-tune. */
    public const SHELF_PRESETS = [
        'sky'       => ['Soft sky', ['layout' => 'image_right', 'bg_from' => '#e9f1fb', 'bg_to' => '#dbe8f6', 'bg_angle' => 110, 'title_color' => '#1c1c1e', 'text_color' => '#4a4c55', 'accent' => '#ca2329', 'button_bg' => '#ca2329', 'button_color' => '#ffffff', 'deco' => 'none', 'overlay' => 0, 'align' => 'left', 'valign' => 'bottom']],
        'brand'     => ['Brand red', ['layout' => 'image_right', 'bg_from' => '#ca2329', 'bg_to' => '#7f1218', 'bg_angle' => 120, 'title_color' => '#ffffff', 'text_color' => '#ffe3e3', 'accent' => '#ffd9a8', 'button_bg' => '#ffffff', 'button_color' => '#ca2329', 'deco' => 'rings', 'overlay' => 0, 'align' => 'left', 'valign' => 'center']],
        'midnight'  => ['Midnight', ['layout' => 'image_right', 'bg_from' => '#0f172a', 'bg_to' => '#1e293b', 'bg_angle' => 135, 'title_color' => '#ffffff', 'text_color' => '#cbd5e1', 'accent' => '#f59e0b', 'button_bg' => '#f59e0b', 'button_color' => '#111111', 'deco' => 'glow', 'overlay' => 0, 'align' => 'left', 'valign' => 'center']],
        'blush'     => ['Blush', ['layout' => 'image_right', 'bg_from' => '#fde8ec', 'bg_to' => '#fff5f0', 'bg_angle' => 100, 'title_color' => '#7f1d3a', 'text_color' => '#9d5c6e', 'accent' => '#e11d48', 'button_bg' => '#e11d48', 'button_color' => '#ffffff', 'deco' => 'dots', 'overlay' => 0, 'align' => 'left', 'valign' => 'center']],
        'mint'      => ['Fresh mint', ['layout' => 'image_left', 'bg_from' => '#dff5ec', 'bg_to' => '#f2fbf7', 'bg_angle' => 90, 'title_color' => '#0f5132', 'text_color' => '#3d6b58', 'accent' => '#0f766e', 'button_bg' => '#0f766e', 'button_color' => '#ffffff', 'deco' => 'stripes', 'overlay' => 0, 'align' => 'left', 'valign' => 'center']],
        'sunset'    => ['Sunset', ['layout' => 'image_right', 'bg_from' => '#ff7e5f', 'bg_to' => '#feb47b', 'bg_angle' => 120, 'title_color' => '#ffffff', 'text_color' => '#fff3ea', 'accent' => '#ffffff', 'button_bg' => '#1c1c1e', 'button_color' => '#ffffff', 'deco' => 'rings', 'overlay' => 0, 'align' => 'left', 'valign' => 'center']],
        'editorial' => ['Editorial photo', ['layout' => 'full', 'bg_from' => '#1c1c1e', 'bg_to' => '#3a3a3c', 'bg_angle' => 90, 'title_color' => '#ffffff', 'text_color' => '#f1f1f1', 'accent' => '#ffffff', 'button_bg' => '#ffffff', 'button_color' => '#111111', 'deco' => 'none', 'overlay' => 45, 'overlay_color' => '#000000', 'align' => 'left', 'valign' => 'bottom']],
        'minimal'   => ['Minimal', ['layout' => 'text_only', 'bg_from' => '#f6f6f7', 'bg_to' => '#f6f6f7', 'bg_angle' => 90, 'title_color' => '#1c1c1e', 'text_color' => '#6b6f7a', 'accent' => '#ca2329', 'button_bg' => '#1c1c1e', 'button_color' => '#ffffff', 'deco' => 'none', 'overlay' => 0, 'align' => 'center', 'valign' => 'center']],
    ];

    public static function shelfBannerDefaults(string $shelf): array
    {
        $new = $shelf !== 'best_sellers';
        return [
            'enabled' => $new, 'joined' => true, 'layout' => 'image_right',
            'eyebrow' => '', 'eyebrow_style' => 'pill', 'title' => $new ? 'New arrivals' : 'Bestsellers', 'subtitle' => $new ? 'Fresh drops for the season' : 'The pieces everyone is adding to their bag',
            'button_text' => '', 'button_style' => 'solid', 'button_shape' => 'pill', 'link' => $new ? '/shop?new=1' : '/shop?best=1',
            'image_source' => 'product', 'image' => '', 'image_fit' => 'cover', 'image_focus' => 'top', 'image_width' => 50, 'image_fade' => true,
            'bg_from' => $new ? '#e9f1fb' : '#fdf0e6', 'bg_to' => $new ? '#dbe8f6' : '#fbe3d0', 'bg_angle' => 110, 'overlay' => 0, 'overlay_color' => '#000000',
            'align' => 'left', 'valign' => 'bottom', 'font' => 'Inter', 'title_size' => 27, 'title_weight' => 700,
            'title_color' => '#1c1c1e', 'text_color' => '#4a4c55', 'accent' => '#ca2329', 'button_bg' => '#ca2329', 'button_color' => '#ffffff',
            'height' => 224, 'height_mobile' => 176, 'radius' => 16, 'deco' => 'none', 'hover' => 'zoom',
        ];
    }

    /** @return array<string,array> design per shelf, validated */
    public static function shelfBanners(): array
    {
        $saved = json_decode((string) Settings::get('shelf_banners', ''), true);
        $out = [];
        foreach (array_keys(self::SHELVES) as $shelf) {
            $out[$shelf] = self::cleanShelfBanner(is_array($saved[$shelf] ?? null) ? $saved[$shelf] : [], $shelf);
        }
        return $out;
    }

    public static function cleanShelfBanner(array $in, string $shelf): array
    {
        $d = self::shelfBannerDefaults($shelf);
        $txt = fn(string $k, int $max) => array_key_exists($k, $in) ? mb_substr(trim(strip_tags((string) $in[$k])), 0, $max) : $d[$k];
        $hex = fn(string $k) => is_string($in[$k] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $in[$k]) ? strtolower($in[$k]) : $d[$k];
        $int = fn(string $k, int $min, int $max) => max($min, min($max, (int) ($in[$k] ?? $d[$k])));
        $bool = fn(string $k) => array_key_exists($k, $in) ? !empty($in[$k]) : $d[$k];
        $pick = fn(string $k, array $ok) => in_array($in[$k] ?? null, $ok, false) ? $in[$k] : $d[$k];
        $link = trim((string) ($in['link'] ?? $d['link']));
        if (!preg_match('#^(/[A-Za-z0-9/_\-?=&%.]*|https://[^\s"<>]+)$#', $link)) {
            $link = $d['link'];
        }
        $image = (string) ($in['image'] ?? '');
        return [
            'enabled' => $bool('enabled'), 'joined' => $bool('joined'), 'layout' => $pick('layout', ['image_right', 'image_left', 'full', 'text_only']),
            'eyebrow' => $txt('eyebrow', 40), 'eyebrow_style' => $pick('eyebrow_style', ['pill', 'plain']), 'title' => $txt('title', 70), 'subtitle' => $txt('subtitle', 160),
            'button_text' => $txt('button_text', 24), 'button_style' => $pick('button_style', ['solid', 'outline', 'link']), 'button_shape' => $pick('button_shape', ['pill', 'rounded', 'square']), 'link' => $link,
            'image_source' => $pick('image_source', ['product', 'upload', 'none']), 'image' => preg_match('#^banners/[A-Za-z0-9._-]+$#', $image) ? $image : '',
            'image_fit' => $pick('image_fit', ['cover', 'contain']), 'image_focus' => $pick('image_focus', ['top', 'center', 'bottom']), 'image_width' => $int('image_width', 25, 70), 'image_fade' => $bool('image_fade'),
            'bg_from' => $hex('bg_from'), 'bg_to' => $hex('bg_to'), 'bg_angle' => $int('bg_angle', 0, 360), 'overlay' => $int('overlay', 0, 85), 'overlay_color' => $hex('overlay_color'),
            'align' => $pick('align', ['left', 'center', 'right']), 'valign' => $pick('valign', ['top', 'center', 'bottom']), 'font' => $pick('font', self::FONTS),
            'title_size' => $int('title_size', 18, 64), 'title_weight' => (int) $pick('title_weight', [500, 600, 700, 800]),
            'title_color' => $hex('title_color'), 'text_color' => $hex('text_color'), 'accent' => $hex('accent'), 'button_bg' => $hex('button_bg'), 'button_color' => $hex('button_color'),
            'height' => $int('height', 120, 460), 'height_mobile' => $int('height_mobile', 110, 360), 'radius' => $int('radius', 0, 36),
            'deco' => $pick('deco', ['none', 'dots', 'rings', 'glow', 'stripes']), 'hover' => $pick('hover', ['zoom', 'none']),
        ];
    }

    /** Storefront shape: the design plus a ready image URL (uploaded picture, or null so the shelf's first product photo is used). */
    public static function shelfBannersPublic(): array
    {
        $out = [];
        foreach (self::shelfBanners() as $shelf => $b) {
            $b['image'] = $b['image_source'] === 'upload' && $b['image'] !== '' ? media_url($b['image'], 1600) : null;
            $out[$shelf] = $b;
        }
        return $out;
    }
}
