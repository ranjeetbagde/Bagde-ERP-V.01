<?php
/**
 * Data migration audit — verify production records after schema upgrade 016.
 * Run: php tools/data-migration-audit.php
 * Apply safe backfills: php tools/data-migration-audit.php --apply
 * Write report file: php tools/data-migration-audit.php --report=docs/DATA_INTEGRITY_REPORT.md
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
require CONFIG_PATH . '/config.php';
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

const TOLERANCE = 0.02;

$apply = in_array('--apply', $argv ?? [], true);
$reportPath = null;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--report=')) {
        $reportPath = substr($arg, 9);
        if (!str_starts_with($reportPath, '/') && !preg_match('/^[A-Za-z]:/', $reportPath)) {
            $reportPath = $root . '/' . ltrim($reportPath, '/');
        }
    }
}

/** @var array<string, mixed> */
$audit = [
    'generated_at' => date('Y-m-d H:i:s'),
    'database'     => null,
    'apply_mode'   => $apply,
    'sections'     => [],
    'backfill'     => ['rows_updated' => []],
    'manual'       => [],
    'summary'      => [],
];

function section(string $name, int $issueCount, array $details = []): void
{
    global $audit;
    $audit['sections'][$name] = array_merge(['issue_count' => $issueCount], $details);
}

function recordBackfill(string $label, int $rows): void
{
    global $audit;
    $audit['backfill']['rows_updated'][$label] = ($audit['backfill']['rows_updated'][$label] ?? 0) + $rows;
}

function addManual(string $category, string $detail, array $sampleIds = []): void
{
    global $audit;
    $audit['manual'][] = [
        'category'   => $category,
        'detail'     => $detail,
        'sample_ids' => array_slice($sampleIds, 0, 20),
    ];
}

function tableExists(string $table): bool
{
    static $cache = [];
    if (!isset($cache[$table])) {
        $cache[$table] = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        ) > 0;
    }
    return $cache[$table];
}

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

function countQuery(string $sql, array $params = []): int
{
    return (int) Database::fetchColumn($sql, $params);
}

function sampleIdsSimple(string $sql, array $params = [], int $limit = 15): array
{
    $rows = Database::fetchAll(
        (str_contains(strtoupper($sql), ' LIMIT ') ? $sql : $sql . ' LIMIT ' . $limit),
        $params
    );
    if ($rows === []) {
        return [];
    }
    if (isset($rows[0]['id'])) {
        return array_map(fn($r) => (int) $r['id'], $rows);
    }
    return array_map(fn($r) => (int) reset($r), $rows);
}

echo "=== Bagde ERP Data Migration Audit ===\n";
echo $apply ? "Mode: APPLY (safe backfills enabled)\n\n" : "Mode: AUDIT ONLY (use --apply to backfill)\n\n";

try {
    $audit['database'] = (string) Database::fetchColumn('SELECT DATABASE()');
} catch (Throwable $e) {
    fwrite(STDERR, "Database connection failed: {$e->getMessage()}\n");
    exit(2);
}

// ─── ORDERS ───────────────────────────────────────────────────────────

