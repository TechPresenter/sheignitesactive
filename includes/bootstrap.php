<?php
declare(strict_types=1);

/**
 * Shared bootstrap for API, admin and cron.
 * Loads config, opens PDO, starts the session and registers helpers.
 */

define('SI_ROOT', dirname(__DIR__));

$configFile = SI_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    echo 'Missing config/config.php. Copy config/config.sample.php and fill it in.';
    exit;
}
$GLOBALS['si_config'] = require $configFile;

date_default_timezone_set(cfg('app.timezone', 'Asia/Kolkata'));
mb_internal_encoding('UTF-8');

// Errors always go to storage/logs/app.log; they are shown on screen only in debug mode.
$siLogDir = SI_ROOT . '/storage/logs';
if (!is_dir($siLogDir)) {
    @mkdir($siLogDir, 0775, true);
}
ini_set('log_errors', '1');
ini_set('error_log', $siLogDir . '/app.log');
if (cfg('app.debug')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

/** True when the current request arrived over HTTPS (directly or behind a proxy / CDN). */
function si_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/Pricing.php';
require_once __DIR__ . '/overrides.php';
require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/ChatBot.php';
require_once __DIR__ . '/Storefront.php';
require_once __DIR__ . '/Design.php';
require_once __DIR__ . '/Builder.php';
require_once __DIR__ . '/MailDesign.php';
require_once __DIR__ . '/Reels.php';
require_once __DIR__ . '/Traffic.php';
require_once __DIR__ . '/Countries.php';
require_once __DIR__ . '/Automation.php';
require_once __DIR__ . '/Orders.php';
require_once __DIR__ . '/Returns.php';
require_once __DIR__ . '/Refunds.php';
require_once __DIR__ . '/Upgrade.php';
require_once __DIR__ . '/Worker.php';

/** Read a dotted config key. */
function cfg(string $key, mixed $default = null): mixed
{
    $node = $GLOBALS['si_config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($node) || !array_key_exists($part, $node)) {
            return $default;
        }
        $node = $node[$part];
    }
    return $node;
}

/** Start the shared PHP session (storefront + admin share one cookie). */
function si_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    // Keep sessions in the store's own private folder so the host's shared clean-up cannot end them early.
    // cron removes stale files (Security::gcSessions); PHP's own clean-up stays as a rare fallback.
    $life = (int) cfg('session.lifetime', 1209600);
    $dir = dirname(__DIR__) . '/storage/sessions';
    if ((is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir)) {
        session_save_path($dir);
        ini_set('session.gc_maxlifetime', (string) max(86400, $life));
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '1000');
    }
    session_name(cfg('session.name', 'SIACTIVE'));
    session_set_cookie_params([
        'lifetime' => (int) cfg('session.lifetime', 1209600),
        'path'     => cfg('app.base_path', '/'),
        'secure'   => (bool) cfg('session.secure', false) || si_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

apply_setting_overrides();
