<?php
/**
 * P2 Code Cleanup regression — static verification.
 * Run: php tools/p2-cleanup-regression.php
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

echo "=== P2 Code Cleanup Regression ===\n\n";

$invoiceModel = file_get_contents($root . '/app/Models/InvoiceModel.php');
$orderModel = file_get_contents($root . '/app/Models/OrderModel.php');
$rebuild = file_get_contents($root . '/app/Helpers/AccountingRebuildService.php');
$routes = file_get_contents($root . '/config/routes.php');
$permissions = file_get_contents($root . '/config/permissions.php');
$challan = file_get_contents($root . '/app/Controllers/ChallanController.php');
$ui = file_get_contents($root . '/app/Helpers/Ui.php');
$tripCtrl = file_get_contents($root . '/app/Controllers/TripController.php');
$tripLabourPay = file_get_contents($root . '/app/Helpers/TripLabourPaymentService.php');
$customerModel = file_get_contents($root . '/app/Models/CustomerModel.php');
$payment = file_get_contents($root . '/app/Helpers/PaymentService.php');
$ops = file_get_contents($root . '/app/Helpers/OperationsService.php');
$acct = file_get_contents($root . '/app/Helpers/AccountingService.php');
$recon = file_get_contents($root . '/app/Helpers/ReconciliationService.php');
$index = file_get_contents($root . '/index.php');

// Dead code removed
check('InvoiceModel::getUninvoicedTrips removed', !str_contains($invoiceModel, 'getUninvoicedTrips'));
check('OrderModel::updateAfterTrip removed', !str_contains($orderModel, 'updateAfterTrip'));
check('InvoiceModel::applyPayment removed', !str_contains($invoiceModel, 'applyPayment'));
check('AccountingRebuildService::collectOrderIds removed', !str_contains($rebuild, 'collectOrderIds'));
check('ChallanController::store removed', !preg_match('/function store\s*\(/', $challan));
check('Route challans/store removed', !str_contains($routes, 'challans/store'));
check('Permission ChallanController@store removed', !str_contains($permissions, 'ChallanController@store'));

// Unused views removed
check('components/button.php removed', !is_file($root . '/app/Views/components/button.php'));
check('components/modal.php removed', !is_file($root . '/app/Views/components/modal.php'));
check('components/alert.php removed', !is_file($root . '/app/Views/components/alert.php'));
check('components/form_card.php removed', !is_file($root . '/app/Views/components/form_card.php'));

// Ui cleanup
check('Ui.php only render + rowActions', !str_contains($ui, 'function kpi') && str_contains($ui, 'rowActions'));

// BalanceService
check('BalanceService exists', is_file($root . '/app/Helpers/BalanceService.php'));
check('OperationsService uses BalanceService', str_contains($ops, 'BalanceService::'));
check('AccountingService uses BalanceService', str_contains($acct, 'BalanceService::'));

// Outstanding dedupe
check('ReconciliationService uses OutstandingService', str_contains($recon, 'OutstandingService::invoiceOutstandingTotal'));

// N+1 fix
check('TripController batch labour validation', str_contains($tripCtrl, 'resolveActiveLabourIds'));
check('TripLabourPaymentService batch labour validation', str_contains($tripLabourPay, 'resolveActiveLabourIds'));

// Transactions
check('CustomerModel createCustomer transaction', str_contains($customerModel, 'beginTransactionIfNeeded'));
check('OrderModel increaseQuantity transaction', str_contains($orderModel, 'increaseQuantity') && substr_count($orderModel, 'beginTransactionIfNeeded') >= 2);
check('PaymentService rebuildCustomerFinancialState transaction', str_contains($payment, 'rebuildCustomerFinancialState') && str_contains($payment, 'rollbackIfNeeded'));

// Performance: no forced debug trace
check('index.php does not force debug_trace', !str_contains($index, "\$_GET['debug_trace'] = '1'"));

// Migration
check('Migration 023 indexes exists', is_file($root . '/database/migrations/023_performance_indexes.sql'));

echo "\n--- Result: {$pass} passed, {$fail} failed ---\n";
exit($fail > 0 ? 1 : 0);
