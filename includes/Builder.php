<?php
declare(strict_types=1);

/**
 * Visual designer: stores one document per page or area (header, menu, footer, offers, popups, emails, site design)
 * as a draft and a live copy. A document that was never published falls back to its built-in layout, so the
 * storefront looks the same until somebody presses Publish.
 *
 * Document: { settings: {...}, sections: [ { id, type, hidden, content, look, show, motion } ] }
 */
final class Builder
{
    /** key => [label, group, preview address, section types in natural order, accepts building blocks] */
    public const DOCS = [
        'home'     => ['Home', 'Pages', '/', [], true],
        'about'    => ['Our story', 'Pages', '/about', ['about_head', 'about_intro', 'about_stats', 'about_values', 'about_journey', 'about_why', 'about_promises'], true],
        'contact'  => ['Contact', 'Pages', '/contact', ['contact_head', 'contact_main'], true],
        'faqs'     => ['FAQs', 'Pages', '/faqs', ['faqs_head', 'faqs_list', 'faqs_help'], true],
        'size'     => ['Size guide', 'Pages', '/size-guide', ['size_head', 'size_main'], true],
        'track'    => ['Track order', 'Pages', '/track', ['track_head', 'track_main', 'track_tips'], true],
        'blog'     => ['Blog', 'Pages', '/blog', ['blog_hero', 'blog_list'], true],
        'post'     => ['Blog article', 'Pages', '/blog/*', ['page_main'], true],
        'policy'   => ['Policy pages', 'Pages', '/pages/*', ['page_main'], true],
        'reels'    => ['Reels', 'Pages', '/reels', ['page_main'], true],
        'sitemap'  => ['Sitemap', 'Pages', '/sitemap', ['page_main'], true],
        'notfound' => ['Page not found', 'Pages', '/page-not-found', ['page_main'], true],
        'shop'     => ['Shop and categories', 'Shopping', '/shop', ['shop_head', 'shop_list'], true],
        'product'  => ['Product page', 'Shopping', '/product/*', ['p_main', 'p_tabs', 'p_reviews', 'p_related'], true],
        'cart'     => ['Bag', 'Shopping', '/cart', ['page_main'], true],
        'wishlist' => ['Wishlist', 'Shopping', '/wishlist', ['page_main'], true],
        'checkout' => ['Checkout', 'Shopping', '/checkout', ['page_main'], true],
        'order'    => ['Order page', 'Shopping', '/track', ['page_main'], true],
        'account'  => ['Account and sign-in', 'Shopping', '/account', ['page_main'], true],
        'header'   => ['Header', 'Whole store', '/', ['strip', 'bar', 'band', 'tabs'], false],
        'menu'     => ['Menu', 'Whole store', '/', ['main_menu', 'phone_extra', 'phone_bar'], false],
        'footer'   => ['Footer', 'Whole store', '/', ['f_trust', 'f_news', 'f_brand', 'f_links', 'f_prefs', 'f_mark', 'f_bottom'], false],
        'site'     => ['Colours and fonts', 'Whole store', '/', [], false],
        'offers'   => ['Offers', 'Marketing', '/', ['coupon_style', 'product_offers', 'sale_badge'], false],
        'popups'   => ['Popups', 'Marketing', '/', [], false],
        'emails'   => ['Emails', 'Marketing', '', ['mail_head', 'mail_style', 'mail_foot', 'mail_code', 'mail_reset'], false],
    ];

