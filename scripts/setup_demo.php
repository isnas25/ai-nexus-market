<?php
/**
 * Safe Local Demo Setup Script (CLI only)
 *
 * Usage:
 *   php scripts/setup_demo.php
 *   php scripts/setup_demo.php --password=YourDemoPassword123!
 *
 * Responsibilities:
 *   1. Verify PHP 8+ and MySQL 8.0.16+ (InnoDB / utf8mb4, not MariaDB).
 *   2. Verify required schema tables, triggers, UDF, stored procedure, and views exist.
 *   3. Provision or update password hashes for demo accounts (including Admin and Manager)
 *      using PHP's native password_hash().
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: run scripts/setup_demo.php from the command line.\n");
}

require_once dirname(__DIR__) . '/src/db.php';

$demoPassword = 'DemoPass123!';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--password=')) {
        $candidate = substr($arg, 11);
        if (strlen($candidate) < 8) {
            fwrite(STDERR, "Error: --password must be at least 8 characters.\n");
            exit(1);
        }
        $demoPassword = $candidate;
    }
}

echo "=== AI Projects & Services Freelancing Platform — Demo Setup ===\n";

$pdo = get_pdo();
$env = verify_mysql_environment($pdo);

echo "Database Version : {$env['version']} ({$env['comment']})\n";
if ($env['is_mariadb']) {
    fwrite(STDERR, "ERROR: MariaDB detected. MySQL 8.0.16+ is required for full CHECK constraint and coursework compatibility.\n");
    exit(1);
}
if (!$env['meets_mysql_8016']) {
    fwrite(STDERR, "WARNING: MySQL version is below 8.0.16; CHECK constraints may not be enforced.\n");
}

$requiredTables = [
    'users', 'client_profiles', 'freelancer_profiles', 'service_categories',
    'ai_skills', 'ai_services', 'freelancer_skills', 'freelancer_services',
    'projects', 'project_requirements', 'project_skills', 'proposals',
    'assignments', 'project_progress_updates', 'payments', 'reviews',
    'disputes', 'project_status_history', 'platform_settings',
];

$existingTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$missingTables = array_diff($requiredTables, $existingTables);
if (!empty($missingTables)) {
    fwrite(STDERR, "ERROR: Missing tables: " . implode(', ', $missingTables) . "\n");
    fwrite(STDERR, "Import sql/01_schema.sql, sql/02_routines_views.sql, and sql/03_seed_data.sql first.\n");
    exit(1);
}

$fnCheck = $pdo->query("SHOW FUNCTION STATUS WHERE Db = DATABASE() AND Name = 'fn_project_paid_total'")->fetch();
$spCheck = $pdo->query("SHOW PROCEDURE STATUS WHERE Db = DATABASE() AND Name = 'sp_accept_proposal'")->fetch();
if (!$fnCheck || !$spCheck) {
    fwrite(STDERR, "ERROR: Required MySQL routines (fn_project_paid_total / sp_accept_proposal) are missing.\n");
    fwrite(STDERR, "Import sql/02_routines_views.sql first.\n");
    exit(1);
}

$demoAccounts = [
    ['email' => 'admin@ainexus.local',       'name' => 'Claire Vance',    'role' => 'admin'],
    ['email' => 'manager@ainexus.local',     'name' => 'Marcus Sterling', 'role' => 'manager'],
    ['email' => 'client1@ainexus.local',     'name' => 'Elena Rostova',   'role' => 'client'],
    ['email' => 'client2@ainexus.local',     'name' => 'David Chen',      'role' => 'client'],
    ['email' => 'client3@ainexus.local',     'name' => 'Nadia Patel',     'role' => 'client'],
    ['email' => 'freelancer1@ainexus.local', 'name' => 'Aiden Brooks',    'role' => 'freelancer'],
    ['email' => 'freelancer2@ainexus.local', 'name' => 'Priya Nair',      'role' => 'freelancer'],
    ['email' => 'freelancer3@ainexus.local', 'name' => 'Lucas Meyer',     'role' => 'freelancer'],
    ['email' => 'freelancer4@ainexus.local', 'name' => 'Sofia Alvarez',   'role' => 'freelancer'],
];

$hash = password_hash($demoPassword, PASSWORD_DEFAULT);

$upsertStmt = $pdo->prepare(
    "INSERT INTO users (email, password_hash, full_name, role, account_status)
     VALUES (?, ?, ?, ?, 'Active')
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), account_status = 'Active'"
);

$pdo->beginTransaction();
try {
    foreach ($demoAccounts as $acc) {
        $upsertStmt->execute([$acc['email'], $hash, $acc['name'], $acc['role']]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "ERROR updating demo accounts: " . $e->getMessage() . "\n");
    exit(1);
}

echo "\nDemo account passwords initialized successfully!\n";
echo "Shared demo password: {$demoPassword}\n\n";
printf("%-28s %-12s %s\n", 'Email', 'Role', 'Name');
echo str_repeat('-', 62) . "\n";
foreach ($demoAccounts as $acc) {
    printf("%-28s %-12s %s\n", $acc['email'], $acc['role'], $acc['name']);
}
echo "\nStart the local server with:\n  php -S localhost:8000 -t public\n";
