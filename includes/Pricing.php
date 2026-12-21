<?php
declare(strict_types=1);

/**
 * Cart pricing: resolves client cart lines against the catalogue, applies a coupon,
 * shipping, COD fee and GST (prices are GST-inclusive; tax is the included component).
 */
final class Pricing
{
    /**
     * @param array $lines  [{product_id, variant_id?, qty}]
     * @return array { items:[], subtotal, discount, shipping_fee, cod_fee, express_fee, handling_fee, tax, total, coupon, errors:[] }
     */
    public static function quote(array $lines, ?string $couponCode, string $paymentMethod = 'online', ?string $pincode = null, bool $express = false): array
    {
        $items = [];
        $errors = [];
        $subtotal = 0.0;

        foreach ($lines as $line) {
            $pid = (int) ($line['product_id'] ?? 0);
            $vid = (int) ($line['variant_id'] ?? 0);
            $qty = max(1, min(10, (int) ($line['qty'] ?? 1)));
            if ($pid <= 0) {
                continue;
            }
            $p = db_row('SELECT p.*, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image FROM products p WHERE p.id = ? AND p.active = 1', [$pid]);
            if (!$p) {
                $errors[] = 'An item in your cart is no longer available and was removed.';
                continue;
            }
            $variant = null;
            if ($vid > 0) {
                $variant = db_row('SELECT * FROM product_variants WHERE id = ? AND product_id = ?', [$vid, $pid]);
                if (!$variant) {
                    $errors[] = $p['name'] . ': selected size/colour not available.';
                    continue;
                }
            }
            $stock = $variant ? (int) $variant['stock'] : (int) $p['stock'];
            if ($stock <= 0) {
                $errors[] = $p['name'] . ' is out of stock and was removed.';
                continue;
            }
            if ($qty > $stock) {
                $errors[] = $p['name'] . ': only ' . $stock . ' left, quantity adjusted.';
                $qty = $stock;
            }
            $price = (float) $p['price'] + ($variant ? (float) $variant['price_delta'] : 0.0);
            $total = round($price * $qty, 2);
            $subtotal += $total;
            $items[] = [
                'product_id' => $pid,
                'variant_id' => $variant ? (int) $variant['id'] : null,
                'name'       => $p['name'],
                'slug'       => $p['slug'],
                'sku'        => $variant['sku'] ?? $p['sku'],
                'size'       => $variant['size'] ?? null,
                'color'      => $variant['color'] ?? null,
                'image'      => media_url($p['image'], 200),
                'image_path' => $p['image'],
                'qty'        => $qty,
                'price'      => $price,
                'mrp'        => (float) $p['mrp'],
                'gst_rate'   => (float) $p['gst_rate'],
                'hsn'        => $p['hsn'],
                'total'      => $total,
                'category_id'=> (int) $p['category_id'],
            ];
        }

        // Coupon
        $discount = 0.0;
        $coupon = null;
        $couponError = null;
        if ($couponCode !== null && trim($couponCode) !== '' && $items) {
            [$coupon, $discount, $couponError] = self::applyCoupon(trim($couponCode), $items, $subtotal);
            if ($couponError) {
                $errors[] = $couponError;
                $coupon = null;
            }
        }

        // Shipping
        $freeMin = Settings::float('free_shipping_min', 1999);
        $shippingFee = Settings::float('shipping_fee', 79);
        $afterDiscount = max(0, $subtotal - $discount);
        $codAllowedFree = Settings::bool('cod_free_shipping', false);
        $qualifiesFree = $freeMin > 0 && $afterDiscount >= $freeMin && ($paymentMethod !== 'cod' || $codAllowedFree);
        if ($coupon && $coupon['type'] === 'free_shipping') {
            $qualifiesFree = true;
        }
        if ($qualifiesFree || !$items) {
            $shippingFee = 0.0;
        }

        // COD fee
        $codFee = 0.0;
        if ($paymentMethod === 'cod' && $items) {
            if (!Settings::bool('cod_enabled', true)) {
                $errors[] = 'Cash on delivery is currently unavailable. Please pay online.';
            } else {
                $codFee = Settings::float('cod_fee', 0);
                $codMax = Settings::float('cod_max_order', 0);
                if ($codMax > 0 && $afterDiscount > $codMax) {
                    $errors[] = 'Cash on delivery is available only for orders up to ' . money($codMax) . '.';
                }
            }
        }

        // Optional extras: express delivery when the shopper picks it, special handling on every order. Both are off at 0.
        $extras = $items && Upgrade::ready();
        $expressPrice = $extras ? round(max(0, Settings::float('express_fee')), 2) : 0.0;
        $expressFee = $express ? $expressPrice : 0.0;
        $handlingFee = $extras ? round(max(0, Settings::float('special_handling_fee')), 2) : 0.0;

        // Pincode serviceability (simple rule set; Shiprocket API can replace this later)
        if ($pincode !== null && $pincode !== '') {
            $check = self::checkPincode($pincode);
            if (!$check['serviceable']) {
                $errors[] = $check['message'];
            }
        }

        // GST included in prices (allocated proportionally after discount)
        $tax = 0.0;
        $ratio = $subtotal > 0 ? $afterDiscount / $subtotal : 0;
        foreach ($items as &$it) {
            $taxable = $it['total'] * $ratio;
            $r = $it['gst_rate'] / 100;
            $it['tax'] = round($taxable - $taxable / (1 + $r), 2);
            $tax += $it['tax'];
        }
        unset($it);

        $total = round($afterDiscount + $shippingFee + $codFee + $expressFee + $handlingFee, 2);

        return [
            'items'        => $items,
            'subtotal'     => round($subtotal, 2),
            'discount'     => round($discount, 2),
            'shipping_fee' => round($shippingFee, 2),
            'cod_fee'      => round($codFee, 2),
            'express_fee'  => $expressFee,
            'handling_fee' => $handlingFee,
            'express'      => $expressPrice > 0 ? ['fee' => $expressPrice, 'days' => (string) Settings::get('express_days', '')] : null,
            'tax'          => round($tax, 2),
            'total'        => $total,
            'coupon'       => $coupon ? ['code' => $coupon['code'], 'type' => $coupon['type'], 'value' => (float) $coupon['value'], 'label' => $coupon['label']] : null,
            'free_shipping_min' => $freeMin,
            'free_shipping_gap' => $qualifiesFree ? 0 : max(0, round($freeMin - $afterDiscount, 2)),
            'errors'       => array_values(array_unique($errors)),
        ];
    }

