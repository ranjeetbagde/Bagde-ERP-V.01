<?php
/**
 * P3.1 Atomic correction rollback test — forces failure mid-edit and verifies full rollback.
 *
 * Usage:
 *   php tools/p3.1-atomic-correction-rollback-test.php
 *   php tools/p3.1-atomic-correction-rollback-test.php --abort=payment_update
 *   php tools/p3.1-atomic-correction-rollback-test.php --all
 *
 * Requires configured database with at least one active customer payment linked to customer_ledger.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
define('STORAGE_PATH', $root . '/storage');

$argvLocal = $argv ?? [];
$runAll = in_array('--all', $argvLocal, true);
$abortArg = null;
foreach ($argvLocal as $arg) {
    if (str_starts_with($arg, '--abort=')) {
        $abortArg = substr($arg, 8);
    }
}

$allPoints = ['payment_update', 'audit_log', 'rebuild', 'cash_rebuild', 'bank_rebuild'];

if ($runAll) {
    $failed = 0;
    foreach ($allPoints as $point) {
        $cmd = PHP_BINARY . ' ' . escapeshellarg(__FILE__) . ' --abort=' . escapeshellarg($point);
        passthru($cmd, $code);
        if ($code !== 0) {
            $failed++;
        }
        echo "\n";
    }
    exit($failed > 0 ? 1 : 0);
}

if ($abortArg === null) {
    $abortArg = 'payment_update';
}

if (!in_array($abortArg, $allPoints, true)) {
    fwrite(STDERR, "Invalid --abort value. Use: " . implode(', ', $allPoints) . "\n");
    exit(2);
}

define('ACS_TEST_ABORT_AFTER', $abortArg);

if (!file_exists(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "SKIP: config/config.php not found.\n");
    exit(0);
}

require CONFIG_PATH . '/config.php';
require APP_PATH . '/Helpers/functions.php';

spl_autoload_register(static function (string $class): void {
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

function assertSame(string $label, mixed $expected, mixed $actual): void
{
    global $pass, $fail;
    if ($expected === $actual || (is_float($expected) && is_numeric($actual) && abs((float) $expected - (float) $actual) <= 0.02)) {
        echo "[PASS] {$label}\n";
        $pass++;
    } else {
        echo "[FAIL] {$label} — expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
        $fail++;
    }
}

echo "=== P3.1 Atomic Correction Rollback Test (abort={$abortArg}) ===\n\n";

if (FinancialLockService::isLocked()) {
    echo "SKIP: Financial period is locked.\n";
    exit(0);
}

$payment = Database::fetchOne(
    "SELECT cp.id, cp.amount, cp.payment_mode, cp.status, cp.customer_id
     FROM customer_payments cp
     INNER JOIN customer_ledger cl ON cl.reference_type = 'payment' AND cl.reference_id = cp.id
     WHERE cp.deleted_at IS NULL
     AND (cp.status IS NULL OR cp.status = 'active')
     AND cp.amount > 500
     ORDER BY cp.id DESC
     LIMIT 1"
);

if (!$payment) {
    echo "SKIP: No suitable active customer payment found.\n";
    exit(0);
}

$paymentId = (int) $payment['id'];
$ledger = Database::fetchOne(
    "SELECT id, debit, credit, description, transaction_date, status
     FROM customer_ledger WHERE reference_type = 'payment' AND reference_id = ?
     ORDER BY id DESC LIMIT 1",
    [$paymentId]
);

if (!$ledger) {
    echo "SKIP: No customer_ledger row for payment #{$paymentId}.\n";
    exit(0);
}

$ledgerId = (int) $ledger['id'];
$originalAmount = round((float) $payment['amount'], 2);
$newAmount = max(100.0, round($originalAmount / 2, 2));
if (abs($newAmount - $originalAmount) < 0.01) {
    $newAmount = round($originalAmount - 100, 2);
}

function snapshot(int $paymentId, int $ledgerId): array
{
    $pay = Database::fetchOne('SELECT amount, status FROM customer_payments WHERE id = ?', [$paymentId]);
    $led = Database::fetchOne('SELECT debit, credit, status FROM customer_ledger WHERE id = ?', [$ledgerId]);
    $cash = Database::fetchOne(
        "SELECT receipt, payment, status FROM cash_book
         WHERE reference_type = 'payment' AND reference_id = ? ORDER BY id DESC LIMIT 1",
        [$paymentId]
    );
    $bank = Database::fetchOne(
        "SELECT deposit, withdrawal, status FROM bank_book
         WHERE reference_type = 'payment' AND reference_id = ? ORDER BY id DESC LIMIT 1",
        [$paymentId]
    );

    return [
        'payment_amount' => round((float) ($pay['amount'] ?? 0), 2),
        'payment_status' => (string) ($pay['status'] ?? 'active'),
        'ledger_debit'   => round((float) ($led['debit'] ?? 0), 2),
        'ledger_credit'  => round((float) ($led['credit'] ?? 0), 2),
        'ledger_status'  => (string) ($led['status'] ?? 'active'),
        'cash_receipt'   => round((float) ($cash['receipt'] ?? 0), 2),
        'cash_status'    => (string) ($cash['status'] ?? ''),
        'bank_deposit'   => round((float) ($bank['deposit'] ?? 0), 2),
        'bank_status'    => (string) ($bank['status'] ?? ''),
    ];
}

$before = snapshot($paymentId, $ledgerId);
echo "Payment #{$paymentId}, ledger #{$ledgerId}, ₹{$originalAmount} → test edit ₹{$newAmount}\n\n";

$credit = (float) ($ledger['credit'] ?? 0);
$debit = (float) ($ledger['debit'] ?? 0);
$isCredit = $credit >= $debit;
$input = [
    'transaction_date' => (string) ($ledger['transaction_date'] ?? date('Y-m-d')),
    'description'      => (string) ($ledger['description'] ?? 'Rollback test'),
    'debit'            => $isCredit ? 0 : $newAmount,
    'credit'           => $isCredit ? $newAmount : 0,
];

try {
    AccountingCorrectionService::editEntry('customer', $ledgerId, $input, 'P3.1 rollback test abort=' . $abortArg);
    echo "[FAIL] Expected ACS_TEST_ABORT exception\n";
    $fail++;
} catch (Throwable $e) {
    if (!str_contains($e->getMessage(), 'ACS_TEST_ABORT')) {
        echo "[FAIL] Unexpected exception: " . $e->getMessage() . "\n";
        $fail++;
    } else {
        echo "[INFO] Caught expected abort\n";
    }
}

$after = snapshot($paymentId, $ledgerId);
foreach ($before as $key => $val) {
    assertSame("{$key} unchanged after rollback", $val, $after[$key] ?? null);
}

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
