<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Keep NOW() in step with PHP's timezone so expiry checks and
        // "created at" values are stored in the same zone the app displays.
        $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
    } catch (PDOException $exception) {
        http_response_code(500);
        if (APP_DEBUG) {
            exit('Database connection failed: ' . $exception->getMessage());
        }
        exit('The system cannot connect to the database. Please try again later.');
    }

    return $pdo;
}

/** Run a prepared statement and return the statement. */
function db_run(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

/** Fetch one row or null. */
function db_one(string $sql, array $params = []): ?array
{
    $row = db_run($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** Fetch all rows. */
function db_all(string $sql, array $params = []): array
{
    return db_run($sql, $params)->fetchAll();
}

/** Fetch a single scalar value. */
function db_value(string $sql, array $params = [], mixed $default = null): mixed
{
    $value = db_run($sql, $params)->fetchColumn();
    return $value === false ? $default : $value;
}
