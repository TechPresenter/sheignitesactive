<?php
declare(strict_types=1);

/**
 * Two-step sign-in with an authenticator app (Google Authenticator, Microsoft Authenticator, Authy…).
 * Standard time-based codes: 6 digits, new every 30 seconds (RFC 6238, HMAC-SHA1).
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public const PERIOD = 30;

    public static function newSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function base32Encode(string $raw): string
    {
        $bits = '';
        foreach (str_split($raw) as $ch) {
            $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function base32Decode(string $s): string
    {
        $s = strtoupper((string) preg_replace('/[^A-Za-z2-7]/', '', $s));
        $bits = '';
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $s[$i])), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $out .= chr(bindec($chunk));
            }
        }
        return $out;
    }

    /** The 6-digit code for a time step (default: now). */
    public static function code(string $secret, ?int $step = null): string
    {
        $step ??= intdiv(time(), self::PERIOD);
        $hash = hash_hmac('sha1', pack('N2', 0, $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Check a typed code. Accepts the current code and one either side (phone clocks drift).
     * Returns the time step that matched, or null. A step at or before $lastStep is refused, so a code cannot be used twice.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $code = (string) preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6 || $secret === '') {
            return null;
        }
        $now = intdiv(time(), self::PERIOD);
        foreach ([0, -1, 1] as $drift) {
            $step = $now + $drift;
            if (($lastStep === null || $step > $lastStep) && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    /** What the authenticator app reads from the QR code. */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
    }

    public static function pretty(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    /* ------------------------------------------------------------------ keeping the key safe in the database */

    /** A random key kept in the private storage folder, so a copy of the database alone cannot produce sign-in codes. */
    private static function appKey(): string
    {
        static $key = null;
        if ($key !== null) {
            return $key;
        }
        $file = dirname(__DIR__) . '/storage/app.key';
        $hex = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if (!preg_match('/^[a-f0-9]{64}$/', $hex)) {
            $hex = bin2hex(random_bytes(32));
            if (@file_put_contents($file, $hex, LOCK_EX) === false) {
                throw new RuntimeException('The storage folder is not writable, so two-step sign-in cannot be set up.');
            }
            @chmod($file, 0600);
        }
        return $key = (string) hex2bin($hex);
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::appKey(), OPENSSL_RAW_DATA, $iv, $tag);
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $stored): string
    {
        if (!$stored || !str_starts_with($stored, 'v1:')) {
            return '';
        }
        $raw = (string) base64_decode(substr($stored, 3), true);
        if (strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::appKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? '' : $plain;
    }

    /* ------------------------------------------------------------------ backup codes */

    /** Eight one-time codes for when the phone is not at hand. Returns [codes to show once, hashes to store]. */
    public static function backupCodes(int $count = 8): array
    {
        $plain = [];
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        while (count($plain) < $count) {
            $c = '';
            for ($i = 0; $i < 10; $i++) {
                $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $plain[] = substr($c, 0, 5) . '-' . substr($c, 5);
        }
        return [$plain, array_map([self::class, 'backupHash'], $plain)];
    }

    public static function backupHash(string $code): string
    {
        return hash_hmac('sha256', strtolower((string) preg_replace('/[^a-z0-9]/i', '', $code)), self::appKey());
    }

    /** Use up a backup code. Returns the remaining hashes when it matched, or null. */
    public static function useBackup(?string $storedJson, string $code): ?array
    {
        $list = json_decode((string) $storedJson, true);
        if (!is_array($list) || strlen((string) preg_replace('/[^a-z0-9]/i', '', $code)) !== 10) {
            return null;
        }
        $hash = self::backupHash($code);
        foreach ($list as $i => $h) {
            if (is_string($h) && hash_equals($h, $hash)) {
                unset($list[$i]);
                return array_values($list);
            }
        }
        return null;
    }

    /**
     * Check what an admin typed at the second step against their account row: an app code or a backup code.
     * Saves the used step / used-up backup code. Returns 'app', 'backup' or ''.
     */
    public static function check(array $admin, string $typed): string
    {
        $secret = self::decrypt($admin['totp_secret'] ?? '');
        if ($secret === '') {
            return '';
        }
        $step = self::verify($secret, $typed, isset($admin['totp_last_step']) ? (int) $admin['totp_last_step'] : null);
        if ($step !== null) {
            db_update('admin_users', ['totp_last_step' => $step], 'id = ?', [$admin['id']]);
            return 'app';
        }
        $left = self::useBackup($admin['totp_backup'] ?? null, $typed);
        if ($left !== null) {
            db_update('admin_users', ['totp_backup' => json_encode($left)], 'id = ?', [$admin['id']]);
            return 'backup';
        }
        return '';
    }
}
