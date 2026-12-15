<?php
declare(strict_types=1);

/**
 * Store security in one place: sign-out rules, sign-in lockout, request throttling, upload checks and blocked addresses.
 * Every number here can be changed from Admin → Security.
 */
final class Security
{
    public static function defaults(): array
    {
        return [
            'admin_idle_minutes' => 30,     // admin is signed out after this long without activity
            'admin_max_hours' => 12,        // ... and after this long in total, even when active
            'customer_idle_days' => 14,     // customers are signed out after this many days away (0 = never)
            'login_max_attempts' => 5,      // wrong passwords before an account is locked
            'login_lock_minutes' => 15,
            'api_throttle' => true,
            'api_per_minute' => 300,        // requests one network address may make to the store API each minute
            'upload_max_mb' => 5,
            'allow_svg' => true,
            'bind_admin_device' => true,    // an admin session only works in the browser that signed in
            'notify_admin_login' => true,   // email the admin when their account signs in from a new address
            'require_admin_2fa' => false,   // every admin must set up an authenticator app before using the admin
            'blocked_ips' => [],
        ];
    }

    public static function cfg(): array
    {
        static $c = null;
        if ($c === null) {
            try {
                $saved = json_decode((string) Settings::get('security', ''), true);
            } catch (Throwable) {
                $saved = null;
            }
            $c = self::clean(is_array($saved) ? $saved : []);
        }
        return $c;
    }

