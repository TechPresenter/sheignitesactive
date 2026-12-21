<?php
declare(strict_types=1);

/**
 * Link between the visual designer's "Emails" document and the messages themselves.
 *
 * The wording of automatic emails lives in the `automations` table (Admin → Automations edits the same rows).
 * split() turns such a body into simple fields for the designer, join() turns the fields back into the body.
 * A body somebody rewrote in their own HTML cannot be split without loss; it stays untouched and is only shown.
 */
final class MailDesign
{
    public const TARGETS = [
        'shop_url' => 'Shop', 'site_url' => 'Home page', 'track_url' => 'Order tracking', 'invoice_url' => 'Invoice', 'review_url' => 'Write a review', 'pay_url' => 'Pay for the order', 'tracking_url' => 'Courier tracking', 'cart_url' => 'The saved bag',
    ];
    private const TOKENS = [
        'first_name' => 'First name', 'name' => 'Full name', 'store_name' => 'Store name', 'coupon_code' => 'Coupon code', 'support_email' => 'Store email',
    ];
    private const ORDER_TOKENS = ['order_no' => 'Order number', 'total' => 'Total', 'payment_method' => 'Payment', 'delivery_days' => 'Delivery days', 'city' => 'City'];

    /** Unpublished design shown in the designer's preview instead of the live one. */
    private static ?array $draft = null;
    private static ?array $rows = null;

    /** Automatic emails: section type => row of the automations table. */
    public static function messages(): array
    {
        if (self::$rows === null) {
            self::$rows = [];
            try {
                foreach (db_all("SELECT id, `key`, name, description, trigger_event, enabled, subject, body_html FROM automations WHERE channel = 'email' ORDER BY id") as $r) {
                    self::$rows['msg_' . $r['key']] = $r;
                }
            } catch (Throwable) {
                // before the tables exist
            }
        }
        return self::$rows;
    }

    private static function isOrder(string $event): bool
    {
        return str_starts_with($event, 'order_') || str_starts_with($event, 'payment_') || str_starts_with($event, 'return_') || str_starts_with($event, 'refund_');
    }

    /** What the designer may insert into the text of a message. */
    public static function tokens(string $event): array
    {
        $out = self::TOKENS;
        if (self::isOrder($event)) {
            $out += self::ORDER_TOKENS;
        }
        if ($event === 'order_shipped') {
            $out += ['courier' => 'Courier', 'tracking_no' => 'Tracking number'];
        }
        return $out + ($event === 'cart_abandoned' ? ['cart_total' => 'Bag total'] : []);
    }

    public static function targets(string $event): array
    {
        $keys = ['shop_url', 'site_url'];
        if (self::isOrder($event)) {
            array_push($keys, 'track_url', 'invoice_url', 'review_url', 'pay_url', 'tracking_url');
        }
        if ($event === 'cart_abandoned') {
            $keys[] = 'cart_url';
        }
        return array_intersect_key(self::TARGETS, array_flip($keys));
    }

    /** Products table a message can carry. */
    public static function listToken(string $event): string
    {
        return $event === 'cart_abandoned' ? 'cart_items' : (self::isOrder($event) ? 'order_summary' : '');
    }

    /* ------------------------------------------------------------------ body <-> fields */

