<?php
declare(strict_types=1);

/**
 * Return and exchange requests, from the customer's request to the refund or the replacement parcel.
 *
 *   requested -> approved -> picked_up -> received -> inspected -> completed      (or rejected / cancelled)
 *
 * Every figure is worked out here from the order; nothing the browser sends about money is used.
 */
final class Returns
{
    /** key => [label, is it the store's fault?] */
    public const REASONS = [
        'size_fit' => ['Size or fit is not right', false],
        'changed_mind' => ['I changed my mind', false],
        'damaged' => ['Arrived damaged', true],
        'defective' => ['Defective product', true],
        'wrong_item' => ['Wrong item received', true],
        'not_as_described' => ['Different from its description', true],
        'other' => ['Something else', false],
    ];

    public const STATUSES = [
        'requested' => 'Request received', 'approved' => 'Approved', 'rejected' => 'Not approved', 'picked_up' => 'Picked up', 'received' => 'Received by us',
        'inspected' => 'Checked', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
    ];

    public const ACTIVE = ['requested', 'approved', 'picked_up', 'received', 'inspected'];
    private const MAX_REQUESTS = 5;
    private const MAX_PHOTOS = 4;

    public static function reason(string $key): string
    {
        return self::REASONS[$key][0] ?? ucfirst(str_replace('_', ' ', $key));
    }

    public static function find(string $returnNo): ?array
    {
        return db_row('SELECT * FROM return_requests WHERE return_no = ?', [strtoupper($returnNo)]);
    }

    public static function items(int $returnId): array
    {
        return db_all('SELECT ri.*, oi.name, oi.size, oi.color, oi.sku, oi.hsn, oi.gst_rate, oi.image, oi.price, oi.product_id, oi.variant_id, oi.qty AS ordered_qty
            FROM return_items ri JOIN order_items oi ON oi.id = ri.order_item_id WHERE ri.return_id = ? ORDER BY ri.id', [$returnId]);
    }

    public static function windowDays(): int
    {
        return max(0, (int) Settings::get('return_window_days', '7'));
    }

    /** The last moment a request can be made: the end of the Nth calendar day after delivery. */
    public static function deadline(array $o): ?string
    {
        return $o['delivered_at'] ? date('Y-m-d 23:59:59', strtotime(date('Y-m-d', strtotime((string) $o['delivered_at'])) . ' +' . self::windowDays() . ' days')) : null;
    }

    /** Why a new request is not possible, or null when it is. */
    public static function blocked(array $o): ?string
    {
        $until = self::deadline($o);
        if ($o['status'] !== 'delivered' || $until === null) {
            return 'Returns and exchanges open once your order is delivered.';
        }
        if (now() > $until) {
            return 'The ' . self::windowDays() . '-day return window for this order closed on ' . date('j F Y', strtotime($until)) . '. If an item is defective, please contact us.';
        }
        if (array_sum(self::remaining((int) $o['id'])) < 1) {
            return 'Every item in this order already has a return or exchange request.';
        }
        return null;
    }

    /** Units of each order line that can still be requested: delivered, less every request that is open or done. */
    public static function remaining(int $orderId): array
    {
        $out = [];
        foreach (db_all("SELECT oi.id, oi.qty - COALESCE((SELECT SUM(ri.qty) FROM return_items ri JOIN return_requests r ON r.id = ri.return_id
                WHERE ri.order_item_id = oi.id AND r.status NOT IN ('rejected', 'cancelled')), 0) AS n FROM order_items oi WHERE oi.order_id = ? ORDER BY oi.id", [$orderId]) as $r) {
            $out[(int) $r['id']] = max(0, (int) $r['n']);
        }
        return $out;
    }

    /** Sizes an item can be exchanged for: same product, same price, in stock. */
    public static function exchangeOptions(array $item, int $qty = 1): array
    {
        if (!$item['product_id']) {
            return [];
        }
        $delta = $item['variant_id'] ? db_val('SELECT price_delta FROM product_variants WHERE id = ?', [$item['variant_id']]) : null;
        $rows = db_all('SELECT v.id, v.size, v.color, v.stock, v.price_delta FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.product_id = ? AND p.active = 1 AND v.stock >= ? ORDER BY v.sort, v.id', [$item['product_id'], max(1, $qty)]);
        return array_values(array_filter($rows, fn($v) => $delta === null || (float) $v['price_delta'] === (float) $delta));
    }

