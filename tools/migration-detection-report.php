<?php
/**
 * Migration detection report — run: php tools/migration-detection-report.php
 * Compares migration files with migration_history and INFORMATION_SCHEMA.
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

echo "=== Migration Detection Report ===\n\n";

try {
    $synced = MigrationService::syncDetectedMigrations();
    if ($synced !== []) {
        echo "Auto-registered " . count($synced) . " migration(s):\n";
        foreach ($synced as $name) {
            echo "  + {$name}\n";
        }
        echo "\n";
    }

    $report = MigrationService::detectionReport();

    echo "Database: {$report['database']}\n";
    echo "Server:   {$report['server_version']}\n";
    echo "Files:    {$report['file_count']}\n";
    echo "History:  {$report['history_count']}\n";
    echo "Detected: {$report['detected_count']}\n";
    echo "Pending:  {$report['pending_count']}\n\n";

    echo str_pad('Migration', 42) . str_pad('History', 10) . str_pad('Schema', 10) . "Status\n";
    echo str_repeat('-', 80) . "\n";

    foreach ($report['migrations'] as $name => $row) {
        $history = $row['in_history'] ? 'yes' : 'no';
        $schema = $row['detected'] ? 'match' : 'gap';
        if ($row['in_history']) {
            $status = 'Applied';
        } elseif ($row['detected']) {
            $status = 'Detectable (will register on next sync)';
        } else {
            $status = 'Pending: ' . ($row['pending_reason'] ?? 'unknown');
        }
        echo str_pad($name, 42) . str_pad($history, 10) . str_pad($schema, 10) . $status . "\n";
    }

    if (($report['pending'] ?? []) !== []) {
        echo "\nStill pending:\n";
        foreach ($report['pending'] as $name) {
            $detail = $report['migrations'][$name]['missing'] ?? [];
            echo "  - {$name}\n";
            foreach (array_slice($detail, 0, 5) as $miss) {
                echo "      missing: {$miss}\n";
            }
        }
        exit(1);
    }

    echo "\nAll migrations accounted for.\n";
    exit(0);
} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(2);
}
