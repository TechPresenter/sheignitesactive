<?php
/**
 * Chunked video upload for reels. The browser sends the file in 1 MB parts, so it works whatever
 * upload_max_filesize the host allows. Responds with JSON: { ok, path } on the last part.
 */
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('marketing');
header('Content-Type: application/json; charset=utf-8');

$fail = function (string $msg, int $code = 400): never {
    http_response_code($code);
    exit(json_encode(['ok' => false, 'error' => $msg]));
};
if (!is_post()) {
    $fail('POST only.', 405);
}
$uid = (string) post('upload_id');
$index = (int) post('index');
$total = (int) post('total');
$offset = (int) post('offset');
$ext = strtolower(pathinfo((string) post('name'), PATHINFO_EXTENSION));
$ext = ['m4v' => 'mp4', 'qt' => 'mov'][$ext] ?? $ext;
if (!preg_match('/^[a-f0-9]{16}$/', $uid) || $total < 1 || $total > 220 || $index < 0 || $index >= $total) {
    $fail('Invalid upload request.');
}
if (!in_array($ext, ['mp4', 'webm', 'mov'], true)) {
    $fail('Only MP4, WebM or MOV videos are allowed');
}
$chunk = $_FILES['chunk'] ?? null;
if (!$chunk || $chunk['error'] !== UPLOAD_ERR_OK || $chunk['size'] < 1 || $chunk['size'] > 2 * 1024 * 1024) {
    $fail('A part of the file did not arrive (code ' . ($chunk['error'] ?? 'none') . ')');
}
$tmpDir = SI_ROOT . '/storage/tmp';
if (!is_dir($tmpDir) && !mkdir($tmpDir, 0775, true)) {
    $fail('The server cannot create its temporary folder (storage/tmp)', 500);
}
foreach (glob($tmpDir . '/reel-*.part') ?: [] as $stale) {       // clear abandoned uploads
    if (filemtime($stale) < time() - 86400) {
        @unlink($stale);
    }
}
$part = $tmpDir . '/reel-' . (int) $me['id'] . '-' . $uid . '.part';
$bytes = file_get_contents($chunk['tmp_name']);
if ($index === 0) {
    $isMp4 = in_array(substr($bytes, 4, 4), ['ftyp', 'moov', 'mdat', 'free', 'wide', 'skip'], true);
    $isWebm = substr($bytes, 0, 4) === "\x1A\x45\xDF\xA3";
    if (($ext === 'webm' && !$isWebm) || ($ext !== 'webm' && !$isMp4)) {
        $fail('That file is not a valid ' . strtoupper($ext) . ' video');
    }
    file_put_contents($part, '');
} elseif (!is_file($part) || filesize($part) !== $offset) {
    @unlink($part);
    $fail('The upload got out of step');
}
file_put_contents($part, $bytes, FILE_APPEND | LOCK_EX);
clearstatcache(true, $part);
if (filesize($part) > 200 * 1024 * 1024) {
    @unlink($part);
    $fail('The video is larger than 200 MB');
}
if ($index < $total - 1) {
    exit(json_encode(['ok' => true, 'received' => $index + 1]));
}
$dir = rtrim((string) cfg('uploads.dir'), '/\\') . '/reels';
if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
    $fail('The server cannot create the uploads/reels folder', 500);
}
$name = date('Ymd') . '-' . random_token(6) . '.' . $ext;
if (!rename($part, "$dir/$name")) {
    $fail('The video could not be saved', 500);
}
audit('reel_video_uploaded', 'reel', '', ['file' => $name, 'bytes' => filesize("$dir/$name")]);
echo json_encode(['ok' => true, 'path' => 'reels/' . $name, 'url' => upload_url('reels/' . $name), 'size' => filesize("$dir/$name")]);