if (tableExists('orders') && columnExists('orders', 'delivery_type')) {
    $nullDelivery = countQuery(
        "SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND (delivery_type IS NULL OR delivery_type = '')"
    );
    $samples = $nullDelivery > 0
        ? sampleIdsSimple("SELECT id FROM orders WHERE deleted_at IS NULL AND (delivery_type IS NULL OR delivery_type = '')")
        : [];

    $badBalance = countQuery(
        "SELECT COUNT(*) FROM orders o
         WHERE o.deleted_at IS NULL
         AND ABS(o.balance_amount - GREATEST(0, o.net_amount - o.amount_received)) > " . TOLERANCE
    );
    $orderInvoiceMismatch = countQuery(
        "SELECT COUNT(*) FROM orders o
         INNER JOIN invoices i ON i.order_id = o.id AND i.deleted_at IS NULL
         WHERE o.deleted_at IS NULL
         AND (ABS(o.amount_received - i.amount_received) > " . TOLERANCE . "
              OR ABS(o.balance_amount - i.balance_amount) > " . TOLERANCE . ')'
    );

    section('orders', $nullDelivery + $badBalance + $orderInvoiceMismatch, [
        'missing_delivery_type'    => $nullDelivery,
        'sample_ids'               => $samples,
        'balance_formula_mismatch' => $badBalance,
        'order_invoice_mismatch'   => $orderInvoiceMismatch,
    ]);
    echo "[ORDERS] Missing delivery_type: {$nullDelivery}\n";
    echo "[ORDERS] Balance formula mismatch: {$badBalance}\n";
    echo "[ORDERS] Order/invoice balance mismatch: {$orderInvoiceMismatch}\n";

    if ($apply && $nullDelivery > 0) {
        $n = Database::getInstance()->exec(
            "UPDATE orders SET delivery_type = 'company_delivery'
             WHERE deleted_at IS NULL AND (delivery_type IS NULL OR delivery_type = '')"
        );
        recordBackfill('orders.delivery_type', (int) $n);
        echo "  → Backfilled delivery_type: {$n} row(s)\n";
    }

    if ($apply) {
        $orderIds = Database::fetchAll('SELECT id FROM orders WHERE deleted_at IS NULL');
        $synced = 0;
        foreach ($orderIds as $row) {
            PaymentService::syncOrderBalance((int) $row['id']);
            $synced++;
        }
        recordBackfill('orders.syncOrderBalance (all)', $synced);
        echo "  → syncOrderBalance on {$synced} order(s)\n";
    }
} else {
    echo "[ORDERS] Skipped — table or delivery_type column missing\n";
}

// ─── TRIPS ────────────────────────────────────────────────────────────

if (tableExists('trips')) {
    $nullVehicle = countQuery(
        "SELECT COUNT(*) FROM trips
         WHERE deleted_at IS NULL AND status != 'cancelled'
         AND vehicle_id IS NULL
         AND tractor_number IS NOT NULL AND TRIM(tractor_number) != ''"
    );
    $nullVehicleAny = countQuery(
        "SELECT COUNT(*) FROM trips WHERE deleted_at IS NULL AND status != 'cancelled' AND vehicle_id IS NULL"
    );
    $missingVehicle = 0;
    if (tableExists('vehicles') && columnExists('trips', 'vehicle_id')) {
        $missingVehicle = countQuery(
            'SELECT COUNT(*) FROM trips t
             LEFT JOIN vehicles v ON v.id = t.vehicle_id
             WHERE t.deleted_at IS NULL AND t.vehicle_id IS NOT NULL AND v.id IS NULL'
        );
    }
    $badOrderRef = countQuery(
        'SELECT COUNT(*) FROM trips t
         LEFT JOIN orders o ON o.id = t.order_id
         WHERE t.deleted_at IS NULL AND t.order_id IS NOT NULL AND o.id IS NULL'
    );
    $customerOrderMismatch = countQuery(
        'SELECT COUNT(*) FROM trips t
         INNER JOIN orders o ON o.id = t.order_id
         WHERE t.deleted_at IS NULL AND t.customer_id != o.customer_id'
    );

    echo "[TRIPS] NULL vehicle_id (has tractor_number): {$nullVehicle}\n";
    echo "[TRIPS] NULL vehicle_id (all active): {$nullVehicleAny}\n";
    echo "[TRIPS] vehicle_id → missing vehicle: {$missingVehicle}\n";
    echo "[TRIPS] Invalid order_id reference: {$badOrderRef}\n";
    echo "[TRIPS] customer_id ≠ order.customer_id: {$customerOrderMismatch}\n";

    section('trips', $nullVehicleAny + $missingVehicle + $badOrderRef + $customerOrderMismatch, [
        'null_vehicle_with_tractor' => $nullVehicle,
        'null_vehicle_id'           => $nullVehicleAny,
        'missing_vehicle_ref'       => $missingVehicle,
        'invalid_order_ref'         => $badOrderRef,
        'customer_order_mismatch'   => $customerOrderMismatch,
    ]);

    if ($apply && tableExists('vehicles')) {
        $n1 = Database::getInstance()->exec(
            "INSERT IGNORE INTO vehicles (vehicle_number, vehicle_type, lifecycle_status, created_at)
             SELECT DISTINCT UPPER(TRIM(tractor_number)), 'tractor', 'active', NOW()
             FROM trips
             WHERE tractor_number IS NOT NULL AND TRIM(tractor_number) != '' AND deleted_at IS NULL"
        );
        recordBackfill('vehicles.from_tractor_number', (int) $n1);

        $n2 = Database::getInstance()->exec(
            "UPDATE trips t
             JOIN vehicles v ON UPPER(TRIM(v.vehicle_number)) = UPPER(TRIM(t.tractor_number))
             SET t.vehicle_id = v.id
             WHERE t.vehicle_id IS NULL AND t.deleted_at IS NULL
             AND t.tractor_number IS NOT NULL AND TRIM(t.tractor_number) != ''"
        );
        recordBackfill('trips.vehicle_id_from_tractor', (int) $n2);
        echo "  → Vehicle backfill: {$n1} vehicle(s) inserted, {$n2} trip(s) linked\n";
    }

    if ($missingVehicle > 0) {
        addManual('trips', 'Trips reference deleted/missing vehicle_id — set vehicle manually or clear vehicle_id', sampleIdsSimple(
            'SELECT t.id FROM trips t LEFT JOIN vehicles v ON v.id = t.vehicle_id
             WHERE t.deleted_at IS NULL AND t.vehicle_id IS NOT NULL AND v.id IS NULL'
        ));
    }
    if ($customerOrderMismatch > 0) {
        addManual('trips', 'Trip customer_id does not match linked order — verify data entry', sampleIdsSimple(
            'SELECT t.id FROM trips t INNER JOIN orders o ON o.id = t.order_id
             WHERE t.deleted_at IS NULL AND t.customer_id != o.customer_id'
        ));
    }
} else {
    echo "[TRIPS] Skipped — table missing\n";
}

// ─── VEHICLES ─────────────────────────────────────────────────────────

if (tableExists('vehicles')) {
    $nullLifecycle = columnExists('vehicles', 'lifecycle_status')
        ? countQuery("SELECT COUNT(*) FROM vehicles WHERE deleted_at IS NULL AND (lifecycle_status IS NULL OR lifecycle_status = '')")
        : 0;
    $orphanDriver = countQuery(
        'SELECT COUNT(*) FROM vehicles v
         LEFT JOIN drivers d ON d.id = v.current_driver_id
         WHERE v.deleted_at IS NULL AND v.current_driver_id IS NOT NULL AND d.id IS NULL'
    );
    echo "[VEHICLES] NULL lifecycle_status: {$nullLifecycle}\n";
    echo "[VEHICLES] current_driver_id → missing driver: {$orphanDriver}\n";
    section('vehicles', $nullLifecycle + $orphanDriver);

    if ($apply && $nullLifecycle > 0) {
        $n = Database::getInstance()->exec(
            "UPDATE vehicles SET lifecycle_status = 'active'
             WHERE lifecycle_status IS NULL OR lifecycle_status = ''"
        );
        recordBackfill('vehicles.lifecycle_status', (int) $n);
        echo "  → lifecycle_status backfilled: {$n}\n";
    }
    if ($orphanDriver > 0) {
        addManual('vehicles', 'Vehicle linked to missing driver — assign driver or clear current_driver_id', sampleIdsSimple(
            'SELECT v.id FROM vehicles v LEFT JOIN drivers d ON d.id = v.current_driver_id
             WHERE v.deleted_at IS NULL AND v.current_driver_id IS NOT NULL AND d.id IS NULL'
        ));
    }
}

// ─── DRIVERS ──────────────────────────────────────────────────────────

if (tableExists('drivers') && columnExists('drivers', 'is_active')) {
    $nullActive = countQuery('SELECT COUNT(*) FROM drivers WHERE is_active IS NULL');
    echo "[DRIVERS] NULL is_active: {$nullActive}\n";
    section('drivers', $nullActive);
    if ($apply && $nullActive > 0) {
        $n = Database::getInstance()->exec('UPDATE drivers SET is_active = 1 WHERE is_active IS NULL');
        recordBackfill('drivers.is_active', (int) $n);
        echo "  → is_active backfilled: {$n}\n";
    }
}

// ─── LABOURS ──────────────────────────────────────────────────────────

if (tableExists('labours') && columnExists('labours', 'is_active')) {
    $nullActive = countQuery('SELECT COUNT(*) FROM labours WHERE is_active IS NULL');
    echo "[LABOURS] NULL is_active: {$nullActive}\n";
    section('labours', $nullActive);
    if ($apply && $nullActive > 0) {
        $n = Database::getInstance()->exec('UPDATE labours SET is_active = 1 WHERE is_active IS NULL');
        recordBackfill('labours.is_active', (int) $n);
        echo "  → is_active backfilled: {$n}\n";
    }
}

// ─── INVOICES ─────────────────────────────────────────────────────────

if (tableExists('invoices')) {
    $nullBalance = countQuery(
        'SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND balance_amount IS NULL'
    );
    $balanceMismatch = countQuery(
        'SELECT COUNT(*) FROM invoices i
         WHERE i.deleted_at IS NULL
         AND ABS(i.balance_amount - GREATEST(0, i.total_amount - i.amount_received)) > ' . TOLERANCE
    );
    $receivedMismatch = 0;
    if (columnExists('customer_payments', 'payment_type')) {
        $receivedMismatch = countQuery(
            "SELECT COUNT(*) FROM invoices i
             WHERE i.deleted_at IS NULL
             AND ABS(i.amount_received - (
                 i.advance_received + COALESCE((
                     SELECT SUM(cp.amount) FROM customer_payments cp
                     WHERE cp.invoice_id = i.id AND cp.payment_type IN ('invoice','general') AND cp.deleted_at IS NULL
                 ), 0)
             )) > " . TOLERANCE
        );
    }
    $dupOrderInvoice = countQuery(
        'SELECT COUNT(*) FROM (
             SELECT order_id FROM invoices WHERE deleted_at IS NULL AND order_id IS NOT NULL
             GROUP BY order_id HAVING COUNT(*) > 1
         ) x'
    );

    echo "[INVOICES] NULL balance_amount: {$nullBalance}\n";
    echo "[INVOICES] balance_amount formula mismatch: {$balanceMismatch}\n";
    echo "[INVOICES] amount_received vs payments mismatch: {$receivedMismatch}\n";
    echo "[INVOICES] Duplicate active invoice per order: {$dupOrderInvoice}\n";
    section('invoices', $nullBalance + $balanceMismatch + $receivedMismatch + $dupOrderInvoice, [
        'null_balance'          => $nullBalance,
        'balance_mismatch'    => $balanceMismatch,
        'received_mismatch'   => $receivedMismatch,
        'duplicate_per_order' => $dupOrderInvoice,
    ]);

    if ($apply) {
        $invoiceIds = Database::fetchAll('SELECT id FROM invoices WHERE deleted_at IS NULL');
        $synced = 0;
        foreach ($invoiceIds as $row) {
            PaymentService::syncInvoiceBalance((int) $row['id']);
            $synced++;
        }
        recordBackfill('invoices.syncInvoiceBalance (all)', $synced);
        echo "  → syncInvoiceBalance on {$synced} invoice(s)\n";
    }

    if ($dupOrderInvoice > 0) {
        addManual('invoices', 'Multiple active invoices for same order — merge/cancel duplicates before migration 015 index', sampleIdsSimple(
            'SELECT MIN(id) as id FROM invoices WHERE deleted_at IS NULL AND order_id IS NOT NULL
             GROUP BY order_id HAVING COUNT(*) > 1'
        ));
    }
}

