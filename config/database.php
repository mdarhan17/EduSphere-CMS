<?php
/**
 * PDO database connection (singleton).
 */
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec("SET time_zone = '" . (new DateTime('now', new DateTimeZone(APP_TIMEZONE)))->format('P') . "'");
        } catch (PDOException $ex) {
            http_response_code(500);
            $msg = APP_ENV === 'development' ? htmlspecialchars($ex->getMessage()) : 'Database connection failed.';
            echo '<!doctype html><meta charset="utf-8"><title>Database error</title>'
               . '<div style="font-family:system-ui;max-width:640px;margin:80px auto;padding:32px;border:1px solid #e2e8f0;border-radius:16px">'
               . '<h2 style="margin-top:0;color:#0f1e3d">Cannot connect to the database</h2>'
               . '<p style="color:#475569">' . $msg . '</p>'
               . '<p style="color:#475569">Check that MySQL is running in XAMPP, that the <b>' . DB_NAME . '</b> database exists '
               . '(import <code>database/database.sql</code>), and that credentials in <code>config/config.php</code> are correct.</p></div>';
            exit;
        }
    }
    return $pdo;
}

/** Run a prepared statement and return it. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    if (array_is_list($params)) {
        foreach ($params as $i => $v) $st->bindValue($i + 1, $v, pdo_type($v));
    } else {
        foreach ($params as $k => $v) $st->bindValue(':' . ltrim($k, ':'), $v, pdo_type($v));
    }
    $st->execute();
    return $st;
}

function pdo_type($v): int
{
    return match (true) {
        is_int($v)  => PDO::PARAM_INT,
        is_bool($v) => PDO::PARAM_BOOL,
        $v === null => PDO::PARAM_NULL,
        default     => PDO::PARAM_STR,
    };
}

function fetch_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function fetch_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function fetch_value(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function last_id(): int
{
    return (int) db()->lastInsertId();
}
