<?php
/**
 * Sample Application Configuration
 *
 * Copy this file to config/config.php or set matching environment variables:
 *   DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, APP_DEBUG
 */

return [
    'db' => [
        'host'    => getenv('DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('DB_PORT') ?: '3306',
        'name'    => getenv('DB_NAME') ?: 'ai_freelance_platform',
        'user'    => getenv('DB_USER') ?: 'root',
        'pass'    => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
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