    private static function plain(string $html): string
    {
        $s = preg_replace(['~<br\s*/?>~i', '~</?(?:strong|b)\b[^>]*>~i'], ["\n", '**'], $html);
        return trim(html_entity_decode(strip_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function rich(string $text): string
    {
        return str_replace("\n", '<br>', (string) preg_replace('~\*\*(.+?)\*\*~s', '<strong>$1</strong>', e(str_replace("\r", '', trim($text)))));
    }

    private static function paragraphs(string $text, string $style): string
    {
        $out = '';
        foreach (preg_split('~\n\s*\n~', str_replace("\r", '', trim($text))) ?: [] as $p) {
            if (trim($p) !== '') {
                $out .= '<p style="' . $style . '">' . self::rich($p) . '</p>';
            }
        }
        return $out;
    }

    public static function join(array $c, string $token): string
    {
        $out = '';
        if (!empty($c['image'])) {
            $src = preg_match('~^https?://~i', (string) $c['image']) ? $c['image'] : '{{site_url}}/uploads/' . ltrim((string) $c['image'], '/');
            $out .= '<p style="margin:0 0 18px"><img src="' . e((string) $src) . '" alt="" width="536" style="width:100%;height:auto;display:block;border:0;border-radius:10px"></p>';
        }
        if (trim((string) ($c['title'] ?? '')) !== '') {
            $out .= '<h2 style="margin:0 0 6px">' . self::rich((string) $c['title']) . '</h2>';
        }
        $out .= self::paragraphs((string) ($c['text'] ?? ''), 'color:#6b5f5a');
        if ($token !== '' && !empty($c['list'])) {
            $out .= '{{' . $token . '}}';
        }
        if (trim((string) ($c['button'] ?? '')) !== '') {
            $out .= Automation::button('{{' . (isset(self::TARGETS[$c['to'] ?? '']) ? $c['to'] : 'shop_url') . '}}', e(trim((string) $c['button'])));
        }
        return $out . self::paragraphs((string) ($c['foot'] ?? ''), 'font-size:13px;color:#9b8b85');
    }

    /** Fields of a body, or null when it holds something the simple form would lose. */
    public static function split(string $html): ?array
    {
        $c = ['image' => '', 'title' => '', 'text' => '', 'list' => false, 'button' => '', 'to' => 'shop_url', 'foot' => ''];
        if (preg_match('~<(?:table|ul|ol|div|style|hr)\b~i', $html) || preg_match_all('~<a\b~i', $html) > 1 || preg_match_all('~<img\b~i', $html) > 1) {
            return null;
        }
        if (!preg_match_all('~<(h[1-3]|p)\b[^>]*>(.*?)</\1>|\{\{(?:order_summary|cart_items)\}\}~is', $html, $m, PREG_SET_ORDER)) {
            return null;
        }
        $text = $foot = [];
        $button = false;
        foreach ($m as $x) {
            $inner = $x[2] ?? '';
            if ($inner === '' && str_starts_with($x[0], '{{')) {
                $c['list'] = true;
            } elseif (preg_match('~<img[^>]+src="([^"]+)"~i', $inner, $i)) {
                $c['image'] = html_entity_decode((string) preg_replace('~^\{\{site_url\}\}/uploads/~', '', $i[1]));
            } elseif (preg_match('~<a[^>]+href="([^"]*)"[^>]*>(.*?)</a>~is', $inner, $a)) {
                if (!preg_match('~^\{\{([a-z_]+)\}\}$~', $a[1], $t) || !isset(self::TARGETS[$t[1]]) || trim(strip_tags(str_replace($a[0], '', $inner))) !== '') {
                    return null;
                }
                $c['to'] = $t[1];
                $c['button'] = self::plain($a[2]);
                $button = true;
            } elseif ($x[1][0] === 'h' || $x[1][0] === 'H') {
                if ($c['title'] !== '') {
                    return null;
                }
                $c['title'] = self::plain($inner);
            } elseif ($button) {
                $foot[] = self::plain($inner);
            } else {
                $text[] = self::plain($inner);
            }
        }
        $c['text'] = implode("\n\n", $text);
        $c['foot'] = implode("\n\n", $foot);
        $words = fn(string $s) => preg_replace('~[\s*]+~u', '', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $token = str_contains($html, '{{cart_items}}') ? 'cart_items' : 'order_summary';
        return $words(self::join($c, $token)) === $words($html) ? $c : null;
    }

    /** Current wording of a message as designer fields. */
    public static function content(array $row): ?array
    {
        $c = self::split((string) $row['body_html']);
        return $c === null ? null : ['subject' => (string) $row['subject']] + $c;
    }

    /** Section types of the "Emails" document that stand for automatic messages. */
    public static function types(callable $text, callable $area, callable $image, callable $select, callable $toggle, callable $note): array
    {
        $out = [];
        foreach (self::messages() as $type => $r) {
            $now = self::content($r);
            $tokens = ['tokens' => self::tokens($r['trigger_event'])];
            if ($now === null) {
                $fields = [$note('This email was written in its own HTML, so its text is edited in Automations. Its colours, logo and footer still come from here.', 'automations.php?edit=' . (int) $r['id'], 'Open Automations')];
            } else {
                $fields = [
                    $text('subject', 'Subject line', $now['subject'], $tokens), $image('image', 'Picture on top', $now['image']), $text('title', 'Headline', $now['title'], $tokens), $area('text', 'Text', $now['text'], $tokens + ['help' => 'An empty line starts a new paragraph. **Two stars** make words bold.']),
                    ...(self::listToken($r['trigger_event']) !== '' ? [$toggle('list', $r['trigger_event'] === 'cart_abandoned' ? 'Show the products in the bag' : 'Show products, totals and address', $now['list'])] : []),
                    $text('button', 'Button text (empty = no button)', $now['button']), $select('to', 'Button opens', self::targets($r['trigger_event']), $now['to']), $area('foot', 'Small text at the end', $now['foot'], $tokens),
                ];
            }
            $out[$type] = ['label' => (string) $r['name'], 'desc' => (string) $r['description'], 'icon' => self::icon($r['trigger_event']), 'core' => 1, 'group' => 'Messages', 'fields' => $fields];
        }
        return $out;
    }

    private static function icon(string $event): string
    {
        return match (true) {
            $event === 'order_shipped' => 'truck', $event === 'order_delivered' => 'package', $event === 'order_cancelled' => 'x', $event === 'cart_abandoned' => 'bag', $event === 'customer_registered' => 'heart',
            str_starts_with($event, 'payment') => 'cash', self::isOrder($event) => 'check', default => 'mail',
        };
    }

    /** Wording and on/off state always come from the automations, also after they were edited there. */
    public static function refresh(array $doc): array
    {
        foreach ($doc['sections'] as &$s) {
            $r = self::messages()[$s['type']] ?? null;
            if ($r) {
                $s['content'] = self::content($r) ?? $s['content'];
                $s['hidden'] = !(int) $r['enabled'];
            }
        }
        return $doc;
    }

    /** Publishing the emails writes changed messages back to the automations. */
    public static function publish(array $doc): void
    {
        foreach ($doc['sections'] as $s) {
            $r = self::messages()[$s['type']] ?? null;
            if (!$r) {
                continue;
            }
            $set = [];
            if ((int) $r['enabled'] !== ($s['hidden'] ? 0 : 1)) {
                $set['enabled'] = $s['hidden'] ? 0 : 1;
            }
            $now = self::content($r);
            $new = array_intersect_key($s['content'], $now ?? []);
            if ($now !== null && array_diff_assoc(array_map('strval', $new), array_map('strval', $now))) {
                $set['subject'] = trim((string) ($new['subject'] ?? '')) ?: $r['subject'];
                $set['body_html'] = self::join($new + $now, self::listToken($r['trigger_event']));
            }
            if ($set) {
                dbq('UPDATE automations SET ' . implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($set))) . ' WHERE id = ?', [...array_values($set), $r['id']]);
            }
        }
        self::$rows = null;
    }

    /* ------------------------------------------------------------------ the frame around every email */

    private static function doc(): array
    {
        return self::$draft ?? Builder::live('emails');
    }

    private static function part(string $type): array
    {
        foreach (self::doc()['sections'] as $s) {
            if ($s['type'] === $type) {
                return $s['content'];
            }
        }
        return [];
    }

    /** In the designer every part carries its section id so a click can open it. */
    private static function mark(string $type): string
    {
        if (self::$draft !== null) {
            foreach (self::$draft['sections'] as $s) {
                if ($s['type'] === $type) {
                    return ' data-b="' . e($s['id']) . '" data-label="' . e(Builder::types()[$type]['label'] ?? '') . '"';
                }
            }
        }
        return '';
    }

    private static function src(string $path, int $width): string
    {
        $url = rtrim((string) cfg('app.url'), '/');
        if ($path === '') {
            return $url . '/uploads/brand/logo.jpg?v=' . (int) @filemtime(rtrim((string) cfg('uploads.dir'), '/\\') . '/brand/logo.jpg');
        }
        return preg_match('~^https?://~i', $path) ? $path : $url . '/uploads/' . ltrim($path, '/');
    }

    /** Extra parts added in the designer that belong to this kind of email. */
    private static function extras(string $kind): string
    {
        if ($kind === '') {
            return '';   // notices to the store and security emails stay plain
        }
        $out = '';
        foreach (self::doc()['sections'] as $s) {
            $c = $s['content'];
            if ($s['type'] !== 'mail_block' || $s['hidden'] || !in_array($c['on'] ?? 'all', ['all', $kind], true)) {
                continue;
            }
            $link = (string) ($c['link'] ?? '');
            $link = preg_match('~^(?:https?://|mailto:|tel:)~i', $link) ? $link : rtrim((string) cfg('app.url'), '/') . '/' . ltrim($link, '/#');
            $mark = self::$draft !== null ? ' data-b="' . e($s['id']) . '" data-label="Extra part"' : '';
            $out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"' . $mark . ' style="margin:24px 0 0"><tr><td style="' . (!empty($c['bg']) ? 'background:' . e($c['bg']) . ';padding:20px;border-radius:12px;' : '') . 'text-align:center">'
                . (!empty($c['image']) ? '<a href="' . e($link) . '"><img src="' . e(self::src($c['image'], 1200)) . '" alt="" width="536" style="width:100%;height:auto;display:block;border:0;border-radius:10px;margin:0 0 14px"></a>' : '')
                . (!empty($c['title']) ? '<h3 style="margin:0 0 6px;font-size:18px">' . self::rich($c['title']) . '</h3>' : '')
                . self::paragraphs((string) ($c['text'] ?? ''), 'margin:0 0 10px;color:#6b5f5a')
                . (!empty($c['button']) ? Automation::button(e($link), e($c['button'])) : '') . '</td></tr></table>';
        }
        return $out;
    }

    public static function layout(string $title, string $inner, string $kind = ''): string
    {
        $head = self::part('mail_head');
        $look = self::part('mail_style');
        $foot = self::part('mail_foot');
        $store = (string) Settings::get('store_name', 'SHE IGNITES ACTIVE & CO');
        $url = rtrim((string) cfg('app.url'), '/');
        $hex = fn(array $c, string $k, string $d): string => preg_match('/^#[0-9a-f]{3,8}$/i', (string) ($c[$k] ?? '')) ? $c[$k] : $d;
        $num = fn(array $c, string $k, int $d): int => is_numeric($c[$k] ?? null) ? (int) $c[$k] : $d;
        $accent = $hex($look, 'accent', '#ca2329');
        $font = (string) ($look['font'] ?? 'Helvetica,Arial,sans-serif');
        $w = $num($look, 'width', 600);
        $logoW = $num($head, 'logo_w', 136);
        $own = trim((string) ($head['logo'] ?? ''));

        // messages are written with the standard colours; the design swaps them
        $body = strtr($inner . self::extras($kind), [
            'background:#ca2329;color:#ffffff' => 'background:' . $accent . ';color:' . $hex($look, 'btn_text', '#ffffff'),
            'background:#ca2329;color:#fff;' => 'background:' . $accent . ';color:' . $hex($look, 'btn_text', '#ffffff') . ';',
            '#ca2329' => $accent, '#6b5f5a' => $hex($look, 'soft', '#6b5f5a'), '#9b8b85' => $hex($look, 'soft', '#9b8b85') === '#6b5f5a' ? '#9b8b85' : $hex($look, 'soft', '#9b8b85'),
            'border-radius:999px' => 'border-radius:' . (($r = $num($look, 'btn_radius', 40)) >= 40 ? 999 : $r) . 'px',
        ]);

        $text = trim((string) ($foot['text'] ?? ''));
        $lines = $text !== '' ? [self::rich($text)] : [e($store) . ' · ' . e((string) Settings::get('store_address', ''))];
        $lines[] = ((!isset($foot['gstin']) || $foot['gstin']) && Settings::get('gstin') ? 'GSTIN ' . e((string) Settings::get('gstin')) . ' · ' : '') . '<a href="' . e($url) . '" style="color:' . $accent . '">' . e($url) . '</a>';
        if (!empty($foot['socials'])) {
            $links = [];
            foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook', 'youtube' => 'YouTube', 'pinterest' => 'Pinterest'] as $k => $label) {
                $to = (string) (Settings::get('social_' . $k) ?: Settings::get($k . '_url', ''));
                if (preg_match('~^https?://~i', $to)) {
                    $links[] = '<a href="' . e($to) . '" style="color:' . $accent . '">' . $label . '</a>';
                }
            }
            if ($links) {
                $lines[] = implode(' · ', $links);
            }
        }
        $img = '<img src="' . e(self::src($own, 640)) . '" alt="' . e($store) . '" width="' . $logoW . '"' . ($own === '' ? ' height="' . $logoW . '"' : '') . ' style="' . ((!isset($head['round']) || $head['round']) ? 'border-radius:50%;' : '') . 'display:block;margin:0 auto;border:0;max-width:100%;height:auto">';

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . e($title) . '</title></head>'
            . '<body style="margin:0;background:' . $hex($look, 'page', '#f3f4f6') . ';font-family:' . e($font) . ';color:' . $hex($look, 'text', '#2b2b2b') . '">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $hex($look, 'page', '#f3f4f6') . ';padding:24px 0"><tr><td align="center">'
            . '<table role="presentation" width="' . $w . '" cellpadding="0" cellspacing="0" style="width:100%;max-width:' . $w . 'px;background:' . $hex($look, 'card', '#ffffff') . ';border-radius:' . $num($look, 'radius', 14) . 'px;overflow:hidden">'
            . '<tr><td' . self::mark('mail_head') . ' style="padding:22px 32px;text-align:center;background:' . $hex($head, 'bg', '#fdf9f0') . ';border-bottom:1px solid ' . $hex($head, 'line', '#efe6d8') . '">' . $img . '</td></tr>'
            . '<tr><td' . (self::$draft !== null ? self::mark(self::$draft['open'] ?? '') : '') . ' style="padding:28px 32px;font-size:' . $num($look, 'size', 15) . 'px;line-height:1.6">' . $body . '</td></tr>'
            . '<tr><td' . self::mark('mail_foot') . ' style="padding:18px 32px;background:' . $hex($foot, 'bg', '#f7f7f7') . ';border-top:1px solid #e6e6e6;font-size:12px;color:' . $hex($foot, 'color', '#9b8b85') . ';text-align:center">' . implode('<br>', $lines) . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    /** Wording of the two account emails, with their placeholders filled in. */
    public static function words(string $type, string $key, array $vars): string
    {
        $c = self::part($type);
        $d = Builder::defaults(Builder::types()[$type]['fields'] ?? []);
        $s = trim((string) ($c[$key] ?? '')) ?: (string) ($d[$key] ?? '');
        return self::rich(Automation::render($s, $vars, false));
    }

    /* ------------------------------------------------------------------ preview in the designer */

    /** @return array{subject:string, html:string} made with invented sample data, never with a real customer */
    public static function preview(array $doc, string $type): array
    {
        $doc['open'] = $type;
        self::$draft = $doc;
        try {
            $section = null;
            foreach ($doc['sections'] as $s) {
                $section = $s['type'] === $type ? $s : $section;
            }
            if ($type === 'mail_code') {
                return ['subject' => 'Your sign-in code', 'html' => Mailer::loginCode('Asha', '482 915', 10)];
            }
            if ($type === 'mail_reset') {
                return ['subject' => 'Reset your SHE IGNITES password', 'html' => Mailer::passwordReset('Asha', '#')];
            }
            $row = self::messages()[$type] ?? null;
            if (!$row || !$section) {
                return ['subject' => '', 'html' => self::layout('Preview', '<h2 style="margin:0 0 6px">A campaign headline</h2><p style="color:#6b5f5a">This is how a campaign from Email campaigns looks with this design.</p>' . Automation::button('#', 'Shop now'), 'campaign')];
            }
            $vars = self::sample();
            $own = self::content($row) !== null;
            $c = $section['content'];
            $body = $own ? self::join($c, self::listToken($row['trigger_event'])) : (string) $row['body_html'];
            return [
                'subject' => Automation::render((string) ($own ? $c['subject'] : $row['subject']), $vars, false),
                'html' => self::layout('Preview', Automation::render($body, $vars, true), (string) $row['key']),
            ];
        } finally {
            self::$draft = null;
        }
    }

    private static function sample(): array
    {
        $url = rtrim((string) cfg('app.url'), '/');
        $line = fn(string $name, string $meta, float $price) => '<tr><td style="padding:8px 0;border-bottom:1px solid #f0e8e3">' . e($name) . '<div style="font-size:12px;color:#9b8b85">' . e($meta) . '</div></td><td align="right" style="padding:8px 0;border-bottom:1px solid #f0e8e3">' . money($price) . '</td></tr>';
        $names = db_all('SELECT name, price FROM products WHERE active = 1 ORDER BY sold DESC, id LIMIT 2');
        $rows = '';
        $sum = 0.0;
        foreach ($names as $p) {
            $rows .= $line($p['name'], 'M · × 1', (float) $p['price']);
            $sum += (float) $p['price'];
        }
        $table = '<table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:14px 0">' . $rows;
        return [
            'name_raw' => 'Asha Verma', 'name' => 'Asha Verma', 'first_name' => 'Asha', 'store_name' => (string) Settings::get('store_name', 'SHE IGNITES'), 'shop_url' => '#', 'site_url' => $url, 'coupon_code' => (string) Settings::get('recovery_coupon', 'IGNITE10'),
            'support_email' => (string) Settings::get('store_email', ''), 'support_whatsapp' => '', 'order_no' => 'SI-SAMPLE-1', 'total' => money($sum), 'payment_method' => 'Prepaid', 'track_url' => '#', 'pay_url' => '#', 'invoice_url' => '#', 'review_url' => '#',
            'courier' => 'Delhivery', 'tracking_no' => '1234567890', 'tracking_url' => '#', 'city' => 'New Delhi', 'delivery_days' => (string) Settings::get('delivery_days', '3–7'), 'cart_url' => '#', 'cart_total' => money($sum), 'cart_count' => (string) count($names),
            'cart_items' => $table . '</table>',
            'order_summary' => $table . '<tr><td style="padding:10px 0;font-weight:700;font-size:16px">Total</td><td align="right" style="font-weight:700;font-size:16px">' . money($sum) . '</td></tr></table><p style="margin:14px 0 4px;font-weight:600">Delivering to</p><p style="margin:0;color:#6b5f5a">Asha Verma<br>12 Sample Street<br>New Delhi, Delhi – 110001</p>',
        ];
    }
}