// ─── PAYMENTS ─────────────────────────────────────────────────────────

if (tableExists('customer_payments') && columnExists('customer_payments', 'payment_type')) {
    $nullType = countQuery(
        "SELECT COUNT(*) FROM customer_payments WHERE deleted_at IS NULL AND (payment_type IS NULL OR payment_type = '')"
    );
    $generalUnclassified = countQuery(
        "SELECT COUNT(*) FROM customer_payments WHERE deleted_at IS NULL AND payment_type = 'general'"
    );
    $invoiceTypeNoInvoice = countQuery(
        "SELECT COUNT(*) FROM customer_payments WHERE deleted_at IS NULL AND payment_type = 'invoice'
         AND (invoice_id IS NULL OR invoice_id = 0)"
    );
    $orphans = ReconciliationService::findOrphanPayments();
    $orphanCount = count($orphans);
    $badInvoiceRef = countQuery(
        'SELECT COUNT(*) FROM customer_payments cp
         LEFT JOIN invoices i ON i.id = cp.invoice_id
         WHERE cp.deleted_at IS NULL AND cp.invoice_id IS NOT NULL AND i.id IS NULL'
    );
    $advanceWithInvoice = countQuery(
        "SELECT COUNT(*) FROM customer_payments WHERE deleted_at IS NULL AND payment_type = 'advance'
         AND invoice_id IS NOT NULL AND invoice_id != 0"
    );

    echo "[PAYMENTS] NULL payment_type: {$nullType}\n";
    echo "[PAYMENTS] payment_type = general (legacy): {$generalUnclassified}\n";
    echo "[PAYMENTS] payment_type=invoice but no invoice_id: {$invoiceTypeNoInvoice}\n";
    echo "[PAYMENTS] Orphan payments (order invoiced, not linked): {$orphanCount}\n";
    echo "[PAYMENTS] invoice_id → missing invoice: {$badInvoiceRef}\n";
    echo "[PAYMENTS] advance with invoice_id set: {$advanceWithInvoice}\n";
    section('payments', $nullType + $invoiceTypeNoInvoice + $orphanCount + $badInvoiceRef + $advanceWithInvoice, [
        'null_payment_type'       => $nullType,
        'general_legacy'          => $generalUnclassified,
        'invoice_type_no_invoice' => $invoiceTypeNoInvoice,
        'orphan_payments'         => $orphanCount,
        'missing_invoice_ref'     => $badInvoiceRef,
        'advance_with_invoice_id' => $advanceWithInvoice,
    ]);

    if ($apply) {
        $n1 = Database::getInstance()->exec(
            "UPDATE customer_payments SET payment_type = 'invoice'
             WHERE deleted_at IS NULL AND invoice_id IS NOT NULL
             AND (payment_type = 'general' OR payment_type IS NULL OR payment_type = '')"
        );
        recordBackfill('payments.type_invoice', (int) $n1);

        $n2 = Database::getInstance()->exec(
            "UPDATE customer_payments SET payment_type = 'advance'
             WHERE deleted_at IS NULL AND order_id IS NOT NULL
             AND (invoice_id IS NULL OR invoice_id = 0)
             AND (payment_type = 'general' OR payment_type IS NULL OR payment_type = '')"
        );
        recordBackfill('payments.type_advance', (int) $n2);

        $n3 = Database::getInstance()->exec(
            "UPDATE customer_payments cp
             INNER JOIN orders o ON o.id = cp.order_id AND o.deleted_at IS NULL
             INNER JOIN invoices i ON i.order_id = o.id AND i.deleted_at IS NULL
             SET cp.invoice_id = i.id, cp.payment_type = 'invoice', cp.order_id = NULL, cp.updated_at = NOW()
             WHERE cp.deleted_at IS NULL
             AND (cp.invoice_id IS NULL OR cp.invoice_id = 0)
             AND cp.payment_type != 'advance'
             AND (cp.payment_type IN ('invoice', 'general') OR cp.payment_type IS NULL OR cp.payment_type = '')"
        );
        recordBackfill('payments.link_orphan_to_invoice', (int) $n3);
        echo "  → payment_type backfill: invoice={$n1}, advance={$n2}, orphan link={$n3}\n";
    }

    if ($invoiceTypeNoInvoice > 0) {
        addManual('payments', 'payment_type=invoice but invoice_id missing — link to correct invoice manually', sampleIdsSimple(
            "SELECT id FROM customer_payments WHERE deleted_at IS NULL AND payment_type = 'invoice'
             AND (invoice_id IS NULL OR invoice_id = 0)"
        ));
    }
    if ($badInvoiceRef > 0) {
        addManual('payments', 'invoice_id points to deleted/missing invoice', sampleIdsSimple(
            'SELECT cp.id FROM customer_payments cp
             LEFT JOIN invoices i ON i.id = cp.invoice_id
             WHERE cp.deleted_at IS NULL AND cp.invoice_id IS NOT NULL AND i.id IS NULL'
        ));
    }
    if ($advanceWithInvoice > 0) {
        addManual('payments', 'Advance payment has invoice_id — verify classification; clear invoice_id if true advance', sampleIdsSimple(
            "SELECT id FROM customer_payments WHERE deleted_at IS NULL AND payment_type = 'advance'
             AND invoice_id IS NOT NULL AND invoice_id != 0"
        ));
    }
}

