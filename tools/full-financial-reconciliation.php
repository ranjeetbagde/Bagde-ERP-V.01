<?php
/**
 * Full financial reconciliation — READ-ONLY.
 *
 * php tools/full-financial-reconciliation.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
define('STORAGE_PATH', $root . '/storage');

if (!file_exists(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "ERROR: config/config.php not found. Run on the server with a configured database.\n");
    exit(2);
}

require CONFIG_PATH . '/config.php';
require APP_PATH . '/Helpers/functions.php';

spl_autoload_register(static function (string $class): void {
    foreach ([APP_PATH . '/Core/', APP_PATH . '/Models/', APP_PATH . '/Helpers/', APP_PATH . '/Controllers/'] as $dir) {
        $path = $dir . $class . '.php';
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

echo "=== Bagde ERP Full Financial Reconciliation (READ-ONLY) ===\n\n";

$integrity = ReconciliationService::financialIntegrityReport();
$recon = $integrity['reconciliation'] ?? ReconciliationService::run();
$ops = $recon['operational'] ?? ReconciliationService::operationalIntegrity();

echo "Billing policy: " . ($recon['billing_label'] ?? '') . "\n";
echo "Generated: " . ($integrity['generated_at'] ?? date('Y-m-d H:i:s')) . "\n\n";

$isummary = $integrity['summary'] ?? [];
echo "--- Financial Integrity (P3.1) ---\n";
echo sprintf(
    "Total issues: %d | Critical: %d | Warning: %d\n",
    (int) ($isummary['total'] ?? 0),
    (int) ($isummary['critical'] ?? 0),
    (int) ($isummary['warning'] ?? 0)
);

foreach ($integrity['categories'] ?? [] as $cat => $items) {
    if ($items === []) {
        continue;
    }
    echo "\n[{$cat}] " . count($items) . " issue(s)\n";
    foreach (array_slice($items, 0, 5) as $item) {
        echo '  - ' . ($item['label'] ?? '') . ' | ' . ($item['severity'] ?? '') . ' | ' . ($item['action'] ?? '') . "\n";
    }
    if (count($items) > 5) {
        echo '  ... and ' . (count($items) - 5) . " more\n";
    }
}

$summary = $recon['summary'] ?? [];
echo "--- Customer / Invoice ---\n";
echo sprintf(
    "Invoices: %d passed, %d failed | Orphan payments: %d | Duplicate ledger: %d | Duplicate payments: %d\n",
    (int) ($summary['invoices_passed'] ?? 0),
    (int) ($summary['invoices_failed'] ?? 0),
    (int) ($summary['orphan_payments'] ?? 0),
    (int) ($summary['duplicate_ledger'] ?? 0),
    (int) ($summary['duplicate_payments'] ?? 0)
);

$customers = Database::fetchAll(
    'SELECT id, name, customer_code, current_balance FROM customers WHERE deleted_at IS NULL ORDER BY name'
);

echo "\n--- Per customer ---\n";
printf("%-6s %-28s %12s %12s %12s %12s\n", 'ID', 'Name', 'Cached', 'Ledger', 'Inv OS', 'Pay Active');
$custMismatch = 0;
foreach ($customers as $c) {
    $id = (int) $c['id'];
    $cached = round((float) $c['current_balance'], 2);
    $ledger = LedgerService::sumCustomerLedgerNet($id);
    $invOs = OutstandingService::invoiceOutstandingTotal($id);
    $pays = CustomerAccountingReconciliationService::sumActivePayments($id);
    $ok = abs($cached - $ledger) <= 0.02;
    if (!$ok) {
        $custMismatch++;
    }
    printf(
        "%-6d %-28s %12.2f %12.2f %12.2f %12.2f %s\n",
        $id,
        mb_substr((string) $c['name'], 0, 28),
        $cached,
        $ledger,
        $invOs,
        $pays,
        $ok ? 'OK' : 'MISMATCH'
    );
}

echo "\n--- Operational ---\n";
$opFail = 0;
foreach ($ops as $check) {
    $mark = !empty($check['pass']) ? 'PASS' : 'FAIL';
    if ($mark === 'FAIL') {
        $opFail++;
    }
    echo "[{$mark}] {$check['label']} — {$check['detail']}\n";
}

$cashFilter = LedgerService::cashBankActiveFilter('cash_book');
$bankFilter = LedgerService::cashBankActiveFilter('bank_book');

$links = [
    'diesel' => 'diesel_purchases',
    'expense' => 'expenses',
    'driver_payment' => 'driver_payments',
    'labour_payment' => 'labour_payments',
];

echo "\n--- Source ↔ cash/bank ---\n";
$linkFail = 0;
foreach ($links as $kind => $table) {
    if (!SchemaCompat::hasTable($table)) {
        continue;
    }
    $delCol = SchemaCompat::hasColumn($table, 'deleted_at') ? 'src.deleted_at IS NULL' : '1=1';
    $paidCol = ($kind === 'labour_payment' && SchemaCompat::hasColumn($table, 'is_paid')) ? ' AND (src.is_paid = 1 OR src.is_paid IS NULL)' : '';
    $missing = (int) Database::fetchColumn(
        "SELECT COUNT(*) FROM {$table} src
         WHERE {$delCol} {$paidCol}
         AND NOT EXISTS (
             SELECT 1 FROM cash_book cb
             WHERE cb.reference_type = ? AND cb.reference_id = src.id {$cashFilter}
         )
         AND NOT EXISTS (
             SELECT 1 FROM bank_book bb
             WHERE bb.reference_type = ? AND bb.reference_id = src.id {$bankFilter}
         )",
        [$kind, $kind]
    );
    $mark = $missing === 0 ? 'PASS' : 'FAIL';
    if ($missing > 0) {
        $linkFail++;
    }
    echo "[{$mark}] {$kind} without active cash/bank: {$missing}\n";
}

$health = SystemHealthService::financialIntegrityChecks();
echo "\n--- System health financial checks ---\n";
if ($health === []) {
    echo "[PASS] No integrity warnings\n";
} else {
    foreach ($health as $h) {
        echo '[' . strtoupper((string) $h['level']) . '] ' . $h['code'] . ' — ' . $h['message'] . "\n";
    }
}

$critical = $custMismatch + $opFail + $linkFail + (int) ($summary['invoices_failed'] ?? 0);
echo "\n=== Summary ===\n";
echo "Customer cache mismatches: {$custMismatch}\n";
echo "Operational failures: {$opFail}\n";
echo "Source/cash-bank failures: {$linkFail}\n";
echo "Overall recon pass: " . (!empty($summary['overall_pass']) ? 'YES' : 'NO') . "\n";
echo "Unexplained critical mismatches: {$critical}\n";
echo "\nThis tool is READ-ONLY. Repair caches with:\n";
echo "  php tools/full-financial-repair.php --dry-run\n";
echo "  php tools/full-financial-repair.php --apply --confirm=YES\n";

exit($critical > 0 ? 1 : 0);
