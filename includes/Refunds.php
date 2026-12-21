<?php
declare(strict_types=1);

require_once __DIR__ . '/CreditNote.php';
require_once __DIR__ . '/payments/Cashfree.php';
require_once __DIR__ . '/payments/Razorpay.php';

/**
 * Refunds owed and paid. A refund is opened when a paid order is cancelled or a return passes inspection;
 * money moves only when an admin records it or presses the gateway button. A finished refund issues a GST credit note.
 */
final class Refunds
{
    public const METHODS = ['original' => 'Original payment method', 'upi' => 'UPI transfer', 'bank' => 'Bank transfer'];

    public static function number(): string
    {
        do {
            $no = 'RF' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        } while (db_val('SELECT 1 FROM refunds WHERE refund_no = ?', [$no]));
        return $no;
    }

    public static function find(int $id): ?array
    {
        return db_row('SELECT * FROM refunds WHERE id = ?', [$id]);
    }

    /** What can still be refunded on an order: what was paid, less every refund already opened. */
    public static function outstanding(array $o): float
    {
        if (!in_array($o['payment_status'], ['paid', 'refunded'], true)) {
            return 0.0;
        }
        return max(0.0, round((float) $o['total'] - (float) db_val('SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE order_id = ?', [$o['id']]), 2));
    }

