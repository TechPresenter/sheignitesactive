<?php
declare(strict_types=1);

require_once SI_ROOT . '/includes/Invoice.php';
require_once SI_ROOT . '/includes/payments/Cashfree.php';
require_once SI_ROOT . '/includes/payments/Razorpay.php';

const INDIAN_STATES = ['Andaman and Nicobar Islands','Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chandigarh','Chhattisgarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Goa','Gujarat','Haryana','Himachal Pradesh','Jammu and Kashmir','Jharkhand','Karnataka','Kerala','Ladakh','Lakshadweep','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Puducherry','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal'];

function remember_order(string $orderNo): void
{
    $_SESSION["recent_orders"] = array_slice(array_values(array_unique(array_merge($_SESSION["recent_orders"] ?? [], [$orderNo]))), -10);
}

function orders_create(): array
{
    rate_limit('order', 8, 600);
    $customer = current_customer();
    $addr = input('address', []);
    if (!is_array($addr)) {
        $addr = [];
    }
    $errors = [];
    $need = ['name' => 120, 'phone' => 20, 'email' => 190, 'address1' => 190, 'city' => 80, 'state' => 80, 'pincode' => 6];
    $a = [];
    foreach (['name', 'phone', 'email', 'address1', 'address2', 'landmark', 'city', 'state', 'pincode'] as $k) {
        $a[$k] = trim((string) ($addr[$k] ?? ''));
    }
    foreach ($need as $k => $max) {
        if ($a[$k] === '') {
            $errors[$k] = ucfirst(str_replace('1', '', $k)) . ' is required.';
        } elseif (mb_strlen($a[$k]) > $max) {
            $errors[$k] = 'Too long.';
        }
    }
    if ($a['email'] && !filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($a['phone'] && !is_valid_phone($a['phone'])) {
        $errors['phone'] = 'Enter a valid 10-digit mobile number.';
    }
    if ($a['pincode'] && !is_valid_pincode($a['pincode'])) {
        $errors['pincode'] = 'Enter a valid 6-digit PIN code.';
    }
    if ($a['state'] && !in_array($a['state'], INDIAN_STATES, true)) {
        $errors['state'] = 'Select a state.';
    }
    // India only, whatever the settings say: there is no customs, tax or courier set-up for other countries yet.
    foreach (['country', 'phone_country'] as $k) {
        if (isset($addr[$k]) && !in_array(strtoupper(trim((string) $addr[$k])), ['', 'IN', 'INDIA', '91', '+91'], true)) {
            $errors[$k === 'country' ? 'country' : 'phone'] = $k === 'country' ? 'We deliver within India only.' : 'Enter an Indian mobile number for delivery updates.';
        }
    }
    if ($errors) {
        throw new ApiError('Please check your delivery details.', 422, $errors);
    }

    $method = str_input('payment_method') === 'cod' ? 'cod' : 'online';
    $gateway = null;
    if ($method === 'online') {
        $gateway = str_input('gateway', (string) cfg('payments.default', 'cashfree'));
        if ($gateway === 'cashfree' && !Cashfree::enabled()) {
            $gateway = Razorpay::enabled() ? 'razorpay' : null;
        } elseif ($gateway === 'razorpay' && !Razorpay::enabled()) {
            $gateway = Cashfree::enabled() ? 'cashfree' : null;
        }
        if ($gateway === null) {
            throw new ApiError('Online payment is not configured yet. Please choose Cash on Delivery.', 400);
        }
    }

    $items = input('items', []);
    if (!is_array($items) || !$items) {
        throw new ApiError('Your cart is empty.', 400);
    }
    $quote = Pricing::quote(array_slice($items, 0, 30), str_input('coupon') ?: null, $method, $a['pincode'], (bool) input('express'));
    if ($quote['errors']) {
        throw new ApiError($quote['errors'][0], 409, ['quote' => $quote['errors']]);
    }
    if (!$quote['items']) {
        throw new ApiError('Your cart is empty.', 400);
    }

    $db = db();
    $db->beginTransaction();
    try {
        // Lock & decrement stock
        foreach ($quote['items'] as $it) {
            if ($it['variant_id']) {
                $st = dbq('UPDATE product_variants SET stock = stock - ? WHERE id = ? AND stock >= ?', [$it['qty'], $it['variant_id'], $it['qty']]);
                if ($st->rowCount() === 0) {
                    throw new ApiError($it['name'] . ' just went out of stock in that size.', 409);
                }
            }
            dbq('UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ?', [$it['qty'], $it['product_id']]);
        }
        if ($quote['coupon']) {
            dbq('UPDATE coupons SET used_count = used_count + 1 WHERE code = ?', [$quote['coupon']['code']]);
        }
        $orderNo = order_number();
        while (db_val('SELECT id FROM orders WHERE order_no = ?', [$orderNo])) {
            $orderNo = order_number();
        }
        $orderId = db_insert('orders', [
            'order_no' => $orderNo, 'customer_id' => $customer['id'] ?? null,
            'name' => $a['name'], 'email' => strtolower($a['email']), 'phone' => preg_replace('/\D/', '', $a['phone']),
            'address1' => $a['address1'], 'address2' => $a['address2'] ?: null, 'landmark' => $a['landmark'] ?: null,
            'city' => $a['city'], 'state' => $a['state'], 'pincode' => $a['pincode'], 'country' => 'IN',
            'subtotal' => $quote['subtotal'], 'discount' => $quote['discount'], 'coupon_code' => $quote['coupon']['code'] ?? null,
            'shipping_fee' => $quote['shipping_fee'], 'cod_fee' => $quote['cod_fee'], 'tax' => $quote['tax'], 'total' => $quote['total'],
            'payment_method' => $method, 'payment_gateway' => $gateway, 'payment_status' => $method === 'cod' ? 'cod' : 'pending',
            'status' => 'placed', 'customer_note' => mb_substr(str_input('note'), 0, 500) ?: null, 'place_of_supply' => $a['state'],
            'invoice_no' => $method === 'cod' ? Orders::nextInvoiceNo() : null,
            'whatsapp_optin' => input('whatsapp_optin', true) ? 1 : 0, 'cart_token' => preg_replace('/[^a-f0-9]/', '', str_input('cart_token')) ?: ($_SESSION['cart_token'] ?? null),
            'ip' => client_ip(), 'created_at' => now(),
        ] + (Upgrade::ready() ? ['express_fee' => $quote['express_fee'], 'handling_fee' => $quote['handling_fee']] : []));
        $wa = preg_replace('/\D/', '', (string) ($addr['whatsapp'] ?? ''));
        if (is_valid_phone($wa) && $wa !== preg_replace('/\D/', '', $a['phone'])) {
            db_update('orders', ['whatsapp' => $wa], 'id = ?', [$orderId]);
        }
        foreach ($quote['items'] as $it) {
            db_insert('order_items', [
                'order_id' => $orderId, 'product_id' => $it['product_id'], 'variant_id' => $it['variant_id'],
                'name' => $it['name'], 'sku' => $it['sku'], 'size' => $it['size'], 'color' => $it['color'],
                'image' => $it['image_path'] ?? null,
                'qty' => $it['qty'], 'price' => $it['price'], 'gst_rate' => $it['gst_rate'], 'hsn' => $it['hsn'], 'tax' => $it['tax'], 'total' => $it['total'],
            ]);
        }
        // Save address to account
        if ($customer && input('save_address')) {
            $exists = db_val('SELECT id FROM customer_addresses WHERE customer_id = ? AND pincode = ? AND address1 = ?', [$customer['id'], $a['pincode'], $a['address1']]);
            if (!$exists) {
                db_insert('customer_addresses', ['customer_id' => $customer['id'], 'label' => 'Home', 'name' => $a['name'], 'phone' => preg_replace('/\D/', '', $a['phone']), 'address1' => $a['address1'], 'address2' => $a['address2'] ?: null, 'landmark' => $a['landmark'] ?: null, 'city' => $a['city'], 'state' => $a['state'], 'pincode' => $a['pincode'], 'is_default' => (int) !db_val('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?', [$customer['id']])]);
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }

    $order = Orders::find($orderNo);
    remember_order($orderNo);
    Reels::attributeOrder((int) $orderId, $quote['items']);
    Traffic::orderPlaced((int) $orderId);
    $payment = null;
    if ($method === 'cod') {
        foreach ($quote['items'] as $it) {
            dbq('UPDATE products SET sold = sold + ? WHERE id = ?', [$it['qty'], $it['product_id']]);
        }
        Automation::trigger('order_confirmed', ['order' => $order]);
        Orders::notifyStore($order);
    } else {
        try {
            $payment = payments_session_for($order, $gateway);
        } catch (Throwable $e) {
            // The gateway refused or is unreachable: release the stock at once and tell the shopper plainly.
            error_log('[payments] could not start ' . $gateway . ' payment for ' . $orderNo . ': ' . $e->getMessage());
            Orders::cancel($order, 'Online payment could not be started (' . $gateway . ')');
            throw new ApiError('Online payment could not be started right now. Please try again in a moment or choose Cash on Delivery.', 502);
        }
        Automation::trigger('payment_pending', ['order' => $order]);
    }
    // The saved cart has converted — stop any recovery flow
    if ($order['cart_token']) {
        dbq("UPDATE carts SET status = 'converted', order_no = ?, updated_at = NOW() WHERE token = ?", [$orderNo, $order['cart_token']]);
        unset($_SESSION['cart_token']);
    }
    if ($customer && input('whatsapp_optin', true)) {
        db_update('customers', ['phone' => $order['phone']], 'id = ? AND (phone IS NULL OR phone = "")', [$customer['id']]);
    }
    if (!empty($_SESSION['newsletter_optin']) || input('newsletter')) {
        dbq('INSERT IGNORE INTO newsletter_subscribers (email, source, active, created_at) VALUES (?, "checkout", 1, ?)', [$order['email'], now()]);
    }
    return ['order' => Orders::publicShape($order), 'payment' => $payment];
}

/** Create (or recreate) a gateway session for a pending online order. */
function payments_session_for(array $order, string $gateway): array
{
    if ($gateway === 'razorpay') {
        $r = Razorpay::createOrder($order);
        db_update('orders', ['payment_gateway' => 'razorpay'], 'id = ?', [$order['id']]);
        return ['gateway' => 'razorpay', 'key_id' => $r['key_id'], 'razorpay_order_id' => $r['razorpay_order_id'], 'amount' => $r['amount'], 'currency' => 'INR',
            'prefill' => ['name' => $order['name'], 'email' => $order['email'], 'contact' => $order['phone']]];
    }
    $r = Cashfree::createOrder($order);
    db_update('orders', ['payment_gateway' => 'cashfree'], 'id = ?', [$order['id']]);
    return ['gateway' => 'cashfree', 'payment_session_id' => $r['payment_session_id'], 'mode' => $r['mode']];
}

/** Access check: logged-in owner, or matching email passed as ?email= / body. */
function order_for_viewer(string $orderNo): array
{
    $o = Orders::find(strtoupper($orderNo));
    if (!$o) {
        throw new ApiError('We could not find that order.', 404);
    }
    $c = current_customer();
    if ($c && (int) $o['customer_id'] === (int) $c['id']) {
        return $o;
    }
    $email = strtolower(str_input('email'));
    $phone = preg_replace('/\D/', '', str_input('phone'));
    if (($email !== '' && $email === strtolower($o['email'])) || ($phone !== '' && $phone === $o['phone'])) {
        return $o;
    }
    // Fresh orders placed in this session are viewable for the confirmation page
    if (in_array($o['order_no'], $_SESSION['recent_orders'] ?? [], true)) {
        return $o;
    }
    // Wrong email / phone guesses are counted per network address so order numbers cannot be probed.
    if (($email !== '' || $phone !== '') && !ip_rate_ok('order_lookup', 20, 600)) {
        throw new ApiError('Too many attempts. Please wait a few minutes and try again.', 429);
    }
    throw new ApiError('Enter the email or phone used on the order to view it.', 403, ['needs_email' => true]);
}

function orders_show(string $orderNo): array
{
    $o = order_for_viewer($orderNo);
    return Orders::publicShape($o);
}

function orders_cancel(string $orderNo): array
{
    $o = order_for_viewer($orderNo);
    if (!in_array($o['status'], ['placed', 'confirmed'], true)) {
        throw new ApiError('This order has already been ' . $o['status'] . ' and cannot be cancelled online. Please contact us.', 409);
    }
    Orders::cancel($o, mb_substr(str_input('reason', 'Cancelled by customer'), 0, 200), 'customer');
    $fresh = Orders::find($o['order_no']);
    return Orders::publicShape($fresh);
}

function orders_invoice(string $orderNo): never
{
    $o = order_for_viewer($orderNo);
    if (($_GET['format'] ?? '') === 'pdf') {
        Invoice::download($o, Orders::items((int) $o['id']));
    }
    header('Content-Type: text/html; charset=utf-8');
    echo Invoice::render($o, Orders::items((int) $o['id']));
    exit;
}

/* ---------- Returns, exchanges and credit notes ---------- */

function returns_ready(): void
{
    if (!Upgrade::ready()) {
        throw new ApiError('Online returns are not available yet. Please contact us and we will help you.', 503);
    }
}

function orders_return_options(string $orderNo): array
{
    returns_ready();
    return Returns::options(order_for_viewer($orderNo));
}

/** JSON body, or multipart with the same JSON in "data" and up to four files in "photos[]". */
function orders_return_create(string $orderNo): array
{
    returns_ready();
    rate_limit('return', 8, 600);
    $o = order_for_viewer($orderNo);
    $in = body();
    if (is_string($in['data'] ?? null)) {
        $in = json_decode($in['data'], true) ?: [];
    }
    $files = [];
    $up = $_FILES['photos'] ?? null;
    if (is_array($up['name'] ?? null)) {
        foreach (array_keys($up['name']) as $i) {
            if ($up['error'][$i] !== UPLOAD_ERR_NO_FILE) {
                $files[] = ['tmp_name' => $up['tmp_name'][$i], 'size' => $up['size'][$i], 'error' => $up['error'][$i]];
            }
        }
    }
    $r = Returns::create($o, $in, $files);
    return ['return_no' => $r['return_no'], 'order' => Orders::publicShape(Orders::find($o['order_no']))];
}

function orders_return_cancel(string $orderNo, string $returnNo): array
{
    returns_ready();
    rate_limit('return', 8, 600);
    $o = order_for_viewer($orderNo);
    $r = Returns::find($returnNo);
    if (!$r || (int) $r['order_id'] !== (int) $o['id']) {
        throw new ApiError('We could not find that request.', 404);
    }
    try {
        Returns::cancel($r);
    } catch (PDOException $e) {
        throw $e;
    } catch (RuntimeException $e) {
        throw new ApiError($e->getMessage(), 409);
    }
    return Orders::publicShape(Orders::find($o['order_no']));
}

function orders_credit_note(string $orderNo, string $id): never
{
    returns_ready();
    $o = order_for_viewer($orderNo);
    $n = CreditNote::find((int) $id);
    if (!$n || (int) $n['order_id'] !== (int) $o['id']) {
        throw new ApiError('We could not find that credit note.', 404);
    }
    if (($_GET['format'] ?? '') === 'pdf') {
        CreditNote::download($n);
    }
    header('Content-Type: text/html; charset=utf-8');
    echo CreditNote::render($n);
    exit;
}
