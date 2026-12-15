<?php
declare(strict_types=1);

/**
 * Built-in SMTP mailer with a database queue, retries and a delivery log.
 *
 *  Mailer::queue($to, $subject, $html)       -> enqueue (returns queue id)
 *  Mailer::processQueue($limit)              -> deliver due messages (cron)
 *  Mailer::sendNow($to, $subject, $html)     -> direct SMTP send (used by processQueue)
 *
 * Retries use exponential back-off: 2, 4, 8, 16, 32 minutes, up to mail.max_attempts.
 */
final class Mailer
{
    public static function queue(string $toEmail, string $subject, string $html, ?string $toName = null, string $type = 'general', array $meta = []): int
    {
        return db_insert('email_queue', [
            'to_email'     => $toEmail,
            'to_name'      => $toName,
            'subject'      => $subject,
            'body_html'    => $html,
            'type'         => $type,
            'meta'         => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            'status'       => 'pending',
            'attempts'     => 0,
            'scheduled_at' => now(),
            'created_at'   => now(),
        ]);
    }

    /** Deliver up to $limit due messages. Returns [sent, failed]. */
    public static function processQueue(int $limit = 20): array
    {
        $sent = 0;
        $failed = 0;
        if (!cfg('mail.enabled')) {
            return [0, 0]; // SMTP not switched on yet: keep messages queued, do not burn retries
        }
        $rows = db_all(
            "SELECT * FROM email_queue WHERE status IN ('pending','retry') AND scheduled_at <= NOW() ORDER BY id ASC LIMIT " . (int) $limit
        );
        $max = (int) cfg('mail.max_attempts', 5);
        foreach ($rows as $row) {
            dbq("UPDATE email_queue SET status = 'sending' WHERE id = ?", [$row['id']]);
            $attempt = (int) $row['attempts'] + 1;
            try {
                if (!cfg('mail.enabled')) {
                    throw new RuntimeException('SMTP disabled in config (mail.enabled = false).');
                }
                self::sendNow($row['to_email'], $row['subject'], $row['body_html'], $row['to_name']);
                dbq("UPDATE email_queue SET status = 'sent', attempts = ?, sent_at = NOW(), last_error = NULL WHERE id = ?", [$attempt, $row['id']]);
                self::log($row, $attempt, 'sent', null);
                $sent++;
            } catch (Throwable $e) {
                $err = mb_substr($e->getMessage(), 0, 1000);
                if ($attempt >= $max) {
                    dbq("UPDATE email_queue SET status = 'failed', attempts = ?, last_error = ? WHERE id = ?", [$attempt, $err, $row['id']]);
                } else {
                    $delay = (2 ** $attempt); // minutes
                    dbq("UPDATE email_queue SET status = 'retry', attempts = ?, last_error = ?, scheduled_at = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?", [$attempt, $err, $delay, $row['id']]);
                }
                self::log($row, $attempt, 'failed', $err);
                $failed++;
            }
        }
        return [$sent, $failed];
    }

    private static function log(array $row, int $attempt, string $status, ?string $error): void
    {
        db_insert('email_log', [
            'queue_id'   => $row['id'],
            'to_email'   => $row['to_email'],
            'subject'    => $row['subject'],
            'attempt'    => $attempt,
            'status'     => $status,
            'error'      => $error,
            'created_at' => now(),
        ]);
    }

    /** Raw SMTP delivery (AUTH LOGIN, STARTTLS or implicit SSL). */
    public static function sendNow(string $toEmail, string $subject, string $html, ?string $toName = null): void
    {
        $host = (string) cfg('mail.host');
        $port = (int) cfg('mail.port', 587);
        $enc  = strtolower((string) cfg('mail.encryption', 'tls'));
        $user = (string) cfg('mail.username');
        $pass = (string) cfg('mail.password');
        $fromEmail = (string) cfg('mail.from_email');
        $fromName  = (string) cfg('mail.from_name', 'SHE IGNITES');
        $replyTo   = (string) cfg('mail.reply_to');

        if ($host === '' || $fromEmail === '') {
            throw new RuntimeException('SMTP host / from address not configured.');
        }

        $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new RuntimeException("SMTP connect failed: $errstr ($errno)");
        }
        stream_set_timeout($fp, 20);

