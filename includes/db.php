<?php
declare(strict_types=1);

/** Lazily-opened shared PDO connection (MariaDB / MySQL, utf8mb4, IST). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        cfg('db.host'), (int) cfg('db.port', 3306), cfg('db.name'), cfg('db.charset', 'utf8mb4')
    );
    $pdo = new PDO($dsn, cfg('db.user'), cfg('db.pass'), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("SET time_zone = '+05:30'");
    return $pdo;
}

/** Run a prepared statement and return it. */
function dbq(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function db_row(string $sql, array $params = []): ?array
{
    $row = dbq($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    return dbq($sql, $params)->fetchAll();
}

function db_val(string $sql, array $params = []): mixed
{
    $v = dbq($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

/** Insert an associative row and return the new id. */
function db_insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = sprintf(
        'INSERT INTO `%s` (%s) VALUES (%s)',
        $table,
        implode(',', array_map(fn($c) => "`$c`", $cols)),
        implode(',', array_fill(0, count($cols), '?'))
    );
    dbq($sql, array_values($data));
    return (int) db()->lastInsertId();
}

/** Update rows by id (or a custom where). */
function db_update(string $table, array $data, string $where, array $whereParams = []): int
{
    $set = implode(',', array_map(fn($c) => "`$c` = ?", array_keys($data)));
    $st = dbq("UPDATE `$table` SET $set WHERE $where", array_merge(array_values($data), $whereParams));
    return $st->rowCount();
}
