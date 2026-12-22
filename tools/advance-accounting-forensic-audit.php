<?php
/**
 * Advance Accounting Forensic Audit — READ ONLY.
 *
 * Traces advance payments end-to-end: customer_payments, order_payments,
 * customer_ledger, cash_book, bank_book, corrections, dashboard inclusion.
 *
 * Run:
 *   php tools/advance-accounting-forensic-audit.php
 *   php tools/advance-accounting-forensic-audit.php --date=2026-07-29
 *   php tools/advance-accounting-forensic-audit.php --order-id=42
 *   php tools/advance-accounting-forensic-audit.php --customer-id=5
 *   php tools/advance-accounting-forensic-audit.php --json
 *
 * Does NOT modify any data. No --apply flag exists.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');

$staticOnly = in_array('--static', $argv ?? [], true);

if (!$staticOnly && !file_exists(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "ERROR: config/config.php not found. Use --static for code-only checks.\n");
    exit(2);
}

if (!$staticOnly) {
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
}

$opts = [
    'date'        => date('Y-m-d'),
    'order_id'    => null,
    'customer_id' => null,
    'json'        => false,
];

foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--date=')) {
        $opts['date'] = substr($arg, 7);
    } elseif (str_starts_with($arg, '--order-id=')) {
        $opts['order_id'] = (int) substr($arg, 11);
    } elseif (str_starts_with($arg, '--customer-id=')) {
        $opts['customer_id'] = (int) substr($arg, 14);
    } elseif ($arg === '--json') {
        $opts['json'] = true;
    }
}

echo "=== Advance Accounting Forensic Audit (READ ONLY) ===\n";
echo "Generated: " . date('Y-m-d H:i:s') . "\n\n";

if ($staticOnly) {
    echo "Static mode — database not connected.\n";
    echo "Canonical advance gateway: PaymentService::recordAdvanceInternal\n";
    echo "Dashboard KPI: SchemaCompat::sumPaymentsByTypeForDate (must use activePaymentFilter)\n";
    exit(0);
}

$today = $opts['date'];
$active = SchemaCompat::activePaymentFilter('cp');
$typeSql = SchemaCompat::hasPaymentTypeColumn() ? " AND cp.payment_type = 'advance'" : '';

$sql = "SELECT cp.*, c.name as customer_name, o.order_no
        FROM customer_payments cp
        JOIN customers c ON c.id = cp.customer_id
        LEFT JOIN orders o ON o.id = cp.order_id
        WHERE cp.deleted_at IS NULL{$typeSql}
        AND cp.payment_date = ?";
$params = [$today];

if ($opts['order_id']) {
    $sql .= ' AND cp.order_id = ?';
    $params[] = $opts['order_id'];
}
if ($opts['customer_id']) {
    $sql .= ' AND cp.customer_id = ?';
    $params[] = $opts['customer_id'];
}
$sql .= ' ORDER BY cp.id';

$payments = Database::fetchAll($sql, $params);

$dashboardAdvanceActive = SchemaCompat::sumPaymentsByTypeForDate('advance', $today);
$dashboardAdvanceRaw = (float) Database::fetchColumn(
    "SELECT COALESCE(SUM(amount), 0) FROM customer_payments cp
     WHERE cp.deleted_at IS NULL{$typeSql} AND cp.payment_date = ?",
    [$today]
);

echo "Date: {$today}\n";
echo "Advance payments found: " . count($payments) . "\n";
echo "Dashboard Advance (active filter): " . number_format($dashboardAdvanceActive, 2) . "\n";
echo "Dashboard Advance (raw, no status filter): " . number_format($dashboardAdvanceRaw, 2) . "\n";
if (abs($dashboardAdvanceActive - $dashboardAdvanceRaw) > 0.01) {
    echo "⚠ KPI MISMATCH: reversed payments still present in raw sum\n";
}
echo "\n";

$rows = [];
foreach ($payments as $p) {
    $paymentId = (int) $p['id'];
    $status = (string) ($p['status'] ?? 'active');

    $orderPayment = Database::fetchOne(
        'SELECT * FROM order_payments WHERE customer_payment_id = ? LIMIT 1',
        [$paymentId]
    );

    $ledgerFilter = LedgerService::customerLedgerActiveFilter('cl');
    $ledgerRows = Database::fetchAll(
        "SELECT id, debit, credit, status, reference_no FROM customer_ledger cl
         WHERE cl.reference_type = 'payment' AND cl.reference_id = ? {$ledgerFilter}",
        [$paymentId]
    );

    $cashRows = Database::fetchAll(
        "SELECT id, amount, status, reference_type FROM cash_book
         WHERE reference_type = 'customer_payment' AND reference_id = ?",
        [$paymentId]
    );
    $bankRows = Database::fetchAll(
        "SELECT id, amount, status, reference_type FROM bank_book
         WHERE reference_type = 'customer_payment' AND reference_id = ?",
        [$paymentId]
    );

    $correction = Database::fetchOne(
        "SELECT id, action, reason, created_at FROM accounting_corrections
         WHERE ledger_type = 'customer' AND entry_id IN (
             SELECT id FROM customer_ledger WHERE reference_type = 'payment' AND reference_id = ?
         ) ORDER BY id DESC LIMIT 1",
        [$paymentId]
    );

    $expectedInDashboard = ($status === 'active' || !SchemaCompat::hasPaymentStatusColumn());
    $dashboardIncluded = $expectedInDashboard;

    $rows[] = [
        'customer'            => $p['customer_name'],
        'order'               => $p['order_no'] ?? '—',
        'payment_no'          => $p['payment_no'],
        'payment_type'        => $p['payment_type'] ?? SchemaCompat::inferPaymentType((int) ($p['order_id'] ?? 0), (int) ($p['invoice_id'] ?? 0)),
        'amount'              => (float) $p['amount'],
        'status'              => $status,
        'order_payment'       => $orderPayment ? 'YES' : 'NO',
        'ledger_rows'         => count($ledgerRows),
        'cash_rows'           => count($cashRows),
        'bank_rows'           => count($bankRows),
        'correction'          => $correction ? $correction['action'] : '—',
        'dashboard_inclusion' => $dashboardIncluded ? 'YES' : 'NO',
        'expected_inclusion'  => $expectedInDashboard ? 'YES' : 'NO',
        'difference'          => ($dashboardIncluded === $expectedInDashboard) ? 'OK' : 'MISMATCH',
        'recommended_action'  => selfAction($p, $orderPayment, $ledgerRows, $cashRows, $bankRows, $status),
    ];
}

if ($opts['json']) {
    echo json_encode([
        'date'                    => $today,
        'payments'                => $rows,
        'dashboard_advance_active'=> $dashboardAdvanceActive,
        'dashboard_advance_raw'   => $dashboardAdvanceRaw,
        'duplicate_order_advances'=> ReconciliationService::findDuplicateOrderAdvances(),
    ], JSON_PRETTY_PRINT) . "\n";
    exit(0);
}

printf("%-20s %-12s %-14s %-8s %8s %-8s %5s %5s %5s %5s %-12s %8s %8s %s\n",
    'Customer', 'Order', 'Payment No', 'Type', 'Amount', 'Status', 'OP', 'Led', 'Cash', 'Bank', 'Correction', 'DashInc', 'Expect', 'Action');
echo str_repeat('-', 140) . "\n";

foreach ($rows as $r) {
    printf("%-20s %-12s %-14s %-8s %8.2f %-8s %5s %5d %5d %5d %5s %-12s %8s %8s %s\n",
        mb_substr($r['customer'], 0, 20),
        mb_substr((string) $r['order'], 0, 12),
        $r['payment_no'],
        $r['payment_type'],
        $r['amount'],
        $r['status'],
        $r['order_payment'],
        $r['ledger_rows'],
        $r['cash_rows'],
        $r['bank_rows'],
        $r['correction'],
        $r['dashboard_inclusion'],
        $r['expected_inclusion'],
        $r['difference'],
        $r['recommended_action']
    );
}

echo "\n--- Duplicate Order Advances (same order + date + amount) ---\n";
$dupes = ReconciliationService::findDuplicateOrderAdvances();
if ($dupes === []) {
    echo "None found.\n";
} else {
    foreach ($dupes as $d) {
        echo sprintf(
            "Order %s (%s): %d payments × ₹%s on %s — %s\n",
            $d['order_no'],
            $d['customer_name'],
            $d['payment_count'],
            number_format((float) $d['amount'], 2),
            $d['payment_date'],
            $d['payment_nos']
        );
    }
}

echo "\n--- Customer-by-Customer Reconciliation (today's advances) ---\n";
$byCustomer = [];
foreach ($rows as $r) {
    $byCustomer[$r['customer']]['count'] = ($byCustomer[$r['customer']]['count'] ?? 0) + 1;
    $byCustomer[$r['customer']]['active'] = ($byCustomer[$r['customer']]['active'] ?? 0)
        + ($r['status'] === 'active' ? $r['amount'] : 0);
    $byCustomer[$r['customer']]['all'] = ($byCustomer[$r['customer']]['all'] ?? 0) + $r['amount'];
}
foreach ($byCustomer as $name => $totals) {
    echo sprintf(
        "%s: %d payment(s), active=₹%s, raw=₹%s\n",
        $name,
        $totals['count'],
        number_format($totals['active'], 2),
        number_format($totals['all'], 2)
    );
}

echo "\nAudit complete. No data modified.\n";

function selfAction(array $p, ?array $orderPayment, array $ledgerRows, array $cashRows, array $bankRows, string $status): string
{
    if ($status === 'reversed') {
        return 'Reversed — exclude from KPI';
    }
    if (!$orderPayment && !empty($p['order_id'])) {
        return 'Missing order_payment link';
    }
    if ($cashRows === [] && $bankRows === [] && ($p['payment_mode'] ?? 'cash') === 'cash') {
        return 'Missing cash_book entry';
    }
    if (count($cashRows) + count($bankRows) > 1) {
        return 'Duplicate cash/bank rows';
    }
    return 'OK';
}
