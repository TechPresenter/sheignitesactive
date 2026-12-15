<?php
declare(strict_types=1);

require_once __DIR__ . '/Http.php';

/**
 * Shiprocket (apiv2.shiprocket.in) — serviceability, order push, AWB, pickup, label, tracking.
 * Credentials are the API user email/password created in Shiprocket → Settings → API.
 */
final class Shiprocket
{
    private const BASE = 'https://apiv2.shiprocket.in/v1/external';

    public static function enabled(): bool
    {
        return Settings::bool('shiprocket_enabled') && Settings::get('shiprocket_email') && Settings::get('shiprocket_password');
    }

    /** Bearer token, cached for 9 days (Shiprocket tokens last 10). */
    public static function token(bool $force = false): string
    {
        $tok = (string) Settings::get('shiprocket_token', '');
        $at = (int) Settings::get('shiprocket_token_at', 0);
        if (!$force && $tok !== '' && $at > time() - 9 * 86400) {
            return $tok;
        }
        $res = Http::request('POST', self::BASE . '/auth/login', [], ['email' => Settings::get('shiprocket_email'), 'password' => Settings::get('shiprocket_password')]);
        if ($res['status'] !== 200 || empty($res['data']['token'])) {
            throw new RuntimeException('Shiprocket login failed: ' . ($res['data']['message'] ?? 'HTTP ' . $res['status']));
        }
        Settings::set('shiprocket_token', $res['data']['token']);
        Settings::set('shiprocket_token_at', (string) time());
        return $res['data']['token'];
    }

    private static function call(string $method, string $path, ?array $json = null): array
    {
        $res = Http::request($method, self::BASE . $path, ['Authorization: Bearer ' . self::token()], $json);
        if ($res['status'] === 401) {
            $res = Http::request($method, self::BASE . $path, ['Authorization: Bearer ' . self::token(true)], $json);
        }
        return $res;
    }

    /** Live serviceability for a destination PIN. */
    public static function serviceability(string $pincode, float $weightKg = 0.3, bool $cod = false): array
    {
        $pickup = (string) Settings::get('shiprocket_pickup_pincode', '110059');
        $q = http_build_query(['pickup_postcode' => $pickup, 'delivery_postcode' => $pincode, 'weight' => $weightKg, 'cod' => $cod ? 1 : 0]);
        $res = self::call('GET', '/courier/serviceability/?' . $q);
        $couriers = $res['data']['data']['available_courier_companies'] ?? [];
        if ($res['status'] !== 200 || !$couriers) {
            return ['serviceable' => false, 'cod' => false, 'eta_days' => null, 'courier' => null, 'rate' => null];
        }
        usort($couriers, fn($a, $b) => ((float) ($a['rate'] ?? 0)) <=> ((float) ($b['rate'] ?? 0)));
        $best = $couriers[0];
        $codOk = false;
        foreach ($couriers as $c) {
            if ((int) ($c['cod'] ?? 0) === 1) {
                $codOk = true;
                break;
            }
        }
        $days = (int) ($best['estimated_delivery_days'] ?? 0);
        return [
            'serviceable' => true, 'cod' => $codOk,
            'eta_days' => $days > 0 ? $days . '–' . ($days + 2) : null,
            'courier' => $best['courier_name'] ?? null, 'rate' => (float) ($best['rate'] ?? 0),
        ];
    }

