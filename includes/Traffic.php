<?php
declare(strict_types=1);

/**
 * First-party website traffic: receives visits from the storefront (POST /api/visit) and stores them without personal data.
 *
 * What is kept: pages, time, source, device type, browser and system names, screen size, language.
 * What is never kept: the network address, the full browser signature, emails, phones, order numbers, codes or PINs from addresses.
 * A visitor is counted through a hash that is mixed with a random key. The key is replaced every day and the old one is deleted,
 * so yesterday's visitors cannot be recognised today. Only after "Accept all" in the cookie notice does the browser keep a
 * random id, which is what makes "new or returning" possible.
 * Reports live in admin/includes/traffic-report.php.
 */
final class Traffic
{
    private const SCHEMA = 1;
    public const SESSION_MINUTES = 30;
    public const MAX_BYTES = 8192;
    public const OFF_COOKIE = 'si_traffic_off';
    public const RETENTION = [30 => '30 days', 90 => '90 days', 180 => '6 months', 395 => '13 months', 760 => '25 months'];
    public const CHANNELS = ['direct' => 'Direct', 'organic' => 'Organic search', 'paid' => 'Paid ads', 'social' => 'Social', 'email' => 'Email', 'referral' => 'Referral', 'ai' => 'AI assistants', 'campaign' => 'Other campaigns'];
    public const DEVICES = ['mobile' => 'Phone', 'desktop' => 'Computer', 'tablet' => 'Tablet'];
    private const EVENTS = ['view_item', 'add_to_cart', 'begin_checkout', 'search', 'sign_up', 'filter'];
    private const MAX_PER_VISIT = 400;   // pages, and events, per visit; nobody reaches this by browsing
    private const COLS = 'SELECT id, vkey, consent, channel FROM traffic_sessions WHERE ';

    /* ------------------------------------------------------------------ set-up */