    /** @return array{0:?array,1:float,2:?string} */
    public static function applyCoupon(string $code, array $items, float $subtotal): array
    {
        $c = db_row('SELECT * FROM coupons WHERE code = ? AND active = 1', [strtoupper($code)]);
        if (!$c) {
            return [null, 0.0, 'Coupon code not valid.'];
        }
        $today = date('Y-m-d H:i:s');
        if ($c['starts_at'] && $c['starts_at'] > $today) {
            return [null, 0.0, 'This coupon is not active yet.'];
        }
        if ($c['ends_at'] && $c['ends_at'] < $today) {
            return [null, 0.0, 'This coupon has expired.'];
        }
        if ((int) $c['usage_limit'] > 0 && (int) $c['used_count'] >= (int) $c['usage_limit']) {
            return [null, 0.0, 'This coupon has been fully redeemed.'];
        }
        if ((float) $c['min_order'] > 0 && $subtotal < (float) $c['min_order']) {
            return [null, 0.0, 'Add items worth ' . money($c['min_order']) . ' or more to use ' . $c['code'] . '.'];
        }
        $eligible = $subtotal;
        if ($c['category_ids']) {
            $cats = array_map('intval', explode(',', $c['category_ids']));
            $eligible = 0.0;
            foreach ($items as $it) {
                if (in_array($it['category_id'], $cats, true)) {
                    $eligible += $it['total'];
                }
            }
            if ($eligible <= 0) {
                return [null, 0.0, 'This coupon does not apply to the items in your cart.'];
            }
        }
        $discount = 0.0;
        if ($c['type'] === 'percent') {
            $discount = $eligible * ((float) $c['value'] / 100);
            if ((float) $c['max_discount'] > 0) {
                $discount = min($discount, (float) $c['max_discount']);
            }
        } elseif ($c['type'] === 'fixed') {
            $discount = min((float) $c['value'], $eligible);
        }
        $label = match ($c['type']) {
            'percent' => (float) $c['value'] . '% off',
            'fixed'   => money($c['value']) . ' off',
            default   => 'Free shipping',
        };
        $c['label'] = $label;
        return [$c, round($discount, 2), null];
    }

