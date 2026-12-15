<?php
/**
 * Demo orders and customers so the dashboard, analytics and reports can be previewed.
 *   php database/demo_data.php            add ~70 demo orders over the last 45 days
 *   php database/demo_data.php --purge    remove every demo order, customer and cart
 * Demo rows are marked (orders.admin_note = 'DEMO DATA', emails demo.*@example.com). Purge before launch.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
require __DIR__ . '/../includes/bootstrap.php';

if (in_array('--purge', $argv, true)) {
    $n = dbq("DELETE FROM orders WHERE admin_note = 'DEMO DATA'")->rowCount();
    dbq("DELETE FROM carts WHERE email LIKE 'demo.%@example.com'");
    dbq("DELETE FROM customers WHERE email LIKE 'demo.%@example.com'");
    dbq("DELETE FROM contact_messages WHERE email LIKE 'demo.%@example.com'");
    echo "Removed $n demo orders and the demo customers.\n";
    exit;
}

mt_srand(2026);
$people = [
    ['Ananya Sharma', 'New Delhi', 'Delhi', '110017'], ['Priya Mehta', 'Mumbai', 'Maharashtra', '400050'], ['Ritika Kapoor', 'Gurugram', 'Haryana', '122002'],
    ['Sneha Reddy', 'Hyderabad', 'Telangana', '500034'], ['Tanvi Desai', 'Ahmedabad', 'Gujarat', '380015'], ['Meera Joshi', 'Pune', 'Maharashtra', '411045'],
    ['Kavya Nair', 'Kochi', 'Kerala', '682016'], ['Ishita Banerjee', 'Kolkata', 'West Bengal', '700019'], ['Aditi Rao', 'Bengaluru', 'Karnataka', '560038'],
    ['Simran Kaur', 'Chandigarh', 'Chandigarh', '160017'], ['Nisha Verma', 'Lucknow', 'Uttar Pradesh', '226010'], ['Pooja Iyer', 'Chennai', 'Tamil Nadu', '600017'],
    ['Rhea Malhotra', 'Noida', 'Uttar Pradesh', '201301'], ['Divya Menon', 'Bengaluru', 'Karnataka', '560102'], ['Shruti Agarwal', 'Jaipur', 'Rajasthan', '302017'],
    ['Neha Gupta', 'New Delhi', 'Delhi', '110059'], ['Aarohi Singh', 'Mumbai', 'Maharashtra', '400076'], ['Zoya Khan', 'Bhopal', 'Madhya Pradesh', '462016'],
];
$customers = [];
foreach ($people as $i => [$name, $city, $state, $pin]) {
    $email = 'demo.' . strtolower(str_replace(' ', '.', $name)) . '@example.com';
    $id = db_val('SELECT id FROM customers WHERE email = ?', [$email]);
    if (!$id) {
        $id = db_insert('customers', ['name' => $name, 'email' => $email, 'phone' => '98' . str_pad((string) mt_rand(10000000, 99999999), 8, '0'), 'password_hash' => password_hash(random_token(8), PASSWORD_DEFAULT),
            'newsletter' => mt_rand(0, 1), 'whatsapp_optin' => mt_rand(0, 1), 'active' => 1, 'created_at' => date('Y-m-d H:i:s', time() - mt_rand(2, 60) * 86400)]);
    }
    $customers[] = ['id' => (int) $id, 'name' => $name, 'email' => $email, 'city' => $city, 'state' => $state, 'pin' => $pin, 'phone' => (string) db_val('SELECT phone FROM customers WHERE id = ?', [$id])];
}
$variants = db_all('SELECT v.id AS variant_id, v.size, v.color, v.sku, p.id AS product_id, p.name, p.price, p.gst_rate, p.hsn, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1');
$freeMin = Settings::float('free_shipping_min', 1999);
$count = 0;

for ($day = 44; $day >= 0; $day--) {
    $perDay = mt_rand(0, 3) + ($day < 14 ? mt_rand(0, 2) : 0) + (in_array(date('N', time() - $day * 86400), ['6', '7'], true) ? 1 : 0);
    for ($k = 0; $k < $perDay; $k++) {
        $c = $customers[mt_rand(0, count($customers) - 1)];
        $created = date('Y-m-d H:i:s', strtotime(date('Y-m-d', time() - $day * 86400)) + mt_rand(8, 23) * 3600 + mt_rand(0, 3599));
        if (strtotime($created) > time()) {
            $created = date('Y-m-d H:i:s', time() - mt_rand(600, 7200));
        }
        $lines = [];
        $subtotal = 0.0;
        for ($n = mt_rand(1, 3); $n > 0; $n--) {
            $v = $variants[mt_rand(0, count($variants) - 1)];
            $qty = mt_rand(1, 10) > 8 ? 2 : 1;
            $lines[] = $v + ['qty' => $qty];
            $subtotal += (float) $v['price'] * $qty;
        }
        $cod = mt_rand(1, 100) <= 32 && $subtotal <= 5000;
        $coupon = mt_rand(1, 100) <= 22 && $subtotal >= 999 ? 'IGNITE10' : null;
        $discount = $coupon ? min(500, round($subtotal * 0.10, 2)) : 0.0;
        $after = $subtotal - $discount;
        $shipping = (!$cod && $after >= $freeMin) ? 0.0 : Settings::float('shipping_fee', 79);
        $codFee = $cod ? Settings::float('cod_fee', 49) : 0.0;
        $roll = mt_rand(1, 100);
        $status = $day > 9 ? ($roll <= 82 ? 'delivered' : ($roll <= 90 ? 'cancelled' : ($roll <= 94 ? 'returned' : 'shipped')))
            : ($day > 3 ? ($roll <= 55 ? 'shipped' : ($roll <= 85 ? 'delivered' : ($roll <= 92 ? 'cancelled' : 'packed')))
            : ($roll <= 40 ? 'placed' : ($roll <= 70 ? 'confirmed' : ($roll <= 88 ? 'packed' : 'shipped'))));
        $payStatus = $cod ? ($status === 'delivered' ? 'paid' : 'cod') : 'paid';
        $gateway = $cod ? null : (mt_rand(1, 100) <= 70 ? 'cashfree' : 'razorpay');
        $shippedAt = in_array($status, ['shipped', 'delivered', 'returned'], true) ? date('Y-m-d H:i:s', strtotime($created) + mt_rand(20, 50) * 3600) : null;
        $deliveredAt = in_array($status, ['delivered', 'returned'], true) ? date('Y-m-d H:i:s', strtotime((string) $shippedAt) + mt_rand(48, 130) * 3600) : null;
        $ratio = $subtotal > 0 ? $after / $subtotal : 0;
        $tax = 0.0;
        foreach ($lines as &$l) {
            $taxable = (float) $l['price'] * $l['qty'] * $ratio;
            $l['tax'] = round($taxable - $taxable / (1 + (float) $l['gst_rate'] / 100), 2);
            $tax += $l['tax'];
        }
        unset($l);
        $orderNo = 'SI' . date('ymd', strtotime($created)) . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $orderId = db_insert('orders', [
            'order_no' => $orderNo, 'customer_id' => $c['id'], 'name' => $c['name'], 'email' => $c['email'], 'phone' => $c['phone'],
            'address1' => mt_rand(1, 240) . ', Demo Residency', 'city' => $c['city'], 'state' => $c['state'], 'pincode' => $c['pin'], 'country' => 'IN',
            'subtotal' => $subtotal, 'discount' => $discount, 'coupon_code' => $coupon, 'shipping_fee' => $shipping, 'cod_fee' => $codFee, 'tax' => round($tax, 2),
            'total' => round($after + $shipping + $codFee, 2), 'payment_method' => $cod ? 'cod' : 'online', 'payment_gateway' => $gateway, 'payment_status' => $payStatus,
            'gateway_payment_id' => $gateway ? 'demo_' . random_token(6) : null, 'paid_at' => $payStatus === 'paid' ? ($cod ? $deliveredAt : $created) : null,
            'status' => $status, 'courier' => $shippedAt ? ['Delhivery', 'Blue Dart', 'DTDC', 'Xpressbees'][mt_rand(0, 3)] : null,
            'tracking_no' => $shippedAt ? (string) mt_rand(1000000000, 2147483647) : null, 'shipped_at' => $shippedAt, 'delivered_at' => $deliveredAt,
            'cancelled_at' => $status === 'cancelled' ? date('Y-m-d H:i:s', strtotime($created) + 7200) : null, 'cancel_reason' => $status === 'cancelled' ? 'customer: Ordered by mistake' : null,
            'admin_note' => 'DEMO DATA', 'invoice_no' => 'DEMO/' . str_pad((string) (++$count), 5, '0', STR_PAD_LEFT), 'place_of_supply' => $c['state'],
            'whatsapp_optin' => 1, 'created_at' => $created, 'updated_at' => $deliveredAt ?: ($shippedAt ?: $created),
        ]);
        foreach ($lines as $l) {
            db_insert('order_items', ['order_id' => $orderId, 'product_id' => $l['product_id'], 'variant_id' => $l['variant_id'], 'name' => $l['name'], 'sku' => $l['sku'], 'size' => $l['size'], 'color' => $l['color'],
                'image' => $l['image'], 'qty' => $l['qty'], 'price' => $l['price'], 'gst_rate' => $l['gst_rate'], 'hsn' => $l['hsn'], 'tax' => $l['tax'], 'total' => (float) $l['price'] * $l['qty']]);
        }
    }
}
// A few abandoned carts and enquiries
foreach (array_slice($customers, 0, 5) as $i => $c) {
    $v = $variants[mt_rand(0, count($variants) - 1)];
    db_insert('carts', ['token' => random_token(16), 'customer_id' => $c['id'], 'email' => $c['email'], 'phone' => $c['phone'], 'name' => $c['name'],
        'items' => json_encode([['product_id' => (int) $v['product_id'], 'variant_id' => (int) $v['variant_id'], 'qty' => 1]]), 'item_count' => 1, 'subtotal' => $v['price'],
        'status' => 'abandoned', 'abandoned_at' => date('Y-m-d H:i:s', time() - ($i + 1) * 5400), 'created_at' => date('Y-m-d H:i:s', time() - ($i + 2) * 5400), 'updated_at' => date('Y-m-d H:i:s', time() - ($i + 1) * 5400)]);
}
foreach ([['Can I exchange M for L?', 'I ordered the yoga dress in M but it is a little snug. Can I exchange it for an L?'], ['Do you ship to Leh?', 'Hi, do you deliver to Leh, Ladakh? How many days does it take?'], ['Bulk order for a studio', 'We run a pilates studio in Pune and want 25 sets with our logo. Do you do bulk pricing?']] as $i => [$subject, $msg]) {
    $c = $customers[$i + 5];
    db_insert('contact_messages', ['name' => $c['name'], 'email' => $c['email'], 'phone' => $c['phone'], 'subject' => $subject, 'message' => $msg, 'status' => 'new', 'created_at' => date('Y-m-d H:i:s', time() - ($i + 1) * 9000)]);
}
echo "Added $count demo orders, " . count($customers) . " demo customers, 5 abandoned carts and 3 enquiries. Remove with: php database/demo_data.php --purge\n";
