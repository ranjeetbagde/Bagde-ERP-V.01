<?php
/**
 * Schema audit — compare live database against database/schema.sql and migrations 001–016.
 * Run on server: php tools/schema-audit.php
 * Exit code 0 = no gaps; 1 = missing schema detected.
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

/** @return array<string, array{columns: list<string>, indexes: list<string>}> */
function parseSchemaSql(string $path): array
{
    $sql = file_get_contents($path);
    if ($sql === false) {
        fwrite(STDERR, "Cannot read schema: {$path}\n");
        exit(2);
    }

    $tables = [];
    if (!preg_match_all(
        '/CREATE TABLE IF NOT EXISTS `([^`]+)`\s*\((.*?)\)\s*ENGINE/is',
        $sql,
        $matches,
        PREG_SET_ORDER
    )) {
        return $tables;
    }

    foreach ($matches as $m) {
        $name = $m[1];
        $body = $m[2];
        $columns = [];
        $indexes = [];

        foreach (preg_split('/\r\n|\n|\r/', $body) as $line) {
            $line = trim($line, " \t,");
            if ($line === '' || str_starts_with($line, '--')) {
                continue;
            }
            if (preg_match('/^`([^`]+)`\s+/i', $line, $cm)) {
                $columns[] = $cm[1];
                continue;
            }
            if (preg_match('/^(?:UNIQUE\s+)?KEY\s+`([^`]+)`/i', $line, $im)) {
                $indexes[] = $im[1];
                continue;
            }
            if (preg_match('/^UNIQUE KEY\s+`([^`]+)`/i', $line, $im)) {
                $indexes[] = $im[1];
            }
        }

        $tables[$name] = [
            'columns' => array_values(array_unique($columns)),
            'indexes' => array_values(array_unique($indexes)),
        ];
    }

    return $tables;
}

/** Dashboard / accounting queries that fail when columns or tables are missing. */
function dashboardQueryMap(): array
{
    return [
        ['table' => 'customer_payments', 'column' => 'payment_type', 'source' => 'OperationsService::todayAdvanceReceived / todayInvoicePayments', 'migration' => '011/012'],
        ['table' => 'orders', 'column' => 'delivery_type', 'source' => 'DeliveryWorkflowService::dashboardStats', 'migration' => '014'],
        ['table' => 'orders', 'column' => 'pickup_date', 'source' => 'DeliveryWorkflowService::dashboardStats (pending/today pickups)', 'migration' => '014'],
        ['table' => 'orders', 'column' => 'received_by', 'source' => 'DeliveryWorkflowService::dashboardStats (pending pickups)', 'migration' => '014'],
        ['table' => 'vehicles', 'column' => null, 'source' => 'FleetService::fleetSummary (entire fleet block)', 'migration' => '002'],
        ['table' => 'vehicles', 'column' => 'lifecycle_status', 'source' => 'FleetService::countActiveFleet, vehiclesInLifecycle', 'migration' => '003'],
        ['table' => 'trips', 'column' => 'vehicle_id', 'source' => 'OperationsService::todayTripsList JOIN vehicles', 'migration' => '002'],
        ['table' => 'drivers', 'column' => 'is_active', 'source' => 'OperationsService::freeDriverCount', 'migration' => 'schema baseline'],
        ['table' => 'customer_payments', 'column' => 'invoice_id', 'source' => 'AccountingService payment reports', 'migration' => '006/007'],
        ['table' => 'customer_ledger', 'column' => 'status', 'source' => 'AccountingCorrectionService / ledger filters', 'migration' => '013'],
        ['table' => 'cash_book', 'column' => 'status', 'source' => 'AccountingCorrectionService', 'migration' => '013'],
        ['table' => 'bank_book', 'column' => 'status', 'source' => 'AccountingCorrectionService', 'migration' => '013'],
        ['table' => 'accounting_corrections', 'column' => null, 'source' => 'Accounting corrections module', 'migration' => '013'],
        ['table' => 'invoices', 'column' => 'active_order_key', 'source' => 'Invoice duplicate guard (not dashboard)', 'migration' => '015'],
        ['table' => 'orders', 'column' => 'labour_charge_per_unit', 'source' => 'Order billing calculations', 'migration' => '010'],
        ['table' => 'labours', 'column' => 'is_active', 'source' => 'Labour listings', 'migration' => '004'],
    ];
}

/** @return array<string, true> */
function liveTables(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
    )->fetchAll(PDO::FETCH_COLUMN);

    return array_fill_keys($rows, true);
}

/** @return array<string, true> */
function liveColumns(PDO $pdo, string $table): array
{
    $stmt = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    return array_fill_keys($rows, true);
}

