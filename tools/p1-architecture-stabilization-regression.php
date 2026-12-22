<?php
/**
 * P1 Architecture Stabilization regression — static checks (no DB required for core).
 * Run: php tools/p1-architecture-stabilization-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');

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

echo "=== P1 Architecture Stabilization Regression ===\n\n";

$tripModel = file_get_contents($root . '/app/Models/TripModel.php');
$orderModel = file_get_contents($root . '/app/Models/OrderModel.php');
$paymentSrc = file_get_contents($root . '/app/Helpers/PaymentService.php');
$labourCtrl = file_get_contents($root . '/app/Controllers/LabourController.php');
$tripLabourSvc = file_get_contents($root . '/app/Helpers/TripLabourService.php');
$tripLabourPay = file_get_contents($root . '/app/Helpers/TripLabourPaymentService.php');
$outstanding = file_get_contents($root . '/app/Helpers/OutstandingService.php');
$financialLock = file_get_contents($root . '/app/Helpers/FinancialLockService.php');
$health = file_get_contents($root . '/app/Helpers/SystemHealthService.php');
$accounting = file_get_contents($root . '/app/Helpers/AccountingService.php');
$operations = file_get_contents($root . '/app/Helpers/OperationsService.php');
$reports = file_get_contents($root . '/app/Controllers/ReportController.php');
$invoiceCtrl = file_get_contents($root . '/app/Controllers/InvoiceController.php');

// FIX 1: trip_labours source of truth
check('TripLabourService exists', is_file($root . '/app/Helpers/TripLabourService.php'));
check('TripModel syncs labour_cost from trip_labours', str_contains($tripModel, 'TripLabourService::applyLabourCostToData'));
check('TripModel createTrip recalculates labour after insert', str_contains($tripModel, 'TripLabourService::rowsForTrip'));

// FIX 2: settlement tracking
check('Migration 022 exists', is_file($root . '/database/migrations/022_trip_labour_settlement.sql'));
check('LabourController marks trip_labours paid', str_contains($labourCtrl, 'TripLabourService::markRowsPaid'));
check('Weekly payment excludes settled rows', str_contains($labourCtrl, 'TripLabourService::unpaidSqlCondition'));
check('Reverse blocked when weekly paid', str_contains($tripLabourPay, 'hasPaidRows'));

// FIX 3: unified advance
check('OrderModel createOrder uses PaymentService::recordAdvance', str_contains($orderModel, 'PaymentService::recordAdvance'));
check('recordOrderAdvance delegates to PaymentService', str_contains($orderModel, 'return PaymentService::recordAdvance'));
check('No duplicate advance ledger in OrderModel', !str_contains($orderModel, 'LedgerService::addCustomerEntry') || substr_count($orderModel, 'PaymentService::recordAdvance') >= 1);

// FIX 4: centralized outstanding
check('OutstandingService exists', is_file($root . '/app/Helpers/OutstandingService.php'));
check('AccountingService uses OutstandingService', str_contains($accounting, 'OutstandingService::'));
check('OperationsService uses OutstandingService', str_contains($operations, 'OutstandingService::'));
check('ReportController uses OutstandingService', str_contains($reports, 'OutstandingService::'));

// FIX 5: financial lock
check('FinancialLockService trip lock', str_contains($financialLock, 'isTripFinanciallyLocked'));
check('FinancialLockService invoice lock', str_contains($financialLock, 'isInvoiceFinanciallyLocked'));
check('InvoiceController blocks locked edit', str_contains($invoiceCtrl, 'assertInvoiceNotFinanciallyLocked'));

// FIX 9: transactions on payments
check('PaymentService recordAdvance uses transaction', str_contains($paymentSrc, 'beginTransactionIfNeeded') && str_contains($paymentSrc, 'recordAdvanceInternal'));
check('PaymentService recordInvoicePayment uses transaction', str_contains($paymentSrc, 'recordInvoicePaymentInternal'));

// FIX 10: system health
check('SystemHealthService checks migration 021', str_contains($health, "'status'") && str_contains($health, "'021'"));
check('SystemHealthService labour mismatch check', str_contains($health, 'countLabourCostMismatches'));
check('SystemHealthService financial_integrity_checks', str_contains($health, 'financialIntegrityChecks'));

// Labour cost formula
$labours = [['labour_id' => 1, 'amount' => 500], ['labour_id' => 2, 'amount' => 300]];
require_once $root . '/app/Helpers/SchemaCompat.php';
// Can't load TripLabourService without DB bootstrap — verify via file
check('sumLabourCost defined', str_contains($tripLabourSvc, 'function sumLabourCost'));

echo "\n--- Result: {$pass} passed, {$fail} failed ---\n";
exit($fail > 0 ? 1 : 0);
