<?php
/**
 * Visual designer: the screen itself (a React page built into dist/designer.html) and its small JSON interface.
 * Pages, header, menu, footer, colours, offers, popups and emails are edited here; visitors see a change after Publish.
 */
declare(strict_types=1);
require __DIR__ . '/includes/init.php';

if (is_post()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $say = function (array $data, int $code = 200): never {
        http_response_code($code);
        exit(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    };
    $u = admin_user();
    if (!$u || !can('storefront')) {
        $say(['ok' => false, 'signin' => true, 'error' => 'You have been signed out. Sign in again in a new tab, then press Save here. Your changes are still on this screen.'], 403);
    }
    $in = isset($_FILES['file']) ? $_POST : json_decode((string) file_get_contents('php://input', false, null, 0, 2_000_000), true);
    $in = is_array($in) ? $in : [];
    if (!hash_equals(csrf_token(), (string) ($in['_csrf'] ?? ''))) {
        $say(['ok' => false, 'signin' => true, 'error' => 'This screen is older than your sign-in. Copy your last changes, then reload the page.'], 403);
    }
    if (Security::cfg()['require_admin_2fa'] && (int) ($u['totp_enabled'] ?? 0) !== 1) {
        $say(['ok' => false, 'error' => 'Set up two-step sign-in first.'], 403);
    }
    $action = (string) ($in['action'] ?? '');
    $doc = (string) ($in['doc'] ?? '');
    if ($doc !== '' && !isset(Builder::DOCS[$doc])) {
        $say(['ok' => false, 'error' => 'Unknown page.'], 422);
    }
    try {
        switch ($action) {
            case 'save':
            case 'publish':
                $publish = $action === 'publish';
                $rev = isset($in['rev']) && is_numeric($in['rev']) ? (int) $in['rev'] : null;
                $r = Builder::store($doc, $in['data'] ?? null, $publish, $rev, (string) $u['name']);
                if (!empty($r['conflict'])) {
                    $by = (string) db_val('SELECT updated_by FROM builder_docs WHERE doc = ?', [Builder::row($doc)]);
                    $say(['ok' => false, 'conflict' => true, 'by' => $by, 'error' => 'Somebody else changed this page.'], 409);
                }
                audit($publish ? 'design_published' : 'design_saved', 'design', $doc);
                $say(['ok' => true, 'state' => $r]);
                // no break
            case 'state':
                $say(['ok' => true, 'state' => Builder::editorState()[$doc]]);
                // no break
            case 'discard':
                Builder::discard($doc);
                audit('design_draft_discarded', 'design', $doc);
                $say(['ok' => true, 'state' => Builder::editorState()[$doc]]);
                // no break
            case 'history':
                $say(['ok' => true, 'versions' => array_map(fn($v) => ['id' => (int) $v['id'], 'kind' => $v['kind'], 'by' => $v['admin_name'], 'at' => dt($v['created_at'], 'd M Y, g:i A')], Builder::history($doc))]);
                // no break
            case 'version':
                $data = Builder::versionData($doc, (int) ($in['id'] ?? 0));
                $say($data ? ['ok' => true, 'data' => $data] : ['ok' => false, 'error' => 'This version is no longer stored.'], $data ? 200 : 404);
                // no break
            case 'original':
                $say(['ok' => true, 'data' => Builder::original($doc)]);
                // no break
            case 'mail':
                $say(['ok' => true] + MailDesign::preview(Builder::clean('emails', $in['data'] ?? null), (string) ($in['type'] ?? '')));
                // no break
            case 'testmail':
                $m = MailDesign::preview(Builder::clean('emails', $in['data'] ?? null), (string) ($in['type'] ?? ''));
                if (!cfg('mail.enabled')) {
                    $say(['ok' => false, 'error' => 'Email sending is off. Switch it on in Integrations first.'], 422);
                }
                Mailer::sendNow((string) $u['email'], '[Test] ' . ($m['subject'] ?: 'Email design'), $m['html'], (string) $u['name']);
                $say(['ok' => true, 'to' => $u['email']]);
                // no break
            case 'library':
                $dir = rtrim((string) cfg('uploads.dir'), '/\\');
                $files = [];
                foreach (['builder', 'banners', 'products', 'categories', 'brand', 'blog'] as $folder) {
                    foreach (glob("$dir/$folder/*.{jpg,jpeg,png,webp,gif,svg}", GLOB_BRACE) ?: [] as $f) {
                        $files["$folder/" . basename($f)] = filemtime($f);
                    }
                }
                arsort($files);
                $say(['ok' => true, 'files' => array_map(fn($p) => ['path' => $p, 'url' => media_url($p, 240)], array_slice(array_keys($files), 0, 240))]);
                // no break
            case 'upload':
                $path = store_upload($_FILES['file'] ?? [], 'builder');
                audit('design_image_uploaded', 'design', '', ['path' => $path]);
                $say(['ok' => true, 'path' => $path, 'url' => media_url($path, 600)]);
        }
        $say(['ok' => false, 'error' => 'Unknown action.'], 422);
    } catch (RuntimeException $e) {
        $say(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('builder: ' . $e->getMessage());
        $say(['ok' => false, 'error' => 'That did not work. Please try again.'], 500);
    }
}

$me = require_admin('storefront');
Builder::install();

$base = rtrim((string) cfg('app.base_path', '/'), '/');
$shell = @file_get_contents(dirname(__DIR__) . '/dist/designer.html');
if (!$shell) {
    layout_start('Designer', 'builder.php');
    echo '<div class="card empty"><h3>The designer files are missing</h3><p>Upload the dist folder of the latest build, then reload this page.</p></div>';
    layout_end();
    exit;
}

$docs = [];
foreach (Builder::DOCS as $key => [$label, $group, $path, , $blocks]) {
    $docs[$key] = ['label' => $label, 'group' => $group, 'path' => $path, 'blocks' => $blocks, 'allowed' => Builder::allowed($key), 'core' => $key === 'home' ? [] : Builder::core($key)];
}
$sample = fn(string $sql) => (string) (db_val($sql) ?: '');
$docs['product']['path'] = '/product/' . $sample('SELECT slug FROM products WHERE active = 1 ORDER BY sold DESC, id LIMIT 1');
$docs['post']['path'] = '/blog/' . $sample("SELECT slug FROM blog_posts WHERE status = 'published' ORDER BY id DESC LIMIT 1");
$docs['policy']['path'] = '/pages/' . $sample('SELECT slug FROM pages WHERE active = 1 ORDER BY sort, id LIMIT 1');
$docs['order']['path'] = '/order/preview';

$products = db_all('SELECT p.slug, p.name, p.price, (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.sort, i.id LIMIT 1) AS image FROM products p WHERE p.active = 1 ORDER BY p.name LIMIT 600');
$boot = [
    'csrf' => csrf_token(), 'base' => $base, 'me' => $me['name'], 'email' => $me['email'],
    'docs' => $docs, 'state' => Builder::editorState(), 'types' => Builder::types(), 'fixed' => Builder::FIXED, 'fonts' => Builder::FONTS,
    'uploads' => rtrim((string) cfg('uploads.url'), '/') . '/',
    'categories' => db_all('SELECT slug, name FROM categories WHERE active = 1 ORDER BY sort, name'),
    'series' => array_column(db_all("SELECT DISTINCT series FROM products WHERE active = 1 AND series IS NOT NULL AND series <> '' ORDER BY series"), 'series'),
    'products' => array_map(fn($p) => ['slug' => $p['slug'], 'name' => $p['name'], 'price' => money($p['price']), 'image' => media_url($p['image'], 160)], $products),
    'policies' => db_all('SELECT slug, title FROM pages WHERE active = 1 ORDER BY sort, title'),
    'posts' => db_all("SELECT slug, title FROM blog_posts WHERE status = 'published' ORDER BY id DESC LIMIT 40"),
    'open' => isset(Builder::DOCS[$_GET['page'] ?? '']) ? $_GET['page'] : 'home',
    'uploadMax' => Security::uploadMaxBytes(), 'uploadMaxText' => Security::sizeText(Security::uploadMaxBytes()),
];
$json = fn(mixed $v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
$idle = ['idle' => Security::adminIdleLeft(), 'warn' => 60, 'csrf' => csrf_token()];
header('Cache-Control: no-store');
echo str_replace('<!--BOOT-->', '<script>window.DZ = ' . $json($boot) . '; window.SI_SEC = ' . $json($idle) . ';</script><script defer src="assets/security.js?v=' . @filemtime(__DIR__ . '/assets/security.js') . '"></script>', $shell);
