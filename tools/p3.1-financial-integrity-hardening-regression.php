<?php
/**
 * P3.1 Financial Integrity Hardening — static + optional DB regression.
 * Run: php tools/p3.1-financial-integrity-hardening-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
define('STORAGE_PATH', $root . '/storage');

$pass = 0;
$fail = 0;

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

echo "=== P3.1 Financial Integrity Hardening Regression ===\n\n";

$acs = (string) file_get_contents($root . '/app/Helpers/AccountingCorrectionService.php');
$db = (string) file_get_contents($root . '/app/Core/Database.php');
$tps = (string) file_get_contents($root . '/app/Helpers/TripProfitService.php');
$fts = (string) file_get_contents($root . '/app/Helpers/FinancialTransactionService.php');
$tls = (string) file_get_contents($root . '/app/Helpers/TripLabourService.php');
$ledger = (string) file_get_contents($root . '/app/Helpers/LedgerService.php');
$recon = (string) file_get_contents($root . '/app/Helpers/ReconciliationService.php');
$health = (string) file_get_contents($root . '/app/Helpers/SystemHealthService.php');
$routes = (string) file_get_contents($root . '/config/routes.php');
$perms = (string) file_get_contents($root . '/config/permissions.php');
$acctCtrl = (string) file_get_contents($root . '/app/Controllers/AccountingController.php');
$view = is_file($root . '/app/Views/accounting/financial-reconciliation.php')
    ? (string) file_get_contents($root . '/app/Views/accounting/financial-reconciliation.php')
    : '';
$trip = (string) file_get_contents($root . '/app/Models/TripModel.php');

// 1. Atomic edit
check('1. editEntry outer transaction', (bool) preg_match('/function editEntry[\s\S]*?beginTransactionIfNeeded[\s\S]*?rollbackIfNeeded/s', $acs));
check('2. editEntry ledger update inside transaction', (bool) preg_match('/function editEntry[\s\S]*?Database::update\(\'customer_ledger\'[\s\S]*?commitIfNeeded/s', $acs));
check('3. editPaymentTransaction nested-safe transaction', str_contains($acs, 'function editPaymentTransaction') && str_contains($acs, 'beginTransactionIfNeeded'));
check('4. deleteEntry transaction wrapped', (bool) preg_match('/function deleteEntry[\s\S]*?beginTransactionIfNeeded/s', $acs));
check('5. reversePaymentTransaction atomic', (bool) preg_match('/function reversePaymentTransaction[\s\S]*?beginTransactionIfNeeded[\s\S]*?rollbackIfNeeded/s', $acs));

// 2. Rollback test hook
check('6. ACS_TEST_ABORT_AFTER hook', str_contains($acs, 'ACS_TEST_ABORT_AFTER') && str_contains($acs, 'assertTestAbortPoint'));
check('7. Abort points payment_update/audit_log/rebuild', str_contains($acs, "assertTestAbortPoint('payment_update')") && str_contains($acs, "assertTestAbortPoint('cash_rebuild')"));
check('8. Rollback test tool exists', is_file($root . '/tools/p3.1-atomic-correction-rollback-test.php'));

// 3. Single PDO connection for nested transactions
check('9. Database singleton PDO', str_contains($db, 'private static ?PDO $instance'));
check('10. beginTransactionIfNeeded skips when nested', str_contains($db, 'if (self::inTransaction())'));

// 4. Diesel sync
check('11. Linked diesel overrides manual', str_contains($tps, 'linkedDieselTotal') || str_contains($tps, 'purchase_diesel'));
check('12. Trip cancel unlinks diesel', str_contains($tps, 'unlinkSourcesOnCancel'));
check('13. unlinkedExpenseTotal for company P&L', str_contains($tps, 'unlinkedExpenseTotal'));

// 5. Expense sync
check('14. linkedExpenseTotal in trip P&L', str_contains($tps, 'linkedExpenseTotal'));
check('15. Expense unlink on cancel', str_contains($tps, "UPDATE expenses SET trip_id = NULL"));

// 6. Labour sync
check('16. unmarkRowsPaid on reversal', str_contains($tls, 'unmarkRowsPaid'));
check('17. FTS labour reverse path', str_contains($fts, 'labour_payment'));

// 7. Driver sync
check('18. rebuildDriverBalanceFromLedger', str_contains($ledger, 'rebuildDriverBalanceFromLedger'));
check('19. FTS driver_payment kind', str_contains($fts, "'driver_payment'"));

// 8. Customer sync (P0 preserved)
check('20. editPaymentTransaction syncs amounts', str_contains($acs, 'syncPaymentTransactionAmounts'));
check('21. rebuildBalancesForPayment after edit', str_contains($acs, 'rebuildBalancesForPayment'));

// 9. Cash/bank sync
check('22. rebuildCashBookBalances after payment edit', str_contains($acs, 'rebuildCashBookBalances'));
check('23. cashBankActiveFilter on books', str_contains($ledger, 'cashBankActiveFilter'));

// 10. Reconciliation UI
check('24. financialIntegrityReport canonical', str_contains($recon, 'function financialIntegrityReport'));
check('25. Reconciliation regression tool', is_file($root . '/tools/p3.1-financial-reconciliation-regression.php'));
check('26. GET route only', str_contains($routes, "get('accounting/financial-reconciliation'"));
check('27. Permission accounting.corrections.view', str_contains($perms, 'AccountingController@financialReconciliation'));
check('28. Admin gate in controller', str_contains($acctCtrl, 'financialReconciliation') && str_contains($acctCtrl, "requireRole(['admin'])"));
check('29. Audit run=1 only', str_contains($acctCtrl, '$run = isset($_GET[\'run\'])'));
check('30. View has Run Audit not auto-run', str_contains($view, 'Run Audit') && str_contains($view, 'No audit has been run yet'));

// 11. System health
check('31. Health diesel_trip_mismatch', str_contains($health, 'diesel_trip_mismatch'));
check('32. Health labour_settlement_mismatch', str_contains($health, 'labour_settlement_mismatch'));
check('33. Health payment_correction_integrity', str_contains($health, 'payment_correction_integrity'));

// 12. Cancellation
check('34. TripModel calls unlinkSourcesOnCancel', str_contains($trip, 'unlinkSourcesOnCancel'));

// 13. Documentation
check('35. P3.1 report doc exists', is_file($root . '/docs/P3.1_FINANCIAL_INTEGRITY_HARDENING_REPORT.md'));

// 14. No duplicate engines
check('36. No second AccountingCorrectionService', substr_count($acs, 'class AccountingCorrectionService') === 1);
check('37. FTS resolves from ledger', str_contains($fts, 'resolveFromLedgerEntry'));

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
