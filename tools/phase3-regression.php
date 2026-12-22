<?php
/**
 * Phase 3 delivery workflow — static regression checks (run on server with PHP CLI).
 *
 * Usage: php tools/phase3-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/config/bootstrap.php';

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

echo "=== Phase 3 Delivery Workflow Regression ===\n\n";

// Scenario 3: Pickup invoice blocked without pickup details
$mockPickupPending = [
    'id' => 1,
    'status' => 'running',
    'delivery_type' => 'customer_pickup',
    'quantity' => 10,
    'pickup_date' => null,
    'received_by' => null,
];
check(
    'Scenario 3: Pickup invoice blocked without pickup details',
    !DeliveryWorkflowService::hasPickupDetails($mockPickupPending)
    && !(new OrderModel())->canGenerateInvoice(0, $mockPickupPending)
);

$mockPickupDone = array_merge($mockPickupPending, [
    'pickup_date' => date('Y-m-d'),
    'received_by' => 'Test Person',
]);
check(
    'Scenario 2 prep: Pickup details satisfy eligibility (no existing invoice)',
    DeliveryWorkflowService::hasPickupDetails($mockPickupDone)
);

// Scenario 4: Company delivery invoice blocked without completion/challans
$mockCompanyPending = [
    'id' => 2,
    'status' => 'running',
    'delivery_type' => 'company_delivery',
    'quantity' => 10,
];
check(
    'Scenario 4: Company delivery invoice blocked when running with no trips',
    !(new OrderModel())->canGenerateInvoice(0, $mockCompanyPending)
);

// Workflow routing
check(
    'Company delivery is default type label',
    DeliveryWorkflowService::deliveryTypeLabel(['delivery_type' => 'company_delivery']) === 'Company Delivery'
);
check(
    'Customer pickup type label',
    DeliveryWorkflowService::deliveryTypeLabel(['delivery_type' => 'customer_pickup']) === 'Customer Pickup'
);

// Dashboard stats query (requires DB)
try {
    $stats = DeliveryWorkflowService::dashboardStats();
    check(
        'Dashboard stats return expected keys',
        isset($stats['company_delivery_orders'], $stats['today_pickups'])
    );
} catch (Throwable $e) {
    check('Dashboard stats query', false, $e->getMessage());
}

// Migration columns (requires DB)
try {
    $cols = Database::fetchAll(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'
         AND COLUMN_NAME IN ('delivery_type','pickup_date','pickup_time','received_by','pickup_vehicle_no','pickup_remarks')"
    );
    check('Migration columns exist on orders table', count($cols) === 6, 'found ' . count($cols) . '/6');
} catch (Throwable $e) {
    check('Migration columns check', false, $e->getMessage());
}

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