    /** What the customer paid for $qty units of a line, after its share of the order discount. $before = units already refunded, so the parts always add up to the line. */
    public static function unitsValue(array $o, array $item, int $before, int $qty): float
    {
        $ratio = (float) $o['subtotal'] > 0 ? ((float) $o['subtotal'] - (float) $o['discount']) / (float) $o['subtotal'] : 1.0;
        $net = round((float) $item['total'] * $ratio, 2);
        $n = max(1, (int) $item['qty']);
        return round(round($net * min($n, $before + $qty) / $n, 2) - round($net * min($n, $before) / $n, 2), 2);
    }

    /** Units of a line already accepted back for a refund in other requests. */
    private static function refundedUnits(int $orderItemId, int $exceptReturn): int
    {
        return (int) db_val("SELECT COALESCE(SUM(ri.accepted_qty), 0) FROM return_items ri JOIN return_requests r ON r.id = ri.return_id
            WHERE ri.order_item_id = ? AND r.id <> ? AND r.type = 'return' AND r.status IN ('inspected', 'completed')", [$orderItemId, $exceptReturn]);
    }

    /* ------------------------------------------------------------------ The customer's side */

    /** Everything the request form needs. */
    public static function options(array $o): array
    {
        $left = self::remaining((int) $o['id']);
        $items = [];
        foreach (Orders::items((int) $o['id']) as $it) {
            $items[] = [
                'id' => (int) $it['id'], 'name' => $it['name'], 'size' => $it['size'], 'color' => $it['color'], 'image' => media_url($it['image'], 200), 'qty' => (int) $it['qty'], 'available' => $left[(int) $it['id']],
                'unit_value' => self::unitsValue($o, $it, 0, 1), 'variant_id' => (int) $it['variant_id'],
                'exchange' => array_map(fn($v) => ['id' => (int) $v['id'], 'size' => $v['size'], 'color' => $v['color'], 'stock' => (int) $v['stock']], self::exchangeOptions($it)),
            ];
        }
        $blocked = self::blocked($o);
        return [
            'open' => $blocked === null, 'message' => $blocked, 'until' => self::deadline($o), 'days' => self::windowDays(), 'items' => $items,
            'reasons' => array_map(fn($k) => ['key' => $k, 'label' => self::REASONS[$k][0], 'store_fault' => self::REASONS[$k][1]], array_keys(self::REASONS)),
            'return_shipping_fee' => Settings::float('return_shipping_fee'), 'refund_days' => (string) Settings::get('refund_days', '5–7'), 'cod' => $o['payment_method'] === 'cod', 'max_photos' => self::MAX_PHOTOS,
        ];
    }

    /**
     * Save a request. $in: type, reason, details, items [{id, qty, variant_id}], conditions (bool).
     * @param array $files the normalised uploads [['tmp_name'=>..,'size'=>..,'error'=>..], ...]
     */
    public static function create(array $o, array $in, array $files): array
    {
        $type = ($in['type'] ?? '') === 'exchange' ? 'exchange' : 'return';
        $reason = (string) ($in['reason'] ?? '');
        if (!isset(self::REASONS[$reason])) {
            throw new ApiError('Choose a reason.', 422, ['reason' => 'Choose a reason.']);
        }
        $fault = self::REASONS[$reason][1];
        $details = mb_substr(trim((string) ($in['details'] ?? '')), 0, 1000);
        if ($details === '' && ($fault || $reason === 'other')) {
            throw new ApiError('Tell us what is wrong so we can help.', 422, ['details' => 'Tell us what is wrong so we can help.']);
        }
        if (empty($in['conditions'])) {
            throw new ApiError('Please confirm the statements about the items.', 422, ['conditions' => 'Please confirm the statements about the items.']);
        }
        $want = [];
        foreach (is_array($in['items'] ?? null) ? array_slice($in['items'], 0, 30) : [] as $x) {
            $id = is_array($x) ? (int) ($x['id'] ?? 0) : 0;
            $qty = is_array($x) ? (int) ($x['qty'] ?? 0) : 0;
            if ($id < 1 || $qty < 1 || isset($want[$id])) {
                throw new ApiError('Choose the items and quantities again.', 422);
            }
            $want[$id] = ['qty' => $qty, 'variant' => (int) ($x['variant_id'] ?? 0)];
        }
        if (!$want) {
            throw new ApiError('Choose at least one item.', 422, ['items' => 'Choose at least one item.']);
        }
        if (count($files) > self::MAX_PHOTOS) {
            throw new ApiError('You can add up to ' . self::MAX_PHOTOS . ' photos.', 422, ['photos' => 'You can add up to ' . self::MAX_PHOTOS . ' photos.']);
        }
        if ($why = self::blocked($o)) {
            throw new ApiError($why, 409);
        }
        $photos = array_map(self::readPhoto(...), $files);     // checked before anything is saved

        $written = [];
        db()->beginTransaction();
        try {
            $o = db_row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$o['id']]);    // one request at a time per order
            if ($why = self::blocked($o)) {
                throw new ApiError($why, 409);
            }
            if ((int) db_val('SELECT COUNT(*) FROM return_requests WHERE order_id = ?', [$o['id']]) >= self::MAX_REQUESTS) {
                throw new ApiError('This order already has several requests. Please contact us and we will help you directly.', 409);
            }
            $left = self::remaining((int) $o['id']);
            $rows = [];
            foreach (Orders::items((int) $o['id']) as $it) {
                $id = (int) $it['id'];
                if (!isset($want[$id])) {
                    continue;
                }
                $qty = $want[$id]['qty'];
                if ($qty > $left[$id]) {
                    throw new ApiError($left[$id] > 0 ? 'You can request at most ' . $left[$id] . ' of ' . $it['name'] . '.' : $it['name'] . ' already has a return or exchange request.', 409);
                }
                $row = ['order_item_id' => $id, 'qty' => $qty, 'refund_amount' => $type === 'return' ? self::unitsValue($o, $it, self::refundedUnits($id, 0), $qty) : 0];
                if ($type === 'exchange') {
                    $v = array_column(self::exchangeOptions($it, $qty), null, 'id')[$want[$id]['variant']] ?? null;
                    if (!$v) {
                        throw new ApiError('Choose an available size for ' . $it['name'] . '.', 409);
                    }
                    if (!$fault && (int) $v['id'] === (int) $it['variant_id']) {
                        throw new ApiError('Choose a different size for ' . $it['name'] . ' than the one you have.', 422);
                    }
                    $row += ['exchange_variant_id' => $v['id'], 'exchange_size' => $v['size'], 'exchange_color' => $v['color']];
                }
                $rows[] = $row;
                unset($want[$id]);
            }
            if ($want) {
                throw new ApiError('One of those items is not part of this order.', 422);
            }
            do {
                $no = 'RT' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            } while (db_val('SELECT 1 FROM return_requests WHERE return_no = ?', [$no]));
            foreach ($photos as $i => $jpeg) {
                $name = $no . '-' . ($i + 1) . '-' . random_token(6) . '.jpg';
                if ((!is_dir(self::photoDir()) && !mkdir(self::photoDir(), 0775, true)) || file_put_contents(self::photoDir() . '/' . $name, $jpeg) === false) {
                    throw new ApiError('The photos could not be saved. Please try again.', 500);
                }
                $written[] = $name;
            }
            $rid = db_insert('return_requests', [
                'return_no' => $no, 'order_id' => $o['id'], 'customer_id' => $o['customer_id'], 'type' => $type, 'reason' => $reason, 'store_fault' => (int) $fault, 'details' => $details ?: null,
                'photos' => $written ? json_encode($written) : null, 'status' => 'requested', 'return_shipping' => $type === 'return' && !$fault ? Settings::float('return_shipping_fee') : 0,
                'refund_goods' => array_sum(array_column($rows, 'refund_amount')), 'ip' => client_ip(), 'created_at' => now(),
            ]);
            foreach ($rows as $row) {
                db_insert('return_items', ['return_id' => $rid] + $row);
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            foreach ($written as $f) {
                @unlink(self::photoDir() . '/' . $f);
            }
            throw $e;
        }
        $r = self::find($no);
        self::mail($o, $r, 'received');
        self::notifyStore($o, $r);
        return $r;
    }

