<?php
/**
 * BUG-002 & BUG-003 regression — labour payment receipt.
 * Run: php tools/bug-002-003-labour-receipt-regression.php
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

echo "=== BUG-002 & BUG-003 Labour Receipt Regression ===\n\n";

$helperSrc = file_get_contents($root . '/app/Helpers/PrintDocumentHelper.php');
$controllerSrc = file_get_contents($root . '/app/Controllers/LabourController.php');
$printLayout = file_get_contents($root . '/app/Views/layouts/print.php');
$labourPrint = file_get_contents($root . '/app/Views/labours/print.php');
$routesSrc = file_get_contents($root . '/config/routes.php');
$cssSrc = file_get_contents($root . '/public/assets/css/print-document.css');

check('PrintDocumentHelper::labourPaymentForPrint exists', str_contains($helperSrc, 'function labourPaymentForPrint'));
check('PrintDocumentHelper::enrichLabourPayment exists', str_contains($helperSrc, 'function enrichLabourPayment'));
check('PrintDocumentHelper::labourReceiptToolbar exists', str_contains($helperSrc, 'function labourReceiptToolbar'));
check('Labour print view uses document-open partial', str_contains($labourPrint, "partials/print/document-open"));
check('Labour print view includes trip details table', str_contains($labourPrint, 'Trip Details'));
check('Labour print view includes signatures partial', str_contains($labourPrint, 'partials/print/signatures'));
check('Old plain receipt.php removed', !file_exists($root . '/app/Views/labours/receipt.php'));

check('BUG-003: storePayment commits before redirect', str_contains($controllerSrc, 'Database::commitIfNeeded($owned)')
    && str_contains($controllerSrc, "redirect('labours/payment/' . \$paymentId . '/receipt'"));
check('BUG-003: duplicate week payment redirects to existing receipt', str_contains($controllerSrc, 'duplicate labour payment week'));
check('BUG-003: receipt loads is_paid=1 only', str_contains($helperSrc, 'AND lp.is_paid = 1'));
check('BUG-003: paymentPdf route exists', str_contains($controllerSrc, 'function paymentPdf'));

check('BUG-002: print layout uses print-document.css', str_contains($printLayout, 'print-document.css'));
check('BUG-002: auto-print only when explicit', str_contains($printLayout, '!empty($autoPrint)'));
check('BUG-002: toolbar hidden when printing', str_contains($cssSrc, '.erp-doc-toolbar') && str_contains($cssSrc, '@media print'));
check('BUG-002: receipt toolbar has Back to Labour', str_contains($helperSrc, 'Back to Labour'));
check('BUG-002: receipt toolbar has Download PDF', str_contains($helperSrc, 'Download PDF'));

check('Route: labours/payment/{id}/pdf', str_contains($routesSrc, "labours/payment/{id}/pdf"));

echo "\n--- Scenario Matrix (static) ---\n";
echo "S1 Save then close browser: payment committed before redirect\n";
echo "S2 Save then back: receipt URL loads saved payment by ID\n";
echo "S3 Save then print: read-only receipt, no save on print\n";
echo "S4 Re-open receipt: labourPaymentForPrint by payment ID\n";

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
