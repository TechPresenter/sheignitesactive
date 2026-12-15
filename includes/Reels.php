<?php
declare(strict_types=1);

/** Shoppable reels: vertical videos linked to products, with likes, comments and a view-to-purchase funnel. */
final class Reels
{
    public const ICONS = ['play' => 'Play', 'bag' => 'Shopping bag', 'bolt' => 'Lightning', 'heart' => 'Heart', 'truck' => 'Delivery truck', 'star' => 'Star', 'tag' => 'Price tag', 'spark' => 'Sparkle'];
    public const EVENTS = ['view', 'click', 'add_to_cart', 'purchase', 'share'];
    /** Days an "added to bag from a reel" stays linked to that reel for purchase tracking. */
    public const ATTRIBUTION_DAYS = 7;

    public static function designDefaults(): array
    {
        return [
            'eyebrow' => 'Video Shopping', 'heading' => 'Shop by', 'heading_accent' => 'Reels',
            'subheading' => 'Watch short videos, discover new styles and shop the look in a tap.',
            'show_steps' => true,
            'steps' => [['icon' => 'play', 'label' => 'Watch Reels'], ['icon' => 'bag', 'label' => 'Tap & Shop'], ['icon' => 'bolt', 'label' => 'Get It Delivered']],
            'bg_from' => '#fff1f2', 'bg_to' => '#ffffff', 'accent' => '#ca2329', 'heading_color' => '#1c1c1e', 'text_color' => '#4a4c55',
            'heading_size' => 48, 'card_radius' => 20, 'cards_desktop' => 5, 'home_limit' => 10,
            'autoplay' => 'hover', 'muted' => true,
            'show_duration' => true, 'show_likes' => true, 'show_comments' => true, 'show_share' => true, 'show_views' => true,
            'comments' => 'approve',
            'show_mrp' => true, 'show_discount' => true,
            'button_text' => 'Buy Now', 'button_bg' => '#ca2329', 'button_color' => '#ffffff', 'button_shape' => 'pill',
            'product_card_bg' => '#ffffff', 'product_text_color' => '#1c1c1e',
            'show_explore' => true, 'explore_text' => 'Explore More Reels', 'explore_link' => '/reels',
        ];
    }

    public static function design(): array
    {
        $saved = json_decode((string) Settings::get('reels_design', ''), true);
        return self::cleanDesign(is_array($saved) ? $saved : []);
    }

    /** Validate raw input (admin form or storage) into a complete, safe structure. */
    public static function cleanDesign(array $in): array
    {
        $d = self::designDefaults();
        $txt = fn(string $k, int $max) => array_key_exists($k, $in) ? mb_substr(trim(strip_tags((string) $in[$k])), 0, $max) : $d[$k];
        $hex = fn(string $k) => is_string($in[$k] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $in[$k]) ? strtolower($in[$k]) : $d[$k];
        $int = fn(string $k, int $min, int $max) => max($min, min($max, (int) ($in[$k] ?? $d[$k])));
        $bool = fn(string $k) => array_key_exists($k, $in) ? !empty($in[$k]) : $d[$k];
        $pick = fn(string $k, array $ok) => in_array($in[$k] ?? null, $ok, true) ? $in[$k] : $d[$k];
        $steps = [];
        foreach (array_slice(is_array($in['steps'] ?? null) ? $in['steps'] : $d['steps'], 0, 4) as $s) {
            $label = mb_substr(trim(strip_tags((string) ($s['label'] ?? ''))), 0, 30);
            if ($label !== '') {
                $steps[] = ['icon' => isset(self::ICONS[$s['icon'] ?? '']) ? $s['icon'] : 'play', 'label' => $label];
            }
        }
        $link = trim((string) ($in['explore_link'] ?? $d['explore_link']));
        if (!preg_match('#^(/[A-Za-z0-9/_\-?=&%.]*|https://[^\s"<>]+)$#', $link)) {
            $link = $d['explore_link'];
        }
        return [
            'eyebrow' => $txt('eyebrow', 40), 'heading' => $txt('heading', 60), 'heading_accent' => $txt('heading_accent', 40), 'subheading' => $txt('subheading', 200),
            'show_steps' => $bool('show_steps'), 'steps' => $steps,
            'bg_from' => $hex('bg_from'), 'bg_to' => $hex('bg_to'), 'accent' => $hex('accent'), 'heading_color' => $hex('heading_color'), 'text_color' => $hex('text_color'),
            'heading_size' => $int('heading_size', 24, 72), 'card_radius' => $int('card_radius', 0, 36), 'cards_desktop' => $int('cards_desktop', 3, 6), 'home_limit' => $int('home_limit', 3, 24),
            'autoplay' => $pick('autoplay', ['hover', 'inview', 'click']), 'muted' => $bool('muted'),
            'show_duration' => $bool('show_duration'), 'show_likes' => $bool('show_likes'), 'show_comments' => $bool('show_comments'), 'show_share' => $bool('show_share'), 'show_views' => $bool('show_views'),
            'comments' => $pick('comments', ['approve', 'open', 'off']),
            'show_mrp' => $bool('show_mrp'), 'show_discount' => $bool('show_discount'),
            'button_text' => $txt('button_text', 20) ?: $d['button_text'], 'button_bg' => $hex('button_bg'), 'button_color' => $hex('button_color'), 'button_shape' => $pick('button_shape', ['pill', 'rounded', 'square']),
            'product_card_bg' => $hex('product_card_bg'), 'product_text_color' => $hex('product_text_color'),
            'show_explore' => $bool('show_explore'), 'explore_text' => $txt('explore_text', 40) ?: $d['explore_text'], 'explore_link' => $link,
        ];
    }

