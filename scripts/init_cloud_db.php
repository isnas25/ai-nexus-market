<?php
/**
 * Idempotent Cloud Database Initializer (CLI only)
 *
 * Waits for MySQL 8 to become reachable, checks whether the schema already
 * exists in the configured target database, and if empty imports:
 *   1. sql/01_schema.sql
 *   2. sql/02_routines_views.sql
 *   3. sql/03_seed_data.sql
 * followed by scripts/setup_demo.php so all demo logins work out of the box.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI only.\n");
}

require_once dirname(__DIR__) . '/src/db.php';

/**
 * Split a MySQL SQL script honoring single/double-quoted strings, line/block
 * comments, and DELIMITER changes (e.g. DELIMITER $$ ... DELIMITER ;).
 */
function split_mysql_script(string $sql): array
{
    $sql = str_replace("\r\n", "\n", $sql);
    $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;

    $statements = [];
    $buffer = '';
    $delimiter = ';';
    $inSingle = false;
    $inDouble = false;
    $len = strlen($sql);
    $i = 0;

    while ($i < $len) {
        $ch = $sql[$i];

        if (!$inSingle && !$inDouble) {
            // Skip -- comment lines
            if ($ch === '-' && ($i + 1 < $len) && $sql[$i + 1] === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\n")) {
                $nl = strpos($sql, "\n", $i);
                if ($nl === false) {
                    break;
                }
                $i = $nl + 1;
                continue;
            }
            // Skip # comment lines
            if ($ch === '#') {
                $nl = strpos($sql, "\n", $i);
                if ($nl === false) {
                    break;
                }
                $i = $nl + 1;
                continue;
            }
            // Skip /* ... */ block comments
            if ($ch === '/' && ($i + 1 < $len) && $sql[$i + 1] === '*') {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    break;
                }
                $i = $end + 2;
                continue;
            }
            // Handle DELIMITER directive at line start (or whitespace-padded buffer)
            if (trim($buffer) === '' && strncasecmp(substr($sql, $i, 9), 'DELIMITER', 9) === 0 && ($i + 9 < $len) && ctype_space($sql[$i + 9])) {
                $nl = strpos($sql, "\n", $i);
                $line = $nl === false ? substr($sql, $i) : substr($sql, $i, $nl - $i);
                $parts = preg_split('/\s+/', trim($line));
                if (!empty($parts[1])) {
                    $delimiter = $parts[1];
                }
                $buffer = '';
                if ($nl === false) {
                    break;
                }
                $i = $nl + 1;
                continue;
            }
            // Match active delimiter
            $dLen = strlen($delimiter);
            if ($dLen > 0 && substr($sql, $i, $dLen) === $delimiter) {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                $i += $dLen;
                continue;
            }
        }

        // Handle escapes inside quotes
        if (($inSingle || $inDouble) && $ch === '\\' && ($i + 1 < $len)) {
            $buffer .= $ch . $sql[$i + 1];
            $i += 2;
            continue;
        }
        if ($ch === "'" && !$inDouble) {
            if ($inSingle && ($i + 1 < $len) && $sql[$i + 1] === "'") {
                $buffer .= "''";
                $i += 2;
                continue;
            }
            $inSingle = !$inSingle;
        } elseif ($ch === '"' && !$inSingle) {
            $inDouble = !$inDouble;
        }

        $buffer .= $ch;
        $i++;
    }

    $tail = trim($buffer);
    if ($tail !== '') {
        $statements[] = $tail;
    }

    return $statements;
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
    PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE       => PDO::FETCH_ASSOC,
    PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
];

$pdo = null;
$maxAttempts = 15;
for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
        break;
    } catch (PDOException $e) {
        fwrite(STDOUT, "[init_cloud_db] Waiting for MySQL ({$cfg['host']}:{$cfg['port']}/{$cfg['name']}) attempt {$attempt}/{$maxAttempts}: {$e->getMessage()}\n");
        if ($attempt === $maxAttempts) {
            fwrite(STDERR, "[init_cloud_db] Failed to connect to MySQL after {$maxAttempts} attempts.\n");
            exit(1);
        }
        sleep(2);
    }
}

$hasUsers = (bool) $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
if ($hasUsers) {
    fwrite(STDOUT, "[init_cloud_db] Schema already exists in '{$cfg['name']}'. Skipping SQL import.\n");
    exit(0);
}

fwrite(STDOUT, "[init_cloud_db] Importing schema, routines, views, and seed data into '{$cfg['name']}'...\n");

$sqlFiles = [
    dirname(__DIR__) . '/sql/01_schema.sql',
    dirname(__DIR__) . '/sql/02_routines_views.sql',
    dirname(__DIR__) . '/sql/03_seed_data.sql',
];

foreach ($sqlFiles as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "[init_cloud_db] Missing SQL file: {$file}\n");
        exit(1);
    }
    $content = file_get_contents($file);
    $stmts = split_mysql_script($content);
    foreach ($stmts as $stmt) {
        // Keep everything scoped to the configured cloud database instead of hardcoded ai_freelance_platform
        if (preg_match('/^\s*(CREATE\s+DATABASE|USE\s+ai_freelance_platform)\b/i', $stmt)) {
            continue;
        }
        $pdo->exec($stmt);
    }
    fwrite(STDOUT, "[init_cloud_db] Imported " . basename($file) . "\n");
}

require __DIR__ . '/setup_demo.php';
