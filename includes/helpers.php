<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function slugify(string $text): string
{
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = trim($text, '-');
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text) ?: $text;
    $text = strtolower(preg_replace('~[^-\w]+~', '', $text));
    return $text !== '' ? $text : 'item';
}

/** Format rupees for display: 1,299.00 -> ₹1,299 */
function money(float|int|string $amount, bool $symbol = true): string
{
    $amount = (float) $amount;
    $whole = floor(abs($amount));
    $frac = round(abs($amount) - $whole, 2);
    // Indian digit grouping
    $s = (string) (int) $whole;
    if (strlen($s) > 3) {
        $last3 = substr($s, -3);
        $rest = substr($s, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $s = $rest . ',' . $last3;
    }
    if ($frac > 0) {
        $s .= '.' . str_pad((string) round($frac * 100), 2, '0', STR_PAD_LEFT);
    }
    return ($amount < 0 ? '-' : '') . ($symbol ? '₹' : '') . $s;
}

/** Storefront language for this request: 'hi' or 'en' (from the X-Lang header or the si_lang cookie). */
function lang(): string
{
    $l = strtolower((string) ($_SERVER['HTTP_X_LANG'] ?? $_COOKIE['si_lang'] ?? 'en'));
    return str_starts_with($l, 'hi') ? 'hi' : 'en';
}

/** Pick the Hindi text when the shopper browses in Hindi and one exists. */
function tr(string $en, ?string $hi): string
{
    return lang() === 'hi' && $hi !== null && $hi !== '' ? $hi : $en;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function order_number(): string
{
    return 'SI' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

function client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    // Trust X-Forwarded-For only when the direct peer is a private/loopback address (a reverse proxy or CDN edge on the same network).
    $fwd = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($fwd !== '' && filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        $first = trim(explode(',', $fwd)[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }
    return $remote;
}

/**
 * IP-based rate limit backed by the database (works across sessions and devices).
 * Returns false when the caller has gone over $max hits in $windowSeconds.
 */
function ip_rate_ok(string $bucket, int $max, int $windowSeconds): bool
{
    try {
        $ip = client_ip();
        $hits = (int) db_val('SELECT COUNT(*) FROM rate_hits WHERE bucket = ? AND ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)', [$bucket, $ip, $windowSeconds]);
        if ($hits >= $max) {
            return false;
        }
        dbq('INSERT INTO rate_hits (bucket, ip, created_at) VALUES (?, ?, NOW())', [$bucket, $ip]);
        return true;
    } catch (Throwable) {
        return true; // never block shoppers because the limiter itself failed
    }
}

function is_valid_pincode(string $pin): bool
{
    return (bool) preg_match('/^[1-9][0-9]{5}$/', $pin);
}

function is_valid_phone(string $phone): bool
{
    return (bool) preg_match('/^[6-9][0-9]{9}$/', preg_replace('/\D/', '', $phone));
}

function upload_url(string $path): string
{
    if ($path === '' || str_starts_with($path, 'http')) {
        return $path;
    }
    return rtrim(cfg('uploads.url'), '/') . '/' . ltrim($path, '/');
}

/** Resized, cached variant of an uploaded image (see media.php). SVG and external URLs are returned as they are. */
function media_url(?string $path, int $width = 600): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    if (str_starts_with($path, 'http')) {
        return $path;
    }
    $prefix = rtrim((string) cfg('uploads.url'), '/') . '/';
    if (str_starts_with($path, $prefix)) {
        $path = substr($path, strlen($prefix));
    }
    $path = ltrim($path, '/');
    if (preg_match('/\.svg$/i', $path)) {
        return $prefix . $path;
    }
    return rtrim((string) cfg('app.base_path', '/'), '/') . '/media/' . $width . '/' . $path;
}

/**
 * Store an uploaded image under uploads/<folder>/ and return its relative path.
 * Accepts jpg, png, webp, gif, svg. Throws RuntimeException on failure.
 */
function store_upload(array $file, string $folder): string
{
    $ext = Security::checkImage($file);   // size, real type, pixel size, safe SVG
    $dir = rtrim(cfg('uploads.dir'), '/\\') . '/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new RuntimeException('Cannot create upload folder.');
    }
    $name = date('Ymd') . '-' . random_token(6) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], "$dir/$name")) {
        throw new RuntimeException('Could not move uploaded file.');
    }
    return "$folder/$name";
}

/** Minimal audit trail for admin actions. */
function audit(string $action, string $entity = '', int|string $entityId = '', array $meta = []): void
{
    try {
        db_insert('audit_log', [
            'admin_id'  => $_SESSION['admin_id'] ?? null,
            'action'    => $action,
            'entity'    => $entity,
            'entity_id' => (string) $entityId,
            'meta'      => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            'ip'        => client_ip(),
            'created_at'=> now(),
        ]);
    } catch (Throwable) {
        // never let auditing break the request
    }
}

/**
 * Keep only the formatting an article needs. Strips scripts, styles, event handlers and javascript: links.
 * Used for blog bodies written in the admin editor.
 */
