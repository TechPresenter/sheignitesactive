<?php
declare(strict_types=1);

require_once __DIR__ . '/Http.php';

/**
 * Snapkio WhatsApp Business API (https://snapkio.com/api/v1).
 * Auth: Authorization: Bearer sk_live_...   Sending needs the inbox.reply scope.
 * Outside the 24-hour window only approved templates can be sent, so every send here is a template.
 */
final class Snapkio
{
    private const BASE = 'https://snapkio.com/api/v1';

    public static function enabled(): bool
    {
        return Settings::bool('snapkio_enabled') && Settings::get('snapkio_api_key') && Settings::get('snapkio_phone_number_id');
    }

    private static function headers(array $extra = []): array
    {
        return array_merge(['Authorization: Bearer ' . Settings::get('snapkio_api_key')], $extra);
    }

    /** 10-digit Indian mobile -> +91XXXXXXXXXX */
    public static function e164(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone);
        if (strlen($d) === 10) {
            $d = '91' . $d;
        }
        return '+' . ltrim($d, '0');
    }

    /** Send an approved template now. Returns the Snapkio message id. */
    public static function sendTemplate(string $phone, string $template, array $bodyParams = [], ?string $language = null, ?string $idempotencyKey = null): string
    {
        $payload = [
            'phoneNumberId' => (string) Settings::get('snapkio_phone_number_id'),
            'to'       => self::e164($phone),
            'type'     => 'template',
            'name'     => $template,
            'language' => $language ?: (string) Settings::get('snapkio_language', 'en'),
        ];
        if ($bodyParams) {
            $payload['params'] = ['body' => array_values(array_map('strval', $bodyParams))];
        }
        $headers = self::headers($idempotencyKey ? ['Idempotency-Key: ' . substr(preg_replace('/[^A-Za-z0-9_\-:.]/', '-', $idempotencyKey), 0, 120)] : []);
        $res = Http::request('POST', self::BASE . '/whatsapp/messages', $headers, $payload);
        if (!in_array($res['status'], [200, 201, 202], true)) {
            $msg = $res['data']['error']['message'] ?? ('HTTP ' . $res['status']);
            $code = $res['data']['error']['code'] ?? '';
            throw new RuntimeException('Snapkio ' . $code . ': ' . $msg, $res['status']);
        }
        return (string) ($res['data']['id'] ?? '');
    }

    /** Approved templates in the workspace (for the admin picker). */
    public static function templates(): array
    {
        $res = Http::request('GET', self::BASE . '/whatsapp/templates', self::headers());
        if ($res['status'] !== 200) {
            throw new RuntimeException('Snapkio: ' . ($res['data']['error']['message'] ?? 'HTTP ' . $res['status']));
        }
        return $res['data']['items'] ?? $res['data']['data'] ?? (array_is_list($res['data']) ? $res['data'] : []);
    }

    /** Create or update a contact with opt-in so it appears in the Snapkio CRM. */
    public static function upsertContact(string $phone, string $name, ?string $email, bool $optIn, string $source = 'website'): void
    {
        $payload = ['phoneE164' => self::e164($phone), 'name' => $name];
        if ($email) {
            $payload['email'] = $email;
        }
        if ($optIn) {
            $payload['optIn'] = ['status' => 'opted_in', 'source' => $source];
        }
        Http::request('POST', self::BASE . '/contacts', self::headers(), $payload, 15);
    }

    /* ---------- Local queue (rate-limited sending for automations & campaigns) ---------- */

    public static function queue(string $phone, string $template, array $params, string $source, ?string $scheduledAt = null): int
    {
        return db_insert('whatsapp_log', [
            'to_phone' => preg_replace('/\D/', '', $phone), 'template' => $template,
            'params' => json_encode(array_values($params), JSON_UNESCAPED_UNICODE), 'source' => $source,
            'status' => 'queued', 'attempts' => 0, 'scheduled_at' => $scheduledAt ?: now(), 'created_at' => now(),
        ]);
    }

    /** Deliver queued messages. Returns [sent, failed]. */
    public static function processQueue(int $limit = 80): array
    {
        if (!self::enabled()) {
            return [0, 0];
        }
        $sent = 0;
        $failed = 0;
        foreach (db_all("SELECT * FROM whatsapp_log WHERE status = 'queued' AND scheduled_at <= NOW() ORDER BY id LIMIT " . (int) $limit) as $row) {
            try {
                $id = self::sendTemplate($row['to_phone'], $row['template'], json_decode((string) $row['params'], true) ?: [], null, 'si-wa-' . $row['id']);
                dbq("UPDATE whatsapp_log SET status = 'sent', provider_id = ?, sent_at = NOW(), attempts = attempts + 1, error = NULL WHERE id = ?", [$id, $row['id']]);
                $sent++;
            } catch (Throwable $e) {
                $attempts = (int) $row['attempts'] + 1;
                $retryable = in_array($e->getCode(), [429, 500, 502, 503, 504, 0], true) && $attempts < 4;
                if ($retryable) {
                    dbq('UPDATE whatsapp_log SET attempts = ?, error = ?, scheduled_at = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?', [$attempts, mb_substr($e->getMessage(), 0, 480), 2 ** $attempts, $row['id']]);
                } else {
                    dbq("UPDATE whatsapp_log SET status = 'failed', attempts = ?, error = ? WHERE id = ?", [$attempts, mb_substr($e->getMessage(), 0, 480), $row['id']]);
                }
                $failed++;
                if ($e->getCode() === 429) {
                    break; // respect the rate limit, continue on next cron run
                }
            }
        }
        return [$sent, $failed];
    }
}
