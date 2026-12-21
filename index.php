<?php
/**
 * Storefront entry. Serves the built React app (dist/index.html) with per-route
 * SEO tags, structured data, analytics and custom code injected server-side.
 */
declare(strict_types=1);

$dist = __DIR__ . '/dist/index.html';
if (!is_file($dist)) {
    http_response_code(503);
    echo '<!DOCTYPE html><meta charset="utf-8"><title>SHE IGNITES</title><body style="font-family:sans-serif;text-align:center;padding:80px;color:#555"><h1 style="letter-spacing:.2em;color:#b76e79">SHE IGNITES</h1><p>The storefront has not been built yet. Run <code>npm install &amp;&amp; npm run build</code> in the <code>frontend</code> folder.</p></body>';
    exit;
}
$html = (string) file_get_contents($dist);

try {
    require __DIR__ . '/includes/bootstrap.php';
    require __DIR__ . '/includes/Seo.php';
    $uri = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    $base = rtrim((string) cfg('app.base_path', '/'), '/');
    if ($base !== '' && str_starts_with($uri, $base)) {
        $uri = substr($uri, strlen($base));
    }
    $path = trim($uri, '/');
    if ($path === 'index.php') {
        $path = '';
    }
    $meta = Seo::forPath($path);
    Traffic::crawler();
    // Preview inside the visual designer: no analytics and no custom scripts
    $editing = isset($_GET['si_edit']);
    http_response_code($meta['status']);
    $html = preg_replace('~<html lang="[^"]*"~', '<html lang="' . (lang() === 'hi' ? 'hi-IN' : 'en-IN') . '" data-style="' . Storefront::style() . '"', $html, 1);
    $html = preg_replace('~<title>.*?</title>~s', '<title>' . e($meta['title']) . '</title>', $html, 1);
    $html = preg_replace('~<meta name="description"[^>]*>\s*~', '', $html, 1);
    $html = str_replace(['<!--SEO-->', '<!--HEAD_CODE-->', '<!--BODY_CODE-->'], [Seo::headTags($meta), ($editing ? Seo::styleFonts() : Seo::headCode()) . Seo::design(), $editing ? '' : Seo::bodyCode()], $html);
} catch (Throwable $e) {
    error_log('[storefront] ' . $e->getMessage());
    $html = str_replace(['<!--SEO-->', '<!--HEAD_CODE-->', '<!--BODY_CODE-->'], '', $html);
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
if (class_exists('Security')) {
    Security::headers();
}
echo $html;
