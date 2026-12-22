<?php
/**
 * Customer Outstanding Forensic Audit — READ ONLY.
 *
 * Run on server (requires config/config.php + database):
 *   php tools/customer-outstanding-audit.php
 *   php tools/customer-outstanding-audit.php --customer="ANIL PANCHESHWAR"
 *   php tools/customer-outstanding-audit.php --customer-id=5 --verbose
 *   php tools/customer-outstanding-audit.php --cross-customer=20
 *   php tools/customer-outstanding-audit.php --json > audit.json
 *
 * Does NOT modify any data.
 */

declare(strict_types=1);

const AUDIT_TOLERANCE = 0.01;

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');

if (!file_exists(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "ERROR: config/config.php not found. Run on server with production config.\n");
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

// ─── CLI args ────────────────────────────────────────────────────────

$opts = [
    'customer'        => null,
    'customer_id'     => null,
    'cross_customer'  => 10,
    'verbose'         => false,
    'json'            => false,
    'all'             => false,
];

foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--customer=')) {
        $opts['customer'] = trim(substr($arg, 11), " \t\"'");
    } elseif (str_starts_with($arg, '--customer-id=')) {
        $opts['customer_id'] = (int) substr($arg, 14);
    } elseif (str_starts_with($arg, '--cross-customer=')) {
        $opts['cross_customer'] = max(1, (int) substr($arg, 17));
    } elseif ($arg === '--verbose' || $arg === '-v') {
        $opts['verbose'] = true;
    } elseif ($arg === '--json') {
        $opts['json'] = true;
    } elseif ($arg === '--all') {
        $opts['all'] = true;
    }
}

// ─── Helpers ─────────────────────────────────────────────────────────

function columnExists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (!isset($cache[$key])) {
        $cache[$key] = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        ) > 0;
    }

    return $cache[$key];
}

function activePaymentSql(string $alias = 'cp'): string
{
    if (columnExists('customer_payments', 'status')) {
        return " AND {$alias}.status = 'active'";
    }

    return '';
}

function ledgerActiveFilter(): string
{
    return LedgerService::customerLedgerActiveFilter();
}

