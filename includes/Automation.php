<?php
declare(strict_types=1);

require_once __DIR__ . '/integrations/Snapkio.php';

/**
 * Event-driven email + WhatsApp flows.
 *
 *   Automation::trigger('order_confirmed', ['order' => $row]);
 *   Automation::runDue();   // cron: delivers delayed jobs
 *
 * Events: customer_registered, order_confirmed, order_shipped, order_delivered, order_cancelled,
 *         payment_pending, cart_abandoned, customer_inactive
 * Every flow is a row in `automations` and is editable in Admin → Automations.
 */
final class Automation
{
    public const EVENTS = [
        'customer_registered' => 'Customer creates an account',
        'order_confirmed'     => 'Order confirmed (paid online or COD placed)',
        'payment_pending'     => 'Online order created but not yet paid',
        'order_shipped'       => 'Order marked shipped',
        'order_delivered'     => 'Order marked delivered',
        'order_cancelled'     => 'Order cancelled',
        'cart_abandoned'      => 'Cart left idle with a known email/phone',
        'customer_inactive'   => 'No order for 60 days',
    ];

    /** Events that are marketing (need opt-in for WhatsApp) rather than transactional. */
    private const MARKETING = ['cart_abandoned', 'customer_inactive'];

    public static function trigger(string $event, array $ctx): void
    {
        try {
            $rows = db_all('SELECT * FROM automations WHERE trigger_event = ? AND enabled = 1 ORDER BY sort, id', [$event]);
        } catch (Throwable) {
            return;
        }
        foreach ($rows as $a) {
            $order = $ctx['order'] ?? null;
            $customer = $ctx['customer'] ?? null;
            $cart = $ctx['cart'] ?? null;
            $email = $order['email'] ?? $customer['email'] ?? $cart['email'] ?? null;
            // WhatsApp messages go to the WhatsApp number when the shopper gave a separate one
            $phone = ($a['channel'] === 'whatsapp' ? ($order['whatsapp'] ?? null) ?: (($customer['whatsapp_country'] ?? 'IN') === 'IN' ? ($customer['whatsapp'] ?? null) : null) : null)
                ?: ($order['phone'] ?? $customer['phone'] ?? $cart['phone'] ?? null);
            if ($a['channel'] === 'email' && !$email) {
                continue;
            }
            if ($a['channel'] === 'whatsapp' && !$phone) {
                continue;
            }
            $jobId = db_insert('automation_jobs', [
                'automation_id' => $a['id'], 'order_id' => $order['id'] ?? null, 'customer_id' => $customer['id'] ?? ($order['customer_id'] ?? ($cart['customer_id'] ?? null)),
                'cart_id' => $cart['id'] ?? null, 'to_email' => $email, 'to_phone' => $phone,
                'context' => json_encode(['event' => $event, 'extra' => $ctx['extra'] ?? []], JSON_UNESCAPED_UNICODE),
                'run_at' => date('Y-m-d H:i:s', time() + (int) $a['delay_minutes'] * 60), 'status' => 'pending', 'created_at' => now(),
            ]);
            if ((int) $a['delay_minutes'] === 0) {
                self::runJob(db_row('SELECT j.*, a.`key`, a.trigger_event, a.channel, a.subject, a.body_html, a.wa_template, a.wa_language, a.wa_params, a.enabled FROM automation_jobs j JOIN automations a ON a.id = j.automation_id WHERE j.id = ?', [$jobId]));
            }
        }
    }

    /** Run delayed jobs that are due. Returns [done, skipped, failed]. */
    public static function runDue(int $limit = 60): array
    {
        $stats = [0, 0, 0];
        $jobs = db_all("SELECT j.*, a.`key`, a.trigger_event, a.channel, a.subject, a.body_html, a.wa_template, a.wa_language, a.wa_params, a.enabled FROM automation_jobs j JOIN automations a ON a.id = j.automation_id WHERE j.status = 'pending' AND j.run_at <= NOW() ORDER BY j.id LIMIT " . (int) $limit);
        foreach ($jobs as $job) {
            $r = self::runJob($job);
            $stats[$r === 'done' ? 0 : ($r === 'skipped' ? 1 : 2)]++;
        }
        return $stats;
    }

