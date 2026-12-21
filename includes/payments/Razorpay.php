<?php
declare(strict_types=1);

require_once __DIR__ . '/Gateway.php';

/**
 * Razorpay Orders API + Checkout.js signature verification.
 */
final class Razorpay extends Gateway
{
    public static function enabled(): bool
    {
        return (bool) cfg('payments.razorpay.enabled') && cfg('payments.razorpay.key_id') !== '';
    }

    private static function auth(): string
    {
        return cfg('payments.razorpay.key_id') . ':' . cfg('payments.razorpay.key_secret');
    }

    /** @return array{razorpay_order_id:string,key_id:string,amount:int} */
    public static function createOrder(array $order): array
    {
        $payload = [
            'amount'   => (int) round((float) $order['total'] * 100),
            'currency' => 'INR',
            'receipt'  => $order['order_no'],
            'notes'    => ['order_no' => $order['order_no'], 'email' => $order['email']],
        ];
        $res = self::http('POST', 'https://api.razorpay.com/v1/orders', [], $payload, self::auth());
        self::recordTxn((int) $order['id'], 'razorpay', 'create_order', $res['status'] === 200 ? 'created' : 'error', $res['data']['id'] ?? null, (float) $order['total'], $res['data']);
        if ($res['status'] !== 200 || empty($res['data']['id'])) {
            throw new RuntimeException('Razorpay: ' . ($res['data']['error']['description'] ?? 'could not create order.'));
        }
        db_update('orders', ['gateway_order_id' => (string) $res['data']['id']], 'id = ?', [$order['id']]);
        return [
            'razorpay_order_id' => (string) $res['data']['id'],
            'key_id'            => (string) cfg('payments.razorpay.key_id'),
            'amount'            => $payload['amount'],
        ];
    }

    public static function verifySignature(string $orderId, string $paymentId, string $signature): bool
    {
        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, (string) cfg('payments.razorpay.key_secret'));
        return hash_equals($expected, $signature);
    }

    public static function verifyWebhook(string $rawBody, string $signature): bool
    {
        $expected = hash_hmac('sha256', $rawBody, (string) cfg('payments.razorpay.webhook_secret'));
        return hash_equals($expected, $signature);
    }

    /**
     * Send money back for a paid order. Throws GatewayRefused when Razorpay says no; any other exception means the outcome is unknown.
     * @return array{state:string,id:string,message:string} state: done | pending | failed
     */
    public static function refund(array $order, string $refundId, float $amount, string $note): array
    {
        $paise = (int) round($amount * 100);
        $res = self::http('POST', 'https://api.razorpay.com/v1/payments/' . rawurlencode((string) $order['gateway_payment_id']) . '/refund',
            ['X-Refund-Idempotency: ' . $refundId . '-' . $paise],
            ['amount' => $paise, 'speed' => 'normal', 'receipt' => $refundId, 'notes' => ['order_no' => $order['order_no'], 'note' => $note]], self::auth());
        $ok = $res['status'] === 200 && !empty($res['data']['id']);
        self::recordTxn((int) $order['id'], 'razorpay', 'refund', $ok ? (string) ($res['data']['status'] ?? 'created') : 'error', (string) ($res['data']['id'] ?? $refundId), $amount, $res['data']);
        if ($res['status'] >= 400 && $res['status'] < 500 && $res['status'] !== 409) {
            throw new GatewayRefused('Razorpay: ' . ($res['data']['error']['description'] ?? 'the refund was not accepted.'));
        }
        if (!$ok) {
            throw new RuntimeException('HTTP ' . $res['status']);
        }
        return self::refundState($res['data']);
    }

    /** Where a refund stands, or null when Razorpay has no refund with our reference on this payment. */
    public static function fetchRefund(array $order, string $refundId): ?array
    {
        $res = self::http('GET', 'https://api.razorpay.com/v1/payments/' . rawurlencode((string) $order['gateway_payment_id']) . '/refunds?count=100', [], null, self::auth());
        if ($res['status'] !== 200 || !isset($res['data']['items'])) {
            throw new RuntimeException('Razorpay: ' . ($res['data']['error']['description'] ?? 'HTTP ' . $res['status']));
        }
        foreach ($res['data']['items'] as $r) {
            if (($r['receipt'] ?? '') === $refundId) {
                return self::refundState($r);
            }
        }
        return null;
    }

    private static function refundState(array $d): array
    {
        $state = match ((string) ($d['status'] ?? '')) {
            'processed' => 'done', 'failed' => 'failed', default => 'pending',
        };
        return ['state' => $state, 'id' => (string) $d['id'], 'message' => ''];
    }

    public static function fetchPayment(string $paymentId): array
    {
        return self::http('GET', 'https://api.razorpay.com/v1/payments/' . rawurlencode($paymentId), [], null, self::auth())['data'];
    }
}
