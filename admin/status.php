<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('system');

$logFile = SI_ROOT . '/storage/logs/app.log';
$cacheDir = rtrim((string) cfg('uploads.dir'), '/\\') . '/.cache';

/** Total size of a folder in bytes (bounded walk). */
function dir_size(string $dir): int
{
    if (!is_dir($dir)) {
        return 0;
    }
    $size = 0;
    $n = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $size += $f->getSize();
        if (++$n > 20000) {
            break;
        }
    }
    return $size;
}

function human_bytes(int|float $b): string
{
    $u = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($b >= 1024 && $i < 3) {
        $b /= 1024;
        $i++;
    }
    return round($b, $i ? 1 : 0) . ' ' . $u[$i];
}

function rm_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
}

/* ---------- Actions ---------- */
if (is_post()) {
    $action = (string) post('action');
    if ($action === 'worker') {
        @set_time_limit(120);
        $lines = Worker::run();
        flash('Worker ran:<br><span class="mono">' . implode('<br>', array_map('e', $lines)) . '</span>', 'info');
        audit('worker_run_manual', 'system');
    } elseif ($action === 'clear_cache') {
        rm_tree($cacheDir);
        flash('Image cache cleared. Resized images are rebuilt the next time each one is viewed.');
        audit('image_cache_cleared', 'system');
    } elseif ($action === 'clear_log') {
        @file_put_contents($logFile, '');
        flash('Error log cleared.');
        audit('error_log_cleared', 'system');
    } elseif ($action === 'new_cron_key') {
        Settings::set('cron_key', random_token(20));
        flash('New cron key generated. Update the scheduled URL with the new key.');
        audit('cron_key_rotated', 'system');
    } elseif ($action === 'backup') {
        if ($me['role'] !== 'owner') {
            flash('Only the owner can download a database backup.', 'error');
            redirect('status.php');
        }
        audit('database_backup_downloaded', 'system');
        @set_time_limit(300);
        $pdo = db();
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="sheignites-backup-' . date('Ymd-His') . '.sql"');
        header('Cache-Control: no-store');
        echo "-- SHE IGNITES ACTIVE & CO database backup\n-- Created " . date('c') . "\n-- Contains customer data and saved integration keys: store it securely.\n\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET time_zone = '+05:30';\n\n";
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
            echo "DROP TABLE IF EXISTS `$table`;\n" . $create[1] . ";\n\n";
            $st = $pdo->query("SELECT * FROM `$table`");
            $batch = [];
            $cols = null;
            while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                $cols ??= '`' . implode('`,`', array_keys($row)) . '`';
                $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row))) . ')';
                if (count($batch) >= 200) {
                    echo "INSERT INTO `$table` ($cols) VALUES\n" . implode(",\n", $batch) . ";\n";
                    $batch = [];
                    flush();
                }
            }
            if ($batch) {
                echo "INSERT INTO `$table` ($cols) VALUES\n" . implode(",\n", $batch) . ";\n";
            }
            echo "\n";
        }
        echo "SET FOREIGN_KEY_CHECKS = 1;\n";
        exit;
    }
    redirect('status.php');
}

/* ---------- Checks ---------- */
$https = si_is_https();
$isProd = cfg('app.env') === 'production';
$dist = SI_ROOT . '/dist/index.html';
$checks = [];
$add = function (string $group, string $label, string $state, string $detail = '') use (&$checks): void {
    $checks[$group][] = [$label, $state, $detail];
};

