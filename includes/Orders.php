<?php
declare(strict_types=1);

/** Order lifecycle helpers shared by the API, admin and cron. */
final class Orders
{
    public static function find(string $orderNo): ?array
    {
        return db_row('SELECT * FROM orders WHERE order_no = ?', [$orderNo]);
    }

    public static function items(int $orderId): array
    {
        return db_all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$orderId]);
    }

    /** Public, customer-safe shape of an order. */
    public static function publicShape(array $o): array
    {
        $items = self::items((int) $o['id']);
        foreach ($items as &$it) {
            $it['image'] = media_url($it['image'], 200);
            foreach (['price', 'total', 'tax'] as $k) {
                $it[$k] = (float) $it[$k];
            }
            $it['qty'] = (int) $it['qty'];
        }
        unset($it);
        $timeline = [
            ['key' => 'placed',    'label' => 'Order placed',  'at' => $o['created_at']],
            ['key' => 'confirmed', 'label' => $o['payment_method'] === 'cod' ? 'Confirmed' : 'Payment confirmed', 'at' => $o['payment_method'] !== 'cod' && $o['paid_at'] ? $o['paid_at'] : (in_array($o['status'], ['confirmed', 'packed', 'shipped', 'delivered'], true) ? ($o['shipped_at'] ?: $o['updated_at']) : null)],
            ['key' => 'shipped',   'label' => 'Shipped',       'at' => $o['shipped_at']],
            ['key' => 'delivered', 'label' => 'Delivered',     'at' => $o['delivered_at']],
        ];
        if ($o['status'] === 'cancelled') {
            $timeline = [$timeline[0], ['key' => 'cancelled', 'label' => 'Cancelled', 'at' => $o['cancelled_at']]];
        }
        return [
            'order_no' => $o['order_no'], 'status' => $o['status'], 'payment_status' => $o['payment_status'],
            'payment_method' => $o['payment_method'], 'payment_gateway' => $o['payment_gateway'],
            'name' => $o['name'], 'email' => $o['email'], 'phone' => $o['phone'],
            'address' => ['address1' => $o['address1'], 'address2' => $o['address2'], 'landmark' => $o['landmark'], 'city' => $o['city'], 'state' => $o['state'], 'pincode' => $o['pincode']],
            'subtotal' => (float) $o['subtotal'], 'discount' => (float) $o['discount'], 'coupon_code' => $o['coupon_code'],
            'shipping_fee' => (float) $o['shipping_fee'], 'cod_fee' => (float) $o['cod_fee'], 'express_fee' => (float) ($o['express_fee'] ?? 0), 'handling_fee' => (float) ($o['handling_fee'] ?? 0), 'tax' => (float) $o['tax'], 'total' => (float) $o['total'],
            'courier' => $o['courier'], 'tracking_no' => $o['tracking_no'], 'tracking_url' => $o['tracking_url'],
            'invoice_no' => $o['invoice_no'], 'customer_note' => $o['customer_note'],
            'created_at' => $o['created_at'], 'paid_at' => $o['paid_at'], 'shipped_at' => $o['shipped_at'], 'delivered_at' => $o['delivered_at'], 'cancelled_at' => $o['cancelled_at'],
            'can_cancel' => in_array($o['status'], ['placed', 'confirmed'], true),
            'can_pay' => $o['payment_method'] === 'online' && $o['payment_status'] === 'pending' && $o['status'] === 'placed',
            'items' => $items,
            'timeline' => $timeline,
        ] + (Upgrade::ready() ? self::afterSales($o) : []);
    }

    /** Returns, refunds and credit notes of an order, as the customer sees them. */
    private static function afterSales(array $o): array
    {
        $until = Returns::deadline($o);
        return [
            'can_return' => Returns::blocked($o) === null, 'return_until' => $o['status'] === 'delivered' ? $until : null,
            'returns' => Returns::publicList((int) $o['id']),
            'refunds' => array_map(fn($r) => [
                'refund_no' => $r['refund_no'], 'amount' => (float) $r['amount'], 'status' => $r['status'] === 'failed' ? 'pending' : $r['status'], 'method' => Refunds::METHODS[$r['method']],
                'reference' => $r['status'] === 'done' ? $r['gateway_ref'] : null, 'created_at' => $r['created_at'], 'done_at' => $r['done_at'],
            ], db_all('SELECT * FROM refunds WHERE order_id = ? ORDER BY id DESC', [$o['id']])),
            'credit_notes' => array_map(fn($n) => ['id' => (int) $n['id'], 'note_no' => $n['note_no'], 'total' => (float) $n['total'], 'created_at' => $n['created_at']], db_all('SELECT id, note_no, total, created_at FROM credit_notes WHERE order_id = ? ORDER BY id', [$o['id']])),
            'refund_days' => (string) Settings::get('refund_days', '5–7'),
        ];
    }

    /** Mark an online order paid. Idempotent. */
    public static function markPaid(array $o, string $gateway, ?string $paymentId, array $raw = []): void
    {
        if (in_array($o['payment_status'], ['paid', 'refunded'], true)) {
            return;
        }
        db()->beginTransaction();
        try {
            db_update('orders', [
                'payment_status' => 'paid', 'payment_gateway' => $gateway, 'gateway_payment_id' => $paymentId,
                'paid_at' => now(), 'status' => $o['status'] === 'placed' ? 'confirmed' : $o['status'],
                'invoice_no' => $o['invoice_no'] ?: self::nextInvoiceNo(), 'updated_at' => now(),
            ], 'id = ?', [$o['id']]);
            db_insert('payment_transactions', [
                'order_id' => $o['id'], 'gateway' => $gateway, 'event' => 'payment_captured', 'status' => 'paid',
                'gateway_ref' => $paymentId, 'amount' => $o['total'], 'raw' => json_encode($raw, JSON_UNESCAPED_SLASHES), 'created_at' => now(),
            ]);
            foreach (self::items((int) $o['id']) as $it) {
                if ($it['product_id']) {
                    dbq('UPDATE products SET sold = sold + ? WHERE id = ?', [$it['qty'], $it['product_id']]);
                }
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        $fresh = self::find($o['order_no']);
        if ($fresh['status'] === 'cancelled') {       // the money arrived after the order was cancelled: it is owed back
            Refunds::forCancelled($fresh);
            return;
        }
        Automation::trigger('order_confirmed', ['order' => $fresh]);
        self::notifyStore($fresh);
    }

    public static function markFailed(array $o, string $gateway, array $raw = []): void
    {
        if ($o['payment_status'] !== 'pending') {
            return;
        }
        db_update('orders', ['payment_status' => 'failed', 'payment_gateway' => $gateway, 'updated_at' => now()], 'id = ?', [$o['id']]);
        db_insert('payment_transactions', ['order_id' => $o['id'], 'gateway' => $gateway, 'event' => 'payment_failed', 'status' => 'failed', 'gateway_ref' => null, 'amount' => $o['total'], 'raw' => json_encode($raw, JSON_UNESCAPED_SLASHES), 'created_at' => now()]);
    }

    /** Cancel and restore stock / coupon usage. */
    public static function cancel(array $o, string $reason, string $by = 'customer'): void
    {
        if ($o['status'] === 'cancelled') {
            return;
        }
        db()->beginTransaction();
        try {
            db_update('orders', ['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => mb_substr($by . ': ' . $reason, 0, 255), 'updated_at' => now()], 'id = ?', [$o['id']]);
            self::restoreStock((int) $o['id']);
            if ($o['coupon_code']) {
                dbq('UPDATE coupons SET used_count = GREATEST(used_count - 1, 0) WHERE code = ?', [$o['coupon_code']]);
            }
            if ($o['payment_status'] === 'paid') {
                foreach (self::items((int) $o['id']) as $it) {
                    if ($it['product_id']) {
                        dbq('UPDATE products SET sold = GREATEST(sold - ?, 0) WHERE id = ?', [$it['qty'], $it['product_id']]);
                    }
                }
                Refunds::forCancelled(self::find($o['order_no']));     // waits in Refunds until an admin pays it
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        if ($by !== 'system') {
            Automation::trigger('order_cancelled', ['order' => self::find($o['order_no'])]);
        }
    }

    /** Mark shipped and notify the customer. */
    public static function ship(array $o, string $courier, string $trackingNo, string $trackingUrl = ''): void
    {
        db_update('orders', [
            'status' => 'shipped', 'courier' => $courier ?: null, 'tracking_no' => $trackingNo ?: null, 'tracking_url' => $trackingUrl ?: null,
            'shipped_at' => $o['shipped_at'] ?: now(), 'updated_at' => now(),
        ], 'id = ?', [$o['id']]);
        if ($o['status'] !== 'shipped') {
            Automation::trigger('order_shipped', ['order' => self::find($o['order_no'])]);
        }
    }

    /** Mark delivered (COD becomes paid) and notify the customer. */
    public static function deliver(array $o): void
    {
        $data = ['status' => 'delivered', 'delivered_at' => now(), 'updated_at' => now()];
        if ($o['payment_method'] === 'cod' && $o['payment_status'] === 'cod') {
            $data['payment_status'] = 'paid';
            $data['paid_at'] = now();
        }
        db_update('orders', $data, 'id = ?', [$o['id']]);
        if ($o['status'] !== 'delivered') {
            Automation::trigger('order_delivered', ['order' => self::find($o['order_no'])]);
        }
    }

    public static function restoreStock(int $orderId): void
    {
        foreach (self::items($orderId) as $it) {
            if ($it['variant_id']) {
                dbq('UPDATE product_variants SET stock = stock + ? WHERE id = ?', [$it['qty'], $it['variant_id']]);
            }
            if ($it['product_id']) {
                dbq('UPDATE products SET stock = stock + ? WHERE id = ?', [$it['qty'], $it['product_id']]);
            }
        }
    }

    public static function nextInvoiceNo(): string
    {
        dbq("UPDATE settings SET `value` = CAST(`value` AS UNSIGNED) + 1 WHERE `key` = 'invoice_seq'");
        $seq = (int) db_val("SELECT `value` FROM settings WHERE `key` = 'invoice_seq'");
        $prefix = (string) db_val("SELECT `value` FROM settings WHERE `key` = 'invoice_prefix'") ?: 'SI/';
        return $prefix . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    }

    /** Internal "new order" notice to the store inbox. */
    public static function notifyStore(array $o): void
    {
        $to = (string) Settings::get('store_email', '');
        if ($to === '') {
            return;
        }
        $items = self::items((int) $o['id']);
        $rows = '';
        foreach ($items as $it) {
            $rows .= '<li>' . e($it['name']) . ' (' . e(trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? ''))) . ') × ' . (int) $it['qty'] . ' — ' . money($it['total']) . '</li>';
        }
        $inner = '<h2 style="margin:0 0 8px">New order ' . e($o['order_no']) . '</h2>'
            . '<p>' . e($o['name']) . ' · ' . e($o['phone']) . ' · ' . e($o['email']) . '<br>' . e($o['city']) . ', ' . e($o['state']) . ' – ' . e($o['pincode']) . '</p>'
            . '<ul>' . $rows . '</ul><p><strong>Total ' . money($o['total']) . '</strong> · ' . strtoupper($o['payment_method']) . ' · ' . e($o['payment_status']) . '</p>'
            . '<p><a href="' . e(rtrim((string) cfg('app.url'), '/') . '/admin/order.php?no=' . $o['order_no']) . '">Open in admin</a></p>';
        Mailer::queue($to, 'New order ' . $o['order_no'] . ' — ' . money($o['total']), Mailer::layout('New order', $inner), null, 'store_notice', ['order_no' => $o['order_no']]);
    }
}
