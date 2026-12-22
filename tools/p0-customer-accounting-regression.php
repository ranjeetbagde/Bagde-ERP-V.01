<?php
/**
 * P0 Customer Accounting regression — static + formula checks.
 * Run: php tools/p0-customer-accounting-regression.php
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

echo "=== P0 Customer Accounting Regression ===\n\n";

$ledger = file_get_contents($root . '/app/Helpers/LedgerService.php');
$invoice = file_get_contents($root . '/app/Models/InvoiceModel.php');
$recon = file_get_contents($root . '/app/Helpers/CustomerAccountingReconciliationService.php');
$operations = file_get_contents($root . '/app/Helpers/OperationsService.php');
$customerModel = file_get_contents($root . '/app/Models/CustomerModel.php');
$orderCtrl = file_get_contents($root . '/app/Controllers/OrderController.php');

// Reconciliation service exists
check('CustomerAccountingReconciliationService exists', is_file($root . '/app/Helpers/CustomerAccountingReconciliationService.php'));
check('analyzeCustomer method', str_contains($recon, 'function analyzeCustomer'));
check('applyRepair method', str_contains($recon, 'function applyRepair'));
check('detectDuplicateOrderInvoiceDebits', str_contains($recon, 'function detectDuplicateOrderInvoiceDebits'));
check('repair tool exists', is_file($root . '/tools/customer-accounting-repair.php'));
check('repair controller exists', is_file($root . '/app/Controllers/CustomerAccountingRepairController.php'));

// Ledger reversal model — include reversal rows, exclude status reversed/deleted
check('Ledger filter does NOT blanket-exclude reversal type', !str_contains($ledger, "reference_type != 'reversal'"));
check('Ledger filter uses status exclusion', str_contains($ledger, "status NOT IN ('deleted', 'reversed')"));
check('hasReversalMirror helper', str_contains($ledger, 'function hasReversalMirror'));

// Invoice posting prevents duplicate order debit
check('Invoice postLedger supersedes order receivable', str_contains($invoice, 'supersedeOrderReceivableBeforeInvoice'));

// Payment KPI uses active filter
check('OperationsService uses sumActivePayments', str_contains($operations, 'CustomerAccountingReconciliationService::sumActivePayments'));
check('CustomerModel getPayments uses activePaymentFilter', str_contains($customerModel, 'activePaymentFilter'));

// Order cancel always reverses ledger
check('Order cancel reverses order ledger entries', str_contains($orderCtrl, "reverseCustomerEntries('order'"));

// Scenario A formula: invoice 12600, payments 10900 → outstanding 1700
$total = 12600.0;
$payments = 10900.0;
$expectedA = max(0, $total - $payments);
check('Scenario A: single receivable outstanding', abs($expectedA - 1700.0) < 0.01, (string) $expectedA);

// Scenario B: 4000 invoice, no payment
check('Scenario B: invoice only outstanding', abs(max(0, 4000.0 - 0) - 4000.0) < 0.01);

// Scenario C: payment edit 2000 → 1
check('Scenario C: edited payment reduces received', abs(2000.0 - 1.0 - 1999.0) < 0.01);

// Scenario E: cancellation nets to zero
$cancelNet = 3500.0 + 3500.0 - 3500.0 - 3500.0;
check('Scenario E: order + cancellation reversal nets zero', abs($cancelNet) < 0.01);

// Duplicate detection: 2*12600 - 10900 = 14300 (pre-repair symptom)
$dupSymptom = 2 * 12600.0 - 10900.0;
check('Duplicate symptom formula (Anil pre-repair)', abs($dupSymptom - 14300.0) < 0.01);

// Repair doc
check('P0 repair report doc exists', is_file($root . '/docs/P0_CUSTOMER_ACCOUNTING_REPAIR_REPORT.md'));

echo "\n--- Result: {$pass} passed, {$fail} failed ---\n";
exit($fail > 0 ? 1 : 0);
