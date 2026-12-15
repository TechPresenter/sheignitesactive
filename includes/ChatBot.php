<?php
declare(strict_types=1);

require_once __DIR__ . '/integrations/Http.php';

/**
 * Store assistant powered by the OpenAI Chat Completions API with function calling.
 * The model can search the live catalogue, read product details, look up an order,
 * read store policies, list coupons and hand off to a human — so answers come from real data.
 */
final class ChatBot
{
    private const MAX_TOOL_ROUNDS = 4;

    /** The chat widget is on. Without an OpenAI key the built-in assistant answers. */
    public static function enabled(): bool
    {
        return Settings::bool('chat_enabled');
    }

    /** True when replies come from OpenAI (a key is saved). */
    public static function aiEnabled(): bool
    {
        return self::enabled() && (string) Settings::get('openai_api_key', '') !== '';
    }

    public static function session(bool $create = true): ?array
    {
        $token = $_SESSION['chat_token'] ?? null;
        $row = $token ? db_row('SELECT * FROM chat_sessions WHERE token = ?', [$token]) : null;
        if (!$row && $create) {
            $token = random_token(16);
            $_SESSION['chat_token'] = $token;
            $id = db_insert('chat_sessions', ['token' => $token, 'customer_id' => $_SESSION['customer_id'] ?? null, 'ip' => client_ip(), 'created_at' => now(), 'last_at' => now()]);
            $row = db_row('SELECT * FROM chat_sessions WHERE id = ?', [$id]);
        }
        return $row;
    }

    public static function history(int $sessionId, int $limit = 40): array
    {
        $rows = db_all('SELECT id, role, content, products, feedback, created_at FROM chat_messages WHERE session_id = ? ORDER BY id DESC LIMIT ' . $limit, [$sessionId]);
        return array_map(fn($r) => ['id' => (int) $r['id'], 'role' => $r['role'], 'content' => $r['content'], 'products' => $r['products'] ? json_decode($r['products'], true) : [], 'feedback' => $r['feedback'] !== null ? (int) $r['feedback'] : null, 'at' => $r['created_at']], array_reverse($rows));
    }

