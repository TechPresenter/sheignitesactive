<?php
declare(strict_types=1);

/** Key/value store settings table with a per-request cache. */
final class Settings
{
    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (db_all('SELECT `key`, `value` FROM settings') as $r) {
                self::$cache[$r['key']] = $r['value'];
            }
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key, $default ? '1' : '0');
        return in_array(strtolower((string) $v), ['1', 'true', 'yes', 'on'], true);
    }

    public static function float(string $key, float $default = 0.0): float
    {
        return (float) self::get($key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        dbq('INSERT INTO settings (`key`, `value`, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_at = NOW()', [$key, (string) $value]);
        self::$cache = null;
    }

    /** Subset of settings that is safe to expose to the storefront. */
    public static function publicSet(): array
    {
        $keys = [
            'store_name', 'store_tagline', 'store_email', 'store_phone', 'store_whatsapp', 'store_address',
            'store_maps_url', 'announcement_text', 'free_shipping_min', 'shipping_fee', 'cod_enabled', 'cod_fee',
            'cod_free_shipping', 'processing_days', 'delivery_days', 'international_enabled', 'instagram_url',
            'facebook_url', 'youtube_url', 'x_url', 'pinterest_url', 'linkedin_url', 'threads_url', 'telegram_url', 'snapchat_url', 'gstin', 'legal_name', 'return_window_days', 'default_gateway',
            'cashfree_enabled', 'razorpay_enabled', 'cashfree_mode', 'razorpay_key_id', 'support_hours',
            'express_fee', 'express_days', 'special_handling_fee', 'refund_days',
        ];
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = self::get($k);
        }
        return $out;
    }
}