    /** The customer changed their mind: possible until a pickup has been booked. */
    public static function cancel(array $r): void
    {
        self::move($r, ['requested', 'approved'], 'cancelled', ['cancelled_at' => now()], 'This request can no longer be cancelled online. Please contact us.', 'sr_order_id IS NULL AND awb IS NULL');
    }

    /** Customer-safe list of an order's requests. */
    public static function publicList(int $orderId): array
    {
        $out = [];
        foreach (db_all('SELECT * FROM return_requests WHERE order_id = ? ORDER BY id DESC', [$orderId]) as $r) {
            $labels = ['completed' => $r['type'] === 'exchange' ? 'Replacement sent' : ((float) $r['refund_goods'] > 0 ? 'Refunded' : 'Completed')] + self::STATUSES;
            $ended = in_array($r['status'], ['rejected', 'cancelled'], true);
            $timeline = [];
            foreach (['requested' => 'created_at', 'approved' => 'approved_at', 'received' => 'received_at', 'inspected' => 'inspected_at', 'completed' => 'completed_at'] as $k => $col) {
                if (!$ended || $r[$col]) {
                    $timeline[] = ['key' => $k, 'label' => $labels[$k], 'at' => $r[$col]];
                }
            }
            if ($ended) {
                $timeline[] = ['key' => $r['status'], 'label' => $labels[$r['status']], 'at' => $r[$r['status'] . '_at']];
            }
            $out[] = [
                'return_no' => $r['return_no'], 'type' => $r['type'], 'status' => $r['status'], 'status_label' => $labels[$r['status']], 'reason' => self::reason($r['reason']), 'details' => $r['details'],
                'message' => $r['customer_message'], 'photos' => count(self::photos($r)), 'created_at' => $r['created_at'], 'timeline' => $timeline,
                'return_shipping' => (float) $r['return_shipping'], 'estimate' => $r['type'] === 'return' ? self::amount($r) : null,
                'courier' => $r['courier'], 'awb' => $r['awb'], 'tracking_url' => $r['tracking_url'],
                'exchange' => $r['exchange_tracking_no'] ? ['courier' => $r['exchange_courier'], 'tracking_no' => $r['exchange_tracking_no'], 'tracking_url' => $r['exchange_tracking_url']] : null,
                'can_cancel' => in_array($r['status'], ['requested', 'approved'], true) && !$r['sr_order_id'] && !$r['awb'],
                'items' => array_map(fn($i) => ['name' => $i['name'], 'size' => $i['size'], 'color' => $i['color'], 'qty' => (int) $i['qty'], 'accepted' => $i['accepted_qty'] === null ? null : (int) $i['accepted_qty'], 'exchange_size' => $i['exchange_size'], 'exchange_color' => $i['exchange_color']], self::items((int) $r['id'])),
            ];
        }
        return $out;
    }