/** Full metric bundle for one customer — all read-only SELECTs. */
function auditCustomer(int $customerId, bool $verbose = false): array
{
    $customer = Database::fetchOne(
        'SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL',
        [$customerId]
    );
    if (!$customer) {
        return ['error' => 'Customer not found', 'customer_id' => $customerId];
    }

    $filter = ledgerActiveFilter();
    $activePay = activePaymentSql('cp');

    $ledgerDebit = (float) Database::fetchColumn(
        "SELECT COALESCE(SUM(debit), 0) FROM customer_ledger WHERE customer_id = ? {$filter}",
        [$customerId]
    );
    $ledgerCredit = (float) Database::fetchColumn(
        "SELECT COALESCE(SUM(credit), 0) FROM customer_ledger WHERE customer_id = ? {$filter}",
        [$customerId]
    );
    $ledgerNet = LedgerService::sumCustomerLedgerNet($customerId);
    $profileOutstanding = round(max(0, (float) ($customer['current_balance'] ?? 0)), 2);

    $tripRevenue = (float) Database::fetchColumn(
        'SELECT COALESCE(SUM(amount), 0) FROM trips
         WHERE customer_id = ? AND deleted_at IS NULL AND status != ?',
        [$customerId, 'cancelled']
    );
    $tripProfit = (float) Database::fetchColumn(
        'SELECT COALESCE(SUM(net_profit), 0) FROM trips
         WHERE customer_id = ? AND deleted_at IS NULL AND status != ?',
        [$customerId, 'cancelled']
    );

    $invoiceTotal = (float) Database::fetchColumn(
        'SELECT COALESCE(SUM(total_amount), 0) FROM invoices
         WHERE customer_id = ? AND deleted_at IS NULL',
        [$customerId]
    );
    $invoiceBalanceSum = (float) Database::fetchColumn(
        'SELECT COALESCE(SUM(balance_amount), 0) FROM invoices
         WHERE customer_id = ? AND deleted_at IS NULL AND balance_amount > ?',
        [$customerId, AUDIT_TOLERANCE]
    );
    $invoiceOutstandingService = OutstandingService::invoiceOutstandingTotal($customerId);

    $paymentsAll = (float) Database::fetchColumn(
        "SELECT COALESCE(SUM(amount), 0) FROM customer_payments cp
         WHERE cp.customer_id = ? AND cp.deleted_at IS NULL{$activePay}",
        [$customerId]
    );
    $paymentsVisibleOnProfile = (float) Database::fetchColumn(
        'SELECT COALESCE(SUM(amount), 0) FROM customer_payments
         WHERE customer_id = ? AND deleted_at IS NULL',
        [$customerId]
    );
    $paymentsInvoice = (float) Database::fetchColumn(
        "SELECT COALESCE(SUM(amount), 0) FROM customer_payments cp
         WHERE cp.customer_id = ? AND cp.deleted_at IS NULL AND cp.invoice_id IS NOT NULL{$activePay}",
        [$customerId]
    );
    $paymentsAdvance = (float) Database::fetchColumn(
        columnExists('customer_payments', 'payment_type')
            ? "SELECT COALESCE(SUM(amount), 0) FROM customer_payments cp
               WHERE cp.customer_id = ? AND cp.deleted_at IS NULL AND cp.payment_type = 'advance'{$activePay}"
            : "SELECT COALESCE(SUM(amount), 0) FROM customer_payments cp
               WHERE cp.customer_id = ? AND cp.deleted_at IS NULL
               AND cp.order_id IS NOT NULL AND (cp.invoice_id IS NULL OR cp.invoice_id = 0){$activePay}",
        [$customerId]
    );

    $openingBalanceField = (float) ($customer['opening_balance'] ?? 0);
    $naiveTripMinusPayments = round($tripRevenue - $paymentsVisibleOnProfile, 2);
    $naiveInvoiceMinusPayments = round($invoiceTotal - $paymentsAll, 2);
    $doubleBillingHypothesis = round(2 * $tripRevenue - $paymentsVisibleOnProfile, 2);

    $ledgerByType = Database::fetchAll(
        "SELECT reference_type,
                COALESCE(SUM(debit), 0) as total_debit,
                COALESCE(SUM(credit), 0) as total_credit,
                COUNT(*) as row_count
         FROM customer_ledger
         WHERE customer_id = ? {$filter}
         GROUP BY reference_type
         ORDER BY reference_type",
        [$customerId]
    );

    $flags = [];
    if (abs($profileOutstanding - $ledgerNet) > AUDIT_TOLERANCE) {
        $flags[] = 'CACHE_VS_LEDGER_MISMATCH';
    }
    if (abs($profileOutstanding - $naiveTripMinusPayments) > AUDIT_TOLERANCE) {
        $flags[] = 'PROFILE_VS_TRIP_REVENUE_MINUS_PAYMENTS';
    }
    if (abs($profileOutstanding - $invoiceOutstandingService) > AUDIT_TOLERANCE) {
        $flags[] = 'PROFILE_VS_INVOICE_BALANCE_SUM';
    }
    if (abs($profileOutstanding - $doubleBillingHypothesis) <= AUDIT_TOLERANCE && $tripRevenue > 0) {
        $flags[] = 'MATCHES_DOUBLE_TRIP_BILLING_HYPOTHESIS';
    }
    if (abs($paymentsVisibleOnProfile - $paymentsAll) > AUDIT_TOLERANCE) {
        $flags[] = 'VISIBLE_PAYMENTS_INCLUDE_REVERSED';
    }

    $tripLedgerDebit = (float) Database::fetchColumn(
        "SELECT COALESCE(SUM(debit), 0) FROM customer_ledger
         WHERE customer_id = ? AND reference_type = 'trip' {$filter}",
        [$customerId]
    );
    $invoiceLedgerDebit = (float) Database::fetchColumn(
        "SELECT COALESCE(SUM(debit), 0) FROM customer_ledger
         WHERE customer_id = ? AND reference_type = 'invoice' {$filter}",
        [$customerId]
    );
    if ($tripLedgerDebit > AUDIT_TOLERANCE && $invoiceLedgerDebit > AUDIT_TOLERANCE) {
        $flags[] = 'BOTH_TRIP_AND_INVOICE_LEDGER_DEBITS';
    }

    $result = [
        'customer_id'              => $customerId,
        'customer_code'            => $customer['customer_code'],
        'name'                     => $customer['name'],
        'billing_policy'           => BillingPolicy::active(),
        'profile_outstanding'      => $profileOutstanding,
        'ledger_net'               => $ledgerNet,
        'ledger_debit'             => round($ledgerDebit, 2),
        'ledger_credit'            => round($ledgerCredit, 2),
        'cache_vs_ledger_diff'     => round($profileOutstanding - $ledgerNet, 2),
        'trip_revenue'             => round($tripRevenue, 2),
        'trip_profit'              => round($tripProfit, 2),
        'invoice_total'            => round($invoiceTotal, 2),
        'invoice_balance_sum'      => round($invoiceBalanceSum, 2),
        'invoice_outstanding_svc'  => round($invoiceOutstandingService, 2),
        'payments_visible_profile' => round($paymentsVisibleOnProfile, 2),
        'payments_active'          => round($paymentsAll, 2),
        'payments_invoice'         => round($paymentsInvoice, 2),
        'payments_advance'         => round($paymentsAdvance, 2),
        'opening_balance_field'    => round($openingBalanceField, 2),
        'naive_trip_minus_payments'       => $naiveTripMinusPayments,
        'naive_invoice_minus_payments'  => $naiveInvoiceMinusPayments,
        'double_trip_billing_hypothesis'=> $doubleBillingHypothesis,
        'trip_ledger_debit'        => round($tripLedgerDebit, 2),
        'invoice_ledger_debit'     => round($invoiceLedgerDebit, 2),
        'ledger_by_reference_type' => $ledgerByType,
        'flags'                    => $flags,
        'formula_profile'          => 'customers.current_balance (cached from active customer_ledger net)',
        'formula_naive_ui'         => 'SUM(trips.amount) - SUM(customer_payments WHERE deleted_at IS NULL)',
    ];

    if ($verbose) {
        $result['payments'] = Database::fetchAll(
            'SELECT id, payment_no, payment_date, amount, payment_type, invoice_id, order_id, status, deleted_at
             FROM customer_payments WHERE customer_id = ? ORDER BY payment_date, id',
            [$customerId]
        );
        $result['ledger'] = Database::fetchAll(
            "SELECT id, transaction_date, reference_type, reference_id, reference_no,
                    description, debit, credit, balance, status
             FROM customer_ledger WHERE customer_id = ?
             ORDER BY transaction_date, id",
            [$customerId]
        );
        $result['invoices'] = Database::fetchAll(
            'SELECT id, invoice_no, invoice_date, total_amount, advance_received,
                    amount_received, balance_amount
             FROM invoices WHERE customer_id = ? AND deleted_at IS NULL ORDER BY invoice_date, id',
            [$customerId]
        );
        $result['trips'] = Database::fetchAll(
            'SELECT id, trip_no, trip_date, amount, net_profit, status, invoice_generated
             FROM trips WHERE customer_id = ? AND deleted_at IS NULL ORDER BY trip_date, id',
            [$customerId]
        );
        $result['orders'] = Database::fetchAll(
            'SELECT id, order_no, order_date, net_amount, amount_received, balance_amount, status
             FROM orders WHERE customer_id = ? AND deleted_at IS NULL ORDER BY order_date, id',
            [$customerId]
        );
    }

    return $result;
}