// ─── CUSTOMER LEDGER ──────────────────────────────────────────────────

if (tableExists('customer_ledger')) {
    $statusFilter = columnExists('customer_ledger', 'status')
        ? "AND (status IS NULL OR status NOT IN ('deleted','reversed'))"
        : '';

    $invalidPaymentRef = countQuery(
        "SELECT COUNT(*) FROM customer_ledger cl
         LEFT JOIN customer_payments cp ON cp.id = cl.reference_id
         WHERE cl.reference_type = 'payment' {$statusFilter} AND cp.id IS NULL"
    );
    $invalidInvoiceRef = countQuery(
        "SELECT COUNT(*) FROM customer_ledger cl
         LEFT JOIN invoices i ON i.id = cl.reference_id
         WHERE cl.reference_type = 'invoice' {$statusFilter} AND i.id IS NULL"
    );
    $invalidOrderRef = countQuery(
        "SELECT COUNT(*) FROM customer_ledger cl
         LEFT JOIN orders o ON o.id = cl.reference_id
         WHERE cl.reference_type = 'order' {$statusFilter} AND o.id IS NULL"
    );
    $invalidTripRef = countQuery(
        "SELECT COUNT(*) FROM customer_ledger cl
         LEFT JOIN trips t ON t.id = cl.reference_id
         WHERE cl.reference_type = 'trip' {$statusFilter} AND t.id IS NULL"
    );
    $nullStatus = columnExists('customer_ledger', 'status')
        ? countQuery("SELECT COUNT(*) FROM customer_ledger WHERE status IS NULL OR status = ''")
        : 0;

    $balanceMismatch = 0;
    $mismatchSamples = [];
    $allCustomers = [];
    if (tableExists('customers')) {
        $allCustomers = Database::fetchAll(
            'SELECT id, name, current_balance FROM customers WHERE deleted_at IS NULL'
        );
        foreach ($allCustomers as $c) {
            $cid = (int) $c['id'];
            $sum = LedgerService::sumCustomerLedgerNet($cid);
            $cached = round(max(0, (float) $c['current_balance']), 2);
            if (abs($cached - $sum) > TOLERANCE) {
                $balanceMismatch++;
                if (count($mismatchSamples) < 15) {
                    $mismatchSamples[] = ['id' => $cid, 'name' => $c['name'], 'cached' => $cached, 'ledger' => $sum];
                }
            }
        }
    }

    echo "[LEDGER] Invalid payment reference: {$invalidPaymentRef}\n";
    echo "[LEDGER] Invalid invoice reference: {$invalidInvoiceRef}\n";
    echo "[LEDGER] Invalid order reference: {$invalidOrderRef}\n";
    echo "[LEDGER] Invalid trip reference: {$invalidTripRef}\n";
    echo "[LEDGER] NULL status: {$nullStatus}\n";
    echo "[LEDGER] Customer balance cache mismatch: {$balanceMismatch}\n";
    section('customer_ledger', $invalidPaymentRef + $invalidInvoiceRef + $invalidOrderRef + $invalidTripRef + $nullStatus + $balanceMismatch, [
        'invalid_payment_ref'  => $invalidPaymentRef,
        'invalid_invoice_ref'  => $invalidInvoiceRef,
        'invalid_order_ref'    => $invalidOrderRef,
        'invalid_trip_ref'     => $invalidTripRef,
        'null_status'          => $nullStatus,
        'balance_cache_mismatch' => $balanceMismatch,
        'balance_samples'      => $mismatchSamples,
    ]);

    if ($apply && $nullStatus > 0) {
        $n = Database::getInstance()->exec(
            "UPDATE customer_ledger SET status = 'active' WHERE status IS NULL OR status = ''"
        );
        recordBackfill('customer_ledger.status', (int) $n);
    }

    if ($apply && $allCustomers !== []) {
        $rebuilt = 0;
        foreach ($allCustomers as $c) {
            LedgerService::rebuildCustomerBalanceFromLedger((int) $c['id']);
            $rebuilt++;
        }
        recordBackfill('customers.rebuild_from_ledger (all)', $rebuilt);
        echo "  → rebuildCustomerBalanceFromLedger on {$rebuilt} customer(s)\n";
    }

    $ledgerRefQueries = [
        'payment' => "SELECT cl.id FROM customer_ledger cl
                      LEFT JOIN customer_payments x ON x.id = cl.reference_id
                      WHERE cl.reference_type = 'payment' AND x.id IS NULL",
        'invoice' => "SELECT cl.id FROM customer_ledger cl
                      LEFT JOIN invoices x ON x.id = cl.reference_id
                      WHERE cl.reference_type = 'invoice' AND x.id IS NULL",
        'order'   => "SELECT cl.id FROM customer_ledger cl
                      LEFT JOIN orders x ON x.id = cl.reference_id
                      WHERE cl.reference_type = 'order' AND x.id IS NULL",
        'trip'    => "SELECT cl.id FROM customer_ledger cl
                      LEFT JOIN trips x ON x.id = cl.reference_id
                      WHERE cl.reference_type = 'trip' AND x.id IS NULL",
    ];
    foreach ($ledgerRefQueries as $type => $sql) {
        $cnt = match ($type) {
            'payment' => $invalidPaymentRef,
            'invoice' => $invalidInvoiceRef,
            'order'   => $invalidOrderRef,
            'trip'    => $invalidTripRef,
            default   => 0,
        };
        if ($cnt > 0) {
            addManual(
                'customer_ledger',
                "Ledger rows with invalid {$type} reference_id — review in Accounting Corrections",
                sampleIdsSimple($sql)
            );
        }
    }
}

