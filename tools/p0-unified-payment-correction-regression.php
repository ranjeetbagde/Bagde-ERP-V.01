<?php
/**
 * P0-2 Unified Payment Correction regression — static checks.
 * Run: php tools/p0-unified-payment-correction-regression.php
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

echo "=== P0-2 Unified Payment Correction Regression ===\n\n";

$correction = file_get_contents($root . '/app/Helpers/AccountingCorrectionService.php');
$payment = file_get_contents($root . '/app/Helpers/PaymentService.php');
$rebuild = file_get_contents($root . '/app/Helpers/AccountingRebuildService.php');
$integrity = file_get_contents($root . '/app/Helpers/PaymentCorrectionIntegrityService.php');
$schema = file_get_contents($root . '/app/Helpers/SchemaCompat.php');

// Unified reversal
check('A1. reversePaymentTransaction exists', str_contains($correction, 'function reversePaymentTransaction'));
check('A2. reverseEntry delegates to payment transaction', str_contains($correction, 'resolvePaymentIdFromLedgerEntry')
    && str_contains($correction, 'reversePaymentTransaction'));
check('A3. Idempotent: Payment already reversed', str_contains($correction, 'Payment already reversed'));
check('A4. Atomic transaction wrapper', str_contains($correction, 'beginTransactionIfNeeded') && str_contains($correction, 'rollbackIfNeeded'));
check('A5. Marks customer_payments reversed', str_contains($correction, 'markPaymentReversed'));
check('A6. Rebuilds cash AND bank after payment reversal', (bool) preg_match('/reversePaymentTransaction[\s\S]*?rebuildCashBookBalances[\s\S]*?rebuildBankBookBalances/s', $correction));
check('A7. completePartialPaymentReversal for historical repair', str_contains($correction, 'function completePartialPaymentReversal'));

// Payment transaction resolution
check('B1. resolvePaymentIdFromLedgerEntry', str_contains($payment, 'function resolvePaymentIdFromLedgerEntry'));
check('B2. resolvePaymentTransaction', str_contains($payment, 'function resolvePaymentTransaction'));
check('B3. isPaymentReversed', str_contains($payment, 'function isPaymentReversed'));
check('B4. syncPaymentTransactionAmounts', str_contains($payment, 'function syncPaymentTransactionAmounts'));
check('B5. syncOrderPaymentAmount on edit', str_contains($payment, 'syncOrderPaymentAmount'));

// Unified edit
check('C1. editPaymentTransaction exists', str_contains($correction, 'function editPaymentTransaction'));
check('C2. editEntry routes payment edits to unified sync', str_contains($correction, 'editPaymentTransaction'));

// Cash vs bank mode
check('D1. Cash mode reverses cash only in unified flow', (bool) preg_match("/mode === 'cash'[\s\S]*?cash_book/s", $correction));
check('D2. Non-cash reverses bank in unified flow', (bool) preg_match("/} else {[\s\S]*?bank_book/s", $correction));

// Rebuild
check('E1. Rebuild rebuilds cash+bank for payment corrections', str_contains($rebuild, 'resolvePaymentIdFromLedgerEntry')
    && str_contains($rebuild, 'rebuildCashBookBalances'));

// Dashboard active filter (from P0 audit)
check('F1. Dashboard KPI uses activePaymentFilter', str_contains($schema, 'activePaymentFilter')
    && (bool) preg_match('/sumPaymentsByTypeForRange[\s\S]*?activePaymentFilter/s', $schema));

// Integrity tools
check('G1. PaymentCorrectionIntegrityService exists', is_file($root . '/app/Helpers/PaymentCorrectionIntegrityService.php'));
check('G2. Integrity audit tool exists', is_file($root . '/tools/payment-correction-integrity-audit.php'));
check('G3. Repair tool exists (dry-run/apply)', is_file($root . '/tools/payment-correction-repair.php'));
check('G4. Audit detects reversed+active cash', str_contains($integrity, 'reversed_payment_active_cash'));

// No double accounting engine
check('H1. Single reverseSingleLedgerEntry helper', str_contains($correction, 'reverseSingleLedgerEntry'));
check('H2. Uses existing LedgerService mirrors', str_contains($correction, "reference_type = 'reversal'") || str_contains($correction, "'reversal'"));

echo "\n--- Scenario Matrix (static) ---\n";
echo "Cash advance reversal → payment + ledger + cash + order sync\n";
echo "Bank payment reversal → payment + ledger + bank (not cash)\n";
echo "Reverse twice → Payment already reversed\n";
echo "Edit ₹2000→₹1000 → syncPaymentTransactionAmounts all linked rows\n";

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