    /** Google fonts on offer, with the weights each one really has. */
    public const FONTS = [
        'Inter' => '400;500;600;700;800', 'Outfit' => '300;400;500;600;700;800', 'League Spartan' => '400;500;600;700;800', 'Poppins' => '300;400;500;600;700;800', 'Montserrat' => '300;400;500;600;700;800',
        'Manrope' => '300;400;500;600;700;800', 'DM Sans' => '300;400;500;600;700;800', 'Jost' => '300;400;500;600;700;800', 'Raleway' => '300;400;500;600;700;800', 'Work Sans' => '300;400;500;600;700;800', 'Rubik' => '300;400;500;600;700;800',
        'Nunito' => '300;400;500;600;700;800', 'Lato' => '300;400;700', 'Oswald' => '300;400;500;600;700', 'Bebas Neue' => '400', 'Anton' => '400', 'Archivo' => '300;400;500;600;700;800', 'Barlow Condensed' => '300;400;500;600;700;800',
        'Playfair Display' => '400;500;600;700;800', 'Cormorant Garamond' => '300;400;500;600;700', 'Lora' => '400;500;600;700', 'Libre Baskerville' => '400;700', 'Dancing Script' => '400;500;600;700', 'Great Vibes' => '400',
        'Mukta' => '300;400;500;600;700;800', 'Hind' => '300;400;500;600;700', 'Baloo 2' => '400;500;600;700;800', 'Noto Sans Devanagari' => '300;400;500;600;700;800',
    ];

    /** Parts the store cannot work without: they can be styled but not hidden. */
    public const FIXED = ['page_main', 'p_main', 'shop_list', 'blog_list', 'track_main', 'coupon_style', 'product_offers', 'sale_badge', 'mail_head', 'mail_style', 'mail_foot', 'mail_code', 'mail_reset', 'bar', 'main_menu', 'phone_extra', 'phone_bar'];

    private const KEEP_VERSIONS = 40;
    private static ?array $types = null;
    private static ?array $live = null;

    /* ------------------------------------------------------------------ catalogue */

    public static function types(): array
    {
        return self::$types ??= require __DIR__ . '/builder_types.php';
    }

    /** The home page is stored once per storefront style, so switching style never mixes the two layouts. */
    public static function row(string $doc): string
    {
        return $doc === 'home' && Storefront::style() === 'market' ? 'home_market' : $doc;
    }

    /** Parts a document always has, in their natural order. */
    public static function core(string $doc): array
    {
        return $doc === 'emails' ? [...self::DOCS[$doc][3], ...array_keys(MailDesign::messages())] : self::DOCS[$doc][3];
    }

    /** Section types a document may hold. */
    public static function allowed(string $doc): array
    {
        $blocks = self::DOCS[$doc][4];
        $out = self::core($doc);
        if ($doc === 'home' && Storefront::style() === 'market') {
            $out = array_values(array_filter(array_keys(self::types()), fn($t) => str_starts_with($t, 'm_')));
        }
        foreach (self::types() as $t => $def) {
            if (($blocks && !empty($def['any'])) || ($def['doc'] ?? '') === $doc) {
                $out[] = $t;
            }
        }
        return array_values(array_unique($out));
    }

    /* ------------------------------------------------------------------ defaults */