        $read = function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $expect = function (string $cmd, array $codes) use ($fp, $read): string {
            if ($cmd !== '') {
                fwrite($fp, $cmd . "\r\n");
            }
            $resp = $read();
            $code = (int) substr($resp, 0, 3);
            if (!in_array($code, $codes, true)) {
                fclose($fp);
                throw new RuntimeException('SMTP error after "' . preg_replace('/^AUTH.*|^[A-Za-z0-9+\/=]{20,}$/', '[hidden]', $cmd) . '": ' . trim($resp));
            }
            return $resp;
        };

        $expect('', [220]);
        $ehloHost = parse_url((string) cfg('app.url'), PHP_URL_HOST) ?: 'localhost';
        $expect("EHLO $ehloHost", [250]);
        if ($enc === 'tls') {
            $expect('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);
                throw new RuntimeException('STARTTLS negotiation failed.');
            }
            $expect("EHLO $ehloHost", [250]);
        }
        if ($user !== '') {
            $expect('AUTH LOGIN', [334]);
            $expect(base64_encode($user), [334]);
            $expect(base64_encode($pass), [235]);
        }
        $expect('MAIL FROM:<' . $fromEmail . '>', [250]);
        $expect('RCPT TO:<' . $toEmail . '>', [250, 251]);
        $expect('DATA', [354]);