$add('Server', 'PHP version', version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : 'off', PHP_VERSION);
foreach (['pdo_mysql' => true, 'gd' => true, 'openssl' => true, 'mbstring' => true, 'fileinfo' => true, 'curl' => false, 'exif' => false] as $ext => $required) {
    $loaded = extension_loaded($ext);
    $add('Server', 'PHP extension: ' . $ext, $loaded ? 'ok' : ($required ? 'off' : 'warn'), $loaded ? 'Loaded' : ($required ? 'Missing — required' : ($ext === 'curl' ? 'Not loaded — HTTPS calls use PHP streams instead' : 'Not loaded — optional')));
}
$add('Server', 'WebP image output', function_exists('imagewebp') ? 'ok' : 'warn', function_exists('imagewebp') ? 'Images are served as WebP where supported' : 'GD has no WebP support; JPEG is used');
$dbVersion = (string) db_val('SELECT VERSION()');
$dbSize = (float) db_val('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()');
$add('Server', 'Database', 'ok', $dbVersion . ' · ' . human_bytes($dbSize) . ' · ' . (int) db_val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()') . ' tables');
foreach (['uploads' => (string) cfg('uploads.dir'), 'storage/logs' => SI_ROOT . '/storage/logs'] as $label => $dir) {
    $add('Server', 'Writable: ' . $label, is_dir($dir) && is_writable($dir) ? 'ok' : 'off', is_writable($dir) ? 'Yes' : 'Not writable — uploads or logging will fail');
}
$add('Server', 'Storefront build', is_file($dist) ? 'ok' : 'off', is_file($dist) ? 'Built ' . ago(date('Y-m-d H:i:s', filemtime($dist))) : 'Missing — run npm run build in frontend/');

$add('Security', 'HTTPS', $https ? 'ok' : ($isProd ? 'off' : 'warn'), $https ? 'This request is encrypted' : 'Not on HTTPS' . ($isProd ? ' — install SSL and enable the redirect in .htaccess' : ' (fine on localhost)'));
$add('Security', 'Environment', $isProd ? 'ok' : 'warn', 'app.env = ' . e((string) cfg('app.env')) . ($isProd ? '' : ' — set to production on the live server'));
$add('Security', 'Debug mode', cfg('app.debug') ? ($isProd ? 'off' : 'warn') : 'ok', cfg('app.debug') ? 'On — errors are shown on screen. Switch off for the live site.' : 'Off');
$add('Security', 'Admin password', !db_val("SELECT 1 FROM audit_log WHERE action = 'password_changed' AND admin_id = ? LIMIT 1", [$me['id']]) ? 'off' : 'ok', !db_val("SELECT 1 FROM audit_log WHERE action = 'password_changed' AND admin_id = ? LIMIT 1", [$me['id']]) ? 'Still the starter password — change it in My profile' : 'Changed from the starter password');
$add('Security', 'Demo content', ((int) db_val("SELECT COUNT(*) FROM orders WHERE admin_note = 'DEMO DATA'") + (int) db_val('SELECT COUNT(*) FROM reviews WHERE customer_id IS NULL AND order_id IS NULL')) > 0 ? 'warn' : 'ok',
    (int) db_val("SELECT COUNT(*) FROM orders WHERE admin_note = 'DEMO DATA'") . ' demo orders, ' . (int) db_val('SELECT COUNT(*) FROM reviews WHERE customer_id IS NULL AND order_id IS NULL') . ' demo reviews');

$lastRun = (string) Settings::get('cron_last_run', '');
$cronFresh = $lastRun !== '' && strtotime($lastRun) > time() - 900;
$add('Background worker', 'Last run', $cronFresh ? 'ok' : 'warn', $lastRun ? ago($lastRun) . ($cronFresh ? '' : ' — not running on schedule') : 'Never — schedule it below');
$add('Background worker', 'Email queue', (int) db_val("SELECT COUNT(*) FROM email_queue WHERE status = 'failed'") > 0 ? 'warn' : 'ok', (int) db_val("SELECT COUNT(*) FROM email_queue WHERE status IN ('pending','retry')") . ' waiting · ' . (int) db_val("SELECT COUNT(*) FROM email_queue WHERE status = 'failed'") . ' failed');
$add('Background worker', 'WhatsApp queue', (int) db_val("SELECT COUNT(*) FROM whatsapp_log WHERE status = 'failed'") > 0 ? 'warn' : 'ok', (int) db_val("SELECT COUNT(*) FROM whatsapp_log WHERE status = 'queued'") . ' waiting · ' . (int) db_val("SELECT COUNT(*) FROM whatsapp_log WHERE status = 'failed'") . ' failed');
$add('Background worker', 'Scheduled automations', 'ok', (int) db_val("SELECT COUNT(*) FROM automation_jobs WHERE status = 'pending'") . ' waiting to send');

$add('Integrations', 'Online payments', Cashfree::enabled() || Razorpay::enabled() ? 'ok' : 'off', trim((Cashfree::enabled() ? 'Cashfree (' . e((string) cfg('payments.cashfree.mode')) . ') ' : '') . (Razorpay::enabled() ? 'Razorpay' : '')) ?: 'Not connected — only COD is offered');
$add('Integrations', 'Email (SMTP)', cfg('mail.enabled') ? 'ok' : 'off', cfg('mail.enabled') ? e((string) cfg('mail.host')) : 'Off — emails are held in the queue');
$add('Integrations', 'Shiprocket', Shiprocket::enabled() ? 'ok' : 'warn', Shiprocket::enabled() ? 'Connected' : 'Not connected — tracking is entered by hand');
$add('Integrations', 'WhatsApp (Snapkio)', Snapkio::enabled() ? 'ok' : 'warn', Snapkio::enabled() ? 'Connected' : 'Not connected');
$add('Integrations', 'AI assistant (OpenAI)', ChatBot::aiEnabled() ? 'ok' : 'warn', ChatBot::aiEnabled() ? 'AI replies on · ' . e((string) Settings::get('openai_model', '')) : (ChatBot::enabled() ? 'Built-in assistant is answering — add an OpenAI key for AI replies' : 'Chat is switched off'));

$cronUrl = rtrim((string) cfg('app.url'), '/') . '/api/cron/run?key=' . Settings::get('cron_key', '');
$logLines = is_file($logFile) ? array_slice(file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -60) : [];
$problems = 0;
foreach ($checks as $rows) {
    foreach ($rows as $r) {
        $problems += $r[1] === 'off' ? 1 : 0;
    }
}

layout_start('System status', 'status.php', [
    'subtitle' => $problems ? $problems . ' item' . ($problems === 1 ? '' : 's') . ' need attention before the store goes live.' : 'Everything required is in place.',
    'actions' => '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="worker"><button class="btn">' . icon('refresh', 16) . ' Run worker now</button></form>'
        . ($me['role'] === 'owner' ? '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="backup"><button class="btn btn-primary">' . icon('download', 16) . ' Download database backup</button></form>' : ''),
]);
?>
<div class="grid g2">
  <?php foreach ($checks as $group => $rows): ?>
    <div class="card">
      <div class="card-head"><h3><?= e($group) ?></h3></div>
      <ul class="list">
        <?php foreach ($rows as [$label, $state, $detail]): ?>
          <li><span><span class="dot <?= $state ?>"></span><?= e($label) ?></span><span class="muted r" style="max-width:60%"><?= $detail ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endforeach; ?>
</div>

<div class="grid g2 mt">
  <div class="card">
    <div class="card-head"><div><h3>Schedule the background worker</h3><p>Runs email, WhatsApp, automations, abandoned-cart detection and order clean-up. Every 5 minutes.</p></div></div>
    <p style="margin:0 0 6px"><b>Option 1 — server cron (recommended)</b></p>
    <pre class="note mono" style="margin:0 0 14px;white-space:pre-wrap">*/5 * * * * php <?= e(str_replace('\\', '/', SI_ROOT)) ?>/cron/run.php</pre>
    <p style="margin:0 0 6px"><b>Option 2 — web cron URL</b> <span class="muted">(for hosts without CLI cron, or an uptime pinger)</span></p>
    <div class="note mono" style="word-break:break-all"><?= e($cronUrl) ?></div>
    <div class="row mt">
      <button type="button" class="btn btn-sm" data-copy="<?= e($cronUrl) ?>"><?= icon('copy', 14) ?> Copy URL</button>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="new_cron_key"><button class="btn btn-sm" data-confirm="Generate a new key? The old URL stops working.">Generate new key</button></form>
    </div>
    <p class="muted" style="margin:12px 0 0;font-size:12.5px">Uptime monitors can watch <code><?= e(rtrim((string) cfg('app.url'), '/')) ?>/api/health</code>.</p>
  </div>
  <div class="card">
    <div class="card-head"><h3>Storage</h3></div>
    <ul class="list">
      <li><span>Uploaded images</span><b><?= human_bytes(dir_size((string) cfg('uploads.dir')) - dir_size($cacheDir)) ?></b></li>
      <li><span>Resized image cache</span><span class="row"><b><?= human_bytes(dir_size($cacheDir)) ?></b>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_cache"><button class="btn btn-sm" data-confirm="Clear the resized image cache?">Clear</button></form></span></li>
      <li><span>Database</span><b><?= human_bytes($dbSize) ?></b></li>
      <li><span>Error log</span><b><?= is_file($logFile) ? human_bytes((int) filesize($logFile)) : '0 B' ?></b></li>
    </ul>
    <p class="muted" style="margin:12px 0 0;font-size:12.5px">Back up the <code>uploads</code> folder together with the database download. The backup file contains customer data and saved integration keys, so keep it somewhere private.</p>
  </div>
</div>

<div class="card mt">
  <div class="card-head"><div><h3>Error log</h3><p>Last <?= count($logLines) ?> entries from <code>storage/logs/app.log</code></p></div>
    <?php if ($logLines): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_log"><button class="btn btn-sm" data-confirm="Clear the error log?">Clear log</button></form><?php endif; ?></div>
  <?php if ($logLines): ?>
    <pre class="mono" style="margin:0;max-height:340px;overflow:auto;background:#16171d;color:#e6e7eb;padding:14px;border-radius:10px;font-size:12px;white-space:pre-wrap;word-break:break-word"><?= e(implode("\n", $logLines)) ?></pre>
  <?php else: ?>
    <p class="muted" style="margin:0">No errors logged.</p>
  <?php endif; ?>
</div>
<?php layout_end();
