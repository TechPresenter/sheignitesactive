<?php
declare(strict_types=1);

function cart_quote(): array
{
    $items = input('items', []);
    if (!is_array($items)) {
        $items = [];
    }
    $coupon = str_input('coupon') ?: null;
    $method = str_input('payment_method', 'online') === 'cod' ? 'cod' : 'online';
    $pin = str_input('pincode') ?: null;
    return Pricing::quote(array_slice($items, 0, 30), $coupon, $method, $pin, (bool) input('express'));
}

function cart_pincode(string $pin): array
{
    return Pricing::checkPincode($pin);
}

/** Persist the shopper's cart so abandoned carts can be recovered by email / WhatsApp. */
function cart_sync(): array
{
    $items = input('items', []);
    $clean = [];
    $count = 0;
    $subtotal = 0.0;
    foreach (is_array($items) ? array_slice($items, 0, 30) : [] as $l) {
        $pid = (int) ($l['product_id'] ?? 0);
        $qty = max(1, min(10, (int) ($l['qty'] ?? 1)));
        if ($pid <= 0) {
            continue;
        }
        $price = db_val('SELECT price FROM products WHERE id = ? AND active = 1', [$pid]);
        if ($price === null) {
            continue;
        }
        $clean[] = ['product_id' => $pid, 'variant_id' => (int) ($l['variant_id'] ?? 0) ?: null, 'qty' => $qty];
        $count += $qty;
        $subtotal += (float) $price * $qty;
    }
    $c = current_customer();
    $email = strtolower(str_input('email'));
    $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : ($c['email'] ?? null);
    $phone = preg_replace('/\D/', '', str_input('phone'));
    $phone = is_valid_phone($phone) ? $phone : ($c['phone'] ?? null);
    $name = mb_substr(str_input('name'), 0, 120) ?: ($c['name'] ?? null);

    $token = $_SESSION['cart_token'] ?? null;
    $cart = $token ? db_row("SELECT * FROM carts WHERE token = ? AND status IN ('active','abandoned')", [$token]) : null;
    if (!$clean) {
        if ($cart) {
            dbq('DELETE FROM carts WHERE id = ?', [$cart['id']]);
            unset($_SESSION['cart_token']);
        }
        return ['token' => null];
    }
    $data = [
        'items' => json_encode($clean), 'item_count' => $count, 'subtotal' => round($subtotal, 2),
        'customer_id' => $c['id'] ?? ($cart['customer_id'] ?? null), 'updated_at' => now(),
    ];
    if ($email) { $data['email'] = $email; }
    if ($phone) { $data['phone'] = $phone; }
    if ($name)  { $data['name'] = $name; }
    if ($cart) {
        if ($cart['status'] === 'abandoned') {
            $data['status'] = 'recovered';   // shopper came back
            $data['recovered_at'] = now();
            db_update('carts', $data, 'id = ?', [$cart['id']]);
            // continue as a fresh active cart
            db_update('carts', ['status' => 'active', 'abandoned_at' => null], 'id = ?', [$cart['id']]);
        } else {
            db_update('carts', $data, 'id = ?', [$cart['id']]);
        }
    } else {
        $token = random_token(16);
        $_SESSION['cart_token'] = $token;
        db_insert('carts', $data + ['token' => $token, 'session_id' => session_id(), 'status' => 'active', 'created_at' => now()]);
    }
    return ['token' => $token];
}

function cart_restore(): array
{
    $token = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['token'] ?? ''));
    $cart = $token ? db_row('SELECT * FROM carts WHERE token = ?', [$token]) : null;
    if (!$cart) {
        throw new ApiError('This saved cart link has expired.', 404);
    }
    if ($cart['status'] === 'abandoned') {
        db_update('carts', ['status' => 'active', 'recovered_at' => now(), 'abandoned_at' => null, 'updated_at' => now()], 'id = ?', [$cart['id']]);
    }
    $_SESSION['cart_token'] = $cart['token'];
    return ['items' => json_decode((string) $cart['items'], true) ?: [], 'coupon' => (string) ($_GET['coupon'] ?? '')];
}