    public static function clean(array $in): array
    {
        $d = self::defaults();
        $int = fn(string $k, int $min, int $max) => max($min, min($max, (int) ($in[$k] ?? $d[$k])));
        $bool = fn(string $k) => array_key_exists($k, $in) ? !empty($in[$k]) : $d[$k];
        $ips = $in['blocked_ips'] ?? [];
        if (is_string($ips)) {
            $ips = preg_split('/[\s,;]+/', $ips) ?: [];
        }
        $ips = array_values(array_unique(array_filter(array_map('trim', (array) $ips), fn($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false)));
        return [
            'admin_idle_minutes' => $int('admin_idle_minutes', 5, 720),
            'admin_max_hours' => $int('admin_max_hours', 1, 168),
            'customer_idle_days' => $int('customer_idle_days', 0, 90),
            'login_max_attempts' => $int('login_max_attempts', 3, 20),
            'login_lock_minutes' => $int('login_lock_minutes', 1, 1440),
            'api_throttle' => $bool('api_throttle'),
            'api_per_minute' => $int('api_per_minute', 60, 3000),
            'upload_max_mb' => $int('upload_max_mb', 1, 50),
            'allow_svg' => $bool('allow_svg'),
            'bind_admin_device' => $bool('bind_admin_device'),
            'notify_admin_login' => $bool('notify_admin_login'),
            'require_admin_2fa' => $bool('require_admin_2fa'),
            'blocked_ips' => array_slice($ips, 0, 500),
        ];
    }

    /* ------------------------------------------------------------------ Headers and blocked addresses */

    /** Headers for HTML pages. $private adds no-store for signed-in areas. */
    public static function headers(bool $private = false): void
    {
        if (headers_sent()) {
            return;
        }
        header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        if ($private) {
            header('Cache-Control: no-store, private');
            header('X-Robots-Tag: noindex, nofollow');
        }
    }

    public static function blocked(): bool
    {
        $ips = self::cfg()['blocked_ips'];
        return $ips && in_array(client_ip(), $ips, true);
    }

    /* ------------------------------------------------------------------ Throttling */

    /**
     * Count one request for this address in the current time slot. Returns the seconds to wait when the address is over $max, else 0.
     * One small row per address per slot, so it stays cheap on every API call.
     */
    public static function throttle(string $bucket, int $max, int $windowSeconds = 60): int
    {
        try {
            $now = time();
            $slot = intdiv($now, $windowSeconds);
            $ip = self::throttleKey();
            dbq('INSERT INTO rate_counters (bucket, ip, slot, hits, expires_at) VALUES (?, ?, ?, 1, ?) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $ip, $slot, $now + $windowSeconds * 2]);
            $hits = (int) db_val('SELECT hits FROM rate_counters WHERE bucket = ? AND ip = ? AND slot = ?', [$bucket, $ip, $slot]);
            return $hits > $max ? max(1, ($slot + 1) * $windowSeconds - $now) : 0;
        } catch (Throwable) {
            return 0; // never block shoppers because the counter itself failed
        }
    }

    /**
     * Who a request counts against. Normally the network address. If the site sits behind a CDN whose edge address
     * we do not treat as trusted, every shopper would share that one address, so the forwarded address is added:
     * the limit can then never lock real shoppers out together.
     */
    private static function throttleKey(): string
    {
        $ip = client_ip();
        $fwd = trim(explode(',', (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if ($fwd !== '' && $fwd !== $ip && filter_var($fwd, FILTER_VALIDATE_IP)) {
            $ip .= '>' . $fwd;
        }
        return strlen($ip) > 45 ? substr(sha1($ip), 0, 40) : $ip;
    }

    /* ------------------------------------------------------------------ Sign-in lockout */

    private static function who(string $identifier): string
    {
        return mb_substr(strtolower(trim($identifier)), 0, 190);
    }

    /** Seconds left on the lock for this account (0 when it is not locked). */
    public static function lockedFor(string $kind, string $identifier): int
    {
        $c = self::cfg();
        try {
            $since = date('Y-m-d H:i:s', time() - $c['login_lock_minutes'] * 60);
            $row = db_row('SELECT COUNT(*) AS n, MAX(created_at) AS last FROM login_attempts WHERE kind = ? AND identifier = ? AND created_at > ?', [$kind, self::who($identifier), $since]);
            if (!$row || (int) $row['n'] < $c['login_max_attempts']) {
                return 0;
            }
            return max(0, strtotime((string) $row['last']) + $c['login_lock_minutes'] * 60 - time());
        } catch (Throwable) {
            return 0;
        }
    }

    public static function loginFailed(string $kind, string $identifier): void
    {
        try {
            db_insert('login_attempts', ['kind' => $kind, 'identifier' => self::who($identifier), 'ip' => client_ip(), 'created_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable) {
            // the sign-in answer does not depend on this record
        }
    }

    public static function loginCleared(string $kind, string $identifier): void
    {
        try {
            dbq('DELETE FROM login_attempts WHERE kind = ? AND identifier = ?', [$kind, self::who($identifier)]);
        } catch (Throwable) {
        }
    }

    public static function waitText(int $seconds): string
    {
        return $seconds >= 90 ? (int) ceil($seconds / 60) . ' minutes' : max(1, $seconds) . ' seconds';
    }

    /* ------------------------------------------------------------------ Sessions */

    public static function epoch(string $who = 'admin'): int
    {
        try {
            return (int) Settings::get($who === 'admin' ? 'security_epoch' : 'security_epoch_customers', '0');
        } catch (Throwable) {
            return 0;
        }
    }

    /** Sign everyone of this kind out everywhere: sessions made before now stop working. */
    public static function signOutAll(string $who): void
    {
        Settings::set($who === 'admin' ? 'security_epoch' : 'security_epoch_customers', (string) time());
    }

    public static function uaHash(): string
    {
        return substr(sha1((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
    }

    /** Short fingerprint of a password hash: when the password changes, sessions holding the old fingerprint end. */
    public static function sig(?string $passwordHash): string
    {
        return substr(sha1((string) $passwordHash), 0, 16);
    }

    public static function adminSignedIn(int $adminId, ?string $passwordHash): void
    {
        $_SESSION['admin_id'] = $adminId;
        $_SESSION['admin_seen'] = $_SESSION['admin_since'] = time();
        $_SESSION['admin_epoch'] = self::epoch('admin');
        $_SESSION['admin_ua'] = self::uaHash();
        $_SESSION['admin_sig'] = self::sig($passwordHash);
        unset($_SESSION['admin_out']);
    }

    public static function adminSignOut(string $why = ''): void
    {
        unset($_SESSION['admin_id'], $_SESSION['admin_seen'], $_SESSION['admin_since'], $_SESSION['admin_epoch'], $_SESSION['admin_ua'], $_SESSION['admin_sig'], $_SESSION['admin_csrf']);
        if ($why !== '') {
            $_SESSION['admin_out'] = $why;
        }
    }

    public static function customerSignedIn(int $customerId, ?string $passwordHash): void
    {
        $_SESSION['customer_id'] = $customerId;
        $_SESSION['customer_seen'] = time();
        $_SESSION['customer_epoch'] = self::epoch('customers');
        $_SESSION['customer_sig'] = self::sig($passwordHash);
    }

    public static function customerSignOut(): void
    {
        unset($_SESSION['customer_id'], $_SESSION['customer_seen'], $_SESSION['customer_epoch'], $_SESSION['customer_sig'], $_SESSION['otp_login_at']);
    }

    /** Seconds until the signed-in admin is signed out for inactivity. */
    public static function adminIdleLeft(): int
    {
        if (empty($_SESSION['admin_id'])) {
            return 0;
        }
        $c = self::cfg();
        $idle = (int) ($_SESSION['admin_seen'] ?? time()) + $c['admin_idle_minutes'] * 60 - time();
        $total = (int) ($_SESSION['admin_since'] ?? time()) + $c['admin_max_hours'] * 3600 - time();
        return max(0, min($idle, $total));
    }

    /**
     * Apply the sign-out rules to this request's session. Call right after the session starts.
     * $area 'admin' counts as admin activity; 'store' counts as customer activity; $touch false only checks.
     */
    public static function sessionGuard(string $area, bool $touch = true): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $c = self::cfg();
        $now = time();
        if (!empty($_SESSION['admin_id'])) {
            $seen = (int) ($_SESSION['admin_seen'] ?? 0);
            $since = (int) ($_SESSION['admin_since'] ?? 0);
            $why = '';
            if ($seen && $now - $seen > $c['admin_idle_minutes'] * 60) {
                $why = 'idle';
            } elseif ($since && $now - $since > $c['admin_max_hours'] * 3600) {
                $why = 'max';
            } elseif (isset($_SESSION['admin_epoch']) && (int) $_SESSION['admin_epoch'] !== self::epoch('admin')) {
                $why = 'all';
            } elseif ($c['bind_admin_device'] && isset($_SESSION['admin_ua']) && !hash_equals((string) $_SESSION['admin_ua'], self::uaHash())) {
                $why = 'device';
            }
            if ($why !== '') {
                self::adminSignOut($why);
            } elseif ($area === 'admin') {
                if ($touch || !$seen) {
                    $_SESSION['admin_seen'] = $now;
                }
                $_SESSION['admin_since'] = $since ?: $now;
                $_SESSION['admin_epoch'] ??= self::epoch('admin');
                $_SESSION['admin_ua'] ??= self::uaHash();
            }
        }
        if (!empty($_SESSION['customer_id'])) {
            $seen = (int) ($_SESSION['customer_seen'] ?? 0);
            $away = $c['customer_idle_days'] > 0 && $seen && $now - $seen > $c['customer_idle_days'] * 86400;
            $ended = isset($_SESSION['customer_epoch']) && (int) $_SESSION['customer_epoch'] !== self::epoch('customers');
            if ($away || $ended) {
                self::customerSignOut();
            } elseif ($area === 'store' && $now - $seen > 300) {
                $_SESSION['customer_seen'] = $now;
                $_SESSION['customer_epoch'] ??= self::epoch('customers');
            }
        }
    }

    /** Remove stale session files: visitors who never signed in after a day, everyone after the cookie lifetime. Run from cron. */
    public static function gcSessions(): int
    {
        $dir = dirname(__DIR__) . '/storage/sessions';
        if (!is_dir($dir) || session_save_path() === '' || realpath((string) session_save_path()) !== realpath($dir)) {
            return 0;
        }
        $life = max(86400, (int) cfg('session.lifetime', 1209600));
        $now = time();
        $removed = 0;
        foreach (glob($dir . '/sess_*') ?: [] as $file) {
            $age = $now - (int) @filemtime($file);
            if ($age < 86400) {
                continue;
            }
            $drop = $age > $life;
            if (!$drop) {
                $data = (string) @file_get_contents($file, false, null, 0, 65536);
                $drop = !str_contains($data, 'customer_id|') && !str_contains($data, 'admin_id|');
            }
            if ($drop && @unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /* ------------------------------------------------------------------ Uploads */

    public static function phpBytes(string $ini): int
    {
        $v = trim((string) ini_get($ini));
        if ($v === '' || $v === '-1') {
            return PHP_INT_MAX;
        }
        $n = (float) $v;
        return (int) match (strtolower(substr($v, -1))) {
            'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n,
        };
    }

    /** The largest single file an upload form will accept: the admin setting, capped by what PHP on this server allows. */
    public static function uploadMaxBytes(): int
    {
        return (int) min(self::cfg()['upload_max_mb'] * 1048576, self::phpBytes('upload_max_filesize'), self::phpBytes('post_max_size'));
    }

    public static function sizeText(int $bytes): string
    {
        return $bytes >= 1048576 ? rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.') . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    /** True when the browser sent a form bigger than PHP accepts: PHP then drops every field, which used to look like an expired session. */
    public static function postTooLarge(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES)
            && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > self::phpBytes('post_max_size');
    }

    public static function uploadError(int $code): string
    {
        $max = self::sizeText(self::uploadMaxBytes());
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "That file is too large. The limit is $max per file.",
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
            default => 'The server could not save the upload (code ' . $code . '). Please try again.',
        };
    }

    /** SVG files can carry scripts; accept only plain drawings. */
    public static function svgSafe(string $path): bool
    {
        $svg = (string) @file_get_contents($path, false, null, 0, 2097152);
        if ($svg === '' || stripos($svg, '<svg') === false) {
            return false;
        }
        return !preg_match('~<\s*(script|foreignObject|iframe|embed|object|audio|video|link|meta|style\s[^>]*@import)|\son[a-z]+\s*=|javascript:|<!ENTITY|<!DOCTYPE[^>]*\[|(?:xlink:)?href\s*=\s*["\'](?!#|data:image/(?:png|jpe?g|webp|gif);)~i', $svg);
    }

    /**
     * Check an uploaded image and return its safe extension. Throws RuntimeException with a message the admin can act on.
     * The real content decides the type, not the file name.
     */
    public static function checkImage(array $file): string
    {
        $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($code !== UPLOAD_ERR_OK) {
            throw new RuntimeException(self::uploadError($code));
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('The upload did not arrive. Please try again.');
        }
        $max = self::uploadMaxBytes();
        if ((int) ($file['size'] ?? 0) > $max || (int) @filesize($tmp) > $max) {
            throw new RuntimeException('That file is too large. The limit is ' . self::sizeText($max) . ' per file.');
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            if (!self::cfg()['allow_svg']) {
                throw new RuntimeException('SVG uploads are turned off in Admin → Security. Use JPG, PNG or WEBP.');
            }
            if (!self::svgSafe($tmp)) {
                throw new RuntimeException('That SVG contains scripts or outside links, so it was not accepted. Export it as a plain SVG or use PNG.');
            }
            return 'svg';
        }
        $info = @getimagesize($tmp);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
        if ($info === false || !isset($types[$info[2]])) {
            throw new RuntimeException('Only JPG, PNG, WEBP, GIF or SVG images are allowed.');
        }
        if ($info[0] > 10000 || $info[1] > 10000 || $info[0] * $info[1] > 60000000) {
            throw new RuntimeException('That image is too big in pixels (' . $info[0] . ' × ' . $info[1] . '). Resize it to under 10,000 px a side.');
        }
        return $types[$info[2]];
    }

    /* ------------------------------------------------------------------ Admin page */

    /** Checks shown on Admin → Security: [label, ok, detail]. */
    public static function checks(): array
    {
        $https = function_exists('si_is_https') && si_is_https();
        $root = dirname(__DIR__);
        $save = (string) session_save_path();
        $private = $save !== '' && realpath($save) === realpath($root . '/storage/sessions');
        $phpMax = min(self::phpBytes('upload_max_filesize'), self::phpBytes('post_max_size'));
        return [
            ['HTTPS', $https, $https ? 'This page is served over a secure connection.' : 'Not secure here. On the live domain every page must open with https://.'],
            ['Production mode', cfg('app.env') === 'production' && !cfg('app.debug'), cfg('app.env') === 'production' ? (cfg('app.debug') ? 'Debug is on: error details can show to visitors. Turn it off in config.php.' : 'Errors are logged, never shown to visitors.') : 'This copy runs in "' . cfg('app.env') . '" mode (fine for a local test copy).'],
            ['Session cookie', (bool) cfg('session.secure', false) || $https, 'HttpOnly and SameSite are always on; Secure is ' . (((bool) cfg('session.secure', false) || $https) ? 'on.' : 'off because this is not https.')],
            ['Private session storage', $private, $private ? 'Sign-in sessions are kept in the store\'s own private folder.' : 'Sessions use the server\'s shared folder, so the host may end them early.'],
            ['Uploads cannot run code', is_file($root . '/uploads/.htaccess'), is_file($root . '/uploads/.htaccess') ? 'Scripts placed in the uploads folder are refused by the server.' : 'uploads/.htaccess is missing. Upload it again from the release package.'],
            ['Upload size', $phpMax >= self::cfg()['upload_max_mb'] * 1048576, 'Store limit ' . self::cfg()['upload_max_mb'] . ' MB per file; this server accepts up to ' . ($phpMax === PHP_INT_MAX ? 'any size' : self::sizeText($phpMax)) . '.'],
            ['PHP errors hidden', !filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN) || cfg('app.env') !== 'production', filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN) ? (cfg('app.env') === 'production' ? 'display_errors is on in PHP. Turn it off in the hosting PHP settings.' : 'display_errors is on, which is fine on this local test copy.') : 'display_errors is off.'],
        ];
    }
}