// ─── OUTSTANDING KPI cross-check ──────────────────────────────────────

if (tableExists('invoices') && tableExists('customers')) {
    $invoiceOutstanding = (float) Database::fetchColumn(
        'SELECT COALESCE(SUM(balance_amount), 0) FROM invoices
         WHERE deleted_at IS NULL AND balance_amount > 0.01'
    );
    $customerOutstanding = (float) Database::fetchColumn(
        'SELECT COALESCE(SUM(current_balance), 0) FROM customers
         WHERE deleted_at IS NULL AND current_balance > 0'
    );
    $kpiDiff = abs($invoiceOutstanding - $customerOutstanding);
    echo "[OUTSTANDING] Invoice balance sum: " . number_format($invoiceOutstanding, 2) . "\n";
    echo "[OUTSTANDING] Customer current_balance sum: " . number_format($customerOutstanding, 2) . "\n";
    echo "[OUTSTANDING] Difference (expected — different metrics): " . number_format($kpiDiff, 2) . "\n";
    section('outstanding', $kpiDiff > 1000 ? 1 : 0, [
        'invoice_outstanding'   => $invoiceOutstanding,
        'customer_outstanding'  => $customerOutstanding,
        'difference'            => $kpiDiff,
        'note'                  => 'These KPIs measure different things; large gap may indicate stale balances',
    ]);
}

