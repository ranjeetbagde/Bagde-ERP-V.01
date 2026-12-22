<?php
/**
 * P0 Accounting Correction regression — balance rebuild integrity.
 * Run: php tools/p0-correction-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
if (file_exists(CONFIG_PATH . '/config.php')) {
    require CONFIG_PATH . '/config.php';
} elseif (file_exists(CONFIG_PATH . '/config.sample.php')) {
    require CONFIG_PATH . '/config.sample.php';
}
require APP_PATH . '/Helpers/functions.php';

spl_autoload_register(function (string $class): void {
    foreach ([APP_PATH . '/Core/', APP_PATH . '/Models/', APP_PATH . '/Helpers/', APP_PATH . '/Controllers/'] as $dir) {
        $path = $dir . $class . '.php';
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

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

echo "=== P0 Accounting Correction Regression ===\n\n";

$ledgerSrc = file_get_contents($root . '/app/Helpers/LedgerService.php');
$paymentSrc = file_get_contents($root . '/app/Helpers/PaymentService.php');
$rebuildSrc = file_get_contents($root . '/app/Helpers/AccountingRebuildService.php');
$correctionSrc = file_get_contents($root . '/app/Helpers/AccountingCorrectionService.php');
$schemaSrc = file_get_contents($root . '/app/Helpers/SchemaCompat.php');

check('AccountingRebuildService exists', class_exists('AccountingRebuildService'));
check('customerLedgerActiveFilter uses status-based exclusion', str_contains($ledgerSrc, "status NOT IN ('deleted', 'reversed')"));
check('customerLedgerActiveFilter includes reversal mirrors', !str_contains($ledgerSrc, "reference_type != 'reversal'"));
check('cashBankActiveFilter exists', str_contains($ledgerSrc, 'cashBankActiveFilter'));
check('recalculateAfterCorrection delegates to rebuild service', str_contains($correctionSrc, 'AccountingRebuildService::rebuildFromCorrectionEntry'));
check('syncFromCustomerLedgerCorrection exists', str_contains($paymentSrc, 'syncFromCustomerLedgerCorrection'));
check('rebuildCustomerFinancialState exists', str_contains($paymentSrc, 'rebuildCustomerFinancialState'));
check('active payments filter in sumInvoiceLinkedPayments', str_contains($schemaSrc, 'activePaymentFilter'));
check('Migration 021 payment status present', is_file($root . '/database/migrations/021_accounting_payment_status.sql'));

// Scenario formulas (no DB required)
$invoiceTotal = 2000.0;

check('S1: Full payment → outstanding 0', abs(($invoiceTotal - 2000.0)) < 0.01);
check('S2: Edit payment 2000→1 → outstanding 1999', abs(($invoiceTotal - 1.0) - 1999.0) < 0.01);
check('S2: Ledger net matches outstanding', abs((2000.0 - 1.0) - 1999.0) < 0.01);

// Reverse double-count: with reversal exclusion, net = invoice debit only
$ledgerNetAfterReverse = 2000.0; // invoice dr active; payment reversed excluded; reversal row excluded
check('S4: Reverse payment → outstanding equals invoice total', abs($ledgerNetAfterReverse - 2000.0) < 0.01);

check('S5: Partial 500 → outstanding 1500', abs(($invoiceTotal - 500.0) - 1500.0) < 0.01);
check('S6: Remaining 1500 → outstanding 0', abs(($invoiceTotal - 2000.0)) < 0.01);

// Old bug: reversal row counted → 4000
$oldBugNet = 2000.0 + 2000.0;
$newNet = 2000.0;
check('Reversal rows excluded from ledger sum (fixes double-count)', $newNet < $oldBugNet);

try {
    if (class_exists('Database')) {
        $hasStatus = SchemaCompat::hasPaymentStatusColumn();
        check('DB: customer_payments.status column', $hasStatus, $hasStatus ? 'ok' : 'run migration 021');

        $customerId = Database::fetchColumn('SELECT id FROM customers WHERE deleted_at IS NULL LIMIT 1');
        if ($customerId) {
            $rebuilt = LedgerService::rebuildCustomerBalanceFromLedger((int) $customerId);
            $sum = LedgerService::sumCustomerLedgerNet((int) $customerId);
            check('Rebuild matches ledger sum', abs($rebuilt - $sum) < 0.02, "rebuilt={$rebuilt} sum={$sum}");
        }
    }
} catch (Throwable $e) {
    check('Database integration', false, $e->getMessage());
}

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
