<?php
/**
 * Payment Correction Repair — uses unified reversal for desynced payment transactions.
 *
 * php tools/payment-correction-repair.php --dry-run
 * php tools/payment-correction-repair.php --apply --confirm=YES
 *
 * NEVER auto-runs --apply. Requires explicit --confirm=YES.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');

$dryRun = in_array('--dry-run', $argv ?? [], true);
$apply = in_array('--apply', $argv ?? [], true);
$confirm = false;
foreach ($argv ?? [] as $arg) {
    if ($arg === '--confirm=YES') {
        $confirm = true;
    }
}

if (!$dryRun && !$apply) {
    fwrite(STDERR, "Usage: --dry-run OR --apply --confirm=YES\n");
    exit(2);
}

if ($apply && !$confirm) {
    fwrite(STDERR, "ERROR: --apply requires --confirm=YES\n");
    exit(2);
}

if (!file_exists(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "ERROR: config/config.php not found.\n");
    exit(2);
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

echo "=== Payment Correction Repair ===\n";
echo 'Mode: ' . ($dryRun ? 'DRY RUN' : 'APPLY') . "\n\n";

$issues = PaymentCorrectionIntegrityService::auditAll();
$repairable = array_filter($issues, static fn(array $i): bool => in_array($i['code'] ?? '', [
    'reversed_payment_active_ledger',
    'reversed_payment_active_cash',
    'reversed_payment_active_bank',
    'payment_status_not_reversed',
], true));

if ($repairable === []) {
    echo "No repairable payment correction issues found.\n";
    exit(0);
}

$paymentIds = [];
foreach ($issues as $issue) {
    if (!isset($issue['payment_no'])) {
        continue;
    }
    $pid = Database::fetchColumn(
        'SELECT id FROM customer_payments WHERE payment_no = ? AND deleted_at IS NULL LIMIT 1',
        [$issue['payment_no']]
    );
    if ($pid) {
        $paymentIds[(int) $pid] = $issue['payment_no'];
    }
}

echo 'Repairable payments: ' . count($paymentIds) . "\n";

foreach ($paymentIds as $paymentId => $paymentNo) {
    $txn = PaymentService::resolvePaymentTransaction($paymentId);
    $status = $txn['payment']['status'] ?? 'active';
    echo "\nPayment {$paymentNo} (ID {$paymentId}) status={$status}\n";

    if ($dryRun) {
        echo "  [DRY-RUN] Would run AccountingCorrectionService::reversePaymentTransaction()\n";
        if ($status === 'reversed') {
            echo "  [DRY-RUN] Payment already reversed — would sync remaining active ledger/cash/bank rows\n";
            echo "  [DRY-RUN] Manual review required for partially reversed historical data\n";
        }
        continue;
    }

    try {
        AccountingCorrectionService::completePartialPaymentReversal(
            $paymentId,
            'Automated repair: complete partial payment reversal (P0-2)'
        );
        echo "  [APPLIED] Partial reversal completion finished\n";
    } catch (Throwable $e) {
        echo "  [FAIL] " . $e->getMessage() . "\n";
    }
}

echo "\nDone.\n";
