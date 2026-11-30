<?php
declare(strict_types=1);

function db(): PDO
{
    static $connection;
    if (!$connection) {
        $config = require __DIR__ . '/config.php';
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $config['database']);
        $connection = new PDO($dsn, $config['user'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $connection->exec("SET time_zone = '+08:00'");
    }
    return $connection;
}

function query(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function transaction(callable $work): mixed
{
    $connection = db();
    $connection->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $connection->beginTransaction();
    try {
        $result = $work();
        $connection->commit();
        return $result;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function audit(?int $actor, string $table, int $record, string $action, string $description): void
{
    query('INSERT INTO audit_logs (user_id, table_name, record_id, action, description) VALUES (?,?,?,?,?)',
        [$actor, $table, $record, $action, $description]);
}

function is_duplicate(PDOException $error): bool
{
    return ($error->errorInfo[1] ?? null) === 1062;
}