    public static function runJob(array $job): string
    {
        $finish = function (string $status, string $result) use ($job): string {
            dbq('UPDATE automation_jobs SET status = ?, result = ?, done_at = NOW() WHERE id = ?', [$status, mb_substr($result, 0, 490), $job['id']]);
            return $status;
        };
        try {
            if (!(int) $job['enabled']) {
                return $finish('skipped', 'Automation disabled.');
            }
            $order = $job['order_id'] ? db_row('SELECT * FROM orders WHERE id = ?', [$job['order_id']]) : null;
            $customer = $job['customer_id'] ? db_row('SELECT * FROM customers WHERE id = ?', [$job['customer_id']]) : null;
            $cart = $job['cart_id'] ? db_row('SELECT * FROM carts WHERE id = ?', [$job['cart_id']]) : null;
            $event = $job['trigger_event'];

            // Re-check that the reason for the message still holds
            if ($event === 'cart_abandoned' && (!$cart || $cart['status'] !== 'abandoned')) {
                return $finish('skipped', 'Cart was recovered or converted.');
            }
            if ($event === 'payment_pending' && (!$order || $order['payment_status'] === 'paid' || $order['status'] !== 'placed')) {
                return $finish('skipped', 'Order already paid or closed.');
            }
            if (in_array($event, ['order_delivered', 'order_shipped'], true) && $order && in_array($order['status'], ['cancelled', 'returned'], true)) {
                return $finish('skipped', 'Order was cancelled or returned.');
            }
            if ($event === 'customer_inactive' && $customer && db_val('SELECT COUNT(*) FROM orders WHERE customer_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 55 DAY)', [$customer['id']])) {
                return $finish('skipped', 'Customer ordered recently.');
            }

            $vars = self::vars($order, $customer, $cart);
            if ($job['channel'] === 'email') {
                $to = $job['to_email'];
                if (!$to) {
                    return $finish('skipped', 'No email address.');
                }
                $marketing = in_array($event, self::MARKETING, true);
                if ($marketing && Mailer::isUnsubscribed($to)) {
                    return $finish('skipped', 'Recipient unsubscribed from marketing email.');
                }
                $subject = self::render((string) $job['subject'], $vars, false);
                $html = Mailer::layout($subject, self::render((string) $job['body_html'], $vars, true) . ($marketing ? Mailer::unsubscribeFooter($to) : ''), (string) $job['key']);
                Mailer::queue($to, $subject, $html, $vars['name_raw'] ?: null, 'automation:' . $job['key'], ['job' => (int) $job['id']]);
                dbq('UPDATE automations SET sent_count = sent_count + 1 WHERE id = ?', [$job['automation_id']]);
                return $finish('done', 'Email queued to ' . $to);
            }

            // WhatsApp
            if (!Snapkio::enabled()) {
                return $finish('skipped', 'Snapkio WhatsApp is not connected.');
            }
            if (!$job['wa_template']) {
                return $finish('skipped', 'No WhatsApp template set.');
            }
            $optIn = (int) ($order['whatsapp_optin'] ?? 0) === 1 || (int) ($customer['whatsapp_optin'] ?? 0) === 1;
            if (in_array($event, self::MARKETING, true) && !((int) ($customer['whatsapp_optin'] ?? 0) === 1)) {
                return $finish('skipped', 'Customer has not opted in to WhatsApp marketing.');
            }
            if (!in_array($event, self::MARKETING, true) && $order && !$optIn) {
                return $finish('skipped', 'Customer declined WhatsApp updates.');
            }
            $params = [];
            foreach (array_filter(array_map('trim', explode(',', (string) $job['wa_params']))) as $p) {
                $params[] = self::render($p, $vars, false);
            }
            Snapkio::queue((string) $job['to_phone'], (string) $job['wa_template'], $params, 'automation:' . $job['key']);
            dbq('UPDATE automations SET sent_count = sent_count + 1 WHERE id = ?', [$job['automation_id']]);
            return $finish('done', 'WhatsApp queued to ' . $job['to_phone']);
        } catch (Throwable $e) {
            return $finish('failed', $e->getMessage());
        }
    }

