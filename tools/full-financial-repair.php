<?php
/**
 * Rebuild financial caches. Never auto-reverses historical documents.
 *
 * php tools/full-financial-repair.php --dry-run
 * php tools/full-financial-repair.php --apply --confirm=YES
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
define('STORAGE_PATH', $root . '/storage');

$dryRun = in_array('--dry-run', $argv ?? [], true);
$apply = in_array('--apply', $argv ?? [], true);
$confirm = in_array('--confirm=YES', $argv ?? [], true);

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

$diesel = TripProfitService::countDieselMismatches();
$expense = TripProfitService::countExpenseMismatches();
$labour = TripLabourService::countLabourCostMismatches();

$customers = Database::fetchAll('SELECT id FROM customers WHERE deleted_at IS NULL');
$balanceMismatch = 0;
foreach ($customers as $c) {
    $id = (int) $c['id'];
    $cached = (float) Database::fetchColumn('SELECT current_balance FROM customers WHERE id = ?', [$id]);
    $ledger = LedgerService::sumCustomerLedgerNet($id);
    if (abs($cached - $ledger) > 0.02) {
        $balanceMismatch++;
    }
}

$labourOrphans = Database::fetchAll(
    "SELECT tl.id FROM trip_labours tl
     LEFT JOIN labour_payments lp ON lp.id = tl.labour_payment_id
     WHERE tl.labour_payment_id IS NOT NULL AND tl.labour_payment_id > 0
     AND (lp.id IS NULL OR lp.deleted_at IS NOT NULL OR lp.is_paid = 0)"
);

echo "=== Full financial repair ===\n";
echo $dryRun ? "Mode: DRY-RUN (no writes)\n\n" : "Mode: APPLY\n\n";
echo "Trip diesel mismatches: {$diesel}\n";
echo "Trip expense mismatches: {$expense}\n";
echo "Trip labour_cost mismatches: {$labour}\n";
echo "Customer cache vs ledger mismatches: {$balanceMismatch}\n";
echo "Orphan settled trip_labours: " . count($labourOrphans) . "\n";

if ($dryRun) {
    echo "\nNo changes applied.\n";
    exit(0);
}

$owned = Database::beginTransactionIfNeeded();
try {
    $trips = TripProfitService::rebuildAll();

    foreach ($customers as $c) {
        PaymentService::rebuildCustomerFinancialState((int) $c['id']);
    }

    $drivers = Database::fetchAll('SELECT id FROM drivers WHERE deleted_at IS NULL');
    foreach ($drivers as $d) {
        LedgerService::rebuildDriverBalanceFromLedger((int) $d['id']);
    }
    $labours = Database::fetchAll('SELECT id FROM labours WHERE deleted_at IS NULL');
    foreach ($labours as $l) {
        LedgerService::rebuildLabourBalanceFromLedger((int) $l['id']);
    }

    foreach ($labourOrphans as $row) {
        Database::query(
            'UPDATE trip_labours SET labour_payment_id = NULL, paid_at = NULL WHERE id = ?',
            [(int) $row['id']]
        );
    }

    AccountingCorrectionService::rebuildCashBookBalances();
    AccountingCorrectionService::rebuildBankBookBalances();

    $adminId = (int) Database::fetchColumn(
        "SELECT id FROM users WHERE role = 'admin' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1"
    );
    if ($adminId > 0) {
        Database::insert('accounting_corrections', [
            'ledger_type'  => 'system',
            'ledger_id'    => 0,
            'action'       => 'edit',
            'old_data'     => json_encode([
                'diesel_mismatches'   => $diesel,
                'expense_mismatches'  => $expense,
                'labour_mismatches'   => $labour,
                'customer_mismatches' => $balanceMismatch,
                'labour_orphans'      => count($labourOrphans),
            ]),
            'new_data'     => json_encode(['trips_rebuilt' => $trips]),
            'reason'       => 'Full financial cache rebuild via CLI (no source documents reversed)',
            'performed_by' => $adminId,
            'performed_at' => date('Y-m-d H:i:s'),
            'ip_address'   => null,
            'user_agent'   => 'cli:full-financial-repair',
        ]);
    }

    Database::commitIfNeeded($owned);
    echo "\nApplied. Trips rebuilt: {$trips}. Customer/driver/labour caches rebuilt. Cash/bank balances rebuilt.\n";
    echo "Historical source documents were NOT reversed or deleted.\n";
} catch (Throwable $e) {
    Database::rollbackIfNeeded($owned);
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
