<?php
/**
 * Customer accounting repair — dry-run by default (READ ONLY).
 *
 *   php tools/customer-accounting-repair.php --dry-run
 *   php tools/customer-accounting-repair.php --customer-id=5
 *   php tools/customer-accounting-repair.php --customer="ANIL PANCHESHWAR"
 *   php tools/customer-accounting-repair.php --apply --customer-id=5 --confirm=YES
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');

if (!file_exists(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "ERROR: config/config.php not found. Run on server.\n");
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

$apply = in_array('--apply', $argv ?? [], true);
$customerId = null;
$customerName = null;
$confirm = '';

foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--customer-id=')) {
        $customerId = (int) substr($arg, 14);
    } elseif (str_starts_with($arg, '--customer=')) {
        $customerName = trim(substr($arg, 11), " \t\"'");
    } elseif (str_starts_with($arg, '--confirm=')) {
        $confirm = strtoupper(trim(substr($arg, 10)));
    }
}

if ($customerName !== null && $customerName !== '') {
    $row = Database::fetchOne(
        'SELECT id FROM customers WHERE deleted_at IS NULL AND name LIKE ? LIMIT 1',
        ['%' . $customerName . '%']
    );
    $customerId = $row ? (int) $row['id'] : 0;
}

echo "=== Customer Accounting Repair ===\n";
echo 'Mode: ' . ($apply ? 'APPLY' : 'DRY-RUN (read only)') . "\n";
echo 'Billing policy: ' . BillingPolicy::label() . "\n\n";

function printAnalysis(array $a): void
{
    if (isset($a['error'])) {
        echo "ERROR: {$a['error']}\n";
        return;
    }
    echo "Customer: {$a['name']} ({$a['customer_code']})\n";
    echo "  Current Balance:  " . number_format($a['current_balance'], 2) . "\n";
    echo "  Ledger Net:       " . number_format($a['ledger_net'], 2) . "\n";
    echo "  Expected Balance: " . number_format($a['expected_balance'], 2) . "\n";
    echo "  Invoice Out.:     " . number_format($a['invoice_outstanding'], 2) . "\n";
    echo "  Unbilled Exp.:    " . number_format($a['unbilled_exposure'], 2) . "\n";
    echo "  Difference:       " . number_format($a['difference'], 2) . "\n";

    foreach ($a['duplicate_order_invoice'] as $dup) {
        echo "\n  PROBLEM: Duplicate receivable\n";
        echo "    Order {$dup['order_no']} debit " . number_format($dup['order_debit'], 2);
        echo " + Invoice {$dup['invoice_no']}\n";
        echo "    Proposed: reverse order receivable (keep invoice)\n";
    }

    foreach ($a['payment_issues'] as $issue) {
        $ref = $issue['payment_no'] ?? $issue['invoice_id'] ?? '';
        echo "\n  PAYMENT ISSUE: {$issue['type']} — {$ref}\n";
        echo "    Proposed: {$issue['proposed_action']}\n";
    }

    if ($a['repair_plan'] === []) {
        echo "\n  Repair plan: (none — rebuild cache only if stale)\n";
    } else {
        echo "\n  Repair plan:\n";
        foreach ($a['repair_plan'] as $step) {
            echo '    - ' . ($step['description'] ?? $step['action'] ?? 'step') . "\n";
        }
    }
    echo "\n";
}

if ($customerId !== null && $customerId > 0) {
    $analysis = CustomerAccountingReconciliationService::analyzeCustomer($customerId);
    printAnalysis($analysis);

    if ($apply) {
        if ($confirm !== 'YES') {
            fwrite(STDERR, "ABORT: --apply requires --confirm=YES\n");
            exit(1);
        }
        echo "--- Applying repair ---\n";
        $result = CustomerAccountingReconciliationService::applyRepair($customerId);
        echo "Balance: {$result['balance_before']} → {$result['balance_after']}\n";
        echo "Expected after: {$result['expected_after']}\n";
        echo "Difference after: {$result['difference_after']}\n";
        echo 'Actions: ' . implode(', ', $result['actions_applied']) . "\n";
    }
} else {
    $affected = CustomerAccountingReconciliationService::scanAllCustomers();
    echo 'Affected customers: ' . count($affected) . "\n\n";
    foreach ($affected as $a) {
        printAnalysis($a);
    }
    if ($apply) {
        fwrite(STDERR, "ABORT: --apply requires --customer-id= with --confirm=YES\n");
        exit(1);
    }
}

echo $apply ? "Done.\n" : "Dry-run complete. No data modified.\n";
exit(0);
