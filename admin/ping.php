<?php
/**
 * Keeps the idle timer honest. POST = "I am still here" (counts as activity); GET ?check=1 only reports the time left.
 * Answers JSON { left: seconds } and never redirects, so the page script can decide what to do.
 */
declare(strict_types=1);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    define('SI_NO_TOUCH', true);
}
require __DIR__ . '/includes/init.php';
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['left' => admin_user() ? Security::adminIdleLeft() : 0]);