    public static function checkPincode(string $pin): array
    {
        $pin = trim($pin);
        if (!is_valid_pincode($pin)) {
            return ['serviceable' => false, 'message' => tr('Enter a valid 6-digit Indian PIN code.', 'सही 6 अंकों का पिन कोड डालें।')];
        }
        $blocked = array_filter(array_map('trim', explode(',', (string) Settings::get('blocked_pincode_prefixes', ''))));
        foreach ($blocked as $prefix) {
            if ($prefix !== '' && str_starts_with($pin, $prefix)) {
                return ['serviceable' => false, 'message' => 'Sorry, we do not deliver to PIN ' . $pin . ' yet.'];
            }
        }
        // Live courier serviceability when Shiprocket is connected (cached for 24 hours)
        if (class_exists('Shiprocket') || is_file(__DIR__ . '/integrations/Shiprocket.php')) {
            require_once __DIR__ . '/integrations/Shiprocket.php';
            if (Shiprocket::enabled()) {
                try {
                    $hit = db_row('SELECT * FROM pincode_cache WHERE pincode = ? AND checked_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)', [$pin]);
                    if (!$hit) {
                        $live = Shiprocket::serviceability($pin, 0.4, true);
                        dbq('REPLACE INTO pincode_cache (pincode, serviceable, cod, eta_days, courier, checked_at) VALUES (?, ?, ?, ?, ?, NOW())', [$pin, (int) $live['serviceable'], (int) $live['cod'], $live['eta_days'], $live['courier']]);
                        $hit = ['serviceable' => (int) $live['serviceable'], 'cod' => (int) $live['cod'], 'eta_days' => $live['eta_days']];
                    }
                    if (!(int) $hit['serviceable']) {
                        return ['serviceable' => false, 'message' => 'Sorry, our courier partners do not deliver to PIN ' . $pin . ' yet.'];
                    }
                    $d = $hit['eta_days'] ?: (string) Settings::get('delivery_days', '3–7');
                    return ['serviceable' => true, 'cod' => Settings::bool('cod_enabled', true) && (bool) (int) $hit['cod'], 'eta' => $d . ' business days after dispatch',
                        'message' => 'Delivery available to ' . $pin . '. Estimated ' . $d . ' business days after dispatch.'];
                } catch (Throwable) {
                    // fall through to the local rules
                }
            }
        }
        $rule = db_row('SELECT * FROM pincode_rules WHERE ? BETWEEN pin_from AND pin_to ORDER BY (pin_to - pin_from) ASC LIMIT 1', [(int) $pin]);
        $cod = Settings::bool('cod_enabled', true);
        $days = (string) Settings::get('delivery_days', '3–7');
        if ($rule) {
            if (!(int) $rule['serviceable']) {
                return ['serviceable' => false, 'message' => 'Sorry, we do not deliver to PIN ' . $pin . ' yet.'];
            }
            $cod = $cod && (bool) (int) $rule['cod'];
            $days = $rule['eta_days'] ?: $days;
        }
        return [
            'serviceable' => true,
            'cod'         => $cod,
            'eta'         => $days . ' business days after dispatch',
            'message'     => tr('Delivery available to ' . $pin . '. Estimated ' . $days . ' business days after dispatch.', $pin . ' पर डिलीवरी उपलब्ध है। डिस्पैच के बाद लगभग ' . $days . ' कार्य दिवस।'),
        ];
    }
}