// ─── DELIVERY CHALLANS ────────────────────────────────────────────────

if (tableExists('delivery_challans')) {
    $missingTrip = countQuery(
        'SELECT COUNT(*) FROM delivery_challans dc
         LEFT JOIN trips t ON t.id = dc.trip_id WHERE t.id IS NULL'
    );
    $flagNoChallan = countQuery(
        'SELECT COUNT(*) FROM trips t
         LEFT JOIN delivery_challans dc ON dc.trip_id = t.id
         WHERE t.deleted_at IS NULL AND t.challan_generated = 1 AND t.status != ?
         AND dc.id IS NULL',
        ['cancelled']
    );
    $challanNoTrip = countQuery(
        'SELECT COUNT(*) FROM trips t
         INNER JOIN delivery_challans dc ON dc.trip_id = t.id
         WHERE t.deleted_at IS NULL AND t.challan_generated = 0'
    );
    $emptyVehicleNo = countQuery(
        "SELECT COUNT(*) FROM delivery_challans WHERE vehicle_no IS NULL OR TRIM(vehicle_no) = ''"
    );

    echo "[CHALLANS] Missing trip reference: {$missingTrip}\n";
    echo "[CHALLANS] challan_generated=1 but no challan row: {$flagNoChallan}\n";
    echo "[CHALLANS] Has challan but challan_generated=0: {$challanNoTrip}\n";
    echo "[CHALLANS] Empty vehicle_no: {$emptyVehicleNo}\n";
    section('delivery_challans', $missingTrip + $flagNoChallan + $challanNoTrip + $emptyVehicleNo);

    if ($apply && $emptyVehicleNo > 0) {
        $n = Database::getInstance()->exec(
            "UPDATE delivery_challans dc
             INNER JOIN trips t ON t.id = dc.trip_id
             LEFT JOIN vehicles v ON v.id = t.vehicle_id
             SET dc.vehicle_no = COALESCE(v.vehicle_number, t.tractor_number, dc.vehicle_no)
             WHERE (dc.vehicle_no IS NULL OR TRIM(dc.vehicle_no) = '')
             AND (v.vehicle_number IS NOT NULL OR t.tractor_number IS NOT NULL)"
        );
        recordBackfill('delivery_challans.vehicle_no', (int) $n);
        echo "  → challan vehicle_no backfilled: {$n}\n";
    }

    if ($flagNoChallan > 0) {
        addManual('delivery_challans', 'Trip flagged challan_generated=1 but no delivery_challans row — regenerate challan or reset flag manually', sampleIdsSimple(
            'SELECT t.id FROM trips t LEFT JOIN delivery_challans dc ON dc.trip_id = t.id
             WHERE t.deleted_at IS NULL AND t.challan_generated = 1 AND t.status != ? AND dc.id IS NULL',
            ['cancelled']
        ));
    }
    if ($challanNoTrip > 0) {
        addManual('delivery_challans', 'Challan exists but trip.challan_generated=0 — set flag to 1 if challan is valid', sampleIdsSimple(
            'SELECT t.id FROM trips t INNER JOIN delivery_challans dc ON dc.trip_id = t.id
             WHERE t.deleted_at IS NULL AND t.challan_generated = 0 LIMIT 15'
        ));
    }
}

