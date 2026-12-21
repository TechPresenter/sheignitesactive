<?php
declare(strict_types=1);

require_once __DIR__ . '/Http.php';

/**
 * Shiprocket (apiv2.shiprocket.in) — serviceability and rates, order push, AWB, pickup, label, tracking, cancel, reverse pickup.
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

    /** Couriers available between two PIN codes, cheapest first, as Shiprocket returns them. $value (rupees) is required for a reverse pickup. */
    private static function couriers(string $from, string $to, float $weightKg, bool $cod, ?float $returnValue = null): array
    {
        $q = ['pickup_postcode' => $from, 'delivery_postcode' => $to, 'weight' => $weightKg, 'cod' => $cod ? 1 : 0];
        if ($returnValue !== null) {
            $q += ['is_return' => 1, 'declared_value' => (int) ceil($returnValue)];
        }
        $res = self::call('GET', '/courier/serviceability/?' . http_build_query($q));
        $couriers = $res['data']['data']['available_courier_companies'] ?? [];
        if ($res['status'] !== 200 || !is_array($couriers)) {
            return [];
        }
        usort($couriers, fn($a, $b) => ((float) ($a['rate'] ?? 0)) <=> ((float) ($b['rate'] ?? 0)));
        return $couriers;
    }

    /** Courier choices with rates for the admin: [{id, name, rate, days, cod}]. */
    public static function rates(string $pincode, float $weightKg, bool $cod = false, ?float $returnValue = null): array
    {
        $home = (string) Settings::get('shiprocket_pickup_pincode', '110059');
        $list = $returnValue === null ? self::couriers($home, $pincode, $weightKg, $cod) : self::couriers($pincode, $home, $weightKg, false, $returnValue);
        return array_map(fn($c) => [
            'id' => (int) ($c['courier_company_id'] ?? 0), 'name' => (string) ($c['courier_name'] ?? ''), 'rate' => (float) ($c['rate'] ?? 0),
            'days' => (string) ($c['estimated_delivery_days'] ?? ''), 'cod' => (int) ($c['cod'] ?? 0) === 1,
        ], $list);
    }

    /** Parcel weight in kg from the product weights. */
    public static function weight(array $items): float
    {
        $kg = 0.0;
        foreach ($items as $it) {
            $kg += (float) (db_val('SELECT weight_grams FROM products WHERE id = ?', [$it['product_id']]) ?: 300) * (int) $it['qty'] / 1000;
        }
        return max(0.1, round($kg, 2));
    }

    /** Live serviceability for a destination PIN. */
    public static function serviceability(string $pincode, float $weightKg = 0.3, bool $cod = false): array
    {
        $couriers = self::couriers((string) Settings::get('shiprocket_pickup_pincode', '110059'), $pincode, $weightKg, $cod);
        if (!$couriers) {
            return ['serviceable' => false, 'cod' => false, 'eta_days' => null, 'courier' => null, 'rate' => null];
        }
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
        $lines = [];
        foreach ($items as $it) {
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
            'shipping_charges' => (float) $o['shipping_fee'] + (float) $o['cod_fee'] + (float) ($o['express_fee'] ?? 0) + (float) ($o['handling_fee'] ?? 0), 'total_discount' => (float) $o['discount'],
            'sub_total' => (float) $o['subtotal'],
            'length' => (float) Settings::get('shiprocket_length', 30), 'breadth' => (float) Settings::get('shiprocket_breadth', 25),
            'height' => (float) Settings::get('shiprocket_height', 5), 'weight' => self::weight($items),
        ];
        $res = self::call('POST', '/orders/create/adhoc', $payload);
        if (!in_array($res['status'], [200, 201], true) || empty($res['data']['shipment_id'])) {
            throw new RuntimeException('Shiprocket: ' . self::error($res));
        }
        db_update('orders', ['sr_order_id' => (string) $res['data']['order_id'], 'sr_shipment_id' => (string) $res['data']['shipment_id'], 'shipping_status' => 'Pushed to Shiprocket', 'updated_at' => now()], 'id = ?', [$o['id']]);
        return [(string) $res['data']['order_id'], (string) $res['data']['shipment_id']];
    }

    /** Ask for an AWB on a shipment; without a courier id Shiprocket picks one by the account's own rules. */
    private static function awb(int $shipmentId, int $courierId, bool $return): array
    {
        $body = ['shipment_id' => $shipmentId] + ($courierId > 0 ? ['courier_id' => $courierId] : []) + ($return ? ['is_return' => 1] : []);
        $res = self::call('POST', '/courier/assign/awb', $body);
        $d = $res['data']['response']['data'] ?? [];
        if ($res['status'] !== 200 || empty($d['awb_code'])) {
            throw new RuntimeException('Shiprocket AWB: ' . self::error($res));
        }
        return $d;
    }

    /** Assign a courier + AWB. Returns [awb, courier]. */
    public static function assignAwb(array $o, int $courierId = 0): array
    {
        $d = self::awb((int) $o['sr_shipment_id'], $courierId, false);
        $awb = (string) $d['awb_code'];
        db_update('orders', [
            'tracking_no' => $awb, 'courier' => (string) ($d['courier_name'] ?? 'Shiprocket'),
            'tracking_url' => 'https://shiprocket.co/tracking/' . $awb, 'shipping_status' => 'AWB assigned', 'updated_at' => now(),
        ], 'id = ?', [$o['id']]);
        return [$awb, (string) ($d['courier_name'] ?? '')];
    }

    private static function pickup(int $shipmentId): string
    {
        $res = self::call('POST', '/courier/generate/pickup', ['shipment_id' => [$shipmentId]]);
        if ($res['status'] !== 200) {
            throw new RuntimeException('Shiprocket pickup: ' . self::error($res));
        }
        $when = $res['data']['response']['pickup_scheduled_date'] ?? '';
        return is_string($when) && $when !== '' ? $when : 'scheduled';
    }

    public static function requestPickup(array $o): string
    {
        $when = self::pickup((int) $o['sr_shipment_id']);
        db_update('orders', ['shipping_status' => 'Pickup scheduled', 'updated_at' => now()], 'id = ?', [$o['id']]);
        return $when;
    }

    /* ---------- Reverse pickup (returns and exchanges) ---------- */

    /** Where returned parcels go. Shiprocket needs every part of it, so a missing part is named instead of guessed. */
    public static function returnAddress(): array
    {
        $a = [
            'name' => (string) Settings::get('return_name', Settings::get('store_name', '')), 'address' => (string) Settings::get('return_address', Settings::get('store_address', '')),
            'city' => (string) Settings::get('return_city', ''), 'state' => (string) Settings::get('return_state', Settings::get('store_state', '')),
            'pincode' => (string) Settings::get('shiprocket_pickup_pincode', ''), 'phone' => substr((string) preg_replace('/\D/', '', (string) Settings::get('return_phone', Settings::get('store_phone', ''))), -10),
        ];
        $missing = array_keys(array_filter($a, fn($v) => trim($v) === ''));
        if ($missing) {
            throw new RuntimeException('Add the return address first (missing: ' . implode(', ', $missing) . ') in Shipping.');
        }
        return $a;
    }

    /** Create the return order for an approved request. $items: the request's items with name, sku, qty, price, hsn. */
    public static function createReturn(array $o, array $r, array $items): void
    {
        $to = self::returnAddress();
        $name = explode(' ', trim($o['name']), 2);
        $lines = [];
        $sub = 0.0;
        foreach ($items as $it) {
            $lines[] = ['name' => mb_substr($it['name'], 0, 100), 'sku' => (string) ($it['sku'] ?: 'SKU' . $it['order_item_id']), 'units' => (int) $it['qty'], 'selling_price' => (float) $it['price'], 'discount' => 0, 'hsn' => (string) $it['hsn'], 'qc_enable' => false];
            $sub += (float) $it['price'] * (int) $it['qty'];
        }
        $res = self::call('POST', '/orders/create/return', [
            'order_id' => $r['return_no'], 'order_date' => date('Y-m-d', strtotime((string) $r['created_at'])),
            'pickup_customer_name' => $name[0], 'pickup_last_name' => $name[1] ?? '', 'pickup_address' => $o['address1'], 'pickup_address_2' => trim(($o['address2'] ?? '') . ' ' . ($o['landmark'] ?? '')),
            'pickup_city' => $o['city'], 'pickup_state' => $o['state'], 'pickup_country' => 'India', 'pickup_pincode' => (int) $o['pincode'], 'pickup_email' => $o['email'], 'pickup_phone' => $o['phone'], 'pickup_isd_code' => '91',
            'shipping_customer_name' => $to['name'], 'shipping_last_name' => '', 'shipping_address' => $to['address'], 'shipping_address_2' => '', 'shipping_city' => $to['city'], 'shipping_country' => 'India',
            'shipping_pincode' => (int) $to['pincode'], 'shipping_state' => $to['state'], 'shipping_email' => (string) Settings::get('store_email', ''), 'shipping_isd_code' => '91', 'shipping_phone' => (int) $to['phone'],
            'order_items' => $lines, 'payment_method' => 'PREPAID', 'total_discount' => '0', 'sub_total' => round($sub, 2),
            'length' => (float) Settings::get('shiprocket_length', 30), 'breadth' => (float) Settings::get('shiprocket_breadth', 25), 'height' => (float) Settings::get('shiprocket_height', 5), 'weight' => self::weight($items),
        ]);
        if (!in_array($res['status'], [200, 201], true) || empty($res['data']['shipment_id'])) {
            throw new RuntimeException('Shiprocket return: ' . self::error($res));
        }
        db_update('return_requests', ['sr_order_id' => (string) $res['data']['order_id'], 'sr_shipment_id' => (string) $res['data']['shipment_id'], 'pickup_status' => 'Return order created', 'updated_at' => now()], 'id = ?', [$r['id']]);
    }

    /** Book the courier for a return: AWB first, then the pickup. Returns a line for the admin. */
    public static function bookReturn(array $r, int $courierId = 0): string
    {
        if (!$r['awb']) {
            $d = self::awb((int) $r['sr_shipment_id'], $courierId, true);
            $r['awb'] = (string) $d['awb_code'];
            db_update('return_requests', ['awb' => $r['awb'], 'courier' => mb_substr((string) ($d['courier_name'] ?? 'Shiprocket'), 0, 80), 'tracking_url' => 'https://shiprocket.co/tracking/' . $r['awb'], 'pickup_status' => 'AWB assigned', 'updated_at' => now()], 'id = ?', [$r['id']]);
        }
        $when = self::pickup((int) $r['sr_shipment_id']);
        db_update('return_requests', ['pickup_status' => 'Pickup scheduled', 'updated_at' => now()], 'id = ?', [$r['id']]);
        return 'Pickup ' . $when . ' with AWB ' . $r['awb'] . '.';
    }

    /** Store a courier status on a return. Once collected it is "picked up"; "received" stays a person's decision. */
    public static function returnStatus(array $r, string $status): void
    {
        db_update('return_requests', ['pickup_status' => mb_substr($status, 0, 80), 'updated_at' => now()], 'id = ?', [$r['id']]);
        $s = strtoupper($status);
        if ($r['status'] === 'approved' && !str_contains($s, 'OUT FOR PICKUP') && preg_match('/PICKED UP|IN TRANSIT|OUT FOR DELIVERY|DELIVERED|SHIPPED/', $s) && !str_contains($s, 'UNDELIVERED')) {
            Returns::pickedUp($r);
        }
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

    /** Cancel a forward or return order at Shiprocket. Throws when Shiprocket does not accept it. */
    public static function cancel(array $o): void
    {
        if ($o['sr_order_id']) {
            $res = self::call('POST', '/orders/cancel', ['ids' => [(int) $o['sr_order_id']]]);
            if (!in_array($res['status'], [200, 201, 202, 204], true)) {
                throw new RuntimeException('Shiprocket cancel: ' . self::error($res));
            }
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
