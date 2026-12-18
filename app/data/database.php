<?php

declare(strict_types=1);

function db(): PDO
{
    static $connection;
    if ($connection === null) {
        $railwayKeys = ['MYSQLHOST', 'MYSQLPORT', 'MYSQLDATABASE', 'MYSQLUSER', 'MYSQLPASSWORD'];
        $railwayConfig = [];
        foreach ($railwayKeys as $key) {
            $value = getenv($key);
            if ($value !== false && $value !== '') {
                $railwayConfig[$key] = $value;
            }
        }

        if ($railwayConfig !== []) {
            $missing = array_values(array_diff($railwayKeys, array_keys($railwayConfig)));
            if ($missing !== []) {
                throw new RuntimeException('Variabel koneksi MySQL Railway belum lengkap: ' . implode(', ', $missing) . '.', 503);
            }
            $config = [
                'host' => $railwayConfig['MYSQLHOST'],
                'port' => (int) $railwayConfig['MYSQLPORT'],
                'database' => $railwayConfig['MYSQLDATABASE'],
                'username' => $railwayConfig['MYSQLUSER'],
                'password' => $railwayConfig['MYSQLPASSWORD'],
            ];
        } else {
            $path = ROOT_DIR . '/config/local.php';
            if (!is_file($path)) {
                throw new RuntimeException('Salin config/example.php ke config/local.php untuk Laragon, atau siapkan variabel MySQL Railway.', 503);
            }
            $config = require $path;
        }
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
