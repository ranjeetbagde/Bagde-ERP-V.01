<?php
/**
 * Accounting Bug Audit & Financial Integrity Regression Test Suite
 * Run: php tools/accounting-bug-audit-regression.php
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

function normalizeSrc(string $src): string
{
    return str_replace(["\r\n", "\r"], "\n", $src);
}

echo "====================================================\n";
echo "  Bagde ERP — Accounting Bug Audit Regression Suite\n";
echo "====================================================\n\n";

// ----------------------------------------------------
// 1. Critical Accounting and Ledger Bugs
// ----------------------------------------------------
echo "--- 1. Critical Accounting & Ledger Integrity ---\n";

$ledgerSvc = normalizeSrc((string) file_get_contents($root . '/app/Helpers/LedgerService.php'));

check(
    'LedgerService: addCustomerEntry deduplication excludes reversed entries',
    str_contains($ledgerSvc, "rev.reference_type = 'reversal' AND rev.reference_no = CONCAT('REV-', cl.id)")
);

check(
    'LedgerService: addCustomerEntry applies active ledger status filter',
    str_contains($ledgerSvc, "customerLedgerActiveFilter('cl')")
);

check(
    'LedgerService: addCashEntry deduplication excludes reversed entries',
    str_contains($ledgerSvc, "rev.reference_type = 'reversal' AND rev.reference_no = CONCAT('REV-', cb.id)")
);

check(
    'LedgerService: addBankEntry deduplication excludes reversed entries',
    str_contains($ledgerSvc, "rev.reference_type = 'reversal' AND rev.reference_no = CONCAT('REV-', bb.id)")
);

check(
    'LedgerService: cashBankActiveFilter supports alias parameter',
    str_contains($ledgerSvc, 'function cashBankActiveFilter(string $table, string $alias = \'\')')
);

check(
    'LedgerService: addLabourEntry rebuilds labour balance from ledger',
    str_contains($ledgerSvc, 'self::rebuildLabourBalanceFromLedger($labourId);')
);

check(
    'LedgerService: addDriverEntry rebuilds driver balance from ledger',
    str_contains($ledgerSvc, 'self::rebuildDriverBalanceFromLedger($driverId);')
);

// ----------------------------------------------------
// 2. Labour Deduction & Labour Report 500 Fix
// ----------------------------------------------------
echo "\n--- 2. Labour Deduction & Labour Report 500 Fix ---\n";

$labourCtrl = normalizeSrc((string) file_get_contents($root . '/app/Controllers/LabourController.php'));
check(
    'LabourController: storePayment adds other_deduction ledger entry when > 0',
    str_contains($labourCtrl, 'if ($otherDeduction > 0)') &&
    str_contains($labourCtrl, "LedgerService::addLabourEntry(\n                    \$labourId, \$paymentDate, 'deduction'")
);

$finTxnSvc = normalizeSrc((string) file_get_contents($root . '/app/Helpers/FinancialTransactionService.php'));
check(
    'FinancialTransactionService: reverseRelatedLedgers reverses both payment and deduction for labour_payment',
    str_contains($finTxnSvc, "LedgerService::reverseLabourEntries('payment', \$id") &&
    str_contains($finTxnSvc, "LedgerService::reverseLabourEntries('deduction', \$id")
);

$reportCtrl = normalizeSrc((string) file_get_contents($root . '/app/Controllers/ReportController.php'));
check(
    'ReportController: labour report uses net_payable instead of invalid amount column',
    str_contains($reportCtrl, 'SELECT COALESCE(SUM(net_payable), 0) FROM labour_payments lp') &&
    !preg_match('/SELECT COALESCE\(SUM\(amount\), 0\) FROM labour_payments/', $reportCtrl)
);

// ----------------------------------------------------
// 3. Cancelled Trip Filtering in Reports
// ----------------------------------------------------
echo "\n--- 3. Cancelled Trip Reporting Exclusions ---\n";

check(
    'ReportController: daily() excludes cancelled trips',
    str_contains($reportCtrl, "t.deleted_at IS NULL AND t.status != ? AND t.trip_date = ?")
);

check(
    'ReportController: weekly() excludes cancelled trips in dailyData and summary',
    str_contains($reportCtrl, "FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?")
);

check(
    'ReportController: monthly() excludes cancelled trips in topCustomers and summary',
    str_contains($reportCtrl, "t.deleted_at IS NULL AND t.status != ? AND t.trip_date BETWEEN ? AND ?\n             GROUP BY t.customer_id")
);

check(
    'ReportController: customer() excludes cancelled trips',
    str_contains($reportCtrl, "LEFT JOIN trips t ON t.customer_id = c.id AND t.deleted_at IS NULL AND t.status != ? AND t.trip_date BETWEEN ? AND ?")
);

check(
    'ReportController: driver() excludes cancelled trips',
    str_contains($reportCtrl, "LEFT JOIN trips t ON t.driver_id = d.id AND t.deleted_at IS NULL AND t.status != ? AND t.trip_date BETWEEN ? AND ?")
);

check(
    'ReportController: diesel() excludes cancelled trips in usage and summary',
    str_contains($reportCtrl, "FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?")
);

check(
    'ReportController: profit() excludes cancelled trips in breakdown',
    str_contains($reportCtrl, "FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?")
);

check(
    'ReportController: yearly() excludes cancelled trips',
    str_contains($reportCtrl, "FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?\n             GROUP BY DATE_FORMAT(trip_date, \"%Y-%m\")")
);

check(
    'ReportController: export() excludes cancelled trips across all export types',
    str_contains($reportCtrl, 'status != "cancelled"')
);

// ----------------------------------------------------
// 4. Cash/Bank Opening Balance & Status Filtering
// ----------------------------------------------------
echo "\n--- 4. Cash/Bank Opening Balance & Status Filters ---\n";

$acctCtrl = normalizeSrc((string) file_get_contents($root . '/app/Controllers/AccountingController.php'));

check(
    'AccountingController: getCashOpeningBalance applies active cash filter',
    str_contains($acctCtrl, "WHERE transaction_date < ? {\$filter} ORDER BY transaction_date DESC, id DESC LIMIT 1")
);

check(
    'AccountingController: getBankOpeningBalance applies active bank filter',
    str_contains($acctCtrl, "WHERE transaction_date < ? {\$filter} ORDER BY transaction_date DESC, id DESC LIMIT 1")
);

check(
    'AccountingController: cashBook() queries apply active filter',
    str_contains($acctCtrl, "SELECT * FROM cash_book WHERE transaction_date BETWEEN ? AND ? {\$filter}")
);

check(
    'AccountingController: bankBook() queries apply active filter',
    str_contains($acctCtrl, "SELECT * FROM bank_book WHERE transaction_date BETWEEN ? AND ? {\$filter}")
);

check(
    'AccountingController: exportCashBook applies active filter',
    str_contains($acctCtrl, "SELECT * FROM cash_book WHERE transaction_date BETWEEN ? AND ? {\$filter} ORDER BY transaction_date ASC, id ASC")
);

// ----------------------------------------------------
// 5. Payment & Invoice Reconciliation Integrity
// ----------------------------------------------------
echo "\n--- 5. Payment & Invoice Reconciliation Integrity ---\n";

$acctSvc = normalizeSrc((string) file_get_contents($root . '/app/Helpers/AccountingService.php'));
check(
    'AccountingService: periodSummary uses sumActivePaymentsForRange for total collections',
    str_contains($acctSvc, '$paymentsReceived = SchemaCompat::sumActivePaymentsForRange($from, $to);')
);

check(
    'AccountingService: dayBookEntries applies customer and cash active filters',
    str_contains($acctSvc, "cl.transaction_date = ? {\$clFilter}") &&
    str_contains($acctSvc, "transaction_date = ? {\$cbFilter}")
);

check(
    'AccountingService: dayBookSummary applies cash active filter',
    str_contains($acctSvc, "SELECT COALESCE(SUM(receipt), 0) FROM cash_book WHERE transaction_date = ? {\$cbFilter}")
);

$paymentSvc = normalizeSrc((string) file_get_contents($root . '/app/Helpers/PaymentService.php'));
check(
    'PaymentService: syncInvoiceBalance dynamically calculates active advance from order',
    str_contains($paymentSvc, "!empty(\$invoice['order_id'])") &&
    str_contains($paymentSvc, 'self::orderAdvanceTotal((int) $invoice[\'order_id\'])') &&
    str_contains($paymentSvc, "'advance_received' => round(\$advanceReceived, 2)")
);

$rebuildSvc = normalizeSrc((string) file_get_contents($root . '/app/Helpers/AccountingRebuildService.php'));
check(
    'AccountingRebuildService: syncLinkedBusinessRecords cancels invoice and frees trips on customer ledger reversal',
    str_contains($rebuildSvc, "if (\$refType === 'invoice' && \$refId > 0)") &&
    str_contains($rebuildSvc, "UPDATE trips SET invoice_generated = 0 WHERE id IN (SELECT trip_id FROM invoice_items WHERE invoice_id = ? AND trip_id IS NOT NULL)")
);

// ----------------------------------------------------
// Summary
// ----------------------------------------------------
echo "\n====================================================\n";
echo "  Results: {$pass} Passed, {$fail} Failed\n";
echo "====================================================\n";

exit($fail > 0 ? 1 : 0);
