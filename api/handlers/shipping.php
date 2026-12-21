<?php
declare(strict_types=1);

require_once SI_ROOT . '/includes/Orders.php';
require_once SI_ROOT . '/includes/integrations/Shiprocket.php';

/**
 * Shiprocket tracking webhook. Configure in Shiprocket → Settings → API → Webhooks:
 *   URL:   {site}/api/shipping/shiprocket/webhook
 *   Token: the value saved in Admin → Integrations → Shiprocket (sent as x-api-key)
 */
function shipping_shiprocket_webhook(): array
{
    $token = (string) Settings::get('shiprocket_webhook_token', '');
    if ($token === '' || !hash_equals($token, (string) ($_SERVER['HTTP_X_API_KEY'] ?? ''))) {
        throw new ApiError('Invalid token.', 401);
    }
    $data = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
    $awb = (string) ($data['awb'] ?? '');
    $status = (string) ($data['current_status'] ?? '');
    if ($awb !== '' && Upgrade::ready() && ($r = db_row('SELECT * FROM return_requests WHERE awb = ?', [$awb]))) {
        Shiprocket::returnStatus($r, $status);     // a parcel on its way back to us, not the order itself
        return ['received' => true];
    }
    $o = $awb !== '' ? db_row('SELECT * FROM orders WHERE tracking_no = ?', [$awb]) : null;
    if (!$o && !empty($data['order_id'])) {
        $o = db_row('SELECT * FROM orders WHERE order_no = ?', [(string) $data['order_id']]);
    }
    if ($o) {
        db_update('orders', ['shipping_status' => mb_substr($status, 0, 80), 'updated_at' => now()], 'id = ?', [$o['id']]);
        $mapped = Shiprocket::mapStatus($status);
        if ($mapped === 'shipped' && !in_array($o['status'], ['shipped', 'delivered', 'cancelled', 'returned'], true)) {
            Orders::ship($o, (string) ($data['courier_name'] ?? $o['courier']), $awb ?: (string) $o['tracking_no'], (string) $o['tracking_url']);
        } elseif ($mapped === 'delivered' && $o['status'] !== 'delivered') {
            Orders::deliver(Orders::find($o['order_no']));
        } elseif ($mapped === 'returned' && $o['status'] !== 'returned') {
            db_update('orders', ['status' => 'returned', 'updated_at' => now()], 'id = ?', [$o['id']]);
        }
    }
    return ['received' => true];
}
