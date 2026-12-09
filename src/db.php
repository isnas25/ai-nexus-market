<?php
/**
 * Database Connection Factory (PDO + MySQL 8.0.16+ verification)
 */

function app_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $localPath = dirname(__DIR__) . '/config/config.php';
    $examplePath = dirname(__DIR__) . '/config/config.example.php';

    if (is_file($localPath)) {
        $config = require $localPath;
    } elseif (is_file($examplePath)) {
        $config = require $examplePath;
    } else {
        throw new RuntimeException('Application configuration file is missing.');
    }

    return $config;
}

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = app_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['name'],
        $cfg['charset']
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
    } catch (PDOException $e) {
        error_log('Database connection error: ' . $e->getMessage());
        http_response_code(500);
        exit('Unable to connect to the database. Verify config/config.php and ensure MySQL 8 is running.');
    }

    return $pdo;
}

/**
 * Inspect database engine/version to help detect MariaDB vs MySQL 8.0.16+.
 */
function verify_mysql_environment(PDO $pdo): array
{
    $row = $pdo->query('SELECT VERSION() AS version, @@version_comment AS comment')->fetch();
    $versionRaw = $row['version'] ?? '';
    $comment = $row['comment'] ?? '';
    $isMariaDb = stripos($versionRaw, 'mariadb') !== false || stripos($comment, 'mariadb') !== false;

    preg_match('/^(\d+\.\d+\.\d+)/', $versionRaw, $matches);
    $semver = $matches[1] ?? '0.0.0';
    $meetsMinVersion = !$isMariaDb && version_compare($semver, '8.0.16', '>=');

    return [
        'version'           => $versionRaw,
        'comment'           => $comment,
        'is_mariadb'        => $isMariaDb,
        'meets_mysql_8016'  => $meetsMinVersion,
    ];
}