        $boundary = 'si_' . random_token(8);
        $text = trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/p>|<\/tr>/i', "\n", $html))));
        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encodeName($fromName) . ' <' . $fromEmail . '>',
            'To: ' . ($toName ? self::encodeName($toName) . ' ' : '') . '<' . $toEmail . '>',
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . random_token(12) . '@' . $ehloHost . '>',
            'MIME-Version: 1.0',
            'X-Mailer: SheIgnites-Mailer',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        if ($replyTo !== '') {
            $headers[] = 'Reply-To: <' . $replyTo . '>';
        }
        $body  = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
        $body .= "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
        $body .= "--$boundary--\r\n";

        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        $message = str_replace("\r\n.", "\r\n..", $message);
        fwrite($fp, $message . "\r\n.\r\n");
        $resp = $read();
        if ((int) substr($resp, 0, 3) !== 250) {
            fclose($fp);
            throw new RuntimeException('SMTP rejected message: ' . trim($resp));
        }
        fwrite($fp, "QUIT\r\n");
        fclose($fp);
    }

    private static function encodeHeader(string $s): string
    {
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private static function encodeName(string $s): string
    {
        return '"' . addslashes(self::encodeHeader($s)) . '"';
    }

    /* ---------- Marketing consent ---------- */

    public static function unsubscribeToken(string $email): string
    {
        $secret = (string) Settings::get('app_secret', '');
        if ($secret === '') {
            $secret = random_token(24);
            Settings::set('app_secret', $secret);
        }
        return substr(hash_hmac('sha256', strtolower(trim($email)), $secret), 0, 32);
    }

    public static function unsubscribeUrl(string $email): string
    {
        return rtrim((string) cfg('app.url'), '/') . '/unsubscribe?e=' . rawurlencode(strtolower(trim($email))) . '&t=' . self::unsubscribeToken($email);
    }

    /** Footer appended to marketing emails (campaigns, cart recovery, win-back). */
    public static function unsubscribeFooter(string $email): string
    {
        return '<p style="margin:26px 0 0;padding-top:14px;border-top:1px solid #eee;font-size:12px;color:#999">You are receiving this because you shopped or signed up at SHE IGNITES. <a href="' . e(self::unsubscribeUrl($email)) . '" style="color:#999">Unsubscribe</a></p>';
    }

    /** True when the address has opted out of marketing email. */
    public static function isUnsubscribed(string $email): bool
    {
        return (bool) db_val('SELECT 1 FROM newsletter_subscribers WHERE email = ? AND active = 0', [strtolower(trim($email))]);
    }

    /* ---------- Templates ---------- */

    public static function layout(string $title, string $inner): string
    {
        $store = Settings::get('store_name', 'SHE IGNITES ACTIVE & CO');
        $url = rtrim((string) cfg('app.url'), '/');
        $logo = $url . '/uploads/brand/logo.jpg?v=' . (int) @filemtime(rtrim((string) cfg('uploads.dir'), '/\\') . '/brand/logo.jpg');
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . e($title) . '</title></head>'
            . '<body style="margin:0;background:#f3f4f6;font-family:Helvetica,Arial,sans-serif;color:#2b2b2b">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 0"><tr><td align="center">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden">'
            . '<tr><td style="padding:22px 32px;text-align:center;background:#fdf9f0;border-bottom:1px solid #efe6d8">'
            . '<img src="' . e($logo) . '" alt="' . e($store) . '" width="136" height="136" style="border-radius:50%;display:block;margin:0 auto;border:0"></td></tr>'
            . '<tr><td style="padding:28px 32px;font-size:15px;line-height:1.6">' . $inner . '</td></tr>'
            . '<tr><td style="padding:18px 32px;background:#f7f7f7;border-top:1px solid #e6e6e6;font-size:12px;color:#9b8b85;text-align:center">'
            . e($store) . ' · ' . e((string) Settings::get('store_address', '')) . '<br>'
            . 'GSTIN ' . e((string) Settings::get('gstin', '')) . ' · <a href="' . e($url) . '" style="color:#ca2329">' . e($url) . '</a></td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    public static function orderConfirmation(array $order, array $items): string
    {
        $rows = '';
        foreach ($items as $it) {
            $rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid #f0e8e3">' . e($it['name'])
                . '<div style="font-size:12px;color:#9b8b85">' . e(trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? ''))) . ' × ' . (int) $it['qty'] . '</div></td>'
                . '<td align="right" style="padding:8px 0;border-bottom:1px solid #f0e8e3">' . money($it['total']) . '</td></tr>';
        }
        $url = rtrim((string) cfg('app.url'), '/') . '/track?order=' . urlencode($order['order_no']) . '&email=' . urlencode($order['email']);
        $inner = '<h2 style="margin:0 0 6px;font-weight:600">Thank you, ' . e($order['name']) . '!</h2>'
            . '<p style="margin:0 0 18px;color:#6b5f5a">Your order <strong>' . e($order['order_no']) . '</strong> has been received'
            . ($order['payment_method'] === 'cod' ? ' and will be paid on delivery.' : ' and payment is confirmed.') . '</p>'
            . '<table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px">' . $rows
            . '<tr><td style="padding:8px 0;color:#6b5f5a">Subtotal</td><td align="right" style="padding:8px 0">' . money($order['subtotal']) . '</td></tr>'
            . ((float) $order['discount'] > 0 ? '<tr><td style="padding:4px 0;color:#6b5f5a">Discount' . ($order['coupon_code'] ? ' (' . e($order['coupon_code']) . ')' : '') . '</td><td align="right">-' . money($order['discount']) . '</td></tr>' : '')
            . '<tr><td style="padding:4px 0;color:#6b5f5a">Shipping</td><td align="right">' . ((float) $order['shipping_fee'] > 0 ? money($order['shipping_fee']) : 'Free') . '</td></tr>'
            . ((float) $order['cod_fee'] > 0 ? '<tr><td style="padding:4px 0;color:#6b5f5a">COD fee</td><td align="right">' . money($order['cod_fee']) . '</td></tr>' : '')
            . '<tr><td style="padding:10px 0;font-weight:700;font-size:16px">Total</td><td align="right" style="padding:10px 0;font-weight:700;font-size:16px">' . money($order['total']) . '</td></tr>'
            . '<tr><td colspan="2" style="font-size:12px;color:#9b8b85">Includes GST ' . money($order['tax']) . '</td></tr></table>'
            . '<p style="margin:22px 0 6px;font-weight:600">Delivering to</p>'
            . '<p style="margin:0;color:#6b5f5a">' . e($order['name']) . '<br>' . e($order['address1']) . ($order['address2'] ? '<br>' . e($order['address2']) : '')
            . '<br>' . e($order['city']) . ', ' . e($order['state']) . ' – ' . e($order['pincode']) . '<br>' . e($order['phone']) . '</p>'
            . '<p style="margin:24px 0 0"><a href="' . e($url) . '" style="background:#ca2329;color:#fff;text-decoration:none;padding:12px 22px;border-radius:999px;display:inline-block;font-size:14px">Track your order</a></p>'
            . '<p style="margin:18px 0 0;font-size:13px;color:#9b8b85">Orders are processed within ' . e((string) Settings::get('processing_days', '1–2')) . ' business days and delivered in ' . e((string) Settings::get('delivery_days', '3–7')) . ' business days after dispatch.</p>';
        return self::layout('Order ' . $order['order_no'] . ' confirmed', $inner);
    }

    public static function shippedNotice(array $order): string
    {
        $inner = '<h2 style="margin:0 0 6px;font-weight:600">Your order is on its way</h2>'
            . '<p style="margin:0 0 14px;color:#6b5f5a">Order <strong>' . e($order['order_no']) . '</strong> has been dispatched.</p>'
            . ($order['courier'] ? '<p style="margin:0">Courier: <strong>' . e($order['courier']) . '</strong><br>Tracking ID: <strong>' . e((string) $order['tracking_no']) . '</strong>'
                . ($order['tracking_url'] ? '<br><a href="' . e($order['tracking_url']) . '" style="color:#ca2329">Track shipment</a>' : '') . '</p>' : '')
            . '<p style="margin:18px 0 0;font-size:13px;color:#9b8b85">Tracking updates come from the courier and may take a few hours to refresh.</p>';
        return self::layout('Order ' . $order['order_no'] . ' shipped', $inner);
    }

    public static function passwordReset(string $name, string $link): string
    {
        $inner = '<h2 style="margin:0 0 6px;font-weight:600">Reset your password</h2>'
            . '<p style="margin:0 0 16px;color:#6b5f5a">Hi ' . e($name) . ', click the button below to choose a new password. The link is valid for 1 hour.</p>'
            . '<p><a href="' . e($link) . '" style="background:#ca2329;color:#fff;text-decoration:none;padding:12px 22px;border-radius:999px;display:inline-block;font-size:14px">Choose new password</a></p>'
            . '<p style="font-size:13px;color:#9b8b85">If you did not request this, you can ignore this email.</p>';
        return self::layout('Reset your password', $inner);
    }
    public static function loginCode(string $name, string $code, int $minutes): string
    {
        $inner = '<h2 style="margin:0 0 6px;font-weight:600">Your sign-in code</h2>'
            . '<p style="margin:0 0 16px;color:#6b5f5a">Hi ' . e($name) . ', use this code to sign in to your account. It is valid for ' . $minutes . ' minutes and works once.</p>'
            . '<p style="margin:0 0 18px;font-size:34px;letter-spacing:.32em;font-weight:700;color:#1c1c1e;background:#f7f7f7;border:1px dashed #d9d9d9;border-radius:12px;padding:16px 0;text-align:center">' . e($code) . '</p>'
            . '<p style="font-size:13px;color:#9b8b85">Never share this code with anyone. Our team will never ask for it. If you did not try to sign in, you can ignore this email and your account stays safe.</p>';
        return self::layout('Your sign-in code', $inner);
    }
}