    /** Token values for templates. HTML-valued tokens are only used in email bodies. */
    public static function vars(?array $order, ?array $customer, ?array $cart): array
    {
        $url = rtrim((string) cfg('app.url'), '/');
        $name = $order['name'] ?? $customer['name'] ?? $cart['name'] ?? 'there';
        $v = [
            'name_raw'   => $order['name'] ?? $customer['name'] ?? $cart['name'] ?? '',
            'name'       => $name,
            'first_name' => explode(' ', trim($name))[0],
            'store_name' => (string) Settings::get('store_name', 'SHE IGNITES'),
            'shop_url'   => $url . '/shop',
            'site_url'   => $url,
            'coupon_code'=> (string) Settings::get('recovery_coupon', 'IGNITE10'),
            'support_email' => (string) Settings::get('store_email', ''),
            'support_whatsapp' => (string) Settings::get('store_whatsapp', ''),
        ];
        if ($order) {
            $q = '?order=' . urlencode($order['order_no']) . '&email=' . urlencode($order['email']);
            $v += [
                'order_no'     => $order['order_no'],
                'total'        => money($order['total']),
                'payment_method' => $order['payment_method'] === 'cod' ? 'Cash on Delivery' : 'Prepaid',
                'track_url'    => $url . '/track' . $q,
                'pay_url'      => $url . '/order/' . $order['order_no'] . '?email=' . urlencode($order['email']),
                'invoice_url'  => $url . '/api/orders/' . $order['order_no'] . '/invoice?email=' . urlencode($order['email']),
                'review_url'   => $url . '/track' . $q . '&review=1',
                'courier'      => (string) $order['courier'],
                'tracking_no'  => (string) $order['tracking_no'],
                'tracking_url' => (string) ($order['tracking_url'] ?: $url . '/track' . $q),
                'city'         => $order['city'],
                'order_summary'=> self::orderSummaryHtml($order),
                'delivery_days'=> (string) Settings::get('delivery_days', '3–7'),
            ];
        }
        if ($cart) {
            $v += [
                'cart_url'   => $url . '/cart?restore=' . $cart['token'],
                'cart_total' => money($cart['subtotal']),
                'cart_items' => self::cartItemsHtml($cart),
                'cart_count' => (string) $cart['item_count'],
            ];
        }
        return $v;
    }

