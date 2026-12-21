<?php
/**
 * CLI installer: creates the schema and seeds demo data.
 *   php database/install.php          (fresh install — DROPS existing tables)
 *   php database/install.php --seed   (re-seed only)
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
require __DIR__ . '/../includes/bootstrap.php';

$seedOnly = in_array('--seed', $argv, true);
$cfg = cfg('db');
$pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $cfg['host'], $cfg['port']), $cfg['user'], $cfg['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

if (!$seedOnly) {
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    $sql = str_replace('`sheignites`', '`' . $cfg['name'] . '`', $sql);
    $pdo->exec($sql);
    foreach (glob(__DIR__ . '/migrations_*.sql') as $m) {
        $pdo->exec('USE `' . $cfg['name'] . '`');
        $pdo->exec(file_get_contents($m));
    }
    echo "Schema created.\n";
}
$pdo = null;
require __DIR__ . '/seed.php';
Upgrade::run();     // defaults, policy dates and the version mark a live site gets on the first admin visit
echo "Done.\n";