function findCustomerId(?string $name, ?int $id): ?int
{
    if ($id !== null && $id > 0) {
        return $id;
    }
    if ($name === null || $name === '') {
        return null;
    }
    $row = Database::fetchOne(
        'SELECT id FROM customers WHERE deleted_at IS NULL AND name LIKE ? LIMIT 1',
        ['%' . $name . '%']
    );

    return $row ? (int) $row['id'] : null;
}

function customersForCrossCheck(int $limit, bool $all): array
{
    if ($all) {
        return Database::fetchAll(
            'SELECT c.id FROM customers c
             WHERE c.deleted_at IS NULL
             AND (
                 EXISTS (SELECT 1 FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL)
                 OR EXISTS (SELECT 1 FROM customer_payments cp WHERE cp.customer_id = c.id AND cp.deleted_at IS NULL)
                 OR EXISTS (SELECT 1 FROM customer_ledger cl WHERE cl.customer_id = c.id)
             )
             ORDER BY c.name'
        );
    }

    return Database::fetchAll(
        'SELECT c.id FROM customers c
         WHERE c.deleted_at IS NULL
         AND EXISTS (SELECT 1 FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL)
         AND EXISTS (SELECT 1 FROM customer_payments cp WHERE cp.customer_id = c.id AND cp.deleted_at IS NULL)
         ORDER BY c.current_balance DESC
         LIMIT ' . (int) $limit
    );
}

