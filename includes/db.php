<?php
/**
 * One PDO connection for the whole request.
 *
 * EMULATE_PREPARES is false, so MySQL prepares the statement itself.
 * Values never touch the SQL string.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    // A hosted database may demand an encrypted connection.
    if (DB_SSL_CA !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        exit(
            '<h1>Database connection failed</h1>'
            . '<p>Check DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS in config/config.php.</p>'
            . '<p>MySQL says: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
        );
    }

    return $pdo;
}
