<?php
/**
 * On-the-fly image resizer with a disk cache.
 *   /media/{width}/{path under uploads}   e.g. /media/600/products/halter-set-1.jpg
 * Serves WebP when the browser accepts it, otherwise JPEG/PNG. SVG and GIF are passed through untouched.
 * Standalone on purpose: no session, no database, so it stays fast.
 */
declare(strict_types=1);

const MEDIA_WIDTHS = [120, 200, 400, 600, 900, 1200, 1600, 2000];

$uploads = realpath(__DIR__ . '/uploads');
$w = (int) ($_GET['w'] ?? 0);
$rel = ltrim(str_replace('\\', '/', (string) ($_GET['p'] ?? '')), '/');

$fail = function (int $code): never {
    http_response_code($code);
    header('Content-Type: text/plain');
    exit($code === 404 ? 'Not found' : 'Bad request');
};

if ($uploads === false || $rel === '' || str_contains($rel, '..') || str_contains($rel, "\0") || str_starts_with($rel, '.cache')) {
    $fail(400);
}
$src = realpath($uploads . '/' . $rel);
if ($src === false || !str_starts_with($src, $uploads . DIRECTORY_SEPARATOR) || !is_file($src)) {
    $fail(404);
}
$ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml'];
if (!isset($types[$ext])) {
    $fail(400);
}

$send = function (string $file, string $type) : never {
    $mtime = filemtime($file) ?: time();
    $etag = '"' . md5($file . $mtime . filesize($file)) . '"';
    header('Content-Type: ' . $type);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('Vary: Accept');
    header('X-Content-Type-Options: nosniff');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
};

// Vector and animated formats, or a server without GD: serve the original
if (in_array($ext, ['svg', 'gif'], true) || !extension_loaded('gd')) {
    if ($ext === 'svg') {
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
    }
    $send($src, $types[$ext]);
}

// Snap to the nearest allowed width so the cache cannot be flooded with sizes
$width = MEDIA_WIDTHS[count(MEDIA_WIDTHS) - 1];
foreach (MEDIA_WIDTHS as $allowed) {
    if ($w <= $allowed) {
        $width = $allowed;
        break;
    }
}

$wantWebp = function_exists('imagewebp') && str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'image/webp');
$outExt = $wantWebp ? 'webp' : ($ext === 'png' ? 'png' : 'jpg');
$cacheFile = $uploads . '/.cache/' . $width . '/' . $rel . '.' . $outExt;

if (is_file($cacheFile) && filemtime($cacheFile) >= filemtime($src)) {
    $send($cacheFile, $types[$outExt]);
}

$info = @getimagesize($src);
if ($info === false) {
    $fail(400);
}
[$sw, $sh] = $info;
// Protect memory: refuse absurd sources
if ($sw * $sh > 60_000_000) {
    $send($src, $types[$ext]);
}
$img = match ($info[2]) {
    IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
    IMAGETYPE_PNG  => @imagecreatefrompng($src),
    IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
    default        => false,
};
if (!$img) {
    $send($src, $types[$ext]);
}
// Respect phone-camera orientation
if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
    $exif = @exif_read_data($src);
    $rot = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
    if ($rot !== 0) {
        $img = imagerotate($img, $rot, 0);
        $sw = imagesx($img);
        $sh = imagesy($img);
    }
}

if ($sw > $width) {
    $nh = (int) round($sh * $width / $sw);
    $dst = imagecreatetruecolor($width, $nh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $width, $nh, $sw, $sh);
} else {
    $dst = $img; // never upscale
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
}

$dir = dirname($cacheFile);
if (!is_dir($dir)) {
    @mkdir($dir, 0775, true);
}
$tmp = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
$ok = match ($outExt) {
    'webp' => imagewebp($dst, $tmp, 82),
    'png'  => imagepng($dst, $tmp, 7),
    default => imagejpeg($dst, $tmp, 84),
};
if ($ok && @rename($tmp, $cacheFile)) {
    $send($cacheFile, $types[$outExt]);
}
@unlink($tmp);
$send($src, $types[$ext]);