// ─── Run audit ───────────────────────────────────────────────────────

$report = [
    'generated_at'    => date('Y-m-d H:i:s'),
    'database'        => Database::fetchColumn('SELECT DATABASE()'),
    'billing_policy'  => BillingPolicy::active(),
    'global'          => [],
    'customer_detail' => null,
    'cross_customer'  => [],
    'summary'         => [],
];

$report['global'] = [
    'invoice_outstanding_total'  => OutstandingService::invoiceOutstandingTotal(),
    'customer_outstanding_total' => OutstandingService::customerOutstandingTotal(),
    'kpi_gap'                  => round(
        OutstandingService::invoiceOutstandingTotal() - OutstandingService::customerOutstandingTotal(),
        2
    ),
];

$targetId = findCustomerId($opts['customer'], $opts['customer_id']);
if ($targetId !== null) {
    $report['customer_detail'] = auditCustomer($targetId, $opts['verbose']);
}

$crossIds = customersForCrossCheck($opts['cross_customer'], $opts['all']);
$discrepancyCount = 0;
$doubleBillingCount = 0;
$dualLedgerCount = 0;

foreach ($crossIds as $row) {
    $audit = auditCustomer((int) $row['id'], false);
    $diff = round($audit['naive_trip_minus_payments'] - $audit['profile_outstanding'], 2);
    $audit['ui_expected_diff'] = $diff;
    if (abs($diff) > AUDIT_TOLERANCE) {
        $discrepancyCount++;
    }
    if (in_array('MATCHES_DOUBLE_TRIP_BILLING_HYPOTHESIS', $audit['flags'], true)) {
        $doubleBillingCount++;
    }
    if (in_array('BOTH_TRIP_AND_INVOICE_LEDGER_DEBITS', $audit['flags'], true)) {
        $dualLedgerCount++;
    }
    $report['cross_customer'][] = $audit;
}

$report['summary'] = [
    'customers_scanned'              => count($crossIds),
    'ui_trip_minus_payments_mismatch'=> $discrepancyCount,
    'double_trip_billing_matches'    => $doubleBillingCount,
    'both_trip_and_invoice_debits'   => $dualLedgerCount,
];

// ─── Output ──────────────────────────────────────────────────────────

if ($opts['json']) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}

echo "=== Customer Outstanding Forensic Audit (READ ONLY) ===\n";
echo 'Database: ' . $report['database'] . "\n";
echo 'Billing policy: ' . $report['billing_policy'] . ' (' . BillingPolicy::label() . ")\n";
echo 'Generated: ' . $report['generated_at'] . "\n\n";

