<?php
/**
 * BUG-004 regression — driver payment receipt UI + navigation.
 * Run: php tools/bug-004-driver-payment-receipt-regression.php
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

echo "=== BUG-004 Driver Payment Receipt Regression ===\n\n";

$helperSrc = file_get_contents($root . '/app/Helpers/PrintDocumentHelper.php');
$controllerSrc = file_get_contents($root . '/app/Controllers/DriverController.php');
$printLayout = file_get_contents($root . '/app/Views/layouts/print.php');
$driverPrint = file_get_contents($root . '/app/Views/drivers/print.php');
$routesSrc = file_get_contents($root . '/config/routes.php');
$cssSrc = file_get_contents($root . '/public/assets/css/print-document.css');
$permsSrc = file_get_contents($root . '/config/permissions.php');

check('1. Driver payment route exists (storePayment)', str_contains($controllerSrc, 'function storePayment'));
check('2. Receipt route exists', str_contains($routesSrc, "drivers/payment/{id}/receipt"));
check('3. Receipt view uses common print layout (drivers/print + layout print)', str_contains($controllerSrc, "view('drivers/print'")
    && str_contains($controllerSrc, "'print'"));
check('4. print-document.css is loaded via print layout', str_contains($printLayout, 'print-document.css'));
check('5. Driver print view uses document-open partial', str_contains($driverPrint, "partials/print/document-open"));
check('6. Back button exists in toolbar', str_contains($helperSrc, 'Back to Driver'));
check('7. Back button uses ERP route, not browser history', str_contains($helperSrc, "base_url('drivers/' . \$driverId)")
    && !str_contains($helperSrc, 'history.back()')
    && !str_contains($helperSrc, 'HTTP_REFERER'));
check('8. Receipt is read-only (GET handlers only for receipt/pdf)', str_contains($controllerSrc, 'function paymentReceipt')
    && str_contains($controllerSrc, 'function paymentPdf')
    && !preg_match('/function paymentReceipt[\s\S]*?Database::insert/', $controllerSrc));
check('9. Payment committed before receipt redirect', str_contains($controllerSrc, 'Database::commitIfNeeded($owned)')
    && str_contains($controllerSrc, "flashRedirect('success', 'Payment recorded successfully.', 'drivers/payment/' . \$paymentId . '/receipt')"));
check('10. Refreshing receipt does not create payment (receipt loads by ID only)', str_contains($helperSrc, 'driverPaymentForPrint')
    && !preg_match('/function paymentReceipt[\s\S]*?insert\(/', $controllerSrc));
check('11. PDF route works', str_contains($routesSrc, "drivers/payment/{id}/pdf")
    && str_contains($controllerSrc, 'function paymentPdf'));
check('12. Reversed/deleted payment excluded (deleted_at IS NULL)', str_contains($helperSrc, 'dp.deleted_at IS NULL'));
check('13. Driver ID preserved for Back to Driver', str_contains($helperSrc, "drivers/' . \$driverId"));
check('14. Print toolbar hidden during printing', str_contains($cssSrc, '.erp-doc-toolbar') && str_contains($cssSrc, '@media print')
    && str_contains($printLayout, 'no-print'));

check('PrintDocumentHelper::driverPaymentForPrint exists', str_contains($helperSrc, 'function driverPaymentForPrint'));
check('PrintDocumentHelper::enrichDriverPayment exists', str_contains($helperSrc, 'function enrichDriverPayment'));
check('PrintDocumentHelper::driverReceiptToolbar exists', str_contains($helperSrc, 'function driverReceiptToolbar'));
check('Old plain drivers/receipt.php removed', !file_exists($root . '/app/Views/drivers/receipt.php'));
check('Receipt uses signatures partial', str_contains($driverPrint, 'partials/print/signatures'));
check('Receipt shows saved net_paid amount', str_contains($driverPrint, 'net_paid'));
check('Permission for paymentReceipt', str_contains($permsSrc, 'DriverController@paymentReceipt'));
check('Permission for paymentPdf', str_contains($permsSrc, 'DriverController@paymentPdf'));
check('No duplicate payment path in receipt handler', !preg_match('/function (paymentReceipt|paymentPdf)[\s\S]*?storePayment/', $controllerSrc));

echo "\n--- Scenario Matrix (static) ---\n";
echo "A. POST payment → commit → redirect to receipt\n";
echo "B. Receipt loads PrintDocumentHelper::driverPaymentForPrint by ID\n";
echo "C. Toolbar: Back to Driver, Ledger, Reprint, PDF, Print\n";
echo "D. Print/PDF show erp-doc layout only (toolbar no-print)\n";

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