function clean_html(string $html): string
{
    $html = preg_replace('~<(script|style|iframe|object|embed|form|input|button|textarea|select|meta|link)\b[^>]*>.*?</\1>~is', '', $html);
    $html = preg_replace('~<(script|style|iframe|object|embed|form|input|button|textarea|select|meta|link)\b[^>]*/?>~i', '', (string) $html);
    $html = strip_tags((string) $html, '<h2><h3><h4><p><br><strong><b><em><i><u><s><ul><ol><li><blockquote><a><img><figure><figcaption><hr><table><thead><tbody><tr><th><td><span><div>');
    // drop every attribute except a short allow-list
    $html = preg_replace_callback('~<([a-z0-9]+)((?:\s+[^<>]*)?)>~i', function ($m) {
        $tag = strtolower($m[1]);
        $allowed = ['a' => ['href', 'title', 'target', 'rel'], 'img' => ['src', 'alt', 'width', 'height', 'loading'], 'td' => ['colspan', 'rowspan'], 'th' => ['colspan', 'rowspan'], 'p' => ['style'], 'h2' => ['style', 'id'], 'h3' => ['style', 'id'], 'figure' => ['class'], 'div' => ['style']];
        $out = '';
        if (isset($allowed[$tag]) && preg_match_all('~([a-z\-]+)\s*=\s*("([^"]*)"|\'([^\']*)\')~i', $m[2], $attrs, PREG_SET_ORDER)) {
            foreach ($attrs as $a) {
                $name = strtolower($a[1]);
                $val = $a[3] !== '' ? $a[3] : ($a[4] ?? '');
                if (!in_array($name, $allowed[$tag], true)) {
                    continue;
                }
                if (in_array($name, ['href', 'src'], true) && preg_match('~^\s*(javascript|data|vbscript):~i', $val)) {
                    continue;
                }
                if ($name === 'style') {
                    if (!preg_match('~^\s*text-align:\s*(left|center|right)\s*;?\s*$~i', $val)) {
                        continue;
                    }
                }
                $out .= ' ' . $name . '="' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8', false) . '"';
            }
        }
        if ($tag === 'a' && str_contains($out, 'target="_blank"') && !str_contains($out, 'rel=')) {
            $out .= ' rel="noopener"';
        }
        if ($tag === 'img' && !str_contains($out, 'loading=')) {
            $out .= ' loading="lazy"';
        }
        return '<' . $tag . $out . '>';
    }, (string) $html);
    return trim((string) $html);
}

/**
 * On-page SEO checklist for an article. Returns [score 0-100, checks[]] where each check is [label, passed, hint].
 */
function blog_seo_checks(array $p): array
{
    $kw = mb_strtolower(trim((string) ($p['focus_keyword'] ?? '')));
    $title = (string) ($p['meta_title'] ?: $p['title']);
    $desc = (string) ($p['meta_description'] ?: $p['excerpt']);
    $body = (string) ($p['body'] ?? '');
    $text = trim(html_entity_decode(strip_tags($body)));
    $words = str_word_count($text);
    $first = mb_strtolower(mb_substr($text, 0, 400));
    $has = fn(string $hay): bool => $kw !== '' && str_contains(mb_strtolower($hay), $kw);
    $imgs = preg_match_all('~<img\b[^>]*>~i', $body, $im);
    $alts = preg_match_all('~<img\b[^>]*\balt="[^"]+"~i', $body);
    $checks = [
        ['Focus keyword is set', $kw !== '', 'Pick the phrase people would search for.'],
        ['SEO title is 30–60 characters', mb_strlen($title) >= 30 && mb_strlen($title) <= 60, mb_strlen($title) . ' characters now.'],
        ['Meta description is 120–160 characters', mb_strlen($desc) >= 120 && mb_strlen($desc) <= 160, mb_strlen($desc) . ' characters now.'],
        ['Keyword appears in the title', $has($title), 'Use it once, near the start.'],
        ['Keyword appears in the first paragraph', $kw !== '' && str_contains($first, $kw), 'Mention it early in the article.'],
        ['Keyword appears in the URL', $kw !== '' && str_contains(str_replace('-', ' ', (string) ($p['slug'] ?? '')), str_replace('-', ' ', $kw)), 'Short, descriptive slugs rank better.'],
        ['Article has at least 300 words', $words >= 300, $words . ' words now.'],
        ['Uses section headings (H2)', (bool) preg_match('~<h2\b~i', $body), 'Break the article into sections.'],
        ['Links to a page on the store', (bool) preg_match('~<a\b[^>]*href="/(?!/)~i', $body), 'Link to a category or product.'],
        ['Has a cover image', !empty($p['cover']), 'Used on the journal page and when shared.'],
        ['Images have descriptions', $imgs === 0 ? !empty($p['cover_alt']) || empty($p['cover']) : $alts >= $imgs, 'Add alt text to every image.'],
    ];
    $passed = count(array_filter($checks, fn($c) => $c[1]));
    return [(int) round($passed / count($checks) * 100), $checks];
}
