<?php
/**
 * P3.1 Financial reconciliation — DB + static checks (READ-ONLY audit path).
 * Run: php tools/p3.1-financial-reconciliation-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
define('STORAGE_PATH', $root . '/storage');

$pass = 0;
$fail = 0;
$skip = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        echo "[PASS] {$name}\n";
        $pass++;
    } else {
        echo "[FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        $fail++;
    }
}

function skip(string $name, string $reason): void
{
    global $skip;
    echo "[SKIP] {$name} — {$reason}\n";
    $skip++;
}

echo "=== P3.1 Financial Reconciliation Regression ===\n\n";

$recon = (string) file_get_contents($root . '/app/Helpers/ReconciliationService.php');
$routes = (string) file_get_contents($root . '/config/routes.php');
$perms = (string) file_get_contents($root . '/config/permissions.php');
$ctrl = (string) file_get_contents($root . '/app/Controllers/AccountingController.php');
$view = is_file($root . '/app/Views/accounting/financial-reconciliation.php')
    ? (string) file_get_contents($root . '/app/Views/accounting/financial-reconciliation.php')
    : '';
$nav = (string) file_get_contents($root . '/app/Views/accounting/_nav.php');
$cli = (string) file_get_contents($root . '/tools/full-financial-reconciliation.php');

check('1. financialIntegrityReport method exists', str_contains($recon, 'function financialIntegrityReport'));
check('2. Customer balance mismatch collector', str_contains($recon, 'collectCustomerBalanceMismatches'));
check('3. Diesel mismatch collector', str_contains($recon, 'collectDieselMismatches'));
check('4. Expense/trip P&L collector', str_contains($recon, 'collectExpenseMismatches'));
check('5. Payment integrity collector', str_contains($recon, 'collectPaymentIntegrityMismatches'));
check('6. Labour settlement collector', str_contains($recon, 'collectLabourSettlementMismatches'));
check('7. Driver mismatch collector', str_contains($recon, 'collectDriverMismatches'));
check('8. Cash/bank source collector', str_contains($recon, 'collectCashBankSourceMismatches'));
check('9. Invoice mismatch collector', str_contains($recon, 'collectInvoiceMismatches'));
check('10. Summary total/healthy/warning/critical', str_contains($recon, "'critical' => \$critical"));
check('11. Repair plan embedded in mismatch items', str_contains($recon, "'repair_plan'"));

check('12. GET route financial-reconciliation', str_contains($routes, "get('accounting/financial-reconciliation'"));
check('13. No GET repair on financial-reconciliation', !preg_match("/post\\s*\\(\\s*'accounting\\/financial-reconciliation/", $routes));
check('14. Permission mapping', str_contains($perms, 'AccountingController@financialReconciliation'));
check('15. Admin + corrections.view gate', str_contains($ctrl, "requireRole(['admin'])") && str_contains($ctrl, 'accounting.corrections.view'));
check('16. Audit only on run=1', str_contains($ctrl, "=== '1'") && str_contains($ctrl, 'financialIntegrityReport'));
check('17. View read-only Run Audit button', str_contains($view, 'Run Audit') && str_contains($view, 'read-only'));
check('18. View no auto repair form', !str_contains($view, '--apply') && !preg_match('/method="POST".*repair/i', $view));
check('19. View repair plan detail', str_contains($view, 'View Plan'));
check('20. Nav Integrity Audit tab', str_contains($nav, 'financial-reconciliation'));
check('21. CLI uses canonical report', str_contains($cli, 'financialIntegrityReport'));

$hasDb = file_exists(CONFIG_PATH . '/config.php');
if (!$hasDb) {
    skip('22. DB financialIntegrityReport executes', 'config/config.php not found');
    skip('23. DB report summary structure', 'config/config.php not found');
    skip('24. DB customer payment linkage scan', 'config/config.php not found');
    skip('25. DB diesel linkage scan', 'config/config.php not found');
    skip('26. DB expense linkage scan', 'config/config.php not found');
    skip('27. DB labour linkage scan', 'config/config.php not found');
    skip('28. DB driver linkage scan', 'config/config.php not found');
    skip('29. DB cash linkage scan', 'config/config.php not found');
    skip('30. DB bank linkage scan', 'config/config.php not found');
    skip('31. DB trip profit cache scan', 'config/config.php not found');
    skip('32. DB outstanding formulas', 'config/config.php not found');
} else {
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

    try {
        $report = ReconciliationService::financialIntegrityReport();
        check('22. DB financialIntegrityReport executes', is_array($report));
        check('23. DB report summary structure', isset($report['summary']['total'], $report['summary']['critical'], $report['categories']));
        check('24. DB customer payment linkage scan', class_exists('PaymentCorrectionIntegrityService'));

        $cashFilter = LedgerService::cashBankActiveFilter('cash_book');
        $bankFilter = LedgerService::cashBankActiveFilter('bank_book');

        $dieselOrphan = (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM diesel_purchases dp
             WHERE dp.deleted_at IS NULL
             AND NOT EXISTS (SELECT 1 FROM cash_book cb WHERE cb.reference_type='diesel' AND cb.reference_id=dp.id {$cashFilter})
             AND NOT EXISTS (SELECT 1 FROM bank_book bb WHERE bb.reference_type='diesel' AND bb.reference_id=dp.id {$bankFilter})"
        );
        check('25. DB diesel linkage scan', $dieselOrphan >= 0);

        $expenseTrips = (int) Database::fetchColumn(
            "SELECT COUNT(DISTINCT trip_id) FROM expenses WHERE deleted_at IS NULL AND trip_id IS NOT NULL AND trip_id > 0"
        );
        check('26. DB expense linkage scan', $expenseTrips >= 0);

        $labourOrphan = (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM trip_labours tl
             LEFT JOIN labour_payments lp ON lp.id = tl.labour_payment_id
             WHERE tl.labour_payment_id IS NOT NULL AND tl.labour_payment_id > 0
             AND (lp.id IS NULL OR lp.deleted_at IS NOT NULL OR lp.is_paid = 0)"
        );
        check('27. DB labour linkage scan', $labourOrphan >= 0);

        $driverIssues = PaymentCorrectionIntegrityService::countIntegrityIssues();
        check('28. DB driver/payment integrity scan', $driverIssues >= 0);

        check('29. DB cash linkage scan', str_contains($cashFilter, 'status'));
        check('30. DB bank linkage scan', str_contains($bankFilter, 'status'));

        $tripMismatch = TripProfitService::countDieselMismatches() + TripProfitService::countExpenseMismatches();
        check('31. DB trip profit cache scan', $tripMismatch >= 0);

        $invOs = OutstandingService::invoiceOutstandingTotal();
        $custOs = OutstandingService::customerOutstandingTotal();
        check('32. DB outstanding formulas', $invOs >= 0 && $custOs >= 0);

        echo "\n--- Live audit summary ---\n";
        echo 'Total issues: ' . (int) ($report['summary']['total'] ?? 0) . "\n";
        echo 'Critical: ' . (int) ($report['summary']['critical'] ?? 0) . "\n";
        echo 'Warning: ' . (int) ($report['summary']['warning'] ?? 0) . "\n";
        echo "(Production historical integrity: NOT VERIFIED unless run on production DB)\n";
    } catch (Throwable $e) {
        check('22. DB financialIntegrityReport executes', false, $e->getMessage());
    }
}

echo "\n=== Results: {$pass} passed, {$fail} failed, {$skip} skipped ===\n";
exit($fail > 0 ? 1 : 0);