    /** Anonymous visitor id kept in the session; used for likes, unique viewers and "my pending comment". */
    public static function visitor(bool $create = false): string
    {
        $v = (string) ($_SESSION['reel_vid'] ?? '');
        if ($v === '' && $create && session_status() === PHP_SESSION_ACTIVE) {
            $v = $_SESSION['reel_vid'] = random_token(16);
        }
        return $v;
    }

    public static function videoUrl(array $r): ?string
    {
        if (!empty($r['video'])) {
            return upload_url((string) $r['video']);
        }
        return !empty($r['video_url']) ? (string) $r['video_url'] : null;
    }

    /** Store one funnel event and keep the running counters on the reel in step. */
    public static function record(int $reelId, string $type, ?int $productId = null, ?int $orderId = null, ?float $amount = null): void
    {
        if (!in_array($type, self::EVENTS, true)) {
            return;
        }
        db_insert('reel_events', ['reel_id' => $reelId, 'type' => $type, 'product_id' => $productId ?: null, 'order_id' => $orderId, 'amount' => $amount, 'visitor' => self::visitor() ?: null, 'created_at' => now()]);
        if ($type === 'view') {
            dbq('UPDATE reels SET views = views + 1 WHERE id = ?', [$reelId]);
        } elseif ($type === 'share') {
            dbq('UPDATE reels SET shares = shares + 1 WHERE id = ?', [$reelId]);
        }
    }

    /** Remember that this product went into the bag from a reel, so a later order can be credited to it. */
    public static function rememberCart(int $reelId, int $productId): void
    {
        $map = is_array($_SESSION['reel_attr'] ?? null) ? $_SESSION['reel_attr'] : [];
        $map[$productId] = ['reel' => $reelId, 'at' => time()];
        $_SESSION['reel_attr'] = array_slice($map, -40, null, true);
    }

    /** Credit order lines to the reels they were added from. Never lets tracking break checkout. */
    public static function attributeOrder(int $orderId, array $items): void
    {
        try {
            $map = is_array($_SESSION['reel_attr'] ?? null) ? $_SESSION['reel_attr'] : [];
            foreach ($items as $it) {
                $pid = (int) ($it['product_id'] ?? 0);
                $hit = $map[$pid] ?? null;
                if (!$hit || (int) $hit['at'] < time() - self::ATTRIBUTION_DAYS * 86400) {
                    continue;
                }
                self::record((int) $hit['reel'], 'purchase', $pid, $orderId, (float) ($it['total'] ?? 0));
                unset($map[$pid]);
            }
            $_SESSION['reel_attr'] = $map;
        } catch (Throwable $e) {
            error_log('[reels] attribution failed: ' . $e->getMessage());
        }
    }

    /** Delete a reel's own media files (only inside uploads/reels). */
    public static function deleteFile(?string $path): void
    {
        if ($path && preg_match('#^reels/[A-Za-z0-9._-]+$#', $path)) {
            @unlink(rtrim((string) cfg('uploads.dir'), '/\\') . '/' . $path);
        }
    }
    /** Remove uploaded videos and covers that no reel uses (an upload that was never saved), once they are a day old. */
    public static function gc(): void
    {
        $dir = rtrim((string) cfg('uploads.dir'), '/\\') . '/reels';
        $used = [];
        foreach (db_all('SELECT video, poster FROM reels') as $r) {
            $used[(string) $r['video']] = $used[(string) $r['poster']] = true;
        }
        foreach (glob($dir . '/[0-9]*-*.*') ?: [] as $file) {
            if (!isset($used['reels/' . basename($file)]) && filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
    }
}
