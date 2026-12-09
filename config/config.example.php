<?php
/**
 * Sample Application Configuration
 *
 * Copy this file to config/config.php or set matching environment variables:
 *   DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, APP_DEBUG
 * Also supports standard cloud variables (MYSQL_URL / DATABASE_URL / MYSQLHOST / MYSQLPORT / MYSQLDATABASE / MYSQLUSER / MYSQLPASSWORD).
 */

$envOr = static function (array $keys, string $default = ''): string {
    foreach ($keys as $key) {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
    }
    return $default;
};

$parsedUrl = [];
foreach (['MYSQL_URL', 'MYSQL_PUBLIC_URL', 'DATABASE_URL'] as $urlKey) {
    $rawUrl = getenv($urlKey);
    if ($rawUrl !== false && $rawUrl !== '') {
        $parts = parse_url($rawUrl);
        if (is_array($parts) && !empty($parts['host'])) {
            $parsedUrl = $parts;
            break;
        }
    }
}

return [
    'db' => [
        'host'    => $envOr(['DB_HOST', 'MYSQLHOST', 'MYSQL_HOST'], $parsedUrl['host'] ?? '127.0.0.1'),
        'port'    => $envOr(['DB_PORT', 'MYSQLPORT', 'MYSQL_PORT'], isset($parsedUrl['port']) ? (string) $parsedUrl['port'] : '3306'),
        'name'    => $envOr(['DB_NAME', 'MYSQLDATABASE', 'MYSQL_DATABASE'], isset($parsedUrl['path']) ? ltrim($parsedUrl['path'], '/') : 'ai_freelance_platform'),
        'user'    => $envOr(['DB_USER', 'MYSQLUSER', 'MYSQL_USER'], isset($parsedUrl['user']) ? rawurldecode($parsedUrl['user']) : 'root'),
        'pass'    => (static function () use ($parsedUrl): string {
            foreach (['DB_PASS', 'MYSQLPASSWORD', 'MYSQL_PASSWORD', 'MYSQL_ROOT_PASSWORD'] as $key) {
                $val = getenv($key);
                if ($val !== false) {
                    return $val;
                }
            }
            return isset($parsedUrl['pass']) ? rawurldecode($parsedUrl['pass']) : '';
        })(),
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'currency_code' => 'LKR',
        'currency_symbol' => 'Rs. ',
        // Leave empty string for auto-detection; or set e.g. '/ai-freelance-platform/public'
        'base_url' => getenv('APP_BASE_URL') ?: '',
        'debug' => (getenv('APP_DEBUG') === '1'),
    ],
];
