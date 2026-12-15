<?php
declare(strict_types=1);

require_once __DIR__ . '/Gateway.php';

/**
 * Cashfree Payment Gateway (PG API version 2023-08-01).
 * Flow: createOrder() -> frontend opens Cashfree checkout with payment_session_id
 *       -> frontend calls verify -> we fetch order status from Cashfree and mark paid.
 */
final class Cashfree extends Gateway
{
    private const API_VERSION = '2023-08-01';

    public static function enabled(): bool
    {
        return (bool) cfg('payments.cashfree.enabled') && cfg('payments.cashfree.app_id') !== '';
    }

    private static function base(): string
    {
        return cfg('payments.cashfree.mode') === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg';
    }

    private static function headers(): array
    {
        return [
            'x-client-id: ' . cfg('payments.cashfree.app_id'),
            'x-client-secret: ' . cfg('payments.cashfree.secret_key'),
            'x-api-version: ' . self::API_VERSION,
        ];
    }

    /** @return array{payment_session_id:string, cf_order_id:string, mode:string} */
    public static function createOrder(array $order): array
    {
        $returnUrl = rtrim((string) cfg('app.url'), '/') . '/order/' . $order['order_no'] . '?gateway=cashfree';
        $payload = [
            'order_id'       => $order['order_no'],
            'order_amount'   => round((float) $order['total'], 2),
            'order_currency' => 'INR',
            'customer_details' => [
                'customer_id'    => 'cust_' . ($order['customer_id'] ?: preg_replace('/\D/', '', $order['phone'])),
                'customer_name'  => $order['name'],
                'customer_email' => $order['email'],
                'customer_phone' => preg_replace('/\D/', '', $order['phone']),
            ],
            'order_meta' => [
                'return_url' => $returnUrl,
                'notify_url' => rtrim((string) cfg('app.url'), '/') . '/api/payments/cashfree/webhook',
            ],
            'order_note' => 'SHE IGNITES order ' . $order['order_no'],
        ];
        $res = self::http('POST', self::base() . '/orders', self::headers(), $payload);
        self::recordTxn((int) $order['id'], 'cashfree', 'create_order', $res['status'] === 200 ? 'created' : 'error', $res['data']['cf_order_id'] ?? null, (float) $order['total'], $res['data']);
        if ($res['status'] !== 200 || empty($res['data']['payment_session_id'])) {
            throw new RuntimeException('Cashfree: ' . ($res['data']['message'] ?? 'could not create payment session.'));
        }
        db_update('orders', ['gateway_order_id' => (string) $res['data']['cf_order_id']], 'id = ?', [$order['id']]);
        return [
            'payment_session_id' => $res['data']['payment_session_id'],
            'cf_order_id'        => (string) $res['data']['cf_order_id'],
            'mode'               => cfg('payments.cashfree.mode') === 'production' ? 'production' : 'sandbox',
        ];
    }

    /** Fetch the authoritative order status from Cashfree. Returns PAID | ACTIVE | EXPIRED | TERMINATED ... */
    public static function fetchStatus(string $orderNo): array
    {
        $res = self::http('GET', self::base() . '/orders/' . rawurlencode($orderNo), self::headers());
        return $res['data'];
    }

    /** Successful payment details (first SUCCESS payment) for an order. */
    public static function fetchPayments(string $orderNo): array
    {
        $res = self::http('GET', self::base() . '/orders/' . rawurlencode($orderNo) . '/payments', self::headers());
        return $res['data'];
    }

    public static function verifyWebhook(string $rawBody, string $signature, string $timestamp): bool
    {
        $secret = (string) cfg('payments.cashfree.secret_key');
        $expected = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, $secret, true));
        return hash_equals($expected, $signature);
    }
}
