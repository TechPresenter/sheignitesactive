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

    /**
     * Send money back for a paid order. Throws GatewayRefused when Cashfree says no; any other exception means the outcome is unknown.
     * @return array{state:string,id:string,message:string} state: done | pending | failed
     */
    public static function refund(array $order, string $refundId, float $amount, string $note): array
    {
        $res = self::http('POST', self::base() . '/orders/' . rawurlencode($order['order_no']) . '/refunds', self::headers(), [
            'refund_amount' => round($amount, 2), 'refund_id' => $refundId, 'refund_note' => mb_substr($note, 0, 100), 'refund_speed' => 'STANDARD',
        ]);
        self::recordTxn((int) $order['id'], 'cashfree', 'refund', $res['status'] === 200 ? strtolower((string) ($res['data']['refund_status'] ?? 'created')) : 'error', (string) ($res['data']['cf_refund_id'] ?? $refundId), $amount, $res['data']);
        if ($res['status'] === 409) {           // this refund id was used already: read what became of it
            $known = self::fetchRefund($order, $refundId);
            if ($known) {
                return $known;
            }
        }
        if ($res['status'] >= 400 && $res['status'] < 500) {
            throw new GatewayRefused('Cashfree: ' . ($res['data']['message'] ?? 'the refund was not accepted.'));
        }
        if ($res['status'] !== 200 || empty($res['data']['refund_status'])) {
            throw new RuntimeException('HTTP ' . $res['status']);
        }
        return self::refundState($res['data']);
    }

    /** Where a refund stands, or null when Cashfree has never heard of it. */
    public static function fetchRefund(array $order, string $refundId): ?array
    {
        $res = self::http('GET', self::base() . '/orders/' . rawurlencode($order['order_no']) . '/refunds/' . rawurlencode($refundId), self::headers());
        if ($res['status'] === 404) {
            return null;
        }
        if ($res['status'] !== 200 || empty($res['data']['refund_status'])) {
            throw new RuntimeException('Cashfree: ' . ($res['data']['message'] ?? 'HTTP ' . $res['status']));
        }
        return self::refundState($res['data']);
    }

    private static function refundState(array $d): array
    {
        $state = match (strtoupper((string) $d['refund_status'])) {
            'SUCCESS' => 'done', 'CANCELLED', 'REJECTED', 'FAILED' => 'failed', default => 'pending',
        };
        return ['state' => $state, 'id' => (string) ($d['cf_refund_id'] ?? $d['refund_id'] ?? ''), 'message' => (string) ($d['status_description'] ?? '')];
    }

    public static function verifyWebhook(string $rawBody, string $signature, string $timestamp): bool
    {
        $secret = (string) cfg('payments.cashfree.secret_key');
        $expected = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, $secret, true));
        return hash_equals($expected, $signature);
    }
}