    public static function render(string $tpl, array $vars, bool $html): string
    {
        $htmlTokens = ['order_summary', 'cart_items'];
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($vars, $html, $htmlTokens) {
            $k = $m[1];
            if (!array_key_exists($k, $vars)) {
                return '';
            }
            if (in_array($k, $htmlTokens, true)) {
                return $html ? (string) $vars[$k] : '';
            }
            return $html ? e((string) $vars[$k]) : (string) $vars[$k];
        }, $tpl);
    }

    public static function button(string $href, string $label): string
    {
        return '<p style="margin:22px 0"><a href="' . $href . '" style="background:#ca2329;color:#ffffff;text-decoration:none;padding:13px 26px;border-radius:999px;display:inline-block;font-size:14px;font-weight:600">' . $label . '</a></p>';
    }

    private static function orderSummaryHtml(array $o): string
    {
        $rows = '';
        foreach (db_all('SELECT * FROM order_items WHERE order_id = ?', [$o['id']]) as $it) {
            $rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid #f0e8e3">' . e($it['name'])
                . '<div style="font-size:12px;color:#9b8b85">' . e(trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? ''))) . ' × ' . (int) $it['qty'] . '</div></td>'
                . '<td align="right" style="padding:8px 0;border-bottom:1px solid #f0e8e3">' . money($it['total']) . '</td></tr>';
        }
        return '<table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:14px 0">' . $rows
            . '<tr><td style="padding:8px 0;color:#6b5f5a">Subtotal</td><td align="right">' . money($o['subtotal']) . '</td></tr>'
            . ((float) $o['discount'] > 0 ? '<tr><td style="padding:4px 0;color:#6b5f5a">Discount' . ($o['coupon_code'] ? ' (' . e($o['coupon_code']) . ')' : '') . '</td><td align="right">-' . money($o['discount']) . '</td></tr>' : '')
            . '<tr><td style="padding:4px 0;color:#6b5f5a">Shipping</td><td align="right">' . ((float) $o['shipping_fee'] > 0 ? money($o['shipping_fee']) : 'Free') . '</td></tr>'
            . ((float) $o['cod_fee'] > 0 ? '<tr><td style="padding:4px 0;color:#6b5f5a">COD fee</td><td align="right">' . money($o['cod_fee']) . '</td></tr>' : '')
            . ((float) ($o['express_fee'] ?? 0) > 0 ? '<tr><td style="padding:4px 0;color:#6b5f5a">Express delivery</td><td align="right">' . money($o['express_fee']) . '</td></tr>' : '')
            . ((float) ($o['handling_fee'] ?? 0) > 0 ? '<tr><td style="padding:4px 0;color:#6b5f5a">Special handling</td><td align="right">' . money($o['handling_fee']) . '</td></tr>' : '')
            . '<tr><td style="padding:10px 0;font-weight:700;font-size:16px">Total</td><td align="right" style="font-weight:700;font-size:16px">' . money($o['total']) . '</td></tr>'
            . '<tr><td colspan="2" style="font-size:12px;color:#9b8b85">Includes GST ' . money($o['tax']) . ' · ' . ($o['payment_method'] === 'cod' ? 'Cash on delivery' : 'Paid online') . '</td></tr></table>'
            . '<p style="margin:14px 0 4px;font-weight:600">Delivering to</p><p style="margin:0;color:#6b5f5a">' . e($o['name']) . '<br>' . e($o['address1']) . ($o['address2'] ? '<br>' . e($o['address2']) : '')
            . '<br>' . e($o['city']) . ', ' . e($o['state']) . ' – ' . e($o['pincode']) . '<br>' . e($o['phone']) . '</p>';
    }

    private static function cartItemsHtml(array $cart): string
    {
        $items = json_decode((string) $cart['items'], true) ?: [];
        $rows = '';
        foreach ($items as $line) {
            $p = db_row('SELECT p.name, p.price, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image FROM products p WHERE p.id = ?', [(int) ($line['product_id'] ?? 0)]);
            if (!$p) {
                continue;
            }
            $v = !empty($line['variant_id']) ? db_row('SELECT size, color FROM product_variants WHERE id = ?', [(int) $line['variant_id']]) : null;
            $img = $p['image'] && !str_ends_with($p['image'], '.svg') ? '<img src="' . e(rtrim((string) cfg('app.url'), '/') . '/uploads/' . $p['image']) . '" width="56" style="border-radius:8px;display:block">' : '';
            $rows .= '<tr><td width="66" style="padding:8px 0">' . $img . '</td><td style="padding:8px 0">' . e($p['name']) . '<div style="font-size:12px;color:#9b8b85">' . e(trim(($v['size'] ?? '') . ' ' . ($v['color'] ?? ''))) . ' × ' . (int) ($line['qty'] ?? 1) . '</div></td><td align="right">' . money((float) $p['price'] * (int) ($line['qty'] ?? 1)) . '</td></tr>';
        }
        return '<table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:14px 0">' . $rows . '</table>';
    }

    /** Default flows. Safe to call repeatedly (existing keys are left untouched). */
    public static function seedDefaults(): void
    {
        $btn = fn(string $token, string $label) => self::button('{{' . $token . '}}', $label);
        $flows = [
            ['welcome_email', 'Welcome email', 'Sent when a customer creates an account.', 'customer_registered', 'email', 1, 0,
                'Welcome to SHE IGNITES, {{first_name}}',
                '<h2 style="margin:0 0 8px">Welcome, {{first_name}}.</h2><p>You are now part of the movement. Here is 10% off your first order — use code <strong>{{coupon_code}}</strong> at checkout.</p>' . $btn('shop_url', 'Shop new arrivals') . '<p style="color:#9b8b85;font-size:13px">Free shipping on prepaid orders above ₹1,999 · 7-day easy exchange.</p>', null, null],
            ['order_confirmation_email', 'Order confirmation email', 'Receipt with items, totals and delivery address.', 'order_confirmed', 'email', 1, 0,
                'Order {{order_no}} confirmed — SHE IGNITES',
                '<h2 style="margin:0 0 6px">Thank you, {{first_name}}!</h2><p style="color:#6b5f5a">Your order <strong>{{order_no}}</strong> is confirmed ({{payment_method}}).</p>{{order_summary}}' . $btn('track_url', 'Track your order') . '<p style="font-size:13px;color:#9b8b85">Orders are processed in 1–2 business days and delivered in {{delivery_days}} business days after dispatch.</p>', null, null],
            ['order_confirmation_wa', 'Order confirmation on WhatsApp', 'Template body: Hi {{1}}, your order {{2}} of {{3}} is confirmed.', 'order_confirmed', 'whatsapp', 0, 0, null, null, 'order_confirmation', '{{first_name}},{{order_no}},{{total}}'],
            ['payment_reminder_email', 'Complete your payment', 'Nudges online orders that were not paid.', 'payment_pending', 'email', 1, 30,
                'Your SHE IGNITES order {{order_no}} is waiting',
                '<h2 style="margin:0 0 6px">Almost there, {{first_name}}</h2><p>We are holding your items, but your payment of <strong>{{total}}</strong> did not complete. Finish checkout in one tap — your pieces are reserved for 2 hours.</p>' . $btn('pay_url', 'Complete payment'), null, null],
            ['order_shipped_email', 'Shipping notification email', 'Courier and tracking details.', 'order_shipped', 'email', 1, 0,
                'Your order {{order_no}} is on its way',
                '<h2 style="margin:0 0 6px">It is on its way, {{first_name}}</h2><p>Order <strong>{{order_no}}</strong> has been dispatched.</p><p>Courier: <strong>{{courier}}</strong><br>Tracking ID: <strong>{{tracking_no}}</strong></p>' . $btn('tracking_url', 'Track shipment') . '<p style="font-size:13px;color:#9b8b85">Tracking updates come from the courier and can take a few hours to refresh.</p>', null, null],
            ['order_shipped_wa', 'Shipping update on WhatsApp', 'Template body: Hi {{1}}, order {{2}} shipped via {{3}}. Tracking: {{4}}', 'order_shipped', 'whatsapp', 0, 0, null, null, 'order_shipped', '{{first_name}},{{order_no}},{{courier}},{{tracking_no}}'],
            ['order_delivered_email', 'Delivered — thank you', 'Sent when the order is delivered.', 'order_delivered', 'email', 1, 0,
                'Delivered: order {{order_no}}',
                '<h2 style="margin:0 0 6px">Delivered. Go move, {{first_name}}.</h2><p>Your order <strong>{{order_no}}</strong> has arrived. If anything is not right, reply to this email within 7 days and we will sort it out.</p>' . $btn('invoice_url', 'Download GST invoice'), null, null],
            ['review_request_email', 'Review request', 'Asks for a product review a few days after delivery.', 'order_delivered', 'email', 1, 5 * 1440,
                'How is your SHE IGNITES fit, {{first_name}}?',
                '<h2 style="margin:0 0 6px">Tell us how it fits</h2><p>You have had a few days with your order <strong>{{order_no}}</strong>. A 30-second review helps other women choose the right size.</p>' . $btn('review_url', 'Write a review'), null, null],
            ['order_cancelled_email', 'Order cancelled', 'Confirms a cancellation and refund timeline.', 'order_cancelled', 'email', 1, 0,
                'Order {{order_no}} cancelled',
                '<h2 style="margin:0 0 6px">Order {{order_no}} cancelled</h2><p>Hi {{first_name}}, your order has been cancelled. If you paid online, the refund of {{total}} is initiated to the original payment method within 5–7 business days.</p>' . $btn('shop_url', 'Continue shopping'), null, null],
            ['abandoned_cart_email_1', 'Abandoned cart — reminder', 'First reminder one hour after the cart goes idle.', 'cart_abandoned', 'email', 1, 60,
                'You left something behind, {{first_name}}',
                '<h2 style="margin:0 0 6px">Still thinking it over?</h2><p>Your bag is saved and your sizes are still in stock.</p>{{cart_items}}' . $btn('cart_url', 'Return to your bag'), null, null],
            ['abandoned_cart_email_2', 'Abandoned cart — offer', 'Second reminder after 24 hours with a coupon.', 'cart_abandoned', 'email', 1, 1440,
                '10% off the pieces in your bag',
                '<h2 style="margin:0 0 6px">A little push, {{first_name}}</h2><p>Use code <strong>{{coupon_code}}</strong> for 10% off the pieces waiting in your bag. Popular sizes sell out fast.</p>{{cart_items}}' . $btn('cart_url', 'Checkout with 10% off'), null, null],
            ['abandoned_cart_wa', 'Abandoned cart on WhatsApp', 'Template body: Hi {{1}}, your bag is waiting. Complete your order: {{2}}', 'cart_abandoned', 'whatsapp', 0, 180, null, null, 'abandoned_cart', '{{first_name}},{{cart_url}}'],
            ['winback_email', 'Win-back', 'Sent to customers with no order for 60 days.', 'customer_inactive', 'email', 0, 0,
                'We have new drops for you, {{first_name}}',
                '<h2 style="margin:0 0 6px">It has been a while</h2><p>New colours and co-ord sets have landed since your last order. Here is <strong>{{coupon_code}}</strong> for 10% off.</p>' . $btn('shop_url', 'See what is new'), null, null],
        ];
        foreach ($flows as $i => [$key, $name, $desc, $event, $channel, $enabled, $delay, $subject, $body, $tpl, $params]) {
            if (db_val('SELECT id FROM automations WHERE `key` = ?', [$key])) {
                continue;
            }
            db_insert('automations', [
                'key' => $key, 'name' => $name, 'description' => $desc, 'trigger_event' => $event, 'channel' => $channel,
                'enabled' => $enabled, 'delay_minutes' => $delay, 'subject' => $subject, 'body_html' => $body,
                'wa_template' => $tpl, 'wa_language' => 'en', 'wa_params' => $params, 'sort' => $i, 'updated_at' => now(),
            ]);
        }
    }
}