echo "--- Global KPIs ---\n";
echo 'Invoice outstanding (SUM invoices.balance_amount): ' . number_format($report['global']['invoice_outstanding_total'], 2) . "\n";
echo 'Customer outstanding (SUM customers.current_balance): ' . number_format($report['global']['customer_outstanding_total'], 2) . "\n";
echo 'Gap (invoice - customer cache): ' . number_format($report['global']['kpi_gap'], 2) . "\n\n";

if ($report['customer_detail'] !== null) {
    $c = $report['customer_detail'];
    if (isset($c['error'])) {
        echo "Customer not found.\n";
    } else {
        echo "--- Customer Detail: {$c['name']} ({$c['customer_code']}) ---\n";
        echo "Profile Outstanding (customers.current_balance): " . number_format($c['profile_outstanding'], 2) . "\n";
        echo "Ledger net (active debits - credits):            " . number_format($c['ledger_net'], 2) . "\n";
        echo "Cache vs ledger diff:                            " . number_format($c['cache_vs_ledger_diff'], 2) . "\n";
        echo "Trip revenue (profile KPI source):               " . number_format($c['trip_revenue'], 2) . "\n";
        echo "Payments visible on profile:                     " . number_format($c['payments_visible_profile'], 2) . "\n";
        echo "Naive UI (trip revenue - payments):              " . number_format($c['naive_trip_minus_payments'], 2) . "\n";
        echo "Invoice total:                                   " . number_format($c['invoice_total'], 2) . "\n";
        echo "Invoice balance sum:                             " . number_format($c['invoice_balance_sum'], 2) . "\n";
        echo "Double-billing hypothesis (2×trip - payments):   " . number_format($c['double_trip_billing_hypothesis'], 2) . "\n";
        echo "Trip ledger debit:                               " . number_format($c['trip_ledger_debit'], 2) . "\n";
        echo "Invoice ledger debit:                            " . number_format($c['invoice_ledger_debit'], 2) . "\n";
        echo "Opening balance (field):                         " . number_format($c['opening_balance_field'], 2) . "\n";
        if ($c['flags'] !== []) {
            echo "FLAGS: " . implode(', ', $c['flags']) . "\n";
        }
        echo "\nLedger by reference_type (active rows only):\n";
        foreach ($c['ledger_by_reference_type'] as $lt) {
            echo sprintf(
                "  %-12s rows=%d debit=%s credit=%s\n",
                $lt['reference_type'],
                $lt['row_count'],
                number_format((float) $lt['total_debit'], 2),
                number_format((float) $lt['total_credit'], 2)
            );
        }
        echo "\n";
    }
}

echo "--- Cross-Customer Scan (" . count($report['cross_customer']) . " customers) ---\n";
echo str_pad('Customer', 28) . str_pad('Profile', 12) . str_pad('Trip-Pay', 12) . str_pad('Diff', 10) . "Flags\n";
echo str_repeat('-', 90) . "\n";
foreach ($report['cross_customer'] as $c) {
    $flagStr = implode(',', array_slice($c['flags'], 0, 2));
    echo str_pad(mb_substr($c['name'], 0, 26), 28)
        . str_pad(number_format($c['profile_outstanding'], 2), 12)
        . str_pad(number_format($c['naive_trip_minus_payments'], 2), 12)
        . str_pad(number_format($c['ui_expected_diff'], 2), 10)
        . $flagStr . "\n";
}

echo "\n--- Summary ---\n";
echo "Customers with |trip-payments - profile| > 0.01: {$report['summary']['ui_trip_minus_payments_mismatch']}\n";
echo "Matches double trip billing hypothesis:         {$report['summary']['double_trip_billing_matches']}\n";
echo "Both trip AND invoice ledger debits present:  {$report['summary']['both_trip_and_invoice_debits']}\n";
echo "\nNOTE: Profile 'Outstanding' is NOT trip revenue minus payments.\n";
echo "      See docs/CUSTOMER_OUTSTANDING_FORENSIC_AUDIT.md\n";

exit(0);
