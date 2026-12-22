<?php
/**
 * Migration Manager smoke test — run: php tools/migration-manager-verify.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
require CONFIG_PATH . '/config.php';
require APP_PATH . '/Helpers/functions.php';

spl_autoload_register(function (string $class): void {
    foreach ([APP_PATH . '/Core/', APP_PATH . '/Models/', APP_PATH . '/Helpers/', APP_PATH . '/Controllers/'] as $dir) {
        $path = $dir . $class . '.php';
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS]' : '[FAIL]') . " {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    $ok ? $pass++ : $fail++;
}

echo "=== Migration Manager Verify ===\n\n";

check('MigrationService class', class_exists('MigrationService'));
check('SqlMigrationRunner class', class_exists('SqlMigrationRunner'));
check('MigrationDetector class', class_exists('MigrationDetector'));
check('SystemHealthService class', class_exists('SystemHealthService'));
check('MigrationController class', class_exists('MigrationController'));

// --- SqlMigrationRunner unit checks (no DB) ---
$splitSample = SqlMigrationRunner::splitStatements(
    "SET @a = 1;\n" .
    "SET @sql = IF(1, \"ALTER TABLE `t` ADD `c` ENUM('x','y')\", 'SELECT 1');\n" .
    "PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;\n" .
    "-- comment only\n" .
    ";\n" .
    "SELECT 1"
);
check('splitStatements() count', count($splitSample) === 5, (string) count($splitSample) . ' statements');

$m019 = ROOT_PATH . '/database/migrations/019_production_schema_hotfix.sql';
if (is_file($m019)) {
    $m019Sql = (string) file_get_contents($m019);
    $m019Parts = SqlMigrationRunner::splitStatements($m019Sql);
    check('019 split (>= 40 statements)', count($m019Parts) >= 40, (string) count($m019Parts) . ' statements');
    $triple = array_filter($m019Parts, static fn(string $s): bool => str_contains($s, 'PREPARE stmt') && !str_contains($s, 'EXECUTE stmt'));
    check('019 PREPARE/EXECUTE split per statement', $triple === []);
}

$msrc = (string) file_get_contents(APP_PATH . '/Helpers/MigrationService.php');
check('MigrationService has no nextRowset()', !str_contains($msrc, 'nextRowset'));
check('MigrationService has no MULTI_STATEMENTS', !str_contains($msrc, 'MYSQL_ATTR_MULTI_STATEMENTS'));

try {
    MigrationService::ensureTables();
    check('migration_history table', SchemaCompat::hasTable('migration_history') || (int) Database::fetchColumn(
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migration_history'"
    ) > 0);
    check('migration_logs table', (int) Database::fetchColumn(
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migration_logs'"
    ) > 0);

    $files = MigrationService::discoverFiles();
    check('Discovers migration files', count($files) >= 19, (string) count($files) . ' files');

    $pending = MigrationService::getPendingList();
    check('getPendingList()', is_array($pending), count($pending) . ' pending');

    $health = SystemHealthService::report();
    check('SystemHealthService::report()', isset($health['app_version'], $health['pending_count']));

    $alert = MigrationService::adminAlert();
    check('adminAlert() structure', isset($alert['show'], $alert['pending']));

    $compat = MigrationService::runnerCompatibility();
    check('runnerCompatibility() driver', ($compat['pdo_driver'] ?? '') !== '');
    check('runner uses statement-by-statement', ($compat['uses_statement_by_statement'] ?? false) === true);
    check('runner does not use PDO nextRowset', ($compat['uses_pdo_nextRowset'] ?? true) === false);

    $detection = MigrationService::detectionReport();
    check('detectionReport() structure', isset($detection['migrations'], $detection['pending_count']));
    check('MigrationDetector manifests', count($detection['migrations'] ?? []) >= 20);

    check('SchemaCompat graceful', SchemaCompat::hasPaymentTypeColumn() || SchemaCompat::sumOrderAdvanceTotal(1) >= 0);
} catch (Throwable $e) {
    check('Database integration', false, $e->getMessage());
}

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
