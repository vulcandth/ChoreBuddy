<?php

declare(strict_types=1);

/**
 * Base DB configuration. Override values via environment variables
 * or by creating config/db.local.php that returns an associative array.
 */
$defaultDbConfig = [
    'host' => getenv('CHOREBUDDY_DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('CHOREBUDDY_DB_PORT') ?: 3306),
    'database' => getenv('CHOREBUDDY_DB_NAME') ?: 'chorebuddy',
    'username' => getenv('CHOREBUDDY_DB_USER') ?: 'root',
    'password' => getenv('CHOREBUDDY_DB_PASSWORD') ?: '',
    'charset' => getenv('CHOREBUDDY_DB_CHARSET') ?: 'utf8mb4',
];

$localOverridesPath = __DIR__ . '/db.local.php';
if (file_exists($localOverridesPath)) {
    $overrides = require $localOverridesPath;
    if (is_array($overrides)) {
        $defaultDbConfig = array_merge($defaultDbConfig, $overrides);
    }
}

/**
 * Returns the merged database configuration.
 */
function chorebuddyDbConfig(): array
{
    global $defaultDbConfig;
    return $defaultDbConfig;
}

/**
 * Provides a shared PDO instance configured for MySQL.
 */
function chorebuddyDb(): \PDO
{
    static $pdo = null;

    if ($pdo instanceof \PDO) {
        return $pdo;
    }

    $config = chorebuddyDbConfig();
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['database'],
        $config['charset']
    );

    $pdo = new \PDO(
        $dsn,
        $config['username'],
        $config['password'],
        [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $pdo;
}