/** @return array<string, true> */
function liveIndexes(PDO $pdo, string $table): array
{
    $stmt = $pdo->prepare(
        'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    return array_fill_keys($rows, true);
}

$migrationLabels = [
    '001' => '001_production_fixes.sql — settings, enum extensions, permissions',
    '002' => '002_vehicles.sql — vehicles table, trips.vehicle_id',
    '003' => '003_fleet_production.sql — lifecycle_status, fleet tables',
    '004' => '004_labour_status.sql — labours.is_active',
    '005' => '005_operator_v1_permissions.sql — permissions only (skipped in 016)',
    '006' => '006_order_billing_workflow.sql — customer_payments.invoice_id',
    '007' => '007_apply_pending_migrations.sql — idempotent invoice_id apply',
    '008' => '008_documents_permissions.sql — permissions only',
    '009' => '009_developer_branding.sql — branding setting',
    '010' => '010_rc_production_fixes.sql — orders.labour_charge_per_unit',
    '011' => '011_accounting_phase0.sql — payment_type columns',
    '012' => '012_apply_accounting_phase0.sql — idempotent payment columns',
    '013' => '013_accounting_corrections.sql — ledger status, corrections table',
    '014' => '014_delivery_workflow.sql — orders delivery/pickup columns',
    '015' => '015_p0_accounting_fixes.sql — invoices.active_order_key',
    '016' => '016_upgrade_legacy_database.sql — consolidated non-destructive upgrade',
];

echo "=== Bagde ERP Schema Audit ===\n\n";

$schemaPath = $root . '/database/schema.sql';
$expected = parseSchemaSql($schemaPath);
$pdo = Database::getInstance();

$liveTableSet = liveTables($pdo);
$missingTables = [];
$missingColumns = [];
$missingIndexes = [];

foreach ($expected as $table => $def) {
    if (!isset($liveTableSet[$table])) {
        $missingTables[] = $table;
        continue;
    }

    $liveCols = liveColumns($pdo, $table);
    foreach ($def['columns'] as $col) {
        if (!isset($liveCols[$col])) {
            $missingColumns[] = ['table' => $table, 'column' => $col];
        }
    }

    $liveIdx = liveIndexes($pdo, $table);
    foreach ($def['indexes'] as $idx) {
        if (!isset($liveIdx[$idx])) {
            $missingIndexes[] = ['table' => $table, 'index' => $idx];
        }
    }
}

$dashboardHits = [];
foreach (dashboardQueryMap() as $item) {
    $table = $item['table'];
    if (!isset($liveTableSet[$table])) {
        $dashboardHits[] = array_merge($item, ['issue' => 'missing table']);
        continue;
    }
    if ($item['column'] !== null) {
        $liveCols = liveColumns($pdo, $table);
        if (!isset($liveCols[$item['column']])) {
            $dashboardHits[] = array_merge($item, ['issue' => 'missing column']);
        }
    }
}

echo "Database: " . ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: '(unknown)') . "\n";
echo "Expected tables (schema.sql): " . count($expected) . "\n";
echo "Live tables: " . count($liveTableSet) . "\n\n";

if ($missingTables !== []) {
    echo "--- Missing tables (" . count($missingTables) . ") ---\n";
    foreach ($missingTables as $t) {
        echo "  [TABLE] {$t}\n";
    }
    echo "\n";
}

if ($missingColumns !== []) {
    echo "--- Missing columns (" . count($missingColumns) . ") ---\n";
    foreach ($missingColumns as $mc) {
        echo "  [COLUMN] {$mc['table']}.{$mc['column']}\n";
    }
    echo "\n";
}

if ($missingIndexes !== []) {
    echo "--- Missing indexes (" . count($missingIndexes) . ") ---\n";
    foreach ($missingIndexes as $mi) {
        echo "  [INDEX] {$mi['table']}.{$mi['index']}\n";
    }
    echo "\n";
}

if ($dashboardHits !== []) {
    echo "--- Dashboard / Accounting query risks (" . count($dashboardHits) . ") ---\n";
    foreach ($dashboardHits as $hit) {
        $target = $hit['column'] !== null ? "{$hit['table']}.{$hit['column']}" : $hit['table'];
        echo "  [{$hit['issue']}] {$target}\n";
        echo "           Query: {$hit['source']}\n";
        echo "           Fix via migration: {$hit['migration']}\n";
    }
    echo "\n";
} else {
    echo "--- Dashboard / Accounting query risks: none detected ---\n\n";
}

$requiredMigrations = [];
if ($missingTables !== [] || $missingColumns !== [] || $missingIndexes !== []) {
    echo "--- Recommended action ---\n";
    echo "Run database/migrations/016_upgrade_legacy_database.sql in phpMyAdmin (or mysql CLI).\n";
    echo "It consolidates migrations 001–015 and is safe to re-run.\n\n";

    echo "--- Migration reference (001–016) ---\n";
    foreach ($migrationLabels as $num => $label) {
        echo "  {$num}: {$label}\n";
    }
    echo "\n";
}

$totalGaps = count($missingTables) + count($missingColumns) + count($missingIndexes);

if ($totalGaps === 0) {
    echo "RESULT: Schema matches schema.sql — no structural gaps found.\n";
    exit(0);
}

echo "RESULT: {$totalGaps} structural gap(s) found.";
if ($dashboardHits !== []) {
    echo ' ' . count($dashboardHits) . ' likely cause(s) of Dashboard HTTP 500.';
}
echo "\n";

exit(1);