// ─── DOCUMENTS ────────────────────────────────────────────────────────

if (tableExists('documents')) {
    $orphanDocs = 0;
    $orphanSamples = [];
    $entityMap = [
        'customer' => 'customers',
        'driver'   => 'drivers',
        'labour'   => 'labours',
        'trip'     => 'trips',
        'expense'  => 'expenses',
        'diesel'   => 'diesel_purchases',
    ];
    foreach ($entityMap as $type => $table) {
        if (!tableExists($table)) {
            continue;
        }
        $cnt = countQuery(
            "SELECT COUNT(*) FROM documents d
             LEFT JOIN {$table} e ON e.id = d.entity_id
             WHERE d.entity_type = ? AND e.id IS NULL",
            [$type]
        );
        $orphanDocs += $cnt;
    }
    $missingFile = 0;
    $uploadRoot = $root . '/public/uploads/documents';
    $docs = Database::fetchAll('SELECT id, entity_type, file_name FROM documents LIMIT 5000');
    foreach ($docs as $doc) {
        $path = $uploadRoot . '/' . $doc['entity_type'] . '/' . $doc['file_name'];
        if (!is_file($path)) {
            $missingFile++;
        }
    }

    echo "[DOCUMENTS] Orphan entity references: {$orphanDocs}\n";
    echo "[DOCUMENTS] Missing files on disk (sampled): {$missingFile}\n";
    section('documents', $orphanDocs + $missingFile);

    if ($orphanDocs > 0) {
        addManual('documents', 'Document points to deleted/missing entity — re-upload or delete document record manually');
    }
    if ($missingFile > 0) {
        addManual('documents', 'Document file missing from public/uploads/documents — restore from backup or re-upload');
    }
}

// ─── REPORTS / RECONCILIATION ─────────────────────────────────────────

try {
    $recon = ReconciliationService::run();
    $failedInvoices = (int) ($recon['summary']['invoices_failed'] ?? 0);
    $orphanPay = count($recon['orphan_payments'] ?? []);
    $dupLedger = count($recon['duplicate_ledger'] ?? []);
    $dupPay = count($recon['duplicate_payments'] ?? []);
    $systemFails = 0;
    foreach ($recon['system_checks'] ?? [] as $check) {
        if (empty($check['pass'])) {
            $systemFails++;
        }
    }

    echo "[REPORTS] Reconciliation failed invoices: {$failedInvoices}\n";
    echo "[REPORTS] Orphan payments (post-audit): {$orphanPay}\n";
    echo "[REPORTS] Duplicate ledger entries: {$dupLedger}\n";
    echo "[REPORTS] Duplicate payment numbers: {$dupPay}\n";
    echo "[REPORTS] System check failures: {$systemFails}\n";
    section('reports_reconciliation', $failedInvoices + $orphanPay + $dupLedger + $dupPay + $systemFails, [
        'failed_invoices'     => $failedInvoices,
        'orphan_payments'     => $orphanPay,
        'duplicate_ledger'    => $dupLedger,
        'duplicate_payments'  => $dupPay,
        'system_failures'     => $systemFails,
        'billing_policy'      => $recon['billing_policy'] ?? null,
    ]);

    if ($failedInvoices > 0) {
        addManual('reports', 'Run Accounting → Reconciliation and fix failed invoice audits individually');
    }
    if ($dupPay > 0) {
        addManual('reports', 'Duplicate payment_no values — verify and merge duplicates manually');
    }
} catch (Throwable $e) {
    echo "[REPORTS] Reconciliation skipped: {$e->getMessage()}\n";
    section('reports_reconciliation', 0, ['error' => $e->getMessage()]);
}

// ─── SUMMARY ──────────────────────────────────────────────────────────