    /** True when the tables exist. Creates them the first time, so a server without a shell needs no extra step. */
    public static function ready(): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        try {
            if ((int) Settings::get('traffic_schema', 0) < self::SCHEMA) {
                $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents(dirname(__DIR__) . '/database/migrations_015.sql'));
                $run = array_filter(array_map('trim', explode(';', (string) $sql)));
                if (!$run) {
                    return $ok = false;
                }
                foreach ($run as $q) {
                    db()->exec($q);
                }
                Settings::set('traffic_schema', (string) self::SCHEMA);
            }
            return $ok = true;
        } catch (Throwable $e) {
            error_log('[traffic] set-up: ' . $e->getMessage());
            return $ok = false;
        }
    }

    public static function enabled(): bool
    {
        return Settings::bool('traffic_enabled', true);
    }

    public static function retentionDays(): int
    {
        $d = (int) Settings::get('traffic_retention_days', 395);
        return isset(self::RETENTION[$d]) ? $d : 395;
    }

    /** Remove visits older than the retention setting, a few thousand at a time. Returns how many visits went. */
    public static function purge(): int
    {
        if (!self::ready()) {
            return 0;
        }
        try {
            $limit = date('Y-m-d 00:00:00', strtotime('-' . self::retentionDays() . ' days'));
            $n = 0;
            for ($i = 0; $i < 10; $i++) {
                $gone = dbq('DELETE FROM traffic_sessions WHERE started_at < ? LIMIT 2000', [$limit])->rowCount();
                $n += $gone;
                if ($gone < 2000) {
                    break;
                }
            }
            dbq('DELETE FROM traffic_bots WHERE day < ?', [substr($limit, 0, 10)]);
            dbq('DELETE FROM traffic_salts WHERE day < ?', [date('Y-m-d')]);
            return $n;
        } catch (Throwable $e) {
            error_log('[traffic] purge: ' . $e->getMessage());
            return 0;
        }
    }

    /** Delete every recorded visit. */
    public static function deleteAll(): void
    {
        $db = db();
        $db->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (['traffic_orders', 'traffic_events', 'traffic_views', 'traffic_sessions', 'traffic_bots', 'traffic_salts'] as $t) {
                $db->exec("TRUNCATE TABLE $t");
            }
        } finally {
            $db->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /* ------------------------------------------------------------------ collector */

    /** True when this browser must not be counted: excluded in the admin, a signed-in admin, or a privacy signal. */
    private static function excluded(): bool
    {
        return isset($_COOKIE[self::OFF_COOKIE]) || !empty($_SESSION['admin_id'])
            || ($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1';
    }

    /**
     * Handle one message from the storefront. Returns [HTTP status, data or null].
     * $raw is the request body; the PHP session must be open.
     */
    public static function collect(string $raw): array
    {
        if (strlen($raw) > self::MAX_BYTES) {
            return [413, null];
        }
        $why = !self::enabled() ? 'disabled' : (self::excluded() ? 'excluded' : (!self::ready() ? 'setup' : ''));
        if ($why !== '') {
            return [200, ['off' => true, 'why' => $why]];
        }
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($origin !== '' && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== $host) {
            return [403, null];
        }
        if (Security::throttle('visit', 600, 60) > 0) {   // an office or a mobile network can share one address
            return [429, null];
        }
        $in = json_decode($raw, true, 6);
        if (!is_array($in) || !is_array($in['e'] ?? null) || count($in['e']) > 25) {
            return [400, null];
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $bot = !empty($in['b']) ? 'Automated browser' : self::bot($ua);
        if ($bot !== null) {
            if (self::bot($ua) === null) {
                self::countBot($bot);   // others were already tallied by crawler() when the page loaded
            }
            return [200, ['off' => true, 'why' => 'bot']];
        }

        $views = $times = $events = [];
        foreach ($in['e'] as $e) {
            if (!is_array($e) || !is_string($e['k'] ?? null)) {
                return [400, null];
            }
            $at = time() - intdiv(self::int($e['a'] ?? 0, 0, 1800000), 1000);
            $id = is_string($e['i'] ?? null) && preg_match('/^[a-f0-9]{12}$/D', $e['i']) ? $e['i'] : '';
            if ($e['k'] === 'view' && $id !== '' && is_string($e['p'] ?? null)) {
                $views[] = [$id, $at, $e['p']];
            } elseif ($e['k'] === 'time' && $id !== '') {
                $times[] = [$id, self::int($e['s'] ?? 0, 0, 14400), self::int($e['d'] ?? 0, 0, 100)];
            } elseif (in_array($e['k'], self::EVENTS, true)) {
                $events[] = [$e['k'], $at, $e];
            } else {
                return [400, null];
            }
        }

        $live = self::session($views !== []);
        if ($live === null) {
            return [204, null];   // time for a visit that has already ended
        }
        [$skey, $fresh, $noCookie] = $live;
        $row = self::row($skey, $noCookie);
        if ($row) {
            self::refresh($row, $in, $ua, $host);
        } elseif ($views) {
            $row = self::open($skey, $in, $ua, $host, $views[0], $noCookie);
        } else {
            return [204, null];
        }
        self::store((int) $row['id'], $views, $times, $events, !empty($in['bye']));
        if ($fresh && random_int(1, 200) === 1) {
            self::purge();   // keeps the retention promise on hosts where the scheduled job is not set up
        }
        return [204, null];
    }

    private static function int(mixed $v, int $min, int $max): int
    {
        return is_int($v) || is_float($v) ? (int) max($min, min($max, $v)) : $min;
    }

    /**
     * The key of the current visit. It lives in the store's own PHP session, which every shopper already has, and is replaced
     * after 30 minutes without activity. The session lock is released before any database work so nothing else has to wait.
     * Returns [key, is it new?, browser sent no cookie?].
     */
    private static function session(bool $mayStart): ?array
    {
        $noCookie = !isset($_COOKIE[session_name()]);
        $t = is_array($_SESSION['tr'] ?? null) ? $_SESSION['tr'] : null;
        $fresh = !$t || (int) $t['t'] < time() - self::SESSION_MINUTES * 60;
        if ($fresh && !$mayStart && !$noCookie) {
            session_write_close();
            return null;
        }
        $skey = $fresh ? random_token(12) : (string) $t['k'];
        $_SESSION['tr'] = ['k' => $skey, 't' => time()];
        session_write_close();
        return [$skey, $fresh, $noCookie];
    }

    /** The stored visit for this key. A browser that refuses cookies is matched by today's hash instead. */
    private static function row(string $skey, bool $noCookie): ?array
    {
        $row = db_row(self::COLS . 'skey = ?', [$skey]);
        if ($row) {
            return $row;
        }
        // Also covers a first message that left before the browser had its cookie: that visit is picked up, not counted twice.
        $row = db_row(self::COLS . 'vkey = ? AND last_at > ?' . ($noCookie ? '' : ' AND nocookie = 1') . ' ORDER BY last_at DESC LIMIT 1', [self::dailyHash(), date('Y-m-d H:i:s', time() - self::SESSION_MINUTES * 60)]);
        if ($row && !$noCookie) {
            dbq('UPDATE IGNORE traffic_sessions SET skey = ?, nocookie = 0 WHERE id = ?', [$skey, $row['id']]);
        }
        return $row;
    }

    /** Who this is, for counting: [hash, kept after consent?]. */
    private static function who(array $in): array
    {
        $vid = is_string($in['v'] ?? null) ? $in['v'] : '';
        return ($_COOKIE['si_consent'] ?? '') === 'all' && preg_match('/^[a-f0-9]{32}$/D', $vid)
            ? [substr(hash('sha256', 'visitor|' . $vid), 0, 32), true]
            : [self::dailyHash(), false];
    }

    private static function open(string $skey, array $in, string $ua, string $host, array $first, bool $noCookie): array
    {
        [$vkey, $consent] = self::who($in);
        $path = self::path($first[2]);
        $w = self::int($in['w'] ?? 0, 0, 9999);
        $h = self::int($in['h'] ?? 0, 0, 9999);
        $lang = is_string($in['l'] ?? null) && preg_match('/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})?$/D', $in['l']) ? $in['l'] : null;
        $country = strtoupper((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? ''));
        [$device, $browser, $os] = self::agent($ua, !empty($in['t']));
        $data = [
            'skey' => $skey, 'vkey' => $vkey, 'consent' => (int) $consent, 'nocookie' => (int) $noCookie,
            'is_returning' => $consent ? self::seenBefore($vkey, 0) : null,
            'started_at' => date('Y-m-d H:i:s', $first[1]), 'last_at' => now(), 'entry_path' => $path, 'exit_path' => $path,
            'device' => $device, 'browser' => $browser, 'os' => $os, 'screen' => $w && $h ? $w . 'x' . $h : null,
            'lang' => $lang, 'site_lang' => ($in['sl'] ?? '') === 'hi' ? 'hi' : 'en', 'theme' => ($in['th'] ?? '') === 'dark' ? 'dark' : 'light',
            'country' => preg_match('/^[A-Z]{2}$/D', $country) && !in_array($country, ['XX', 'T1'], true) ? $country : null,
        ] + self::source($in, $ua, $host);
        $cols = array_keys($data);
        dbq('INSERT IGNORE INTO traffic_sessions (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($data));
        return db_row(self::COLS . 'skey = ?', [$skey]) ?? throw new RuntimeException('Visit not saved.');
    }

    private static function seenBefore(string $vkey, int $notId): int
    {
        return (int) (bool) db_val('SELECT 1 FROM traffic_sessions WHERE vkey = ? AND id <> ? LIMIT 1', [$vkey, $notId]);
    }

    /** A visit that is already open: note a changed cookie choice, or a real source arriving after a direct start. */
    private static function refresh(array $row, array $in, string $ua, string $host): void
    {
        [$vkey, $consent] = self::who($in);
        if ((int) $row['consent'] !== (int) $consent) {
            db_update('traffic_sessions', ['vkey' => $vkey, 'consent' => (int) $consent, 'is_returning' => $consent ? self::seenBefore($vkey, (int) $row['id']) : null], 'id = ?', [$row['id']]);
        }
        if ($row['channel'] === 'direct' && isset($in['r'])) {
            $src = self::source($in, $ua, $host);
            if ($src['channel'] !== 'direct') {
                db_update('traffic_sessions', $src, 'id = ?', [$row['id']]);
            }
        }
    }

    private static function store(int $id, array $views, array $times, array $events, bool $bye): void
    {
        $set = ['last_at' => now(), 'left_at' => $bye ? now() : null];
        if ($views) {
            $room = max(0, self::MAX_PER_VISIT - (int) db_val('SELECT COUNT(*) FROM traffic_views WHERE session_id = ?', [$id]));
            foreach (array_slice($views, 0, $room) as [$vid, $at, $raw]) {
                $path = self::path($raw);
                dbq('INSERT IGNORE INTO traffic_views (session_id, vid, at, path, missing) VALUES (?, ?, ?, ?, ?)', [$id, $vid, date('Y-m-d H:i:s', $at), $path, (int) self::missing($path)]);
                $set['exit_path'] = $path;
            }
        }
        foreach ($times as [$vid, $s, $depth]) {
            // never more time than has really passed since the page was opened
            dbq('UPDATE traffic_views SET engaged = GREATEST(engaged, LEAST(?, GREATEST(0, TIMESTAMPDIFF(SECOND, at, ?)) + 2)), scroll = GREATEST(scroll, ?) WHERE session_id = ? AND vid = ?', [$s, now(), $depth, $id, $vid]);
        }
        $actions = 0;
        if ($events) {
            $room = max(0, self::MAX_PER_VISIT - (int) db_val('SELECT COUNT(*) FROM traffic_events WHERE session_id = ?', [$id]));
            foreach (array_slice($events, 0, $room) as [$type, $at, $e]) {
                $ev = self::event($type, $e);
                if ($ev === null) {
                    continue;
                }
                db_insert('traffic_events', ['session_id' => $id, 'at' => date('Y-m-d H:i:s', $at), 'type' => $type] + $ev);
                $actions += $type === 'view_item' ? 0 : 1;   // opening a product page is not an action by itself
                $flag = ['view_item' => 'did_product', 'add_to_cart' => 'did_add', 'begin_checkout' => 'did_checkout'][$type] ?? null;
                if ($flag) {
                    $set[$flag] = 1;
                }
            }
        }
        $cols = implode(', ', array_map(fn($k) => "$k = ?", array_keys($set)));
        dbq("UPDATE traffic_sessions SET $cols, actions = LEAST(actions + ?, 60000),
            views = (SELECT COUNT(*) FROM traffic_views v WHERE v.session_id = traffic_sessions.id),
            engaged = (SELECT COALESCE(SUM(v.engaged), 0) FROM traffic_views v WHERE v.session_id = traffic_sessions.id) WHERE id = ?", [...array_values($set), $actions, $id]);
    }

    /** Validated columns of one event, or null when it makes no sense. */
    private static function event(string $type, array $e): ?array
    {
        $val = is_numeric($e['val'] ?? null) ? round(max(0, min(999999, (float) $e['val'])), 2) : null;
        if ($type === 'view_item' || $type === 'add_to_cart') {
            $pid = self::int($e['id'] ?? 0, 0, 4294967295);
            return $pid && db_val('SELECT 1 FROM products WHERE id = ?', [$pid]) ? ['product_id' => $pid, 'qty' => self::int($e['n'] ?? 1, 1, 99), 'value' => $val] : null;
        }
        if ($type === 'search') {
            $q = mb_strtolower(self::text($e['q'] ?? '', 80));
            if ($q === '') {
                return null;
            }
            if (preg_match('/@|(?:\d[\s.-]?){6,}|^si\d{4,}/', $q)) {
                return ['term' => '(private: number or email)', 'results' => null];
            }
            $like = '%' . $q . '%';   // the same search the shop page runs
            return ['term' => $q, 'results' => (int) db_val('SELECT COUNT(*) FROM products p WHERE p.active = 1 AND (p.name LIKE ? OR p.short_desc LIKE ? OR p.tags LIKE ? OR p.sku LIKE ?)', [$like, $like, $like, $like])];
        }
        if ($type === 'filter') {
            $q = self::text($e['q'] ?? '', 60);
            return preg_match('/^(size|color|sort|min|max|in_stock):[\p{L}\p{N} _.\/&-]{1,30}$/uD', $q) ? ['term' => $q] : null;
        }
        return ['value' => $type === 'begin_checkout' ? $val : null];
    }

    /* ------------------------------------------------------------------ steps confirmed by the server */

    /** The visit this request belongs to, even when the shopper paused for a while on the checkout page. */
    private static function current(): ?int
    {
        $t = $_SESSION['tr'] ?? null;
        if (!is_array($t) || (int) $t['t'] < time() - 6 * 3600 || !self::enabled() || self::excluded() || !self::ready()) {
            return null;
        }
        $id = db_val('SELECT id FROM traffic_sessions WHERE skey = ?', [(string) $t['k']]);
        return $id ? (int) $id : null;
    }

    /** Called when the store has saved an order: links it to the visit, only for shoppers who accepted analytics cookies. Amounts are always read from the order itself. */
    public static function orderPlaced(int $orderId): void
    {
        try {
            if (($id = self::current()) && (int) db_val('SELECT consent FROM traffic_sessions WHERE id = ?', [$id]) === 1) {
                dbq('INSERT IGNORE INTO traffic_orders (order_id, session_id, at) VALUES (?, ?, ?)', [$orderId, $id, now()]);
                dbq('UPDATE traffic_sessions SET actions = actions + 1, last_at = ? WHERE id = ?', [now(), $id]);
            }
        } catch (Throwable $e) {
            error_log('[traffic] order: ' . $e->getMessage());
        }
    }

    /** Something the server itself saw happen during a visit, such as a newsletter sign-up. */
    public static function note(string $type): void
    {
        try {
            if ($id = self::current()) {
                db_insert('traffic_events', ['session_id' => $id, 'at' => now(), 'type' => $type]);
                dbq('UPDATE traffic_sessions SET actions = actions + 1, last_at = ? WHERE id = ?', [now(), $id]);
            }
        } catch (Throwable $e) {
            error_log('[traffic] note: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------------ bots */

    /** Name of the crawler or tool behind this browser signature, or null for a person. */
    public static function bot(string $ua): ?string
    {
        static $names = [
            'Googlebot|Google-InspectionTool|GoogleOther|Storebot-Google|AdsBot-Google|Mediapartners-Google|APIs-Google' => 'Google', 'bingbot|BingPreview|adidxbot|msnbot' => 'Bing',
            'GPTBot|OAI-SearchBot|ChatGPT-User' => 'ChatGPT (OpenAI)', 'ClaudeBot|Claude-User|Claude-SearchBot|anthropic-ai' => 'Claude (Anthropic)', 'PerplexityBot|Perplexity-User' => 'Perplexity',
            'facebookexternalhit|meta-externalagent|meta-externalfetcher|facebookcatalog|Facebot' => 'Facebook and Instagram', '^WhatsApp/' => 'WhatsApp link preview', 'Twitterbot' => 'X (Twitter)', 'LinkedInBot' => 'LinkedIn',
            'Pinterestbot|Pinterest/0' => 'Pinterest', 'TelegramBot' => 'Telegram', 'Applebot' => 'Apple', 'Amazonbot' => 'Amazon', 'YandexBot|YandexImages' => 'Yandex', 'DuckDuckBot' => 'DuckDuckGo', 'Bytespider' => 'ByteDance',
            'AhrefsBot|SemrushBot|MJ12bot|DotBot|DataForSeoBot|BLEXBot|serpstatbot|PetalBot|rogerbot|Screaming Frog' => 'SEO tools', 'UptimeRobot|Pingdom|StatusCake|Better Uptime|GTmetrix|Chrome-Lighthouse|PageSpeed' => 'Uptime and speed checks',
            'HeadlessChrome|PhantomJS|Puppeteer|Playwright|Selenium|Electron' => 'Automated browser', 'curl/|Wget|python|Go-http-client|Java/|okhttp|axios|node-fetch|libwww|HttpClient|Scrapy|PostmanRuntime' => 'Scripts and tools',
        ];
        foreach ($names as $re => $name) {
            if (preg_match('~' . $re . '~i', $ua)) {
                return $name;
            }
        }
        if (strlen($ua) < 20) {
            return 'No browser name';
        }
        return preg_match('~(?<!cu)bot\b|crawl|spider|slurp|scrape|fetcher|archiver~i', $ua) ? 'Other bots' : null;
    }

    /** Storefront entry: most crawlers never run scripts, so their page loads are tallied here. People are not recorded. */
    public static function crawler(): void
    {
        try {
            $bot = self::bot((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            if ($bot !== null && self::enabled() && self::ready()) {
                self::countBot($bot);
            }
        } catch (Throwable $e) {
            error_log('[traffic] bot: ' . $e->getMessage());
        }
    }

    private static function countBot(string $name): void
    {
        dbq('INSERT INTO traffic_bots (day, name, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [date('Y-m-d'), $name]);
    }

    /* ------------------------------------------------------------------ cleaning */

    /** Plain text without control characters or markup. */
    private static function text(mixed $v, int $max): string
    {
        $v = is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v : '';
        return trim(mb_substr((string) preg_replace('/[\p{C}<>"`\s]+/u', ' ', $v), 0, $max));
    }

    /** A campaign value. Emails and phone numbers that were put in a link by mistake are dropped. */
    private static function tag(mixed $v, int $max, bool $lower = false): ?string
    {
        $v = self::text($v, $max);
        if ($v === '' || str_contains($v, '@') || preg_match('/^(\+?91)?[6-9]\d{9}$/D', (string) preg_replace('/[\s-]/', '', $v))) {
            return null;
        }
        return $lower ? mb_strtolower($v) : $v;
    }

    /** The page address that is stored: no order number, code, email, phone or unknown parameter survives this. */
    public static function path(string $raw): string
    {
        [$p, $q] = array_pad(explode('?', $raw, 2), 2, '');
        $seg = array_slice(array_values(array_filter(array_map('trim', explode('/', self::text(rawurldecode($p), 300))), fn($s) => $s !== '')), 0, 6);
        if (($seg[0] ?? '') === 'order' && count($seg) > 1) {
            return '/order/:number';
        }
        $seg = array_map(function (string $s): string {
            $flat = (string) preg_replace('/[^\p{L}\p{N}]/u', '', $s);
            $private = str_contains($s, '@') || mb_strlen($s) > 100 || preg_match('/\d{6}|[a-f0-9]{16}|^SI\d{4}/i', $flat)
                || (strlen($flat) > 24 && preg_match('/\d/', $flat) && preg_match('/[A-Z]/', $flat));
            return $private ? ':private' : $s;
        }, $seg);
        $out = mb_substr('/' . implode('/', $seg), 0, 150);
        if ($q !== '' && ($seg[0] ?? '') === 'shop') {
            parse_str($q, $f);
            $keep = [];
            foreach (['new', 'best', 'sale'] as $k) {
                if (!empty($f[$k])) {
                    $keep[] = $k . '=1';
                }
            }
            $s = self::text($f['series'] ?? '', 30);
            if ($s !== '' && !preg_match('/@|\d{6}/', $s)) {
                $keep[] = 'series=' . $s;
            }
            $out .= $keep ? '?' . implode('&', $keep) : '';
        }
        return $out;
    }

    /** True when the store has no such page. */
    private static function missing(string $path): bool
    {
        $seg = explode('/', trim(explode('?', $path)[0], '/'));
        if (count($seg) === 1) {
            return !in_array($seg[0], ['', 'shop', 'cart', 'checkout', 'track', 'account', 'wishlist', 'about', 'contact', 'blog', 'faqs', 'size-guide', 'reels', 'sitemap', 'index.php'], true);
        }
        if (count($seg) !== 2) {
            return true;
        }
        return match ($seg[0]) {
            'order', 'account' => false,
            'product' => !db_val('SELECT 1 FROM products WHERE slug = ? AND active = 1', [$seg[1]]),
            'shop' => !db_val('SELECT 1 FROM categories WHERE slug = ? AND active = 1', [$seg[1]]),
            'pages' => !db_val('SELECT 1 FROM pages WHERE slug = ? AND active = 1', [$seg[1]]),
            'blog' => !db_val("SELECT 1 FROM blog_posts WHERE slug = ? AND status = 'published'", [$seg[1]]),
            default => true,
        };
    }

    /** Today's hash for this network address and browser. The key behind it is deleted the next day. */
    private static function dailyHash(): string
    {
        static $hash = null;
        if ($hash !== null) {
            return $hash;
        }
        $day = date('Y-m-d');
        $salt = db_val('SELECT salt FROM traffic_salts WHERE day = ?', [$day]);
        if (!$salt) {
            dbq('INSERT IGNORE INTO traffic_salts (day, salt) VALUES (?, ?)', [$day, random_token(32)]);
            dbq('DELETE FROM traffic_salts WHERE day < ?', [$day]);
            $salt = db_val('SELECT salt FROM traffic_salts WHERE day = ?', [$day]);
        }
        // behind a CDN the direct address is the CDN's own, so the address it passes on is mixed in too
        $fwd = trim(explode(',', (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        return $hash = substr(hash_hmac('sha256', client_ip() . '|' . $fwd . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? ''), (string) $salt), 0, 32);
    }

    /* ------------------------------------------------------------------ device and source */

    /** [device, browser, system] from the browser signature, which itself is not stored. */
    public static function agent(string $ua, bool $touch = false): array
    {
        $pick = function (array $map) use ($ua): string {
            foreach ($map as $re => $name) {
                if (preg_match('~' . $re . '~i', $ua)) {
                    return $name;
                }
            }
            return 'Other';
        };
        $ipad = str_contains($ua, 'iPad') || (str_contains($ua, 'Macintosh') && $touch);   // iPads present themselves as a Mac
        $device = $ipad || preg_match('/Tablet|PlayBook|Android(?!.*Mobile)/i', $ua) ? 'tablet' : (preg_match('/Mobi|iPhone|iPod|Android|KAIOS/i', $ua) ? 'mobile' : 'desktop');
        $browser = $pick([
            'Instagram' => 'Instagram app', 'FBAN|FBAV|FB_IAB' => 'Facebook app', 'Pinterest' => 'Pinterest app', 'Edg(e|A|iOS)?/' => 'Edge', 'OPR/|Opera|OPiOS' => 'Opera', 'SamsungBrowser' => 'Samsung Internet',
            'UCBrowser|UBrowser' => 'UC Browser', 'MiuiBrowser' => 'Mi Browser', 'VivoBrowser' => 'Vivo Browser', 'HeyTapBrowser' => 'Oppo Browser', 'DuckDuckGo' => 'DuckDuckGo', 'YaBrowser' => 'Yandex',
            'Firefox|FxiOS' => 'Firefox', 'GSA/' => 'Google app', 'Chrome|CriOS|Chromium' => 'Chrome', 'Safari' => 'Safari',
        ]);
        $os = $ipad ? 'iPadOS' : $pick(['Windows' => 'Windows', 'iPhone|iPod' => 'iOS', 'KAIOS' => 'KaiOS', 'Android' => 'Android', 'Macintosh|Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux|X11' => 'Linux']);
        return [$device, $browser, $os];
    }

    private static function host(mixed $ref): string
    {
        $h = (string) parse_url(strtolower(self::text($ref, 300)), PHP_URL_HOST);
        return preg_match('/^[a-z0-9._-]{3,120}$/D', $h) ? (string) preg_replace('/^(www|m|l|lm|out|mobile)\./', '', $h) : '';
    }

    /** Where a visit came from: campaign tags first, then ad clicks, then the linking site, then the app it was opened in. */
    public static function source(array $in, string $ua, string $ownHost): array
    {
        $u = is_array($in['u'] ?? null) ? $in['u'] : [];
        $src = self::tag($u['source'] ?? '', 80, true);
        $med = self::tag($u['medium'] ?? '', 80, true);
        $camp = self::tag($u['campaign'] ?? '', 120);
        $click = in_array($in['c'] ?? '', ['gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid'], true) ? (string) $in['c'] : null;
        $host = self::host($in['r'] ?? '');
        $own = array_map(fn($h) => (string) preg_replace('/^www\./', '', $h), [$ownHost, strtolower((string) parse_url((string) cfg('app.url'), PHP_URL_HOST))]);
        // coming back from a payment page or from our own pages is not a new source
        if (in_array($host, $own, true) || preg_match('/(^|\.)(cashfree|razorpay|payu|paytm|phonepe|billdesk)\.(com|in)$/', $host)) {
            $host = '';
        }
        $rest = ['ref_host' => $host ?: null, 'utm_source' => $src, 'utm_medium' => $med, 'utm_campaign' => $camp, 'utm_content' => self::tag($u['content'] ?? '', 120), 'utm_term' => self::tag($u['term'] ?? '', 120), 'click_id' => $click];
        $is = fn(string $channel, string $source): array => ['channel' => $channel, 'source' => mb_substr($source, 0, 80)] + $rest;

        $known = self::known($src ?? '') ?? self::known($host);
        $name = $known[1] ?? (string) ($src ?? $host);
        if (in_array($click, ['gclid', 'gbraid', 'wbraid', 'msclkid'], true)   // Facebook adds its own code to ordinary links too, so fbclid alone is not an ad
            || ($med !== null && preg_match('/^(cpc|ppc|cpm|cpv|cpa|ads?|paid.*|.*[_-]paid|display|banner|retargeting|remarketing|shopping|pmax)$/D', $med))) {
            return $is('paid', $name ?: ($click === 'msclkid' ? 'Bing' : ($click ? 'Google' : 'Ads')));
        }
        if (($med !== null && preg_match('/^(e-?mail|newsletter)$/D', $med)) || in_array($src, ['email', 'e-mail', 'newsletter'], true)) {
            return $is('email', $name ?: 'Email');
        }
        if ($known) {
            return $is(...$known);
        }
        if ($med !== null && preg_match('/social|^(sm|bio|story|reel|post|dm|influencer)$/D', $med)) {
            return $is('social', $name ?: 'Social');
        }
        if ($med === 'organic') {
            return $is('organic', $name ?: 'Search');
        }
        if ($med !== null && preg_match('/^(referral|affiliate|partner)s?$/D', $med)) {
            return $is('referral', $name ?: 'Referral');
        }
        if ($src !== null || $camp !== null || $med !== null) {
            return $is('campaign', $name ?: (string) ($camp ?? $med));
        }
        if ($host !== '') {
            return $is('referral', $host);
        }
        foreach (['Instagram' => 'Instagram', 'FBAN|FBAV|FB_IAB' => 'Facebook', 'Pinterest' => 'Pinterest', 'Snapchat' => 'Snapchat'] as $re => $app) {
            if (preg_match("/$re/", $ua)) {
                return $is('social', $app);
            }
        }
        return $click === 'fbclid' ? $is('social', 'Facebook') : $is('direct', 'Direct');
    }

    /** [channel, name] of a site, an app or a utm_source value we recognise. */
    private static function known(string $s): ?array
    {
        if ($s === '') {
            return null;
        }
        static $map = [
            '(^|\.)(chatgpt|openai)(\.com)?$|^chat-?gpt$' => ['ai', 'ChatGPT'], '(^|\.)claude(\.ai)?$' => ['ai', 'Claude'], '(^|\.)perplexity(\.ai)?$' => ['ai', 'Perplexity'], '^gemini(\.google\.com)?$|^bard\.google\.com$' => ['ai', 'Gemini'],
            '^copilot(\.microsoft)?(\.com)?$' => ['ai', 'Copilot'], '(^|\.)(grok\.com|x\.ai)$|^grok$' => ['ai', 'Grok'], '(^|\.)deepseek(\.com)?$' => ['ai', 'DeepSeek'], '(^|\.)meta\.ai$' => ['ai', 'Meta AI'],
            '^mail\.google\.com$|^com\.google\.android\.gm$|^gmail$' => ['email', 'Gmail'], 'mail\.yahoo\.|^outlook(\.live\.com|\.office(365)?\.com)?$|^mail\.(zoho|proton|rediff)|rediffmail' => ['email', 'Webmail'],
            '(^|\.)instagram(\.com|\.android)?$|^(ig|insta)$' => ['social', 'Instagram'], '(^|\.)(facebook(\.com|\.katana|\.lite|\.orca)?|fb\.com|fb\.me|messenger\.com)$|^(fb|meta)$' => ['social', 'Facebook'],
            '(^|\.)(youtube(\.com)?|youtu\.be)$|^yt$' => ['social', 'YouTube'], '(^|\.)(whatsapp(\.com)?|wa\.me)$|^wa$' => ['social', 'WhatsApp'], '(^|\.)pinterest(\.[a-z.]+)?$|^pin\.it$' => ['social', 'Pinterest'],
            '^(x|twitter)(\.com)?$|^t\.co$|\.twitter\.' => ['social', 'X (Twitter)'], '(^|\.)linkedin(\.com)?$|^lnkd\.in$' => ['social', 'LinkedIn'], '(^|\.)threads(\.net|\.com)?$' => ['social', 'Threads'], '(^|\.)(telegram(\.org|\.me)?|t\.me)$' => ['social', 'Telegram'],
            '(^|\.)snapchat(\.com)?$' => ['social', 'Snapchat'], '(^|\.)reddit(\.com)?$' => ['social', 'Reddit'], '(^|\.)quora(\.com)?$' => ['social', 'Quora'], '(^|\.)sharechat(\.com)?$' => ['social', 'ShareChat'],
            '^google$|^google\.(com|[a-z]{2}|com?\.[a-z]{2})$|googlequicksearchbox$' => ['organic', 'Google'], '(^|\.)bing(\.com)?$' => ['organic', 'Bing'], '^(search\.|[a-z]{2}\.search\.)?yahoo(\.[a-z.]+)?$' => ['organic', 'Yahoo'],
            '(^|\.)duckduckgo(\.com)?$' => ['organic', 'DuckDuckGo'], '(^|\.)ecosia\.org$' => ['organic', 'Ecosia'], '(^|\.)(yandex\.[a-z.]+|ya\.ru)$' => ['organic', 'Yandex'], '^search\.brave\.com$' => ['organic', 'Brave Search'], '(^|\.)baidu\.com$' => ['organic', 'Baidu'],
        ];
        foreach ($map as $re => $hit) {
            if (preg_match('~' . $re . '~', $s)) {
                return $hit;
            }
        }
        return null;
    }
}