    /** Push an order to Shiprocket. Returns [sr_order_id, shipment_id]. */
    public static function createOrder(array $o, array $items): array
    {
        $weight = 0.0;
        $lines = [];
        foreach ($items as $it) {
            $w = (float) (db_val('SELECT weight_grams FROM products WHERE id = ?', [$it['product_id']]) ?: 300);
            $weight += $w * (int) $it['qty'] / 1000;
            $lines[] = [
                'name' => mb_substr($it['name'], 0, 100) . (trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? '')) ? ' (' . trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? '')) . ')' : ''),
                'sku' => (string) ($it['sku'] ?: 'SKU' . $it['id']), 'units' => (int) $it['qty'],
                'selling_price' => (float) $it['price'], 'hsn' => (string) $it['hsn'], 'tax' => (float) $it['gst_rate'],
            ];
        }
        $nameParts = explode(' ', trim($o['name']), 2);
        $payload = [
            'order_id' => $o['order_no'], 'order_date' => date('Y-m-d H:i', strtotime($o['created_at'])),
            'pickup_location' => (string) Settings::get('shiprocket_pickup_location', 'Primary'),
            'billing_customer_name' => $nameParts[0], 'billing_last_name' => $nameParts[1] ?? '',
            'billing_address' => $o['address1'], 'billing_address_2' => trim(($o['address2'] ?? '') . ' ' . ($o['landmark'] ?? '')),
            'billing_city' => $o['city'], 'billing_pincode' => $o['pincode'], 'billing_state' => $o['state'], 'billing_country' => 'India',
            'billing_email' => $o['email'], 'billing_phone' => $o['phone'], 'shipping_is_billing' => true,
            'order_items' => $lines, 'payment_method' => $o['payment_method'] === 'cod' ? 'COD' : 'Prepaid',
            'shipping_charges' => (float) $o['shipping_fee'] + (float) $o['cod_fee'], 'total_discount' => (float) $o['discount'],
            'sub_total' => (float) $o['subtotal'],
            'length' => (float) Settings::get('shiprocket_length', 30), 'breadth' => (float) Settings::get('shiprocket_breadth', 25),
            'height' => (float) Settings::get('shiprocket_height', 5), 'weight' => max(0.1, round($weight, 2)),
        ];
        $res = self::call('POST', '/orders/create/adhoc', $payload);
        if (!in_array($res['status'], [200, 201], true) || empty($res['data']['shipment_id'])) {
            throw new RuntimeException('Shiprocket: ' . self::error($res));
        }
        db_update('orders', ['sr_order_id' => (string) $res['data']['order_id'], 'sr_shipment_id' => (string) $res['data']['shipment_id'], 'shipping_status' => 'Pushed to Shiprocket', 'updated_at' => now()], 'id = ?', [$o['id']]);
        return [(string) $res['data']['order_id'], (string) $res['data']['shipment_id']];
    }

    /** Assign a courier + AWB. Returns [awb, courier]. */
    public static function assignAwb(array $o): array
    {
        $res = self::call('POST', '/courier/assign/awb', ['shipment_id' => (int) $o['sr_shipment_id']]);
        $d = $res['data']['response']['data'] ?? [];
        if ($res['status'] !== 200 || empty($d['awb_code'])) {
            throw new RuntimeException('Shiprocket AWB: ' . self::error($res));
        }
        $awb = (string) $d['awb_code'];
        db_update('orders', [
            'tracking_no' => $awb, 'courier' => (string) ($d['courier_name'] ?? 'Shiprocket'),
            'tracking_url' => 'https://shiprocket.co/tracking/' . $awb, 'shipping_status' => 'AWB assigned', 'updated_at' => now(),
        ], 'id = ?', [$o['id']]);
        return [$awb, (string) ($d['courier_name'] ?? '')];
    }

    public static function requestPickup(array $o): string
    {
        $res = self::call('POST', '/courier/generate/pickup', ['shipment_id' => [(int) $o['sr_shipment_id']]]);
        if ($res['status'] !== 200) {
            throw new RuntimeException('Shiprocket pickup: ' . self::error($res));
        }
        db_update('orders', ['shipping_status' => 'Pickup scheduled', 'updated_at' => now()], 'id = ?', [$o['id']]);
        return (string) ($res['data']['response']['pickup_scheduled_date'] ?? 'scheduled');
    }

    public static function label(array $o): string
    {
        $res = self::call('POST', '/courier/generate/label', ['shipment_id' => [(int) $o['sr_shipment_id']]]);
        $url = (string) ($res['data']['label_url'] ?? '');
        if ($url === '') {
            throw new RuntimeException('Shiprocket label: ' . self::error($res));
        }
        db_update('orders', ['label_url' => $url], 'id = ?', [$o['id']]);
        return $url;
    }

    public static function track(string $awb): array
    {
        $res = self::call('GET', '/courier/track/awb/' . rawurlencode($awb));
        return $res['data']['tracking_data'] ?? [];
    }

    public static function cancel(array $o): void
    {
        if ($o['sr_order_id']) {
            self::call('POST', '/orders/cancel', ['ids' => [(int) $o['sr_order_id']]]);
        }
    }

    /** Map a Shiprocket status string to our order status (or null to leave unchanged). */
    public static function mapStatus(string $status): ?string
    {
        $s = strtoupper(trim($status));
        return match (true) {
            in_array($s, ['DELIVERED'], true) => 'delivered',
            in_array($s, ['SHIPPED', 'IN TRANSIT', 'OUT FOR DELIVERY', 'PICKED UP', 'REACHED AT DESTINATION HUB', 'OUT FOR PICKUP'], true) => 'shipped',
            str_starts_with($s, 'RTO') => 'returned',
            in_array($s, ['CANCELED', 'CANCELLED'], true) => null,
            default => null,
        };
    }

    private static function error(array $res): string
    {
        $d = $res['data'];
        if (!empty($d['errors']) && is_array($d['errors'])) {
            return json_encode($d['errors'], JSON_UNESCAPED_UNICODE);
        }
        return (string) ($d['message'] ?? ($d['response']['data']['awb_assign_error'] ?? 'HTTP ' . $res['status']));
    }
}
