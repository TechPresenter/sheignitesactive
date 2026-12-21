<?php
/**
 * Live numbers for Admin → Website traffic, read every few seconds while that tab is open.
 * It does not count as admin activity, so a forgotten tab still signs out on time.
 */
declare(strict_types=1);
define('SI_NO_TOUCH', true);
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/stats.php';
require __DIR__ . '/includes/traffic-report.php';

header('Content-Type: application/json; charset=utf-8');
$u = admin_user();
if (!$u || !can('analytics') || (Security::cfg()['require_admin_2fa'] && (int) ($u['totp_enabled'] ?? 0) !== 1)) {
    http_response_code($u ? 403 : 401);
    exit('{"error":"Sign in again to see live visitors."}');
}
session_write_close();
if (!Traffic::ready()) {
    http_response_code(503);
    exit('{"error":"The visit tables are missing."}');
}
$pick = fn(string $k, array $ok): string => isset($ok[get($k)]) ? get($k) : '';
echo json_encode(TrafficReport::live($pick('device', Traffic::DEVICES), $pick('channel', Traffic::CHANNELS)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