    /** Run $fn in a transaction, or inside the one already open. */
    public static function atomic(callable $fn): mixed
    {
        if (db()->inTransaction()) {
            return $fn();
        }
        db()->beginTransaction();
        try {
            $out = $fn();
            db()->commit();
            return $out;
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    }

    /** Open a pending refund. Returns its id. The order row is locked so two requests cannot refund more than was paid. */
    public static function open(int $orderId, float $amount, string $kind, ?int $returnId = null, string $note = ''): int
    {
        return self::atomic(function () use ($orderId, $amount, $kind, $returnId, $note): int {
            $o = db_row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
            $amount = round($amount, 2);
            $left = $o ? self::outstanding($o) : 0.0;
            if ($amount <= 0 || $amount > $left + 0.001) {
                throw new RuntimeException($left > 0 ? 'Enter an amount between ₹0.01 and ' . money($left) . ', which is what is left to refund on this order.' : 'There is nothing left to refund on this order.');
            }
            return db_insert('refunds', [
                'refund_no' => self::number(), 'order_id' => $orderId, 'return_id' => $returnId, 'kind' => $kind, 'amount' => $amount,
                'method' => $o['payment_method'] === 'cod' ? 'upi' : 'original', 'note' => mb_substr($note, 0, 500) ?: null, 'admin_id' => $_SESSION['admin_id'] ?? null, 'created_at' => now(),
            ]);
        });
    }

    /** A paid order was cancelled (or was paid after it had been cancelled): the money is owed back. */
    public static function forCancelled(array $o): void
    {
        if (!Upgrade::ready() || $o['status'] !== 'cancelled' || $o['payment_status'] !== 'paid') {
            return;
        }
        $left = self::outstanding($o);
        if ($left > 0) {
            self::open((int) $o['id'], $left, 'cancellation', null, (string) $o['cancel_reason']);
        }
    }

    /** Record that the money has been sent. Issues the credit note, closes the return and emails the customer. */
    public static function markDone(int $id, string $method, string $reference, string $note = '', string $by = ''): array
    {
        $r = self::atomic(function () use ($id, $method, $reference, $note, $by): array {
            $r = db_row('SELECT * FROM refunds WHERE id = ? FOR UPDATE', [$id]);
            if (!$r || $r['status'] === 'done') {
                throw new RuntimeException($r ? 'This refund is already recorded as paid.' : 'Refund not found.');
            }
            $o = db_row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$r['order_id']]);
            if (!isset(self::METHODS[$method]) || ($method === 'original' && $o['payment_method'] === 'cod')) {
                throw new RuntimeException('Cash on delivery orders are refunded by UPI or bank transfer.');
            }
            if (trim($reference) === '') {
                throw new RuntimeException('Enter the refund reference (gateway refund id, or the UTR of the transfer).');
            }
            db_update('refunds', [
                'status' => 'done', 'method' => $method, 'gateway_ref' => mb_substr(trim($reference), 0, 120), 'note' => $note !== '' ? mb_substr($note, 0, 500) : $r['note'],
                'last_error' => null, 'admin_id' => $_SESSION['admin_id'] ?? $r['admin_id'], 'initiated_at' => $r['initiated_at'] ?: now(), 'done_at' => now(), 'updated_at' => now(),
            ], 'id = ?', [$id]);
            db_insert('payment_transactions', [
                'order_id' => $o['id'], 'gateway' => $method === 'original' ? (string) ($o['payment_gateway'] ?: 'manual') : $method, 'event' => 'refund_recorded', 'status' => 'refunded',
                'gateway_ref' => mb_substr(trim($reference), 0, 120), 'amount' => $r['amount'], 'raw' => json_encode(['by' => $by, 'refund' => $r['refund_no'], 'note' => $note], JSON_UNESCAPED_UNICODE), 'created_at' => now(),
            ]);
            $r = self::find($id);
            CreditNote::issue($r);
            if ($r['return_id']) {
                Returns::finish((int) $r['return_id']);
            }
            self::syncOrder((int) $o['id']);
            return $r;
        });
        $o = db_row('SELECT * FROM orders WHERE id = ?', [$r['order_id']]);
        $cn = db_row('SELECT * FROM credit_notes WHERE refund_id = ?', [$id]);
        Mailer::queue((string) $o['email'], 'Refund of ' . money($r['amount']) . ' for order ' . $o['order_no'], Mailer::refundRecorded($o, $r, $cn), (string) $o['name'], 'refund', ['refund_no' => $r['refund_no']]);
        return $r;
    }

    /** Keep the order's own refund fields in step with its refunds. Part refunds leave the order "paid". */
    public static function syncOrder(int $orderId): void
    {
        $o = db_row('SELECT * FROM orders WHERE id = ?', [$orderId]);
        $s = db_row("SELECT COALESCE(SUM(amount), 0) AS paid, MAX(done_at) AS at FROM refunds WHERE order_id = ? AND status = 'done'", [$orderId]);
        if (!$o || (float) $s['paid'] <= 0) {
            return;
        }
        $all = (float) $s['paid'] >= (float) $o['total'] - 0.01 || in_array($o['status'], ['cancelled', 'returned'], true);
        db_update('orders', ['refund_amount' => $s['paid'], 'refunded_at' => $s['at'], 'payment_status' => $all ? 'refunded' : $o['payment_status'], 'updated_at' => now()], 'id = ?', [$orderId]);
    }

    /* ------------------------------------------------------------------ Through the payment gateway */

    /** The gateway that can take this refund, or null (cash on delivery, manual payments, gateway switched off). */
    public static function gatewayFor(array $o): ?string
    {
        if ($o['payment_method'] !== 'online' || !$o['gateway_payment_id'] || str_starts_with((string) $o['gateway_payment_id'], 'manual-')) {
            return null;
        }
        return match ($o['payment_gateway']) {
            'cashfree' => Cashfree::enabled() ? 'cashfree' : null,
            'razorpay' => Razorpay::enabled() ? 'razorpay' : null,
            default => null,
        };
    }

    /** The id sent to the gateway. A refund the gateway itself failed needs a new id; anything else keeps it, so a repeat cannot pay twice. */
    private static function reference(array $r): string
    {
        return $r['refund_no'] . ((int) $r['attempt'] > 0 ? 'A' . (int) $r['attempt'] : '');
    }

    /** Send a refund through the gateway. Only ever called from an explicit admin click. Returns a message for the admin. */
    public static function send(int $id, string $by): string
    {
        $claimed = dbq("UPDATE refunds SET status = 'processing', initiated_at = NOW(), updated_at = NOW(), last_error = NULL WHERE id = ? AND status IN ('pending', 'failed')", [$id])->rowCount();
        $r = self::find($id);
        if (!$claimed || !$r) {
            throw new RuntimeException('This refund is already being processed.');
        }
        $o = db_row('SELECT * FROM orders WHERE id = ?', [$r['order_id']]);
        $gateway = self::gatewayFor($o);
        if ($gateway === null) {
            dbq("UPDATE refunds SET status = 'pending', initiated_at = NULL WHERE id = ?", [$id]);
            throw new RuntimeException('This order cannot be refunded through the payment gateway. Send the money yourself and record it below.');
        }
        db_update('refunds', ['gateway' => $gateway, 'method' => 'original'], 'id = ?', [$id]);
        try {
            $res = $gateway === 'cashfree'
                ? Cashfree::refund($o, self::reference($r), (float) $r['amount'], 'Refund ' . $r['refund_no'])
                : Razorpay::refund($o, self::reference($r), (float) $r['amount'], 'Refund ' . $r['refund_no']);
        } catch (GatewayRefused $e) {
            db_update('refunds', ['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 255), 'updated_at' => now()], 'id = ?', [$id]);
            throw $e;
        } catch (Throwable $e) {
            // No clear answer: the money may be on its way. Stay in "processing" so nobody sends it twice.
            db_update('refunds', ['last_error' => mb_substr('No clear answer from ' . ucfirst($gateway) . ': ' . $e->getMessage(), 0, 255), 'updated_at' => now()], 'id = ?', [$id]);
            throw new RuntimeException(ucfirst($gateway) . ' did not confirm the refund. Press “Check status” before doing anything else.');
        }
        return self::apply($r, $gateway, $res, $by);
    }

    /** Ask the gateway how a refund in progress is doing. */
    public static function check(int $id, string $by): string
    {
        $r = self::find($id);
        if (!$r || $r['status'] !== 'processing' || !$r['gateway']) {
            throw new RuntimeException('There is nothing to check on this refund.');
        }
        $o = db_row('SELECT * FROM orders WHERE id = ?', [$r['order_id']]);
        $res = $r['gateway'] === 'cashfree' ? Cashfree::fetchRefund($o, self::reference($r)) : Razorpay::fetchRefund($o, self::reference($r));
        if ($res === null) {
            db_update('refunds', ['status' => 'failed', 'last_error' => ucfirst((string) $r['gateway']) . ' has no record of this refund, so no money was sent.', 'updated_at' => now()], 'id = ?', [$id]);
            return ucfirst((string) $r['gateway']) . ' has no record of this refund. No money was sent; you can try again.';
        }
        return self::apply($r, (string) $r['gateway'], $res, $by);
    }

    /** @param array{state:string,id:string,message:string} $res */
    private static function apply(array $r, string $gateway, array $res, string $by): string
    {
        $name = ucfirst($gateway);
        if ($res['state'] === 'done') {
            self::markDone((int) $r['id'], 'original', $res['id'], (string) $r['note'], $by);
            return $name . ' has processed the refund of ' . money($r['amount']) . ' (' . $res['id'] . ').';
        }
        if ($res['state'] === 'failed') {
            db_update('refunds', ['status' => 'failed', 'attempt' => (int) $r['attempt'] + 1, 'gateway_ref' => $res['id'], 'last_error' => mb_substr($name . ': ' . ($res['message'] ?: 'the refund failed'), 0, 255), 'updated_at' => now()], 'id = ?', [$r['id']]);
            throw new RuntimeException($name . ' could not complete the refund' . ($res['message'] !== '' ? ': ' . $res['message'] : '') . '. You can try again or send it another way.');
        }
        db_update('refunds', ['gateway_ref' => $res['id'], 'last_error' => null, 'updated_at' => now()], 'id = ?', [$r['id']]);
        return $name . ' accepted the refund and is processing it (' . $res['id'] . '). Check the status again later.';
    }
}