    /** @return array{reply:string, products:array} */
    public static function reply(string $userMessage, string $page = ''): array
    {
        $session = self::session();
        $sid = (int) $session['id'];
        if ($page !== '' && empty($session['page'])) {
            db_update('chat_sessions', ['page' => mb_substr($page, 0, 190)], 'id = ?', [$sid]);
        }
        $history = self::history($sid, 14);
        db_insert('chat_messages', ['session_id' => $sid, 'role' => 'user', 'content' => $userMessage, 'created_at' => now()]);

        $products = [];
        $tokens = 0;
        $reply = '';
        if (self::aiEnabled()) {
            try {
                [$reply, $tokens] = self::aiReply($userMessage, $history, $products);
            } catch (Throwable $e) {
                error_log('[chat] OpenAI failed, using the built-in assistant: ' . $e->getMessage());
                $products = [];
                $reply = '';
            }
        }
        $builtIn = $reply === '';
        if ($builtIn) {
            $reply = self::basicReply($userMessage, $products);
        }

        // Show cards for the products the reply mentions; the built-in assistant shows what it found
        $shown = array_values(array_filter($products, fn($p) => stripos($reply, $p['name']) !== false || stripos($reply, $p['slug']) !== false));
        if (!$shown) {
            $shown = array_slice(array_values($products), 0, 4);
        }
        $shown = array_slice($shown, 0, 4);
        $id = db_insert('chat_messages', ['session_id' => $sid, 'role' => 'assistant', 'content' => $reply, 'products' => $shown ? json_encode($shown, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'intent' => self::intentOf($userMessage, $reply), 'source' => $builtIn ? 'builtin' : 'ai', 'created_at' => now()]);
        dbq('UPDATE chat_sessions SET messages = messages + 2, tokens_used = tokens_used + ?, last_at = NOW(), customer_id = COALESCE(customer_id, ?) WHERE id = ?', [$tokens, $_SESSION['customer_id'] ?? null, $sid]);
        return ['id' => $id, 'reply' => $reply, 'products' => $shown];
    }

    /** @return array{0:string,1:int} reply text and tokens used */
    private static function aiReply(string $userMessage, array $history, array &$products): array
    {
        $messages = [['role' => 'system', 'content' => self::systemPrompt()]];
        foreach ($history as $h) {
            $messages[] = ['role' => $h['role'], 'content' => $h['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];
        $tokens = 0;
        $reply = '';
        for ($round = 0; $round <= self::MAX_TOOL_ROUNDS; $round++) {
            $payload = [
                'model' => (string) Settings::get('openai_model', 'gpt-4o-mini'),
                'messages' => $messages,
                'max_completion_tokens' => 700,
            ];
            if ($round < self::MAX_TOOL_ROUNDS) {
                $payload['tools'] = self::tools();
                $payload['tool_choice'] = 'auto';
            }
            $base = rtrim((string) Settings::get('openai_base_url', 'https://api.openai.com/v1'), '/');
            $res = Http::request('POST', $base . '/chat/completions', ['Authorization: Bearer ' . Settings::get('openai_api_key')], $payload, 45);
            if ($res['status'] !== 200) {
                throw new RuntimeException('OpenAI: ' . ($res['data']['error']['message'] ?? 'HTTP ' . $res['status']));
            }
            $tokens += (int) ($res['data']['usage']['total_tokens'] ?? 0);
            $msg = $res['data']['choices'][0]['message'] ?? [];
            $calls = $msg['tool_calls'] ?? [];
            if (!$calls) {
                $reply = trim((string) ($msg['content'] ?? ''));
                break;
            }
            $messages[] = ['role' => 'assistant', 'content' => $msg['content'] ?? null, 'tool_calls' => $calls];
            foreach ($calls as $call) {
                $args = json_decode((string) ($call['function']['arguments'] ?? '{}'), true) ?: [];
                $result = self::runTool((string) ($call['function']['name'] ?? ''), $args, $products);
                $messages[] = ['role' => 'tool', 'tool_call_id' => $call['id'], 'content' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
            }
        }
        return [$reply, $tokens];
    }

    /**
     * Built-in assistant: no external service. Understands the common shopper questions
     * (order status, shipping, returns, COD, sizing, offers, product search) in English and Hinglish
     * and answers from live store data with the same tools the AI uses.
     */
    private static function basicReply(string $message, array &$products): string
    {
        $m = ' ' . mb_strtolower(trim($message)) . ' ';
        $url = rtrim((string) cfg('app.url'), '/');
        $ctx = $_SESSION['chat_ctx'] ?? [];
        $has = function (array $words) use ($m): bool {
            foreach ($words as $w) {
                if (str_contains($m, $w)) {
                    return true;
                }
            }
            return false;
        };
        $save = function (array $c): void {
            $_SESSION['chat_ctx'] = $c;
        };
        $returnDays = (string) Settings::get('return_window_days', '7');
        $freeMin = money(Settings::float('free_shipping_min', 1999));

        /* ---- Custom answers written by the store owner (Admin → AI assistant → Knowledge) ---- */
        $faq = self::matchFaq($m);
        if ($faq) {
            self::$faqHit = true;
            return $faq;
        }

        /* ---- Order status ---- */
        if (preg_match('/\bSI\d{6}[A-Z0-9]{5}\b/i', $message, $om)) {
            $ctx['order_no'] = strtoupper($om[0]);
        }
        $contact = '';
        if (preg_match('/[^\s@<>]+@[^\s@<>]+\.[a-z]{2,}/i', $message, $em)) {
            $contact = $em[0];
        } elseif (preg_match('/(?<!\d)[6-9]\d{9}(?!\d)/', preg_replace('/[\s\-+]/', '', $message), $ph)) {
            $contact = $ph[0];
        }
        $orderWords = $has([' order', 'track', 'parcel', 'shipment', 'courier', 'kahan', 'kaha ', 'kab aayega', 'kab ayega', 'deliver hua', 'status']);
        if (!empty($ctx['order_no']) && (isset($om) || $contact !== '' || $orderWords)) {
            $res = self::toolOrder($ctx['order_no'], $contact);
            if (isset($res['error'])) {
                if (str_contains($res['error'], 'Verification')) {
                    $save($ctx);
                    return "I found order **{$ctx['order_no']}**. To show its status, please send the email or mobile number used on the order.";
                }
                $save([]);
                return "I could not find an order with that number. Order numbers look like SI261214ABCDE — please check it and send it again, or track it at $url/track";
            }
            $save([]);
            $lines = ["Order **{$res['order_no']}** is **" . ucfirst($res['status']) . '** (' . str_replace(' / ', ', payment ', $res['payment']) . ').'];
            if ($res['courier'] && $res['tracking_no']) {
                $lines[] = "Courier: {$res['courier']} · Tracking ID {$res['tracking_no']}" . ($res['courier_status'] ? " · {$res['courier_status']}" : '');
            } elseif (in_array($res['status'], ['placed', 'confirmed', 'packed'], true)) {
                $lines[] = 'It is being prepared. Orders are dispatched in ' . Settings::get('processing_days', '1–2') . ' business days and you will get tracking details by email.';
            }
            if ($res['delivered_on']) {
                $lines[] = 'Delivered on ' . date('j M Y', strtotime($res['delivered_on'])) . ". Exchanges are open for $returnDays days from delivery.";
            }
            $lines[] = 'Total ' . money($res['total']) . ' · going to ' . $res['deliver_to'] . '.';
            $lines[] = 'Full details: ' . $res['track_page'];
            return implode("\n", $lines);
        }
        if ($orderWords && !$has(['policy', 'how to', 'kaise'])) {
            return "Sure — please send your **order number** (it looks like SI261214ABCDE) and the **email or mobile number** used on the order. You can also track it yourself at $url/track";
        }

        /* ---- Human help ---- */
        if ($has(['human', 'agent', 'call me', 'complaint', 'support', 'customer care', 'talk to', 'baat karni', 'problem', 'issue', 'damaged', 'defective', 'wrong item', 'galat'])) {
            $ways = [];
            if (Settings::get('store_whatsapp')) { $ways[] = 'WhatsApp ' . Settings::get('store_whatsapp'); }
            if (Settings::get('store_phone')) { $ways[] = 'call ' . Settings::get('store_phone') . ' (' . Settings::get('support_hours', 'Mon–Sat, 10 AM to 7 PM') . ')'; }
            if (Settings::get('store_email')) { $ways[] = 'email ' . Settings::get('store_email'); }
            $ways[] = "the contact form at $url/contact";
            return "I am sorry about the trouble. Our team will sort it out — reach us on " . implode(', or ', $ways) . ". Please keep your order number and a photo of the item handy; we reply within one business day.";
        }

        /* ---- Policies and FAQs ---- */
        if ($has(['return', 'exchange', 'refund', 'wapas', 'badal', 'replace'])) {
            return "**Returns & exchange**\n• Request within **$returnDays days** of delivery.\n• Items must be unused, unwashed and have their tags.\n• Wrong or damaged item? Send a photo and we arrange a replacement or refund.\n• Refunds are started within 5–7 business days after we receive and check the item.\nFull policy: $url/pages/return-exchange-refund-policy";
        }
        if ($has(['cancel'])) {
            return "You can cancel an order **before it is dispatched** from the order page or My account → Orders. If you paid online, the refund is started to the original payment method within 5–7 business days.\nDetails: $url/pages/cancellation-policy";
        }
        if ($has(['cod', 'cash on delivery', 'pay on delivery', 'payment', 'upi', 'card', 'emi', 'net banking'])) {
            $cod = Settings::bool('cod_enabled', true)
                ? 'Yes, **Cash on Delivery** is available (COD fee ' . money(Settings::float('cod_fee', 49)) . (Settings::float('cod_max_order') > 0 ? ', for orders up to ' . money(Settings::float('cod_max_order')) : '') . ').'
                : 'Cash on Delivery is not available right now.';
            return "$cod\nYou can also pay by **UPI, cards, net banking and wallets**. All prices include GST and you get a GST invoice with every order.";
        }
        if ($has(['shipping', 'delivery', 'deliver', 'dispatch', 'kitne din', 'kab tak', 'charges', 'pincode', 'pin code'])) {
            return "**Shipping**\n• Free on prepaid orders above **$freeMin**; otherwise " . money(Settings::float('shipping_fee', 79)) . ".\n• Dispatched in " . Settings::get('processing_days', '1–2') . ' business days, delivered in ' . Settings::get('delivery_days', '3–7') . " business days after dispatch.\n• We ship across India. Enter your PIN code on any product page to check delivery to your area.\nMore: $url/pages/shipping-delivery-policy";
        }
        if ($has(['size', 'fit', 'measurement', 'chart', 'naap', 'which size', 'kaun sa size'])) {
            $g = Design::sizeGuide();
            $out = '**Size guide (' . ($g['unit'] === 'cm' ? 'cm' : 'inches') . ')**';
            foreach ($g['rows'] as $r) {
                $out .= "\n• {$r['size']} — bust {$r['bust']}, waist {$r['waist']}, hip {$r['hip']}";
            }
            return $out . "\n" . implode(' ', array_slice($g['tips'], 0, 2)) . "\nFull guide: $url/size-guide";
        }
        if ($has(['coupon', 'offer', 'discount', 'promo', 'code', 'sale'])) {
            $rows = db_all('SELECT code, description FROM coupons WHERE active = 1 AND show_on_site = 1 AND (ends_at IS NULL OR ends_at > NOW()) LIMIT 4');
            if (!$rows) {
                return "There is no coupon running right now, but prepaid orders above $freeMin ship free. See what is on sale: $url/shop?sale=1";
            }
            $out = "**Offers right now**";
            foreach ($rows as $r) {
                $out .= "\n• **{$r['code']}** — {$r['description']}";
            }
            return $out . "\nApply the code in your bag. Styles on sale: $url/shop?sale=1";
        }
        if ($has(['fabric', 'material', 'squat', 'see through', 'transparent', 'wash', 'care'])) {
            return "Our pieces use 4-way-stretch nylon/polyamide blends with spandex — **squat-proof, sweat-wicking and quick-dry**, with flat-lock seams. Care: machine wash cold with like colours, no bleach, dry in shade. Each product page lists its exact fabric and care notes.";
        }

        /* ---- Product search ---- */
        $args = [];
        if (preg_match('/(?:under|below|upto|up to|less than|within|andar|tak)\s*(?:rs\.?|₹|inr)?\s*([\d,]{3,6})/u', $m, $pm) || preg_match('/(?:rs\.?|₹)\s*([\d,]{3,6})\s*(?:se kam|ke andar|tak)/u', $m, $pm)) {
            $args['max_price'] = (float) str_replace(',', '', $pm[1]);
        }
        if (preg_match('/\bsize\s*(xs|s|m|l|xl)\b|\b(xs|xl)\b/u', $m, $sm)) {
            $args['size'] = strtoupper($sm[1] ?: $sm[2]);
        }
        $catMap = ['legging' => 'leggings', 'tights' => 'leggings', 'pant' => 'leggings', 'bra' => 'sports-bras', 'tee' => 'tops-tees', 't-shirt' => 'tops-tees', 'tshirt' => 'tops-tees', 'top' => 'tops-tees', 'tank' => 'tops-tees',
            'short' => 'shorts', 'skirt' => 'skirts', 'skort' => 'skirts', 'dress' => 'dresses', 'jumpsuit' => 'jumpsuits', 'unitard' => 'jumpsuits', 'romper' => 'jumpsuits', 'jacket' => 'jackets', 'shrug' => 'jackets', 'co-ord' => 'sets', 'coord' => 'sets', ' set' => 'sets'];
        foreach ($catMap as $word => $slug) {
            if (str_contains($m, $word)) {
                $args['category'] = $slug;
                break;
            }
        }
        foreach (['black', 'navy', 'plum', 'sage', 'blush', 'cream', 'rose', 'lavender', 'olive', 'cocoa', 'wine', 'blue', 'pink', 'green'] as $col) {
            if (str_contains($m, ' ' . $col)) {
                $args['color'] = ['blue' => 'Blue', 'pink' => 'Blush', 'green' => 'Sage'][$col] ?? ucfirst($col);
                break;
            }
        }
        if ($has(['new', 'latest', 'naya'])) { $args['sort'] = 'new'; }
        if ($has(['cheap', 'sasta', 'lowest', 'budget'])) { $args['sort'] = 'price_asc'; }
        if ($has(['sale', 'discount'])) { $args['on_sale'] = true; }
        $shopping = $args || $has(['show', 'suggest', 'recommend', 'looking for', 'want', 'need', 'buy', 'dikhao', 'chahiye', 'best seller', 'bestseller', 'popular', 'yoga', 'gym', 'run', 'pilates', 'workout']);
        if ($shopping) {
            if (empty($args['category'])) {
                $stop = ['show', 'me', 'some', 'the', 'for', 'and', 'with', 'under', 'below', 'please', 'want', 'need', 'looking', 'suggest', 'recommend', 'buy', 'best', 'good', 'dikhao', 'chahiye', 'mujhe', 'koi', 'size', 'rupees', 'price'];
                $words = array_values(array_filter(preg_split('/[^a-z]+/', $m), fn($w) => strlen($w) >= 4 && !in_array($w, $stop, true)));
                if ($words) {
                    $args['query'] = implode(' ', array_slice($words, 0, 4));
                }
            }
            $res = self::toolSearch($args, $products);
            if (($res['count'] ?? 0) === 0 && isset($args['query'])) {
                unset($args['query']);
                $res = self::toolSearch($args, $products);
            }
            if (($res['count'] ?? 0) > 0) {
                $list = array_slice($res['products'], 0, 4);
                $out = count($list) === 1 ? 'Here is a pick for you:' : 'Here are ' . count($list) . ' picks for you:';
                foreach ($list as $p) {
                    $out .= "\n• **{$p['name']}** — " . money($p['price']) . ($p['mrp'] > $p['price'] ? ' (MRP ' . money($p['mrp']) . ')' : '') . ($p['sizes_in_stock'] ? ' · sizes ' . implode(', ', $p['sizes_in_stock']) : '');
                }
                return $out . "\nTap a card to see photos and details. Want a different colour, size or budget? Just tell me.";
            }
            return "I could not find a match for that. Try a category like leggings, sports bras, dresses, jumpsuits or co-ord sets — or browse everything at $url/shop";
        }

        /* ---- Greeting / fallback ---- */
        $name = (string) Settings::get('chat_name', 'Ignite Assistant');
        $menu = "I can help you with:\n• Finding products — try “leggings under 1500” or “black sports bra”\n• Sizes and fit\n• Shipping, COD and returns\n• Tracking an order — send your order number\n• Current offers";
        if ($has([' hi ', ' hii', 'hello', ' hey', 'namaste', 'good morning', 'good evening']) || mb_strlen(trim($message)) < 4) {
            return "Hi! I am $name. $menu";
        }
        if ($has(['thank', 'thanks', 'shukriya', 'dhanyavad', ' ok ', 'okay', 'great'])) {
            return 'Happy to help! Anything else you would like to know?';
        }
        return "I did not quite get that. $menu\nOr reach our team at $url/contact";
    }

    private static bool $faqHit = false;

    /** Widget look and behaviour, edited in Admin → AI assistant → Design. */
    public static function design(): array
    {
        $avatar = (string) Settings::get('chat_avatar', '');
        $hide = array_values(array_filter(array_map('trim', explode(',', (string) Settings::get('chat_hide_on', '/checkout')))));
        return [
            'position'       => Settings::get('chat_position', 'left') === 'right' ? 'right' : 'left',
            'color'          => (string) Settings::get('chat_color', Settings::get('theme_accent', '#ca2329')),
            'color_dark'     => (string) Settings::get('chat_color_dark', Settings::get('theme_accent_dark', '#a81f21')),
            'launcher'       => Settings::get('chat_launcher', 'pill') === 'icon' ? 'icon' : 'pill',
            'launcher_label' => (string) Settings::get('chat_launcher_label', 'Chat with us'),
            'launcher_icon'  => in_array(Settings::get('chat_launcher_icon', 'chat'), ['chat', 'spark', 'bag'], true) ? (string) Settings::get('chat_launcher_icon', 'chat') : 'chat',
            'title'          => (string) Settings::get('chat_name', 'Ignite Assistant'),
            'subtitle'       => (string) Settings::get('chat_subtitle', 'Online · replies instantly'),
            'avatar'         => $avatar !== '' ? media_url($avatar, 120) : null,
            'radius'         => max(0, min(28, (int) Settings::get('chat_radius', 18))),
            'typing_speed'   => max(0, min(80, (int) Settings::get('chat_typing_speed', 14))),
            'auto_open'      => max(0, min(600, (int) Settings::get('chat_auto_open', 0))),
            'nudge'          => (string) Settings::get('chat_nudge', 'Need help picking a size? Ask me.'),
            'sound'          => Settings::bool('chat_sound', true),
            'show_mobile'    => Settings::bool('chat_show_mobile', true),
            'hide_on'        => $hide,
        ];
    }

    public const POWERED_BY = ['label' => 'Powered by Appsgain Technologies Private Limited', 'url' => 'https://appsgain.in'];

    /** Best matching custom answer for a lower-cased message, or null. */
    private static function matchFaq(string $m): ?string
    {
        try {
            $best = null;
            $bestScore = 0;
            foreach (db_all('SELECT id, keywords, answer FROM chat_faqs WHERE active = 1 ORDER BY sort, id') as $row) {
                $score = 0;
                foreach (array_filter(array_map('trim', explode(',', mb_strtolower((string) $row['keywords'])))) as $kw) {
                    if ($kw !== '' && str_contains($m, $kw)) {
                        $score += mb_strlen($kw);
                    }
                }
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $row;
                }
            }
            if ($best) {
                dbq('UPDATE chat_faqs SET hits = hits + 1 WHERE id = ?', [$best['id']]);
                return (string) $best['answer'];
            }
        } catch (Throwable) {
        }
        return null;
    }

    private static function faqPrompt(): string
    {
        try {
            $rows = db_all('SELECT question, answer FROM chat_faqs WHERE active = 1 ORDER BY sort, id LIMIT 40');
        } catch (Throwable) {
            return '';
        }
        if (!$rows) {
            return '';
        }
        $out = "\nApproved answers from the store owner (use these wording and facts when the question matches):\n";
        foreach ($rows as $r) {
            $out .= '- Q: ' . $r['question'] . "\n  A: " . trim((string) $r['answer']) . "\n";
        }
        return $out;
    }

    /** Topic of an exchange, for the analytics screen. */
    public static function intentOf(string $userMessage, string $reply): string
    {
        if (self::$faqHit) {
            self::$faqHit = false;
            return 'custom_answer';
        }
        if (str_starts_with($reply, 'I did not quite get that') || str_starts_with($reply, 'I could not find a match') || str_starts_with($reply, 'Sorry, I could not find')) {
            return 'unanswered';
        }
        $m = ' ' . mb_strtolower($userMessage) . ' ';
        $any = function (array $w) use ($m): bool {
            foreach ($w as $x) {
                if (str_contains($m, $x)) {
                    return true;
                }
            }
            return false;
        };
        return match (true) {
            (bool) preg_match('/\bSI\d{6}[A-Z0-9]{5}\b/i', $userMessage) || $any(['track', ' order', 'parcel', 'courier', 'kahan']) => 'order_status',
            $any(['human', 'agent', 'complaint', 'support', 'damaged', 'defective', 'wrong item']) => 'human_help',
            $any(['return', 'exchange', 'refund', 'wapas', 'replace']) => 'returns',
            $any(['cancel']) => 'cancellation',
            $any(['cod', 'cash on delivery', 'payment', 'upi', 'card']) => 'payment',
            $any(['shipping', 'delivery', 'deliver', 'dispatch', 'kitne din', 'pincode']) => 'shipping',
            $any(['size', 'fit', 'measurement', 'chart']) => 'sizing',
            $any(['coupon', 'offer', 'discount', 'promo', 'sale']) => 'offers',
            $any(['fabric', 'material', 'squat', 'wash', 'care']) => 'fabric_care',
            str_contains($reply, 'pick') || $any(['show', 'suggest', 'recommend', 'looking for', 'chahiye', 'dikhao', 'legging', 'bra', 'dress', 'jumpsuit', 'short', 'skirt', 'jacket', 'set', 'tee', 'top']) => 'product_search',
            $any([' hi ', 'hello', ' hey', 'namaste']) || mb_strlen(trim($userMessage)) < 4 => 'greeting',
            $any(['thank', 'shukriya', 'okay', ' ok ']) => 'thanks',
            default => 'other',
        };
    }

    private static function systemPrompt(): string
    {
        $store = (string) Settings::get('store_name', 'SHE IGNITES ACTIVE & CO');
        $name = (string) Settings::get('chat_name', 'Ignite Assistant');
        $cats = implode(', ', array_column(db_all('SELECT name FROM categories WHERE active = 1 ORDER BY sort'), 'name'));
        $url = rtrim((string) cfg('app.url'), '/');
        $customer = !empty($_SESSION['customer_id']) ? db_row('SELECT name FROM customers WHERE id = ?', [$_SESSION['customer_id']]) : null;
        $facts = [
            "Store: $store — women's activewear brand based in New Delhi, India. Tagline: Move. Ignite. Become.",
            "Website: $url. Product pages are at $url/product/{slug}. Order tracking is at $url/track.",
            "Categories: $cats.",
            'Currency: INR (₹). All prices include GST. A GST invoice is issued with every order. GSTIN ' . Settings::get('gstin', '') . '.',
            'Shipping: India only. Standard shipping ₹' . Settings::get('shipping_fee', '79') . '; free on prepaid orders above ₹' . Settings::get('free_shipping_min', '1999') . '. Orders are processed in ' . Settings::get('processing_days', '1–2') . ' business days and delivered in ' . Settings::get('delivery_days', '3–7') . ' business days after dispatch. Courier partner: Shiprocket network. No international shipping yet.',
            'Cash on delivery: ' . (Settings::bool('cod_enabled', true) ? 'available, COD fee ₹' . Settings::get('cod_fee', '49') . (Settings::float('cod_max_order') > 0 ? ', up to ₹' . Settings::get('cod_max_order') . ' order value' : '') : 'not available') . '.',
            'Payments: UPI, cards, net banking and wallets through Cashfree / Razorpay.',
            'Returns & exchange: ' . Settings::get('return_window_days', '7') . ' calendar days from delivery; items must be unused, unwashed with tags. Refunds are initiated within 5–7 business days after inspection.',
            'Sizes: XS–XL. Fit is true to size; size up for a relaxed fit. Fabrics are 4-way stretch, squat-proof and sweat-wicking.',
            'Support: ' . (Settings::get('store_email') ?: 'via the contact form at ' . $url . '/contact') . (Settings::get('store_whatsapp') ? ', WhatsApp ' . Settings::get('store_whatsapp') : '') . '.',
        ];
        $extra = trim((string) Settings::get('chat_persona', ''));
        return "You are $name, the shopping assistant for $store.\n\n"
            . "How to behave:\n"
            . "- Be warm, concise and genuinely helpful, like a knowledgeable stylist. Reply in the customer's language (English, Hindi or Hinglish). Keep replies under 120 words unless asked for detail.\n"
            . "- Never invent products, prices, stock, order details, policies or discounts. Use the tools to get facts. If a tool returns nothing, say so and suggest an alternative.\n"
            . "- When recommending products, call search_products first, then name 2–4 products exactly as returned with their price, and give one line on why each fits. Mention the product name exactly so the customer sees its card.\n"
            . "- For sizing, ask for bust/waist/hip or usual size if needed and use get_size_guide.\n"
            . "- For order questions, ask for the order number and the email or phone used, then call get_order_status. Never reveal order details without that match.\n"
            . "- For returns, shipping, cancellation, privacy or warranty questions, call get_policy and answer from it.\n"
            . "- If the customer wants a human, has a complaint, or you cannot resolve the issue, collect their name, email and a short description and call create_support_ticket.\n"
            . "- Do not give medical advice. Stay on topics related to the store, fitness wear, styling, orders and policies; politely decline anything else.\n"
            . "- Use plain text with short lines. You may use **bold** for product names and prices.\n\n"
            . "Store facts:\n- " . implode("\n- ", $facts) . "\n"
            . ($customer ? "\nThe customer is signed in as {$customer['name']}. You may look up their orders with get_order_status without asking for email.\n" : '')
            . ($extra !== '' ? "\nAdditional instructions from the store owner:\n$extra\n" : '')
            . self::faqPrompt()
            . "\nToday is " . date('l, j F Y') . ' (India time).';
    }

    private static function tools(): array
    {
        $fn = fn(string $name, string $desc, array $props, array $required = []) => ['type' => 'function', 'function' => [
            'name' => $name, 'description' => $desc,
            'parameters' => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $required],
        ]];
        return [
            $fn('search_products', 'Search the live catalogue. Use for any product recommendation, availability or price question.', [
                'query' => ['type' => 'string', 'description' => 'Keywords, e.g. "high waist leggings", "sports bra", "tennis dress"'],
                'category' => ['type' => 'string', 'description' => 'Category slug: sports-bras, tops-tees, leggings, shorts, skirts, dresses, jumpsuits, jackets, sets'],
                'max_price' => ['type' => 'number'], 'min_price' => ['type' => 'number'],
                'size' => ['type' => 'string', 'description' => 'XS, S, M, L or XL — only products with this size in stock'],
                'color' => ['type' => 'string'],
                'on_sale' => ['type' => 'boolean'],
                'sort' => ['type' => 'string', 'enum' => ['popular', 'new', 'price_asc', 'price_desc']],
            ]),
            $fn('get_product_details', 'Full details for one product: description, fabric, care, sizes and stock by colour.', ['slug' => ['type' => 'string']], ['slug']),
            $fn('get_order_status', 'Look up an order. Requires the order number and the email or phone used on the order (not needed for a signed-in customer\'s own orders).', [
                'order_no' => ['type' => 'string'], 'email_or_phone' => ['type' => 'string'],
            ], ['order_no']),
            $fn('get_policy', 'Read a store policy.', ['topic' => ['type' => 'string', 'enum' => ['shipping', 'returns', 'cancellation', 'privacy', 'warranty', 'terms']]], ['topic']),
            $fn('get_size_guide', 'Body measurement chart for sizes XS–XL.', []),
            $fn('list_coupons', 'Currently active public coupon codes.', []),
            $fn('create_support_ticket', 'Hand off to the human support team. Use after collecting name, email and the issue.', [
                'name' => ['type' => 'string'], 'email' => ['type' => 'string'], 'phone' => ['type' => 'string'],
                'order_no' => ['type' => 'string'], 'message' => ['type' => 'string'],
            ], ['name', 'email', 'message']),
        ];
    }

    private static function runTool(string $name, array $a, array &$products): array
    {
        try {
            switch ($name) {
                case 'search_products':
                    return self::toolSearch($a, $products);
                case 'get_product_details':
                    return self::toolProduct((string) ($a['slug'] ?? ''), $products);
                case 'get_order_status':
                    return self::toolOrder((string) ($a['order_no'] ?? ''), (string) ($a['email_or_phone'] ?? ''));
                case 'get_policy':
                    $map = ['shipping' => 'shipping-delivery-policy', 'returns' => 'return-exchange-refund-policy', 'cancellation' => 'cancellation-policy', 'privacy' => 'privacy-policy', 'warranty' => 'product-quality-warranty-policy', 'terms' => 'terms-conditions'];
                    $p = db_row('SELECT title, body FROM pages WHERE slug = ? AND active = 1', [$map[$a['topic'] ?? ''] ?? '']);
                    if (!$p) {
                        return ['error' => 'Policy not found.'];
                    }
                    $text = preg_replace('/\{\{[a-z_]+\}\}/', '', html_entity_decode(strip_tags(preg_replace('/<\/(p|h3|li)>/', "\n", $p['body']))));
                    return ['title' => $p['title'], 'text' => mb_substr(trim(preg_replace("/\n{2,}/", "\n", $text)), 0, 3200), 'url' => rtrim((string) cfg('app.url'), '/') . '/pages/' . ($map[$a['topic']] ?? '')];
                case 'get_size_guide':
                    $g = Design::sizeGuide();
                    return ['unit' => $g['unit'] === 'cm' ? 'centimetres' : 'inches', 'chart' => $g['rows'], 'tips' => $g['tips'], 'note' => $g['note']];
                case 'list_coupons':
                    return ['coupons' => db_all('SELECT code, description, min_order FROM coupons WHERE active = 1 AND show_on_site = 1 AND (ends_at IS NULL OR ends_at > NOW())')];
                case 'create_support_ticket':
                    if (!filter_var($a['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                        return ['error' => 'A valid email is needed to create a ticket.'];
                    }
                    $id = db_insert('contact_messages', ['name' => mb_substr((string) $a['name'], 0, 120), 'email' => (string) $a['email'], 'phone' => mb_substr((string) ($a['phone'] ?? ''), 0, 20) ?: null,
                        'subject' => 'Chat assistant handoff', 'message' => mb_substr((string) $a['message'], 0, 3000), 'order_no' => mb_substr((string) ($a['order_no'] ?? ''), 0, 20) ?: null,
                        'status' => 'new', 'ip' => client_ip(), 'created_at' => now()]);
                    return ['ticket_id' => $id, 'message' => 'Ticket created. The team replies within one business day.'];
            }
            return ['error' => 'Unknown tool.'];
        } catch (Throwable $e) {
            return ['error' => 'Tool failed: ' . $e->getMessage()];
        }
    }

    private static function toolSearch(array $a, array &$products): array
    {
        $where = ['p.active = 1'];
        $params = [];
        if (!empty($a['query'])) {
            $words = array_slice(array_filter(preg_split('/\s+/', mb_strtolower((string) $a['query']))), 0, 5);
            $or = [];
            foreach ($words as $w) {
                if (mb_strlen($w) < 3) {
                    continue;
                }
                $w = rtrim($w, 's');
                $or[] = '(p.name LIKE ? OR p.tags LIKE ? OR p.short_desc LIKE ? OR c.name LIKE ?)';
                array_push($params, "%$w%", "%$w%", "%$w%", "%$w%");
            }
            if ($or) {
                $where[] = '(' . implode(' OR ', $or) . ')';
            }
        }
        if (!empty($a['category'])) {
            $where[] = 'c.slug = ?';
            $params[] = (string) $a['category'];
        }
        if (isset($a['max_price'])) {
            $where[] = 'p.price <= ?';
            $params[] = (float) $a['max_price'];
        }
        if (isset($a['min_price'])) {
            $where[] = 'p.price >= ?';
            $params[] = (float) $a['min_price'];
        }
        if (!empty($a['on_sale'])) {
            $where[] = 'p.mrp > p.price';
        }
        if (!empty($a['size'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.size = ? AND v.stock > 0)';
            $params[] = strtoupper((string) $a['size']);
        }
        if (!empty($a['color'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.color LIKE ?)';
            $params[] = '%' . $a['color'] . '%';
        }
        $sort = match ($a['sort'] ?? 'popular') {
            'new' => 'p.created_at DESC', 'price_asc' => 'p.price ASC', 'price_desc' => 'p.price DESC', default => 'p.sold DESC',
        };
        $rows = db_all(self::cardSql() . ' WHERE ' . implode(' AND ', $where) . " ORDER BY (p.stock > 0) DESC, $sort LIMIT 6", $params);
        $out = [];
        foreach ($rows as $r) {
            $card = self::card($r);
            $products[$card['id']] = $card;
            $sizes = db_all('SELECT DISTINCT size FROM product_variants WHERE product_id = ? AND stock > 0 ORDER BY FIELD(size,"XS","S","M","L","XL")', [$r['id']]);
            $out[] = [
                'name' => $r['name'], 'slug' => $r['slug'], 'price' => (float) $r['price'], 'mrp' => (float) $r['mrp'], 'category' => $r['category_name'],
                'in_stock' => (int) $r['stock'] > 0, 'sizes_in_stock' => array_column($sizes, 'size'),
                'colours' => array_column($card['colors'], 'name'), 'summary' => $r['short_desc'],
                'rating' => $card['rating'], 'url' => rtrim((string) cfg('app.url'), '/') . '/product/' . $r['slug'],
            ];
        }
        return ['count' => count($out), 'products' => $out];
    }

    private static function toolProduct(string $slug, array &$products): array
    {
        $r = db_row(self::cardSql() . ' WHERE p.slug = ? AND p.active = 1', [$slug]);
        if (!$r) {
            return ['error' => 'No product with that slug.'];
        }
        $card = self::card($r);
        $products[$card['id']] = $card;
        $stock = [];
        foreach (db_all('SELECT size, color, stock FROM product_variants WHERE product_id = ? ORDER BY sort', [$r['id']]) as $v) {
            $stock[$v['color'] ?? 'Default'][$v['size'] ?? 'One size'] = (int) $v['stock'] > 0 ? ((int) $v['stock'] <= 3 ? 'low stock' : 'in stock') : 'sold out';
        }
        return [
            'name' => $r['name'], 'price' => (float) $r['price'], 'mrp' => (float) $r['mrp'], 'category' => $r['category_name'],
            'description' => trim(html_entity_decode(strip_tags((string) $r['description']))), 'fabric' => $r['fabric'], 'care' => $r['care'], 'fit' => $r['fit_notes'],
            'availability' => $stock, 'rating' => $card['rating'], 'reviews' => $card['review_count'],
            'url' => rtrim((string) cfg('app.url'), '/') . '/product/' . $r['slug'],
        ];
    }

    private static function toolOrder(string $orderNo, string $contact): array
    {
        $o = db_row('SELECT * FROM orders WHERE order_no = ?', [strtoupper(trim($orderNo))]);
        if (!$o) {
            return ['error' => 'No order found with that number. Order numbers look like SI261214ABCDE.'];
        }
        $own = !empty($_SESSION['customer_id']) && (int) $o['customer_id'] === (int) $_SESSION['customer_id'];
        $c = strtolower(trim($contact));
        $digits = preg_replace('/\D/', '', $c);
        $match = $own || ($c !== '' && $c === strtolower($o['email'])) || (strlen($digits) >= 10 && substr($digits, -10) === substr($o['phone'], -10));
        if (!$match) {
            return ['error' => 'Verification needed: ask for the email or phone number used on this order.'];
        }
        $items = db_all('SELECT name, size, color, qty FROM order_items WHERE order_id = ?', [$o['id']]);
        return [
            'order_no' => $o['order_no'], 'status' => $o['status'], 'payment' => $o['payment_method'] . ' / ' . $o['payment_status'], 'total' => (float) $o['total'],
            'placed_on' => $o['created_at'], 'shipped_on' => $o['shipped_at'], 'delivered_on' => $o['delivered_at'],
            'courier' => $o['courier'], 'tracking_no' => $o['tracking_no'], 'tracking_url' => $o['tracking_url'], 'courier_status' => $o['shipping_status'],
            'items' => $items, 'deliver_to' => $o['city'] . ' ' . $o['pincode'],
            'can_cancel_online' => in_array($o['status'], ['placed', 'confirmed'], true),
            'track_page' => rtrim((string) cfg('app.url'), '/') . '/track?order=' . $o['order_no'],
        ];
    }

    private static function cardSql(): string
    {
        return 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
            (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT(color, ":", IFNULL(color_hex, "")) SEPARATOR "|") FROM product_variants WHERE product_id = p.id) AS colors,
            (SELECT ROUND(AVG(rating), 1) FROM reviews WHERE product_id = p.id AND status = "approved") AS rating,
            (SELECT COUNT(*) FROM reviews WHERE product_id = p.id AND status = "approved") AS review_count
            FROM products p JOIN categories c ON c.id = p.category_id';
    }

    private static function card(array $p): array
    {
        return [
            'id' => (int) $p['id'], 'name' => $p['name'], 'slug' => $p['slug'], 'price' => (float) $p['price'], 'mrp' => (float) $p['mrp'],
            'discount_pct' => (float) $p['mrp'] > (float) $p['price'] ? (int) round(100 - ((float) $p['price'] / (float) $p['mrp']) * 100) : 0,
            'image' => media_url($p['image'], 600), 'image2' => null, 'category' => $p['category_name'], 'category_slug' => $p['category_slug'],
            'in_stock' => (int) $p['stock'] > 0, 'new_arrival' => (bool) $p['new_arrival'], 'best_seller' => (bool) $p['best_seller'],
            'colors' => $p['colors'] ? array_map(function ($c) { [$n, $h] = array_pad(explode(':', $c, 2), 2, ''); return ['name' => $n, 'hex' => $h ?: null]; }, array_values(array_filter(explode('|', $p['colors'])))) : [],
            'rating' => $p['rating'] !== null ? (float) $p['rating'] : null, 'review_count' => (int) $p['review_count'],
        ];
    }
}
