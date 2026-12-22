<?php
/**
 * Verify required production columns exist after migration 019.
 * Run: php tools/schema-column-verify.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
require CONFIG_PATH . '/config.php';
require APP_PATH . '/Helpers/functions.php';

spl_autoload_register(function (string $class): void {
    foreach ([APP_PATH . '/Core/', APP_PATH . '/Models/', APP_PATH . '/Helpers/'] as $dir) {
        $path = $dir . $class . '.php';
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

$required = [
    'orders' => [
        'delivery_type' => "enum('company_delivery','customer_pickup')",
        'pickup_date'   => 'date',
        'pickup_time'   => 'time',
        'received_by'   => 'varchar(100)',
    ],
    'customer_payments' => [
        'payment_type' => "enum('advance','invoice','general')",
        'invoice_id'   => 'int unsigned',
    ],
];

$pass = 0;
$fail = 0;
$lines = [];
$db = (string) Database::fetchColumn('SELECT DATABASE()');

echo "=== Schema Column Verification ===\n";
echo "Database: {$db}\n";
echo 'Generated: ' . date('Y-m-d H:i:s') . "\n\n";

function colMeta(string $table, string $column): ?array
{
    return Database::fetchOne(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column]
    ) ?: null;
}

foreach ($required as $table => $columns) {
    echo "--- {$table} ---\n";
    $tableExists = (int) Database::fetchColumn(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table]
    ) > 0;

    if (!$tableExists) {
        echo "[FAIL] Table {$table} does not exist\n\n";
        $lines[] = "| {$table} | * | MISSING TABLE | — |";
        $fail++;
        continue;
    }

    foreach ($columns as $column => $expectedTypeHint) {
        $meta = colMeta($table, $column);
        if ($meta === null) {
            echo "[FAIL] {$table}.{$column} — MISSING\n";
            $lines[] = "| {$table} | {$column} | MISSING | Run 019_production_schema_hotfix.sql |";
            $fail++;
            continue;
        }

        $type = strtolower((string) $meta['COLUMN_TYPE']);
        $hint = strtolower($expectedTypeHint);
        $typeOk = str_contains($type, str_replace(' unsigned', '', explode('(', $hint)[0]))
            || ($hint === "enum('advance','invoice','general')" && str_contains($type, 'enum') && str_contains($type, 'advance'));

        echo "[PASS] {$table}.{$column} — {$meta['COLUMN_TYPE']}"
            . ' NULL=' . $meta['IS_NULLABLE']
            . ' DEFAULT=' . ($meta['COLUMN_DEFAULT'] ?? 'NULL') . "\n";
        $lines[] = '| ' . $table . ' | ' . $column . ' | ' . $meta['COLUMN_TYPE'] . ' | OK |';
        $pass++;

        if (!$typeOk) {
            echo "       [WARN] Expected type similar to: {$expectedTypeHint}\n";
        }
    }

    echo "\n";
}

// Index checks
$idxCpType = (int) Database::fetchColumn(
    "SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_payments' AND INDEX_NAME = 'idx_cp_type'"
);
if ($idxCpType > 0) {
    echo "[PASS] Index customer_payments.idx_cp_type\n";
    $pass++;
} else {
    echo "[FAIL] Index customer_payments.idx_cp_type — MISSING\n";
    $fail++;
}

// Smoke tests
echo "--- Runtime smoke tests ---\n";
try {
    SchemaCompat::hasPaymentTypeColumn();
    SchemaCompat::hasDeliveryTypeColumn();
    echo "[PASS] SchemaCompat column detection\n";
    $pass++;
} catch (Throwable $e) {
    echo '[FAIL] SchemaCompat — ' . $e->getMessage() . "\n";
    $fail++;
}

if (SchemaCompat::hasPaymentTypeColumn()) {
    try {
        SchemaCompat::sumPaymentsByTypeForDate('advance', date('Y-m-d'));
        echo "[PASS] payment_type query executes\n";
        $pass++;
    } catch (Throwable $e) {
        echo '[FAIL] payment_type query — ' . $e->getMessage() . "\n";
        $fail++;
    }
}

if (SchemaCompat::hasDeliveryTypeColumn()) {
    try {
        DeliveryWorkflowService::dashboardStats();
        echo "[PASS] delivery_type query executes\n";
        $pass++;
    } catch (Throwable $e) {
        echo '[FAIL] delivery_type query — ' . $e->getMessage() . "\n";
        $fail++;
    }
}

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";

$reportPath = $root . '/docs/SCHEMA_VERIFICATION_REPORT.md';
$md = "# Schema Verification Report\n\n";
$md .= '**Database:** ' . $db . "\n\n";
$md .= '**Generated:** ' . date('Y-m-d H:i:s') . "\n\n";
$md .= "## Required columns\n\n";
$md .= "| Table | Column | Type | Status |\n|-------|--------|------|--------|\n";
$md .= implode("\n", $lines) . "\n\n";
$md .= "## Migration audit\n\n";
$md .= "| Migration | Purpose | Status |\n|-----------|---------|--------|\n";
$md .= "| **014** `_delivery_workflow.sql` | `orders.delivery_type`, pickup columns | Superseded by **019** (robust AFTER checks) |\n";
$md .= "| **018** `_payment_type_hotfix.sql` | `customer_payments.payment_type` | Superseded by **019** (guarded backfills) |\n";
$md .= "| **019** `_production_schema_hotfix.sql` | **Run this on production** | Single idempotent script |\n\n";
$md .= "## Manual verification (phpMyAdmin)\n\n";
$md .= "```sql\n";
$md .= "SHOW COLUMNS FROM `orders`;\n";
$md .= "SHOW COLUMNS FROM `customer_payments`;\n\n";
$md .= "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT\n";
$md .= "FROM information_schema.COLUMNS\n";
$md .= "WHERE TABLE_SCHEMA = DATABASE()\n";
$md .= "  AND TABLE_NAME IN ('orders', 'customer_payments')\n";
$md .= "  AND COLUMN_NAME IN ('delivery_type','pickup_date','pickup_time','received_by','payment_type','invoice_id')\n";
$md .= "ORDER BY TABLE_NAME, ORDINAL_POSITION;\n";
$md .= "```\n\n";
$md .= "## Expected columns after 019\n\n";
$md .= "### orders\n\n";
$md .= "| Column | Type | Null | Default |\n|--------|------|------|---------|\n";
$md .= "| delivery_type | enum('company_delivery','customer_pickup') | NO | company_delivery |\n";
$md .= "| pickup_date | date | YES | NULL |\n";
$md .= "| pickup_time | time | YES | NULL |\n";
$md .= "| received_by | varchar(100) | YES | NULL |\n\n";
$md .= "### customer_payments\n\n";
$md .= "| Column | Type | Null | Default |\n|--------|------|------|---------|\n";
$md .= "| invoice_id | int unsigned | YES | NULL |\n";
$md .= "| payment_type | enum('advance','invoice','general') | NO | general |\n\n";
$md .= "## Test summary\n\n";
$md .= "**Passed:** {$pass} · **Failed:** {$fail}\n\n";
if ($fail > 0) {
    $md .= "> **Action:** Import `database/migrations/019_production_schema_hotfix.sql` in phpMyAdmin, then re-run `php tools/schema-column-verify.php`.\n";
} else {
    $md .= "> All required columns present. Order INSERT and Invoice Preview should work.\n";
}

file_put_contents($reportPath, $md);
echo "Report: {$reportPath}\n";

exit($fail > 0 ? 1 : 0);
