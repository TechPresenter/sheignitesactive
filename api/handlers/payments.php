<?php
declare(strict_types=1);

require_once __DIR__ . '/orders.php';

function payments_retry(string $orderNo): array
{
    $o = order_for_viewer($orderNo);
    if ($o['payment_method'] !== 'online' || $o['payment_status'] === 'paid' || $o['status'] !== 'placed') {
        throw new ApiError('This order cannot be paid again.', 409);
    }
    $gateway = str_input('gateway', (string) ($o['payment_gateway'] ?: cfg('payments.default')));
    if (($gateway === 'cashfree' && !Cashfree::enabled()) || ($gateway === 'razorpay' && !Razorpay::enabled())) {
        throw new ApiError('That payment method is not available right now.', 400);
    }
    if ($o['payment_status'] === 'failed') {
        db_update('orders', ['payment_status' => 'pending'], 'id = ?', [$o['id']]);
    }
    remember_order($o['order_no']);
    return ['order' => Orders::publicShape(Orders::find($o['order_no'])), 'payment' => payments_session_for($o, $gateway)];
}

function payments_cashfree_verify(): array
{
    $orderNo = strtoupper(str_input('order_no'));
    $o = Orders::find($orderNo);
    if (!$o) {
        throw new ApiError('Order not found.', 404);
    }
    remember_order($o['order_no']);
    if ($o['payment_status'] !== 'paid') {
        $status = Cashfree::fetchStatus($o['order_no']);
        $state = $status['order_status'] ?? 'UNKNOWN';
        if ($state === 'PAID') {
            $paymentId = null;
            $payments = Cashfree::fetchPayments($o['order_no']);
            foreach (is_array($payments) ? $payments : [] as $p) {
                if (($p['payment_status'] ?? '') === 'SUCCESS') {
                    $paymentId = (string) ($p['cf_payment_id'] ?? '');
                    break;
                }
            }
            if (round((float) ($status['order_amount'] ?? 0), 2) < round((float) $o['total'], 2)) {
                throw new ApiError('Payment amount mismatch. Please contact support.', 409);
            }
            Orders::markPaid($o, 'cashfree', $paymentId, $status);
        } elseif (in_array($state, ['EXPIRED', 'TERMINATED', 'TERMINATION_REQUESTED'], true)) {
            Orders::markFailed($o, 'cashfree', $status);
        } else {
            // ACTIVE: user may have dropped off; keep pending so they can retry
            db_insert('payment_transactions', ['order_id' => $o['id'], 'gateway' => 'cashfree', 'event' => 'verify', 'status' => strtolower($state), 'gateway_ref' => $o['gateway_order_id'], 'amount' => $o['total'], 'raw' => json_encode($status), 'created_at' => now()]);
        }
    }
    return Orders::publicShape(Orders::find($o['order_no']));
}

function payments_razorpay_verify(): array
{
    $f = require_fields(['order_no' => ['required' => true], 'razorpay_order_id' => ['required' => true], 'razorpay_payment_id' => ['required' => true], 'razorpay_signature' => ['required' => true]]);
    $o = Orders::find(strtoupper($f['order_no']));
    if (!$o) {
        throw new ApiError('Order not found.', 404);
    }
    remember_order($o['order_no']);
    if ($o['gateway_order_id'] !== $f['razorpay_order_id']) {
        throw new ApiError('Payment does not belong to this order.', 409);
    }
    if (!Razorpay::verifySignature($f['razorpay_order_id'], $f['razorpay_payment_id'], $f['razorpay_signature'])) {
        Orders::markFailed($o, 'razorpay', ['reason' => 'signature_mismatch'] + $f);
        throw new ApiError('Payment verification failed. If money was deducted it will be auto-refunded by the bank.', 409);
    }
    $payment = Razorpay::fetchPayment($f['razorpay_payment_id']);
    if (isset($payment['amount']) && (int) $payment['amount'] < (int) round((float) $o['total'] * 100)) {
        throw new ApiError('Payment amount mismatch. Please contact support.', 409);
    }
    Orders::markPaid($o, 'razorpay', $f['razorpay_payment_id'], $payment);
    return Orders::publicShape(Orders::find($o['order_no']));
}

function payments_cashfree_webhook(): array
{
    $raw = file_get_contents('php://input') ?: '';
    $sig = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '';
    $ts  = $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '';
    if (!Cashfree::verifyWebhook($raw, $sig, $ts)) {
        throw new ApiError('Invalid signature.', 401);
    }
    $data = json_decode($raw, true) ?: [];
    $orderNo = $data['data']['order']['order_id'] ?? null;
    $o = $orderNo ? Orders::find((string) $orderNo) : null;
    if ($o) {
        $type = $data['type'] ?? '';
        if ($type === 'PAYMENT_SUCCESS_WEBHOOK') {
            Orders::markPaid($o, 'cashfree', (string) ($data['data']['payment']['cf_payment_id'] ?? ''), $data);
        } elseif (in_array($type, ['PAYMENT_FAILED_WEBHOOK', 'PAYMENT_USER_DROPPED_WEBHOOK'], true)) {
            Orders::markFailed($o, 'cashfree', $data);
        }
    }
    return ['received' => true];
}

function payments_razorpay_webhook(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if (!Razorpay::verifyWebhook($raw, $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '')) {
        throw new ApiError('Invalid signature.', 401);
    }
    $data = json_decode($raw, true) ?: [];
    $event = $data['event'] ?? '';
    $p = $data['payload']['payment']['entity'] ?? [];
    $o = !empty($p['order_id']) ? db_row('SELECT * FROM orders WHERE gateway_order_id = ?', [$p['order_id']]) : null;
    if ($o) {
        if ($event === 'payment.captured') {
            Orders::markPaid($o, 'razorpay', (string) ($p['id'] ?? ''), $data);
        } elseif ($event === 'payment.failed') {
            Orders::markFailed($o, 'razorpay', $data);
        }
    }
    return ['received' => true];
}
