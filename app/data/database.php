<?php

declare(strict_types=1);

function db(): PDO
{
    static $connection;
    if ($connection === null) {
        $path = ROOT_DIR . '/config/local.php';
        if (!is_file($path)) {
            throw new RuntimeException('Salin config/example.php ke config/local.php dan isi koneksi basis data.', 503);
        }
        $config = require $path;
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $config['database']);
        $connection = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $connection->exec("SET time_zone = '+00:00'");
    }
    return $connection;
}

function run(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function all(string $sql, array $params = []): array
{
    return run($sql, $params)->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    return run($sql, $params)->fetch() ?: null;
}

function val(string $sql, array $params = []): mixed
{
    return run($sql, $params)->fetchColumn();
}