$totalIssues = 0;
foreach ($audit['sections'] as $sec) {
    $totalIssues += (int) ($sec['issue_count'] ?? 0);
}
$manualCount = count($audit['manual']);
$audit['summary'] = [
    'total_issue_count'    => $totalIssues,
    'manual_corrections'   => $manualCount,
    'backfill_applied'     => $apply,
    'rows_updated'         => $audit['backfill']['rows_updated'],
];

echo "\n=== Summary ===\n";
echo "Total issue flags: {$totalIssues}\n";
echo "Manual corrections needed: {$manualCount}\n";
if ($apply && $audit['backfill']['rows_updated'] !== []) {
    echo "Rows updated:\n";
    foreach ($audit['backfill']['rows_updated'] as $label => $n) {
        echo "  {$label}: {$n}\n";
    }
}

// ─── REPORT FILE ──────────────────────────────────────────────────────

$outPath = $reportPath ?? ($root . '/docs/DATA_INTEGRITY_REPORT.md');
$reportMd = buildReportMarkdown($audit);
$reportDir = dirname($outPath);
if (!is_dir($reportDir)) {
    mkdir($reportDir, 0755, true);
}
file_put_contents($outPath, $reportMd);
echo "\nReport written: {$outPath}\n";

exit($totalIssues > 0 || $manualCount > 0 ? 1 : 0);

/** @param array<string, mixed> $audit */
function buildReportMarkdown(array $audit): string
{
    $lines = [];
    $lines[] = '# Data Integrity Report';
    $lines[] = '';
    $lines[] = '**Generated:** ' . ($audit['generated_at'] ?? '');
    $lines[] = '**Database:** ' . ($audit['database'] ?? '');
    $lines[] = '**Apply mode:** ' . (($audit['apply_mode'] ?? false) ? 'yes' : 'audit only');
    $lines[] = '';

    $lines[] = '## 1. Missing / incompatible data';
    $lines[] = '';
    foreach ($audit['sections'] as $name => $sec) {
        $lines[] = '### ' . ucfirst(str_replace('_', ' ', $name));
        $lines[] = '';
        $lines[] = '| Check | Count |';
        $lines[] = '|-------|-------|';
        foreach ($sec as $key => $val) {
            if ($key === 'issue_count' || $key === 'balance_samples') {
                continue;
            }
            if (is_scalar($val)) {
                $lines[] = '| ' . str_replace('_', ' ', $key) . ' | ' . $val . ' |';
            }
        }
        $lines[] = '| **Total issues** | **' . ($sec['issue_count'] ?? 0) . '** |';
        $lines[] = '';
    }

    $lines[] = '## 2. Backfill SQL';
    $lines[] = '';
    $lines[] = 'Run in order:';
    $lines[] = '';
    $lines[] = '1. `database/migrations/017_data_backfill_legacy.sql` (UPDATE-only, phpMyAdmin safe)';
    $lines[] = '2. `php tools/data-migration-audit.php --apply` (ledger rebuild + PaymentService sync)';
    $lines[] = '';

    $lines[] = '## 3. Rows updated' . (($audit['apply_mode'] ?? false) ? '' : ' (run --apply to populate)');
    $lines[] = '';
    $rows = $audit['backfill']['rows_updated'] ?? [];
    if ($rows === []) {
        $lines[] = '_No backfill applied in this run._';
    } else {
        $lines[] = '| Operation | Rows |';
        $lines[] = '|-----------|------|';
        foreach ($rows as $label => $n) {
            $lines[] = '| ' . $label . ' | ' . $n . ' |';
        }
    }
    $lines[] = '';

    $lines[] = '## 4. Remaining manual corrections';
    $lines[] = '';
    $manual = $audit['manual'] ?? [];
    if ($manual === []) {
        $lines[] = '_None — data is compatible with the new workflow._';
    } else {
        foreach ($manual as $i => $m) {
            $lines[] = ($i + 1) . '. **' . ($m['category'] ?? '') . ':** ' . ($m['detail'] ?? '');
            if (!empty($m['sample_ids'])) {
                $lines[] = '   - Sample IDs: `' . implode('`, `', $m['sample_ids']) . '`';
            }
            $lines[] = '';
        }
    }

    $lines[] = '## 5. Required migrations';
    $lines[] = '';
    $lines[] = '| Step | File | Purpose |';
    $lines[] = '|------|------|---------|';
    $lines[] = '| 1 | `016_upgrade_legacy_database.sql` | Schema parity (already run) |';
    $lines[] = '| 2 | `017_data_backfill_legacy.sql` | Data UPDATE backfills |';
    $lines[] = '| 3 | `data-migration-audit.php --apply` | Ledger + invoice/order sync |';
    $lines[] = '';

    $lines[] = '## 6. Verification';
    $lines[] = '';
    $lines[] = '- [ ] Dashboard loads without HTTP 500';
    $lines[] = '- [ ] `php tools/schema-audit.php` exit 0';
    $lines[] = '- [ ] `php tools/data-migration-audit.php` exit 0 after --apply';
    $lines[] = '- [ ] Accounting → Reconciliation shows no failed invoices';
    $lines[] = '- [ ] `php tools/p0-regression.php` pass';
    $lines[] = '';

    return implode("\n", $lines) . "\n";
}
