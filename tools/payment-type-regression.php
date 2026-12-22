<?php
/**
 * payment_type regression — verify schema, backfill, and dashboard-safe queries.
 * Run on server: php tools/payment-type-regression.php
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
$report = [];

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $report;
    $line = $ok ? "[PASS] {$name}" : "[FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '');
    echo $line . "\n";
    $report[] = $line . ($detail !== '' && $ok ? " — {$detail}" : '');
    $ok ? $pass++ : $fail++;
}

echo "=== payment_type Regression Report ===\n";
echo 'Generated: ' . date('Y-m-d H:i:s') . "\n\n";

// ─── 1. Schema verification (matches migration 016 / 018) ─────────────

$colExists = SchemaCompat::hasColumn('customer_payments', 'payment_type');
check('Schema: customer_payments.payment_type column exists', $colExists, $colExists ? '' : 'Run 018_payment_type_hotfix.sql or 016');

if ($colExists) {
    $colMeta = Database::fetchOne(
        "SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'payment_type'"
    );
    $type = (string) ($colMeta['COLUMN_TYPE'] ?? '');
    $nullable = (string) ($colMeta['IS_NULLABLE'] ?? '');
    $default = (string) ($colMeta['COLUMN_DEFAULT'] ?? '');

    check(
        'Schema: type is ENUM(advance,invoice,general)',
        str_contains(strtolower($type), 'enum') && str_contains($type, 'advance') && str_contains($type, 'invoice'),
        $type
    );
    check('Schema: NOT NULL', $nullable === 'NO', "IS_NULLABLE={$nullable}");
    check('Schema: default general', $default === 'general', "DEFAULT={$default}");

    $idxExists = (int) Database::fetchColumn(
        "SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_payments' AND INDEX_NAME = 'idx_cp_type'"
    ) > 0;
    check('Schema: index idx_cp_type exists', $idxExists);
}

$invoiceIdCol = SchemaCompat::hasColumn('customer_payments', 'invoice_id');
check('Schema: customer_payments.invoice_id exists (prerequisite)', $invoiceIdCol);

// ─── 2. Backfill counts ───────────────────────────────────────────────

if ($colExists) {
    $counts = Database::fetchAll(
        "SELECT payment_type, COUNT(*) as cnt FROM customer_payments WHERE deleted_at IS NULL GROUP BY payment_type"
    );
    echo "\nPayment type distribution:\n";
    foreach ($counts as $row) {
        echo '  ' . ($row['payment_type'] ?? 'NULL') . ': ' . $row['cnt'] . "\n";
    }

    $nullType = (int) Database::fetchColumn(
        "SELECT COUNT(*) FROM customer_payments WHERE deleted_at IS NULL AND (payment_type IS NULL OR payment_type = '')"
    );
    check('Data: no NULL/empty payment_type', $nullType === 0, "{$nullType} row(s)");

    $invoiceUnclassified = (int) Database::fetchColumn(
        "SELECT COUNT(*) FROM customer_payments WHERE deleted_at IS NULL
         AND invoice_id IS NOT NULL AND invoice_id != 0 AND payment_type = 'general'"
    );
    check(
        'Data: invoice-linked rows not left as general',
        $invoiceUnclassified === 0,
        "{$invoiceUnclassified} row(s) still general with invoice_id"
    );

    $advanceWithInvoice = (int) Database::fetchColumn(
        "SELECT COUNT(*) FROM customer_payments WHERE deleted_at IS NULL
         AND payment_type = 'advance' AND invoice_id IS NOT NULL AND invoice_id != 0"
    );
    check(
        'Data: advance rows have no invoice_id',
        $advanceWithInvoice === 0,
        "{$advanceWithInvoice} advance(s) with invoice_id — manual review"
    );
}

// ─── 3. SchemaCompat / OperationsService (no crash on missing column) ───

check('SchemaCompat helper loaded', class_exists('SchemaCompat'));

// Simulate legacy: queries must not throw (may return real totals via order_id/invoice_id fallback)
if (!$colExists) {
    try {
        $adv = SchemaCompat::sumPaymentsByTypeForDate('advance', date('Y-m-d'));
        $inv = SchemaCompat::sumPaymentsByTypeForDate('invoice', date('Y-m-d'));
        check('Legacy: sumPaymentsByTypeForDate(advance) no exception', true, (string) $adv);
        check('Legacy: sumPaymentsByTypeForDate(invoice) no exception', true, (string) $inv);
        $orderId = Database::fetchColumn('SELECT id FROM orders WHERE deleted_at IS NULL LIMIT 1');
        if ($orderId) {
            $advanceTotal = PaymentService::orderAdvanceTotal((int) $orderId);
            check('Legacy: PaymentService::orderAdvanceTotal (invoice preview path)', true, (string) $advanceTotal);
        }
        $previewOrderId = Database::fetchColumn(
            "SELECT o.id FROM orders o WHERE o.deleted_at IS NULL AND o.status != 'cancelled'
             AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.order_id = o.id AND i.deleted_at IS NULL)
             LIMIT 1"
        );
        if ($previewOrderId) {
            $preview = (new OrderModel())->getInvoicePreview((int) $previewOrderId);
            check(
                'Legacy: OrderModel::getInvoicePreview no HTTP500',
                is_array($preview) && isset($preview['total_amount']),
                'order_id=' . $previewOrderId
            );
        }
    } catch (Throwable $e) {
        check('Legacy: invoice preview path', false, $e->getMessage());
    }
} else {
    try {
        $today = date('Y-m-d');
        $adv = SchemaCompat::sumPaymentsByTypeForDate('advance', $today);
        $inv = SchemaCompat::sumPaymentsByTypeForDate('invoice', $today);
        check('Runtime: sumPaymentsByTypeForDate(advance) executes', true, (string) $adv);
        check('Runtime: sumPaymentsByTypeForDate(invoice) executes', true, (string) $inv);
    } catch (Throwable $e) {
        check('Runtime: payment_type queries', false, $e->getMessage());
    }

    $previewOrderId = Database::fetchColumn(
        "SELECT o.id FROM orders o WHERE o.deleted_at IS NULL AND o.status != 'cancelled'
         AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.order_id = o.id AND i.deleted_at IS NULL)
         LIMIT 1"
    );
    if ($previewOrderId) {
        try {
            $preview = (new OrderModel())->getInvoicePreview((int) $previewOrderId);
            check(
                'Migrated: OrderModel::getInvoicePreview',
                is_array($preview) && isset($preview['total_amount']),
                'order_id=' . $previewOrderId
            );
        } catch (Throwable $e) {
            check('Migrated: OrderModel::getInvoicePreview', false, $e->getMessage());
        }
    }
}

// Dashboard payload smoke test
try {
    $stats = [
        'today_advance_received' => SchemaCompat::sumPaymentsByTypeForDate('advance', date('Y-m-d')),
        'today_invoice_payments' => SchemaCompat::sumPaymentsByTypeForDate('invoice', date('Y-m-d')),
    ];
    check('Dashboard KPI keys computable without exception', true);
} catch (Throwable $e) {
    check('Dashboard KPI keys computable without exception', false, $e->getMessage());
}

// Delivery workflow stats guard
try {
    $dw = DeliveryWorkflowService::dashboardStats();
    check(
        'DeliveryWorkflowService::dashboardStats returns array',
        is_array($dw) && isset($dw['company_delivery_orders']),
        SchemaCompat::hasDeliveryTypeColumn() ? 'delivery_type present' : 'delivery_type missing — zeros returned'
    );
} catch (Throwable $e) {
    check('DeliveryWorkflowService::dashboardStats', false, $e->getMessage());
}

// ─── 4. Migration file presence ───────────────────────────────────────

check('Migration 016 includes payment_type', str_contains(
    (string) file_get_contents($root . '/database/migrations/016_upgrade_legacy_database.sql'),
    'payment_type'
));
check('Hotfix 018 present', is_file($root . '/database/migrations/018_payment_type_hotfix.sql'));

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";

if ($fail > 0 && !$colExists) {
    echo "\nACTION: Import database/migrations/018_payment_type_hotfix.sql in phpMyAdmin, then re-run this script.\n";
}

$reportPath = $root . '/docs/PAYMENT_TYPE_REGRESSION_REPORT.md';
$md = "# payment_type Regression Report\n\n";
$md .= '**Generated:** ' . date('Y-m-d H:i:s') . "\n\n";
$md .= "## Root cause\n\n";
$md .= "Dashboard HTTP 500: `SQLSTATE[42S22] Unknown column 'payment_type'` in `OperationsService::todayAdvanceReceived()`.\n\n";
$md .= "## Migration 016 verification\n\n";
$md .= "| Item | Expected |\n|------|----------|\n";
$md .= "| Column | `payment_type` ENUM('advance','invoice','general') NOT NULL DEFAULT 'general' |\n";
$md .= "| Position | AFTER `invoice_id` |\n";
$md .= "| Index | `idx_cp_type` on (`payment_type`) |\n";
$md .= "| Backfill invoice | `invoice_id IS NOT NULL` → `'invoice'` |\n";
$md .= "| Backfill advance | `order_id` set, no `invoice_id` → `'advance'` |\n";
$md .= "| General | Legacy unclassified rows remain `'general'` |\n\n";
$md .= "## Hotfix script\n\n";
$md .= "`database/migrations/018_payment_type_hotfix.sql` — minimal production fix.\n\n";
$md .= "## Code guard\n\n";
$md .= "`SchemaCompat::sumPaymentsByTypeForDate()` returns **0** when `payment_type` column is missing (no PDOException).\n\n";
$md .= "## Test results\n\n```\n" . implode("\n", $report) . "\n```\n\n";
$md .= "## Summary\n\n";
$md .= "**Passed:** {$pass} · **Failed:** {$fail}\n";

file_put_contents($reportPath, $md);
echo "Report written: {$reportPath}\n";

exit($fail > 0 ? 1 : 0);