    /** What a return pays out: goods and any charges given back, less the return shipping agreed up front. */
    public static function amount(array $r): float
    {
        return max(0.0, round((float) $r['refund_goods'] + (float) $r['refund_charges'] - (float) $r['return_shipping'], 2));
    }

    /* ------------------------------------------------------------------ The team's side */

    /** Change status only if it is still what the admin saw; otherwise say so. Reserved exchange stock is let go when a request ends without a parcel. */
    private static function move(array $r, array $from, string $to, array $set, string $error, string $extra = '1'): void
    {
        Refunds::atomic(function () use ($r, $from, $to, $set, $error, $extra): void {
            $in = implode(',', array_fill(0, count($from), '?'));
            $cols = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($set)));
            $st = dbq("UPDATE return_requests SET status = ?, $cols, updated_at = NOW() WHERE id = ? AND status IN ($in) AND $extra", [$to, ...array_values($set), $r['id'], ...$from]);
            if ($st->rowCount() === 0) {
                throw new RuntimeException($error);
            }
            if (in_array($to, ['rejected', 'cancelled'], true)) {
                self::releaseStock((int) $r['id']);
            }
        });
    }

    public static function approve(array $r, string $message, ?float $returnShipping = null): void
    {
        // The charge shown to the customer may be waived or lowered, never raised.
        $fee = $returnShipping === null ? (float) $r['return_shipping'] : max(0.0, min((float) $r['return_shipping'], round($returnShipping, 2)));
        Refunds::atomic(function () use ($r, $message, $fee): void {
            self::move($r, ['requested'], 'approved', ['approved_at' => now(), 'customer_message' => mb_substr($message, 0, 500) ?: null, 'return_shipping' => $fee], 'This request has already been answered.');
            if ($r['type'] === 'exchange') {
                self::reserveStock((int) $r['id']);
            }
        });
        self::mail(self::order($r), self::find($r['return_no']), 'approved');
    }

    public static function reject(array $r, string $message): void
    {
        if (trim($message) === '') {
            throw new RuntimeException('Write a short reason. It is sent to the customer.');
        }
        self::move($r, ['requested', 'approved', 'received'], 'rejected', ['rejected_at' => now(), 'customer_message' => mb_substr($message, 0, 500)], 'This request can no longer be rejected.');
        self::mail(self::order($r), self::find($r['return_no']), 'rejected');
    }

    public static function pickedUp(array $r): void
    {
        self::move($r, ['approved'], 'picked_up', ['picked_up_at' => now()], 'Only an approved request can be marked picked up.');
    }

    public static function receive(array $r): void
    {
        self::move($r, ['approved', 'picked_up'], 'received', ['received_at' => now()], 'Only an approved request can be marked received.');
    }

    /**
     * Record the inspection: how many units pass, and whether they go back on sale. A return that passes opens one
     * pending refund; no money moves here.
     * @param array<int,int> $accepted return item id => units accepted
     */
    public static function inspect(array $r, array $accepted, bool $restock, string $note): string
    {
        return Refunds::atomic(function () use ($r, $accepted, $restock, $note): string {
            $o = db_row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$r['order_id']]);
            $r = db_row('SELECT * FROM return_requests WHERE id = ? FOR UPDATE', [$r['id']]);
            if ($r['status'] !== 'received') {
                throw new RuntimeException('Mark the parcel received before you inspect it. An inspection is recorded once.');
            }
            $goods = 0.0;
            $units = 0;
            foreach (self::items((int) $r['id']) as $it) {
                $n = max(0, min((int) $it['qty'], (int) ($accepted[(int) $it['id']] ?? $it['qty'])));
                $value = 0.0;
                if ($r['type'] === 'return' && $n > 0) {
                    $line = db_row('SELECT * FROM order_items WHERE id = ?', [$it['order_item_id']]);
                    $value = self::unitsValue($o, $line, self::refundedUnits((int) $it['order_item_id'], (int) $r['id']), $n);
                }
                db_update('return_items', ['accepted_qty' => $n, 'refund_amount' => $value], 'id = ?', [$it['id']]);
                $goods += $value;
                $units += $n;
                if ($restock && $n > 0) {
                    self::stock($it['variant_id'] ? (int) $it['variant_id'] : null, (int) $it['product_id'], $n, 'Return ' . $r['return_no']);
                }
                if ((int) $r['stock_reserved'] && $n < (int) $it['qty']) {
                    self::stock((int) $it['exchange_variant_id'], (int) $it['product_id'], (int) $it['qty'] - $n, 'Exchange ' . $r['return_no'] . ' not accepted');
                }
            }
            if ($units === 0) {
                throw new RuntimeException('No units accepted. Use “Reject” instead and tell the customer why.');
            }
            self::move($r, ['received'], 'inspected', [
                'inspected_at' => now(), 'refund_goods' => round($goods, 2), 'restocked' => (int) $restock, 'admin_note' => trim((string) $r['admin_note'] . ($note !== '' ? "\n" . $note : '')) ?: null,
            ], 'Mark the parcel received before you inspect it.');
            if ($r['type'] === 'exchange') {
                return 'Inspection saved. Send the replacement and add its tracking below.';
            }
            return self::openRefund((int) $r['id']);
        });
    }

    /** Has every unit of the order come back because of our mistake? Then delivery charges are refunded too. */
    private static function coversOrder(int $orderId): bool
    {
        $back = (int) db_val("SELECT COALESCE(SUM(ri.accepted_qty), 0) FROM return_items ri JOIN return_requests r ON r.id = ri.return_id WHERE r.order_id = ? AND r.type = 'return' AND r.store_fault = 1 AND r.status IN ('inspected', 'completed')", [$orderId]);
        return $back > 0 && $back >= (int) db_val('SELECT SUM(qty) FROM order_items WHERE order_id = ?', [$orderId]);
    }

    private static function openRefund(int $id): string
    {
        $r = db_row('SELECT * FROM return_requests WHERE id = ?', [$id]);
        $o = self::order($r);
        if ((int) $r['store_fault'] && self::coversOrder((int) $o['id'])) {
            $r['refund_charges'] = (float) $o['shipping_fee'] + (float) $o['cod_fee'] + (float) $o['express_fee'] + (float) $o['handling_fee'];
            db_update('return_requests', ['refund_charges' => $r['refund_charges']], 'id = ?', [$id]);
        }
        $amount = min(self::amount($r), Refunds::outstanding($o));
        if ($amount <= 0) {
            self::finish($id);
            return 'Inspection saved. There is nothing left to refund, so the request is complete.';
        }
        Refunds::open((int) $o['id'], $amount, 'return', $id, 'Return ' . $r['return_no']);
        return 'Inspection saved. A refund of ' . money($amount) . ' is now waiting in Refunds.';
    }

    /** The replacement parcel has left. */
    public static function dispatch(array $r, string $courier, string $tracking, string $url): void
    {
        if ($r['type'] !== 'exchange' || $courier === '' || $tracking === '') {
            throw new RuntimeException('Enter the courier and tracking number of the replacement.');
        }
        if ($url !== '' && !preg_match('~^https?://~i', $url)) {
            throw new RuntimeException('The tracking link must start with https://');
        }
        self::move($r, ['inspected'], 'completed', [
            'completed_at' => now(), 'exchange_courier' => mb_substr($courier, 0, 80), 'exchange_tracking_no' => mb_substr($tracking, 0, 80), 'exchange_tracking_url' => mb_substr($url, 0, 255) ?: null, 'stock_reserved' => 0,
        ], 'Inspect the returned item before you send the replacement.');
        self::mail(self::order($r), self::find($r['return_no']), 'dispatched');
    }

    /** No replacement available: turn an exchange into a refund. */
    public static function toRefund(array $r): string
    {
        return Refunds::atomic(function () use ($r): string {
            $o = db_row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$r['order_id']]);
            $r = db_row('SELECT * FROM return_requests WHERE id = ? FOR UPDATE', [$r['id']]);
            if ($r['type'] !== 'exchange' || !in_array($r['status'], self::ACTIVE, true)) {
                throw new RuntimeException('Only an open exchange can be changed to a refund.');
            }
            $inspected = $r['status'] === 'inspected';
            self::releaseStock((int) $r['id']);
            $goods = 0.0;
            foreach (self::items((int) $r['id']) as $it) {
                $line = db_row('SELECT * FROM order_items WHERE id = ?', [$it['order_item_id']]);
                $value = self::unitsValue($o, $line, self::refundedUnits((int) $it['order_item_id'], (int) $r['id']), (int) ($inspected ? $it['accepted_qty'] : $it['qty']));
                db_update('return_items', ['refund_amount' => $value], 'id = ?', [$it['id']]);
                $goods += $value;
            }
            db_update('return_requests', ['type' => 'return', 'refund_goods' => round($goods, 2), 'updated_at' => now()], 'id = ?', [$r['id']]);
            return $inspected ? self::openRefund((int) $r['id']) : 'Changed to a refund. The amount is confirmed when you inspect the parcel.';
        });
    }

    /** The refund is paid (or nothing is due): close the request, and the order too when everything came back. */
    public static function finish(int $id): void
    {
        $r = db_row('SELECT * FROM return_requests WHERE id = ?', [$id]);
        if (!$r || $r['status'] !== 'inspected') {
            return;
        }
        db_update('return_requests', ['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()], 'id = ?', [$id]);
        $back = (int) db_val("SELECT COALESCE(SUM(ri.accepted_qty), 0) FROM return_items ri JOIN return_requests r ON r.id = ri.return_id WHERE r.order_id = ? AND r.type = 'return' AND r.status = 'completed'", [$r['order_id']]);
        if ($back >= (int) db_val('SELECT SUM(qty) FROM order_items WHERE order_id = ?', [$r['order_id']])) {
            dbq("UPDATE orders SET status = 'returned', updated_at = NOW() WHERE id = ? AND status = 'delivered'", [$r['order_id']]);
        }
    }

    /** Open requests of an order (so the whole-order "mark returned" button is not used alongside one). */
    public static function openCount(int $orderId): int
    {
        return (int) db_val("SELECT COUNT(*) FROM return_requests WHERE order_id = ? AND status IN ('" . implode("','", self::ACTIVE) . "')", [$orderId]);
    }

    private static function order(array $r): array
    {
        return db_row('SELECT * FROM orders WHERE id = ?', [$r['order_id']]);
    }

    /* ------------------------------------------------------------------ Stock */

    /** Add (or with a negative number take) stock and write it to the inventory history. False when there is not enough. */
    private static function stock(?int $variantId, int $productId, int $delta, string $why): bool
    {
        if ($productId < 1 || !db_val('SELECT 1 FROM products WHERE id = ?', [$productId])) {
            return $delta > 0;          // the product was deleted: nothing to put back, nothing to take
        }
        $after = null;
        if ($variantId) {
            if (dbq('UPDATE product_variants SET stock = stock + ? WHERE id = ? AND stock + ? >= 0', [$delta, $variantId, $delta])->rowCount() === 0) {
                return $delta > 0;
            }
            $after = (int) db_val('SELECT stock FROM product_variants WHERE id = ?', [$variantId]);
        }
        dbq('UPDATE products SET stock = GREATEST(stock + ?, 0) WHERE id = ?', [$delta, $productId]);
        db_insert('stock_journal', [
            'product_id' => $productId, 'variant_id' => $variantId, 'delta' => $delta, 'stock_after' => $after ?? (int) db_val('SELECT stock FROM products WHERE id = ?', [$productId]),
            'reason' => mb_substr($why, 0, 120), 'admin_id' => $_SESSION['admin_id'] ?? null, 'created_at' => now(),
        ]);
        return true;
    }

    private static function reserveStock(int $id): void
    {
        $no = (string) db_val('SELECT return_no FROM return_requests WHERE id = ?', [$id]);
        foreach (self::items($id) as $it) {
            if (!self::stock((int) $it['exchange_variant_id'], (int) $it['product_id'], -(int) $it['qty'], 'Exchange ' . $no)) {
                throw new RuntimeException($it['name'] . ' in ' . trim($it['exchange_size'] . ' ' . $it['exchange_color']) . ' is out of stock now. Agree another option with the customer, or change the request to a refund.');
            }
        }
        db_update('return_requests', ['stock_reserved' => 1], 'id = ?', [$id]);
    }

    private static function releaseStock(int $id): void
    {
        $r = db_row('SELECT * FROM return_requests WHERE id = ?', [$id]);
        if (!(int) $r['stock_reserved']) {
            return;
        }
        foreach (self::items($id) as $it) {
            $n = (int) ($it['accepted_qty'] ?? $it['qty']);     // units refused at inspection were released then
            if ($n > 0) {
                self::stock((int) $it['exchange_variant_id'], (int) $it['product_id'], $n, 'Exchange ' . $r['return_no'] . ' released');
            }
        }
        db_update('return_requests', ['stock_reserved' => 0], 'id = ?', [$id]);
    }

    /* ------------------------------------------------------------------ Photos */

    /** Customers' photos are private: they are kept outside the public folders and shown through the admin only. */
    public static function photoDir(): string
    {
        return dirname(__DIR__) . '/storage/returns';
    }

    public static function photos(array $r): array
    {
        return array_values(array_filter((array) json_decode((string) $r['photos'], true), fn($f) => is_string($f) && preg_match('/^RT[0-9A-Z]+-\d-[a-f0-9]+\.jpg$/', $f)));
    }

    /** Check an upload and return it re-encoded as a JPEG of at most 1600 px. The original name and bytes are never kept. */
    private static function readPhoto(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name']) || $file['size'] > min(8 * 1024 * 1024, Security::uploadMaxBytes())) {
            throw new ApiError('A photo is too large or did not arrive. Choose photos under 8 MB.', 422, ['photos' => 'Choose photos under 8 MB.']);
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] > 8000 || $info[1] > 8000) {
            throw new ApiError('Upload JPG, PNG or WEBP photos.', 422, ['photos' => 'Upload JPG, PNG or WEBP photos.']);
        }
        if (!function_exists('imagecreatefromstring')) {
            throw new ApiError('Photo uploads are not available right now. Please send the request without photos and email them to us.', 503);
        }
        $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
        if (!$src) {
            throw new ApiError('A photo could not be read. Try another one.', 422, ['photos' => 'A photo could not be read. Try another one.']);
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {      // respect phone camera rotation
            $deg = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($file['tmp_name'])['Orientation'] ?? 1)] ?? 0;
            $src = $deg ? imagerotate($src, $deg, 0) : $src;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $k = min(1, 1600 / max($w, $h));
        $nw = max(1, (int) round($w * $k));
        $nh = max(1, (int) round($h * $k));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($dst, null, 84);
        return (string) ob_get_clean();
    }

    /* ------------------------------------------------------------------ Messages */

    private static function mail(array $o, array $r, string $event): void
    {
        $what = $r['type'] === 'exchange' ? 'exchange' : 'return';
        $subject = [
            'received' => 'We have your ' . $what . ' request ' . $r['return_no'], 'approved' => 'Your ' . $what . ' request ' . $r['return_no'] . ' is approved',
            'rejected' => 'About your ' . $what . ' request ' . $r['return_no'], 'dispatched' => 'Your replacement for order ' . $o['order_no'] . ' is on its way',
        ][$event];
        Mailer::queue((string) $o['email'], $subject, Mailer::returnUpdate($o, $r, self::items((int) $r['id']), $event), (string) $o['name'], 'return', ['return_no' => $r['return_no']]);
    }

    private static function notifyStore(array $o, array $r): void
    {
        $to = (string) Settings::get('store_email', '');
        if ($to === '') {
            return;
        }
        $rows = '';
        foreach (self::items((int) $r['id']) as $it) {
            $rows .= '<li>' . e($it['name']) . ' (' . e(trim($it['size'] . ' ' . $it['color'])) . ') × ' . (int) $it['qty'] . ($it['exchange_variant_id'] ? ' → ' . e(trim($it['exchange_size'] . ' ' . $it['exchange_color'])) : '') . '</li>';
        }
        $inner = '<h2 style="margin:0 0 8px">New ' . e($r['type']) . ' request ' . e($r['return_no']) . '</h2><p>Order ' . e($o['order_no']) . ' · ' . e($o['name']) . ' · ' . e($o['phone']) . '</p><ul>' . $rows . '</ul>'
            . '<p><strong>' . e(self::reason($r['reason'])) . '</strong>' . ($r['details'] ? '<br>' . nl2br(e($r['details'])) : '') . '</p>'
            . '<p><a href="' . e(rtrim((string) cfg('app.url'), '/') . '/admin/returns.php?no=' . $r['return_no']) . '">Open in admin</a></p>';
        Mailer::queue($to, 'New ' . $r['type'] . ' request ' . $r['return_no'] . ' — order ' . $o['order_no'], Mailer::layout('New ' . $r['type'] . ' request', $inner), null, 'store_notice', ['return_no' => $r['return_no']]);
    }
}
