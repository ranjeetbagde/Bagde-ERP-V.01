<?php
/**
 * P0 Deep Accounting Workflow regression.
 * Run: php tools/p0-deep-accounting-workflow-regression.php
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

echo "=== P0 Deep Accounting Workflow Regression ===\n\n";

$paymentSvc = file_get_contents($root . '/app/Helpers/PaymentService.php');
$orderModel = file_get_contents($root . '/app/Models/OrderModel.php');
$schema = file_get_contents($root . '/app/Helpers/SchemaCompat.php');
$operations = file_get_contents($root . '/app/Helpers/OperationsService.php');
$dashboard = file_get_contents($root . '/app/Controllers/DashboardController.php');
$report = file_get_contents($root . '/app/Controllers/ReportController.php');
$recon = file_get_contents($root . '/app/Helpers/ReconciliationService.php');
$correction = file_get_contents($root . '/app/Helpers/AccountingCorrectionService.php');
$rebuild = file_get_contents($root . '/app/Helpers/AccountingRebuildService.php');

// 1. Canonical advance gateway
check('1. Single customer_payments INSERT gateway (PaymentService)', substr_count($paymentSvc, "Database::insert('customer_payments'") === 2);
check('2. Order create uses PaymentService::recordAdvance once', substr_count($orderModel, 'PaymentService::recordAdvance') >= 1);
check('3. No duplicate recordOrderAdvance callers', !preg_match('/recordOrderAdvance\s*\(/', file_get_contents($root . '/app/Controllers/OrderController.php')));

// 4-8. Advance atomicity
check('4. recordAdvance uses transaction wrapper', str_contains($paymentSvc, 'beginTransactionIfNeeded') && str_contains($paymentSvc, 'recordAdvanceInternal'));
check('5. Order create wrapped in transaction', str_contains($orderModel, 'beginTransactionIfNeeded'));
check('6. Advance creates order_payment link', str_contains($paymentSvc, "Database::insert('order_payments'"));
check('7. Advance posts cash/bank via postPaymentReceipt', str_contains($paymentSvc, 'postPaymentReceipt'));
check('8. Idempotency guard exists', str_contains($paymentSvc, 'assertNoRecentDuplicateAdvance'));

// 9-11. Dashboard KPI active filter
check('9. sumPaymentsByTypeForRange uses activePaymentFilter', str_contains($schema, 'activePaymentFilter') && preg_match('/sumPaymentsByTypeForRange[\s\S]*?activePaymentFilter/', $schema));
check('10. todayAdvanceReceived uses SchemaCompat typed sum', str_contains($operations, "sumPaymentsByTypeForDate('advance'"));
check('11. todayPaymentsReceived uses sumActivePaymentsForDate', str_contains($operations, 'sumActivePaymentsForDate'));

// 12-14. Reversal propagation
check('12. AccountingCorrectionService reverseEntry exists', str_contains($correction, 'function reverseEntry'));
check('13. Rebuild syncs customer_payments status', str_contains($paymentSvc, 'syncFromCustomerLedgerCorrection'));
check('14. AccountingRebuildService rebuildFromCorrectionEntry', str_contains($rebuild, 'function rebuildFromCorrectionEntry'));

// 15-17. Reports / dashboard alignment
check('15. Dashboard stats uses sumActivePaymentsForDate', str_contains($dashboard, 'sumActivePaymentsForDate'));
check('16. ReportController uses sumActivePaymentsForRange', str_contains($report, 'sumActivePaymentsForRange'));
check('17. ReconciliationService duplicate order advance detection', str_contains($recon, 'findDuplicateOrderAdvances'));

// 18-20. Correction / rebuild
check('18. Payment sync sets status reversed', str_contains($paymentSvc, "'reversed'"));
check('19. Order advance total uses active filter', (bool) preg_match('/sumOrderAdvanceTotal[\s\S]*?activePaymentFilter/', $schema));
check('20. Forensic audit tool exists', is_file($root . '/tools/advance-accounting-forensic-audit.php'));

// 21-23. No JOIN multiplication in dashboard KPIs
check('21. Dashboard advance KPI is single-table SUM', str_contains($operations, "sumPaymentsByTypeForDate('advance'")
    && !str_contains($operations, 'JOIN customer_payments'));
check('22. SchemaCompat sumActivePayments no JOIN', str_contains($schema, 'sumActivePaymentsForRange')
    && str_contains($schema, 'FROM customer_payments')
    && !str_contains(substr($schema, (int) strpos($schema, 'function sumActivePaymentsForRange'), 600), 'JOIN'));
check('23. Audit doc exists', is_file($root . '/docs/P0_DEEP_ACCOUNTING_WORKFLOW_AUDIT.md'));

// Scenario matrix (static)
echo "\n--- Scenario Matrix (static) ---\n";
echo "S1  New customer + order + ₹4000 advance → single recordAdvanceInternal call\n";
echo "S2  One customer_payment, one order_payment, one cash_book row expected\n";
echo "S3  Reverse one duplicate → status=reversed → excluded from dashboard KPI\n";
echo "S4  Dashboard Advance Received = sum active advances for today only\n";
echo "S5  Double-submit within 2 min → assertNoRecentDuplicateAdvance blocks\n";
echo "S6  ₹4000 today + ₹4000 tomorrow → both allowed (different dates)\n";

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
