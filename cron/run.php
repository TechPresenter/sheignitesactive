<?php
/**
 * Background worker. Run every 5 minutes from the CLI:
 *   php C:\xampp\htdocs\Sheignites\cron\run.php
 * Windows: Task Scheduler. Linux crontab: every 5 minutes -> php /path/to/cron/run.php
 * No CLI cron on the host? Use the web cron URL shown in Admin → System status instead.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__ . '/../includes/bootstrap.php';
echo implode("\n", Worker::run()) . "\n";