    public static function defaults(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            if ($f['t'] === 'note') {
                continue;
            }
            $out[$f['k']] = $f['t'] === 'items' ? array_map(fn($row) => self::cleanFields($f['f'], $row), $f['d']) : $f['d'];
        }
        return $out;
    }

    private static function section(string $type, bool $hidden = false, array $content = [], ?string $id = null): array
    {
        $fields = self::types()[$type]['fields'] ?? [];
        return ['id' => $id ?? substr(md5($type), 0, 8), 'type' => $type, 'hidden' => $hidden, 'content' => array_merge(self::defaults($fields), $content), 'look' => [], 'show' => [], 'motion' => []];
    }

    /** Built-in layout of a document, following the older Customize choices where they exist. */
    public static function original(string $doc): array
    {
        $out = ['settings' => [], 'sections' => []];
        if ($doc === 'site') {
            $out['settings'] = self::defaults(self::types()['_site']['fields']);
            return $out;
        }
        if ($doc === 'home') {
            $market = Storefront::style() === 'market';
            $legacy = Storefront::legacySections();
            $on = array_column($legacy, 'enabled', 'key');
            foreach ($legacy as $s) {
                $key = $s['key'];
                if ($key === 'store_band') {
                    continue;   // now part of the header
                }
                if (!$market && $key === 'collections') {
                    if (empty($on['series'])) {
                        $out['sections'][] = self::section('collections', !$s['enabled']);
                    }
                    continue;   // otherwise the banners sit between the series
                }
                $type = $market && !in_array($key, ['main_banner', 'offer_strip', 'wide_banner', 'reels', 'showcase'], true) ? 'm_' . $key : $key;
                if (isset(self::types()[$type])) {
                    $out['sections'][] = self::section($type, !$s['enabled'], $type === 'series' ? ['banners' => !empty($on['collections'])] : []);
                }
            }
            return $out;
        }
        foreach (self::core($doc) as $type) {
            $hidden = false;
            if ($type === 'band') {
                $hidden = !array_filter(Storefront::legacySections(), fn($s) => $s['key'] === 'store_band' && $s['enabled']);
            }
            if ($type === 'f_news') {
                $hidden = !Settings::bool('feature_newsletter', true);
            }
            $out['sections'][] = self::section($type, $hidden);
        }
        return $doc === 'emails' ? MailDesign::refresh($out) : $out;
    }

    /* ------------------------------------------------------------------ reading */

    private static function rows(): array
    {
        if (self::$live === null) {
            self::$live = [];
            try {
                foreach (db_all('SELECT doc, live FROM builder_docs WHERE live IS NOT NULL') as $r) {
                    self::$live[$r['doc']] = json_decode((string) $r['live'], true);
                }
            } catch (Throwable) {
                // table not created yet: built-in layouts
            }
        }
        return self::$live;
    }

    public static function isLive(string $doc): bool
    {
        return isset(self::rows()[self::row($doc)]);
    }

    /** The published document, or the built-in one. */
    public static function live(string $doc): array
    {
        static $cache = [];
        $row = self::row($doc);
        if (!isset($cache[$row])) {
            $cache[$row] = isset(self::rows()[$row]) ? self::clean($doc, self::rows()[$row]) : self::original($doc);
            $cache[$row] = $doc === 'emails' ? MailDesign::refresh($cache[$row]) : $cache[$row];
        }
        return $cache[$row];
    }

    /** Content of one section of a published document (used by emails). */
    public static function part(string $doc, string $type): array
    {
        foreach (self::live($doc)['sections'] as $s) {
            if ($s['type'] === $type) {
                return $s['content'];
            }
        }
        return self::defaults(self::types()[$type]['fields'] ?? []);
    }

    /** Is a section type visible in any live page? Tells the home feed which extra data to send. */
    public static function uses(string $type): bool
    {
        foreach (self::DOCS as $doc => [, , , , $blocks]) {
            if (!$blocks || ($doc !== 'home' && !self::isLive($doc))) {
                continue;
            }
            foreach (self::live($doc)['sections'] as $s) {
                if ($s['type'] === $type && !$s['hidden']) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Everything the storefront needs to draw itself. Emails stay on the server. */
    public static function boot(): array
    {
        $docs = [];
        foreach (array_keys(self::DOCS) as $doc) {
            if ($doc !== 'emails') {
                $d = self::live($doc);
                $d['sections'] = array_values(array_filter($d['sections'], fn($s) => !$s['hidden']));
                $docs[$doc] = $d;
            }
        }
        return ['docs' => $docs, 'fonts' => self::FONTS];
    }

    /** Families used by the live documents, loaded with the page so text does not jump. */
    public static function usedFonts(): array
    {
        $out = [];
        foreach (array_keys(self::rows()) as $row) {
            $doc = $row === 'home_market' ? 'home' : $row;
            if (!isset(self::DOCS[$doc]) || self::row($doc) !== $row) {
                continue;
            }
            $d = self::live($doc);
            foreach ([$d['settings'], ...array_column($d['sections'], 'look')] as $look) {
                foreach (['font_h', 'font_b'] as $k) {
                    if (!empty($look[$k]) && isset(self::FONTS[$look[$k]])) {
                        $out[$look[$k]] = 'https://fonts.googleapis.com/css2?family=' . str_replace(' ', '+', $look[$k]) . ':wght@' . self::FONTS[$look[$k]] . '&display=swap';
                    }
                }
            }
        }
        return $out;
    }

    /* ------------------------------------------------------------------ cleaning: only known keys and safe values are stored */

    public static function cleanFields(array $fields, mixed $in, bool $sparse = false): array
    {
        $in = is_array($in) ? $in : [];
        $out = [];
        foreach ($fields as $f) {
            if ($f['t'] === 'note') {
                continue;
            }
            $k = $f['k'];
            if (!array_key_exists($k, $in)) {
                if (!$sparse) {
                    $out[$k] = $f['t'] === 'items' ? [] : $f['d'];
                }
                continue;
            }
            $v = self::cleanValue($f, $in[$k]);
            if (!$sparse || ($v !== '' && $v !== null && $v !== $f['d'])) {
                $out[$k] = $v;
            }
            if (!empty($f['tr']) && isset($in[$k . '_hi']) && is_string($in[$k . '_hi']) && trim($in[$k . '_hi']) !== '') {
                $out[$k . '_hi'] = self::str($in[$k . '_hi'], $f['t'] === 'area' ? 4000 : 300);
            }
        }
        return $out;
    }

    private static function str(mixed $v, int $max): string
    {
        return is_scalar($v) ? mb_substr(preg_replace('/[^\P{C}\n\t\x{200C}\x{200D}]/u', '', (string) $v) ?? '', 0, $max) : '';
    }

    private static function cleanValue(array $f, mixed $v): mixed
    {
        switch ($f['t']) {
            case 'text':
                return str_replace(["\n", "\t"], ' ', self::str($v, 300));
            case 'area':
                return self::str($v, 4000);
            case 'toggle':
                return filter_var($v, FILTER_VALIDATE_BOOL);
            case 'range':
                return is_numeric($v) ? max($f['min'], min($f['max'], (int) round((float) $v))) : null;
            case 'color':
                $v = strtolower(self::str($v, 9));
                return preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/', $v) ? $v : '';
            case 'select':
                return is_scalar($v) && isset($f['o'][(string) $v]) ? (string) $v : $f['d'];
            case 'font':
                return is_string($v) && isset(self::FONTS[$v]) ? $v : '';
            case 'icon':
                return is_string($v) && preg_match('/^[a-z0-9-]{1,30}$/', $v) ? $v : '';
            case 'link':
                $v = trim(self::str($v, 500));
                return preg_match('~^(?:/(?!/)[^\s"\'<>\\\\]*|#[\w-]*|https?://[^\s"\'<>\\\\]+|mailto:[^\s"\'<>]+|tel:[+\d\s()-]+)$~i', $v) ? $v : '';
            case 'image':
                $v = trim(self::str($v, 400));
                return preg_match('~^(?:https://)?[A-Za-z0-9_][A-Za-z0-9_\-./%]*\.(?:jpe?g|png|webp|gif|svg)$~', $v) && !str_contains($v, '..') ? $v : '';
            case 'datetime':
                return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v) ? $v : '';
            case 'category':
                return is_string($v) && preg_match('/^[a-z0-9-]{1,120}$/', $v) ? $v : '';
            case 'series':
                return self::str($v, 80);
            case 'products':
                return array_slice(array_values(array_filter((array) $v, fn($s) => is_string($s) && preg_match('/^[a-z0-9-]{1,190}$/', $s))), 0, 24);
            case 'items':
                $rows = is_array($v) ? array_slice(array_values($v), 0, $f['max'] ?? 24) : [];
                return array_map(fn($r) => self::cleanFields($f['f'], $r), $rows);
        }
        return '';
    }

    public static function clean(string $doc, mixed $in): array
    {
        $in = is_array($in) ? $in : [];
        $types = self::types();
        $out = ['settings' => self::cleanFields($types[$doc === 'site' ? '_site' : '_page']['fields'], $in['settings'] ?? [], $doc !== 'site'), 'sections' => []];
        if ($doc === 'site') {
            return $out;
        }
        $allowed = array_flip(self::allowed($doc));
        $ids = [];
        $seen = [];
        foreach (array_slice(is_array($in['sections'] ?? null) ? $in['sections'] : [], 0, 60) as $s) {
            $type = is_array($s) && is_string($s['type'] ?? null) ? $s['type'] : '';
            if (!isset($allowed[$type]) || (isset($seen[$type]) && (!empty($types[$type]['core']) || !empty($types[$type]['single'])))) {
                continue;
            }
            $id = is_string($s['id'] ?? null) && preg_match('/^[a-z0-9]{4,16}$/', $s['id']) && !isset($ids[$s['id']]) ? $s['id'] : substr(bin2hex(random_bytes(6)), 0, 10);
            $ids[$id] = $seen[$type] = true;
            $out['sections'][] = [
                'id' => $id, 'type' => $type, 'hidden' => !empty($s['hidden']) && !in_array($type, self::FIXED, true),
                'content' => self::withDefaults($types[$type]['fields'], $s['content'] ?? []),
                'look' => self::cleanFields($types['_look']['fields'], $s['look'] ?? [], true),
                'show' => self::cleanFields($types['_show']['fields'], $s['show'] ?? [], true),
                'motion' => self::cleanFields($types['_motion']['fields'], $s['motion'] ?? [], true),
            ];
        }
        // Parts a page cannot work without always exist; one that is missing goes back to its natural place.
        $core = $doc === 'home' ? [] : self::core($doc);
        foreach ($core as $i => $type) {
            if (!isset($seen[$type])) {
                $at = $i === 0 ? 0 : count($out['sections']);
                foreach ($out['sections'] as $n => $s) {
                    if ($i > 0 && $s['type'] === $core[$i - 1]) {
                        $at = $n + 1;
                    }
                }
                array_splice($out['sections'], $at, 0, [self::section($type)]);
            }
        }
        return $out;
    }

    /** Like cleanFields, but a field added after the document was saved starts with its built-in value. */
    private static function withDefaults(array $fields, mixed $in): array
    {
        $clean = self::cleanFields($fields, $in);
        $in = is_array($in) ? $in : [];
        foreach (self::defaults($fields) as $k => $v) {
            if (!array_key_exists($k, $in)) {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }

    /* ------------------------------------------------------------------ writing (admin) */

    public static function install(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__) . '/database/migrations_013.sql');
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) {
            dbq($q);
        }
    }

    /** State of every document for the editor: the draft when there is one, else what visitors see. */
    public static function editorState(): array
    {
        $rows = array_column(db_all('SELECT doc, draft, live IS NOT NULL AS is_live, rev, live_at FROM builder_docs'), null, 'doc');
        $out = [];
        foreach (array_keys(self::DOCS) as $doc) {
            $r = $rows[self::row($doc)] ?? null;
            $draft = $r && $r['draft'] !== null ? json_decode((string) $r['draft'], true) : null;
            $out[$doc] = ['data' => is_array($draft) ? self::clean($doc, $draft) : self::live($doc), 'rev' => (int) ($r['rev'] ?? 0), 'draft' => is_array($draft), 'live' => (bool) ($r['is_live'] ?? false), 'live_at' => $r['live_at'] ?? null];
        }
        return $out;
    }

    /**
     * Save a document as a draft or publish it. $rev is the revision the editor started from; null skips the check.
     * @return array the new state, or ['conflict' => true] when somebody else saved in between
     */
    public static function store(string $doc, mixed $data, bool $publish, ?int $rev, string $by): array
    {
        $row = self::row($doc);
        $clean = self::clean($doc, $data);
        $json = (string) json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen($json) > 900000) {
            throw new RuntimeException('This page has become too large to save. Remove a few sections and try again.');
        }
        dbq('INSERT IGNORE INTO builder_docs (doc, rev) VALUES (?, 0)', [$row]);
        $set = $publish ? 'live = ?, draft = NULL, live_at = NOW()' : 'draft = ?, draft_at = NOW()';
        $params = [$json, $by, $row];
        if ($rev !== null) {
            $params[] = $rev;
        }
        $n = dbq("UPDATE builder_docs SET $set, rev = rev + 1, updated_by = ? WHERE doc = ?" . ($rev !== null ? ' AND rev = ?' : ''), $params)->rowCount();
        if ($n === 0) {
            return ['conflict' => true];
        }
        self::version($row, $json, $publish ? 'publish' : 'save', $by);
        if ($publish) {
            self::$live = null;
            if ($doc === 'emails') {
                MailDesign::publish($clean);
            }
            if ($doc === 'site') {
                Settings::set('theme_accent', $clean['settings']['accent'] ?: '#ca2329');
                Settings::set('theme_accent_dark', $clean['settings']['accent2'] ?: '#a81f21');
            }
        }
        return ['data' => $clean, 'rev' => (int) db_val('SELECT rev FROM builder_docs WHERE doc = ?', [$row]), 'draft' => !$publish, 'live' => $publish || (bool) db_val('SELECT live IS NOT NULL FROM builder_docs WHERE doc = ?', [$row])];
    }

    private static function version(string $row, string $json, string $kind, string $by): void
    {
        db_insert('builder_versions', ['doc' => $row, 'data' => $json, 'kind' => $kind, 'admin_name' => $by, 'created_at' => now()]);
        $old = db_val('SELECT id FROM builder_versions WHERE doc = ? ORDER BY id DESC LIMIT 1 OFFSET ' . self::KEEP_VERSIONS, [$row]);
        if ($old) {
            dbq('DELETE FROM builder_versions WHERE doc = ? AND id <= ?', [$row, $old]);
        }
    }

    public static function history(string $doc): array
    {
        return db_all('SELECT id, kind, admin_name, created_at FROM builder_versions WHERE doc = ? ORDER BY id DESC LIMIT ' . self::KEEP_VERSIONS, [self::row($doc)]);
    }

    public static function versionData(string $doc, int $id): ?array
    {
        $json = db_val('SELECT data FROM builder_versions WHERE id = ? AND doc = ?', [$id, self::row($doc)]);
        return $json ? self::clean($doc, json_decode((string) $json, true)) : null;
    }

    /** Throw the draft away and go back to what visitors see. */
    public static function discard(string $doc): void
    {
        dbq('UPDATE builder_docs SET draft = NULL, rev = rev + 1 WHERE doc = ?', [self::row($doc)]);
    }

    /** Switch a home page section on or off from another admin page (Reels, Phone slider). */
    public static function setHomeSection(string $type, bool $on): void
    {
        $row = db_row('SELECT draft, live FROM builder_docs WHERE doc = ?', [self::row('home')]);
        foreach (['draft', 'live'] as $col) {
            $d = $row && $row[$col] !== null ? json_decode((string) $row[$col], true) : null;
            if (!is_array($d)) {
                continue;
            }
            $found = false;
            foreach ($d['sections'] as &$s) {
                if ($s['type'] === $type) {
                    $s['hidden'] = !$on;
                    $found = true;
                }
            }
            unset($s);
            if (!$found && $on) {
                $d['sections'][] = self::section($type);
            }
            dbq("UPDATE builder_docs SET $col = ?, rev = rev + 1 WHERE doc = ?", [json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), self::row('home')]);
        }
        self::$live = null;
    }
}
