<?php
/** Image upload for the article editor. Returns JSON: { ok, url, path } or { ok:false, error }. */
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
header('Content-Type: application/json; charset=utf-8');

if (!admin_user() || !can('storefront')) {
    http_response_code(403);
    exit(json_encode(['ok' => false, 'error' => 'Please sign in again.']));
}
if (!is_post() || !hash_equals(csrf_token(), (string) ($_POST['_csrf'] ?? ''))) {
    http_response_code(403);
    exit(json_encode(['ok' => false, 'error' => 'Session expired. Reload the page and try again.']));
}
try {
    $path = store_upload($_FILES['file'] ?? [], 'blog');
    audit('editor_image_uploaded', 'blog', 0, ['path' => $path]);
    echo json_encode(['ok' => true, 'path' => $path, 'url' => media_url($path, 1200)], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
