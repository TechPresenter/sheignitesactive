<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/integrations/Http.php';

/** The gateway answered clearly that it did not accept the request (so no money moved). */
final class GatewayRefused extends RuntimeException
{
}

/** Shared HTTP helper for payment gateways. */
abstract class Gateway
{
    protected static function http(string $method, string $url, array $headers = [], ?array $json = null, ?string $basicAuth = null): array
    {
        try {
            return Http::request($method, $url, $headers, $json, 30, $basicAuth);
        } catch (Throwable $e) {
            throw new RuntimeException('Gateway connection failed: ' . $e->getMessage());
        }
    }

    protected static function recordTxn(int $orderId, string $gateway, string $event, string $status, ?string $ref, ?float $amount, array $raw): void
    {
        db_insert('payment_transactions', [
            'order_id'    => $orderId,
            'gateway'     => $gateway,
            'event'       => $event,
            'status'      => $status,
            'gateway_ref' => $ref,
            'amount'      => $amount,
            'raw'         => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at'  => now(),
        ]);
    }
}
