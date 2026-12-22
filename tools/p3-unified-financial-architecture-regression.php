<?php
/**
 * P3 Unified financial architecture — static regression.
 * Run: php tools/p3-unified-financial-architecture-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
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

echo "=== P3 Unified Financial Architecture Regression ===\n\n";

$tripModel = (string) file_get_contents($root . '/app/Models/TripModel.php');
$acs = (string) file_get_contents($root . '/app/Helpers/AccountingCorrectionService.php');
$fts = (string) file_get_contents($root . '/app/Helpers/FinancialTransactionService.php');
$tps = (string) file_get_contents($root . '/app/Helpers/TripProfitService.php');
$tls = (string) file_get_contents($root . '/app/Helpers/TripLabourService.php');
$ledger = (string) file_get_contents($root . '/app/Helpers/LedgerService.php');
$diesel = (string) file_get_contents($root . '/app/Controllers/DieselController.php');
$expense = (string) file_get_contents($root . '/app/Controllers/ExpenseController.php');
$driver = (string) file_get_contents($root . '/app/Controllers/DriverController.php');
$labour = (string) file_get_contents($root . '/app/Controllers/LabourController.php');
$acct = (string) file_get_contents($root . '/app/Helpers/AccountingService.php');
$fleet = (string) file_get_contents($root . '/app/Helpers/FleetService.php');
$health = (string) file_get_contents($root . '/app/Helpers/SystemHealthService.php');
$recon = (string) file_get_contents($root . '/app/Helpers/ReconciliationService.php');
$payCtrl = (string) file_get_contents($root . '/app/Controllers/PaymentController.php');
$schema = (string) file_get_contents($root . '/app/Helpers/SchemaCompat.php');
$paySvc = (string) file_get_contents($root . '/app/Helpers/PaymentService.php');
$routes = (string) file_get_contents($root . '/config/routes.php');
$nav = (string) file_get_contents($root . '/app/Views/accounting/_nav.php');
$expForm = (string) file_get_contents($root . '/app/Views/expenses/form.php');
$dieselForm = (string) file_get_contents($root . '/app/Views/diesel/form.php');
$repairCtrl = (string) file_get_contents($root . '/app/Controllers/CustomerAccountingRepairController.php');
$piCtrl = (string) file_get_contents($root . '/app/Controllers/PaymentIntegrityController.php');

check('1. TripProfitService exists', is_file($root . '/app/Helpers/TripProfitService.php'));
check('2. FinancialTransactionService exists', is_file($root . '/app/Helpers/FinancialTransactionService.php'));
check('3. Linked expense in trip P&L', str_contains($tripModel, 'linked_expense'));
check('4. Canonical diesel overlay on create/update', str_contains($tripModel, 'TripProfitService::applyCanonicalCosts'));
check('5. Trip cancel unlinks diesel/expense', str_contains($tripModel, 'unlinkSourcesOnCancel'));
check('6. ACS reverse dispatches linked business txn', str_contains($acs, 'reverseLinkedBusinessTransaction'));
check('7. Linked kinds include diesel/expense/driver/labour', str_contains($fts, "'diesel'") && str_contains($fts, "'labour_payment'"));
check('8. unmarkRowsPaid exists', str_contains($tls, 'function unmarkRowsPaid'));
check('9. Labour reverse unmarks settlement', str_contains($fts, 'TripLabourService::unmarkRowsPaid'));
check('10. Diesel store rebuilds trip', str_contains($diesel, 'TripProfitService::rebuild'));
check('11. Expense store rebuilds trip', str_contains($expense, 'TripProfitService::rebuild'));
check('12. Expense delete uses unified reverse', str_contains($expense, "reverseLinkedBusinessTransaction('expense'"));
check('13. Company P&L excludes trip-linked expenses', str_contains($acct, 'unlinkedExpenseTotal'));
check('14. Vehicle costing skips trip-linked diesel purchases', str_contains($fleet, 'trip_id IS NULL OR trip_id = 0'));
check('15. Cash idempotency uses active filter', str_contains($ledger, 'cashBankActiveFilter(\'cash_book\')'));
check('16. Driver balance rebuild from ledger', str_contains($ledger, 'function rebuildDriverBalanceFromLedger'));
check('17. Labour balance rebuild from ledger', str_contains($ledger, 'function rebuildLabourBalanceFromLedger'));
check('18. Diesel duplicate POST guard', str_contains($diesel, 'INTERVAL 2 MINUTE'));
check('19. Driver duplicate POST guard', str_contains($driver, 'INTERVAL 2 MINUTE'));
check('20. Labour week double-pay blocked', str_contains($labour, 'is_paid = 1'));
check('21. Payment list uses activePaymentFilter', str_contains($payCtrl, 'activePaymentFilter'));
check('22. Invoice payment fetch uses status filter', str_contains($schema, 'activePaymentFilter(\'cp\')'));
check('23. Single advance gateway', substr_count($paySvc, 'function recordAdvance(') === 1);
check('24. Health diesel mismatch check', str_contains($health, 'diesel_trip_mismatch'));
check('25. Health labour settlement check', str_contains($health, 'labour_settlement_mismatch'));
check('26. Reconciliation operationalIntegrity', str_contains($recon, 'function operationalIntegrity'));
check('27. Customer repair GET route', str_contains($routes, "get('accounting/customer-repair'"));
check('28. Payment Integrity GET+POST', str_contains($routes, "get('accounting/payment-integrity'") && str_contains($routes, "post('accounting/payment-integrity/repair'"));
check('29. Repair POST only (no GET apply)', !preg_match("/get\\s*\\(\\s*'accounting\\/customer-repair\\/apply'/", $routes));
check('30. Integrity repair POST only', !preg_match("/get\\s*\\(\\s*'accounting\\/payment-integrity\\/repair'/", $routes));
check('31. CSRF on integrity repair', str_contains($piCtrl, 'validateCsrf()'));
check('32. Customer repair no auto-scan', str_contains($repairCtrl, "array_key_exists('customer_id'"));
check('33. Expense form cPanel hidden url', str_contains($expForm, "report_route_hidden_input('expenses/store')"));
check('34. Diesel form cPanel hidden url', str_contains($dieselForm, "report_route_hidden_input('diesel/store')"));
check('35. Expense form trip_id field', str_contains($expForm, 'name="trip_id"'));
check('36. Nav payment-integrity', str_contains($nav, 'payment-integrity'));
check('37. Recon tool exists', is_file($root . '/tools/full-financial-reconciliation.php'));
check('38. Repair tool requires confirm', str_contains((string) file_get_contents($root . '/tools/full-financial-repair.php'), '--confirm=YES'));
check('39. Architecture report exists', is_file($root . '/docs/UNIFIED_FINANCIAL_ARCHITECTURE_REPORT.md'));
check('41. Profit report uses unlinked expenses', str_contains((string) file_get_contents($root . '/app/Controllers/ReportController.php'), 'unlinkedExpenseTotal'));

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
