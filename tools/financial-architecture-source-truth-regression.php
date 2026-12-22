<?php
/**
 * Financial Architecture & Source of Truth Regression Suite
 * 
 * Tests the canonical financial rules:
 *   a. customer balance ₹0 remains ₹0 after settlement
 *   b. creating an order after settlement does not create receivable
 *   c. invoice creates receivable
 *   d. payment clears invoice and customer balance
 *   e. advance + future invoice + allocation works correctly (no duplicate cash/credit)
 *   f. reversed payment does not recreate incorrect balance
 *   g. customer UI, customer ledger, invoice outstanding and accounting show same financial position
 *   h. BillingPolicy order/trip disabled for customer receivables
 *
 * Run: php tools/financial-architecture-source-truth-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');

require_once APP_PATH . '/Helpers/functions.php';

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

echo "====================================================================\n";
echo "  Bagde ERP — Financial Architecture Source of Truth Regression\n";
echo "====================================================================\n\n";

// ----------------------------------------------------
// SECTION 1: Static Architecture & Policy Verification
// ----------------------------------------------------
echo "--- 1. Canonical Policy & Codebase Invariants ---\n";

check('BillingPolicy::billOnOrder is FALSE', BillingPolicy::billOnOrder() === false);
check('BillingPolicy::billOnTrip is FALSE', BillingPolicy::billOnTrip() === false);
check('BillingPolicy::billOnInvoice is TRUE', BillingPolicy::billOnInvoice() === true);
check('BillingPolicy::active is INVOICE', BillingPolicy::active() === BillingPolicy::INVOICE);

$orderModelSrc = file_get_contents(APP_PATH . '/Models/OrderModel.php');
check('OrderModel createOrder does not post ledger debit', !str_contains($orderModelSrc, "addCustomerEntry(\n                    (int) \$data['customer_id'], \$data['order_date'], 'order'"));
check('OrderModel increaseQuantity does not post ledger debit', !str_contains($orderModelSrc, "addCustomerEntry(\n                    (int) \$order['customer_id'],\n                    date('Y-m-d'),\n                    'order'"));

$ledgerServiceSrc = file_get_contents(APP_PATH . '/Helpers/LedgerService.php');
check('LedgerService applyTripFinancials does not post customer ledger debit', !str_contains($ledgerServiceSrc, "addCustomerEntry(\n                (int) \$data['customer_id'],\n                \$data['trip_date'],\n                'trip'"));

$settingsViewSrc = file_get_contents(APP_PATH . '/Views/settings/index.php');
check('Settings view disables selection of order/trip billing', str_contains($settingsViewSrc, 'Billing by Invoice (Canonical') && !str_contains($settingsViewSrc, '<option value="order"'));

$settingsCtrlSrc = file_get_contents(APP_PATH . '/Controllers/SettingsController.php');
check('SettingsController locks billing_policy to invoice', str_contains($settingsCtrlSrc, "\$value = 'invoice'"));

// ----------------------------------------------------
// SECTION 2: Full End-to-End Accounting Flow in SQLite
// ----------------------------------------------------
echo "\n--- 2. End-to-End Accounting Flow Execution (In-Memory DB) ---\n";

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Register custom SQL functions for SQLite compatibility
$pdo->sqliteCreateFunction('now', static fn() => date('Y-m-d H:i:s'));
$pdo->sqliteCreateFunction('curdate', static fn() => date('Y-m-d'));
$pdo->sqliteCreateFunction('date_sub', static function ($dt, $interval) {
    return date('Y-m-d H:i:s', strtotime('-2 minutes'));
}, 2);

Database::setInstance($pdo);

// Initialize schema
$pdo->exec("
    CREATE TABLE settings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        setting_key TEXT UNIQUE,
        setting_value TEXT,
        setting_group TEXT,
        created_at TEXT,
        updated_at TEXT
    );
    INSERT INTO settings (setting_key, setting_value, setting_group) VALUES ('billing_policy', 'invoice', 'accounting');

    CREATE TABLE customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_code TEXT UNIQUE,
        name TEXT,
        mobile TEXT,
        email TEXT,
        address TEXT,
        city TEXT,
        state TEXT,
        pincode TEXT,
        gst_number TEXT,
        opening_balance REAL DEFAULT 0,
        balance_type TEXT DEFAULT 'dr',
        current_balance REAL DEFAULT 0,
        credit_limit REAL DEFAULT 0,
        notes TEXT,
        is_active INTEGER DEFAULT 1,
        created_at TEXT,
        updated_at TEXT,
        deleted_at TEXT
    );

    CREATE TABLE materials (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        material_code TEXT UNIQUE,
        name TEXT,
        unit TEXT DEFAULT 'trip',
        rate REAL DEFAULT 0,
        is_active INTEGER DEFAULT 1,
        created_at TEXT,
        updated_at TEXT,
        deleted_at TEXT
    );
    INSERT INTO materials (id, material_code, name, unit, rate) VALUES (1, 'MAT-001', 'River Sand', 'trip', 3000.0);

    CREATE TABLE orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_no TEXT UNIQUE,
        order_date TEXT,
        customer_id INTEGER,
        material_id INTEGER,
        quantity REAL,
        unit TEXT DEFAULT 'trip',
        rate REAL,
        labour_charge_per_unit REAL DEFAULT 0,
        total_amount REAL,
        advance_amount REAL DEFAULT 0,
        discount_amount REAL DEFAULT 0,
        net_amount REAL,
        trips_completed INTEGER DEFAULT 0,
        trips_remaining REAL DEFAULT 0,
        amount_received REAL DEFAULT 0,
        balance_amount REAL DEFAULT 0,
        status TEXT DEFAULT 'running',
        delivery_type TEXT DEFAULT 'company_delivery',
        remarks TEXT,
        created_by INTEGER,
        created_at TEXT,
        updated_at TEXT,
        deleted_at TEXT
    );

    CREATE TABLE customer_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_id INTEGER,
        transaction_date TEXT,
        reference_type TEXT,
        reference_id INTEGER,
        reference_no TEXT,
        description TEXT,
        debit REAL DEFAULT 0,
        credit REAL DEFAULT 0,
        balance REAL DEFAULT 0,
        status TEXT DEFAULT 'active',
        created_at TEXT
    );

    CREATE TABLE customer_payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        payment_no TEXT UNIQUE,
        customer_id INTEGER,
        order_id INTEGER,
        invoice_id INTEGER,
        payment_type TEXT DEFAULT 'general',
        payment_date TEXT,
        amount REAL,
        status TEXT DEFAULT 'active',
        payment_mode TEXT DEFAULT 'cash',
        reference_no TEXT,
        transaction_reference TEXT,
        bank_reference TEXT,
        gateway_reference TEXT,
        bank_name TEXT,
        cheque_no TEXT,
        cheque_date TEXT,
        remarks TEXT,
        created_by INTEGER,
        created_at TEXT,
        updated_at TEXT,
        deleted_at TEXT
    );

    CREATE TABLE order_payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER,
        customer_payment_id INTEGER,
        amount REAL,
        payment_date TEXT,
        created_at TEXT
    );

    CREATE TABLE invoices (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        invoice_no TEXT UNIQUE,
        invoice_type TEXT DEFAULT 'tax',
        invoice_date TEXT,
        customer_id INTEGER,
        order_id INTEGER,
        subtotal REAL DEFAULT 0,
        discount REAL DEFAULT 0,
        cgst_amount REAL DEFAULT 0,
        sgst_amount REAL DEFAULT 0,
        igst_amount REAL DEFAULT 0,
        total_amount REAL DEFAULT 0,
        advance_received REAL DEFAULT 0,
        amount_received REAL DEFAULT 0,
        balance_amount REAL DEFAULT 0,
        remarks TEXT,
        created_by INTEGER,
        created_at TEXT,
        updated_at TEXT,
        deleted_at TEXT
    );

    CREATE TABLE invoice_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        invoice_id INTEGER,
        trip_id INTEGER,
        material_id INTEGER,
        description TEXT,
        quantity REAL,
        unit TEXT,
        rate REAL,
        amount REAL
    );

    CREATE TABLE cash_book (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        transaction_date TEXT,
        reference_type TEXT,
        reference_id INTEGER,
        reference_no TEXT,
        description TEXT,
        receipt REAL DEFAULT 0,
        payment REAL DEFAULT 0,
        balance REAL DEFAULT 0,
        status TEXT DEFAULT 'active',
        created_at TEXT
    );

    CREATE TABLE bank_book (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        transaction_date TEXT,
        reference_type TEXT,
        reference_id INTEGER,
        reference_no TEXT,
        description TEXT,
        deposit REAL DEFAULT 0,
        withdrawal REAL DEFAULT 0,
        balance REAL DEFAULT 0,
        status TEXT DEFAULT 'active',
        created_at TEXT
    );

    CREATE TABLE accounting_corrections (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ledger_type TEXT,
        ledger_id INTEGER DEFAULT 0,
        action TEXT,
        old_data TEXT,
        new_data TEXT,
        reason TEXT,
        performed_by INTEGER,
        performed_at TEXT,
        ip_address TEXT,
        user_agent TEXT
    );

    CREATE TABLE auto_sequences (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        type TEXT UNIQUE,
        prefix TEXT,
        last_number INTEGER DEFAULT 0,
        padding INTEGER DEFAULT 6
    );
    INSERT INTO auto_sequences (type, prefix, last_number, padding) VALUES
    ('order', 'ORD-', 0, 6),
    ('trip', 'TRP-', 0, 6),
    ('invoice', 'INV-', 0, 6),
    ('challan', 'DC-', 0, 6),
    ('labour_payment', 'LPR-', 0, 6),
    ('customer_payment', 'CPY-', 0, 6),
    ('driver_payment', 'DPR-', 0, 6),
    ('customer', 'CUS-', 0, 4),
    ('stock_purchase', 'STK-', 0, 6);

    CREATE TABLE trips (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        trip_no TEXT UNIQUE,
        trip_date TEXT,
        order_id INTEGER,
        customer_id INTEGER,
        vehicle_id INTEGER,
        driver_id INTEGER,
        material_id INTEGER,
        source_location TEXT,
        destination_location TEXT,
        billing_type TEXT,
        rate REAL,
        driver_trip_rate REAL DEFAULT 0,
        labour_charge REAL DEFAULT 0,
        labour_party_id INTEGER,
        diesel_litres REAL DEFAULT 0,
        diesel_amount REAL DEFAULT 0,
        toll_amount REAL DEFAULT 0,
        other_expenses REAL DEFAULT 0,
        total_revenue REAL DEFAULT 0,
        total_expense REAL DEFAULT 0,
        net_profit REAL DEFAULT 0,
        invoice_generated INTEGER DEFAULT 0,
        status TEXT DEFAULT 'completed',
        remarks TEXT,
        created_by INTEGER,
        created_at TEXT,
        updated_at TEXT,
        deleted_at TEXT
    );
");

// --- Scenario A: Customer balance ₹0 remains ₹0 after settlement ---
echo "\nTest A: Customer balance ₹0 remains ₹0 after settlement\n";
$customerModel = new CustomerModel();
$customerId = $customerModel->createCustomer([
    'name'            => 'Ramesh Patel',
    'mobile'          => '9876543210',
    'opening_balance' => 0,
    'balance_type'    => 'dr',
]);

$custBalance = LedgerService::customerBalance($customerId);
$ledgerNet = LedgerService::sumCustomerLedgerNet($customerId);
$invoiceOut = OutstandingService::invoiceOutstandingTotal($customerId);
check('Scenario A: Initial customer balance is ₹0', $custBalance === 0.0 && $ledgerNet === 0.0 && $invoiceOut === 0.0);

// --- Scenario B: Creating an order after settlement does not create receivable ---
echo "\nTest B: Creating an order after settlement does not create receivable\n";
$orderModel = new OrderModel();
$orderId = $orderModel->createOrder([
    'customer_id'   => $customerId,
    'material_id'   => 1,
    'order_date'    => '2026-09-26',
    'quantity'      => 5.0,
    'unit'          => 'trip',
    'rate'          => 3000.0,
    'advance_amount'=> 0.0,
    'remarks'       => 'Order 1 - Sand delivery',
]);

$custBalanceAfterOrder = LedgerService::customerBalance($customerId);
$ledgerNetAfterOrder = LedgerService::sumCustomerLedgerNet($customerId);
$invoiceOutAfterOrder = OutstandingService::invoiceOutstandingTotal($customerId);
$orderDebitsCount = (int) Database::fetchColumn(
    "SELECT COUNT(*) FROM customer_ledger WHERE customer_id = ? AND reference_type = 'order'",
    [$customerId]
);

check('Scenario B: Order does NOT post customer ledger debit', $orderDebitsCount === 0);
check('Scenario B: Customer balance remains exactly ₹0 after creating order', $custBalanceAfterOrder === 0.0);
check('Scenario B: Ledger net balance remains ₹0 after creating order', $ledgerNetAfterOrder === 0.0);
check('Scenario B: Invoice outstanding remains ₹0 after creating order', $invoiceOutAfterOrder === 0.0);

// --- Scenario C: Invoice creates receivable ---
echo "\nTest C: Invoice creates receivable\n";
$invoiceModel = new InvoiceModel();
$invoiceId = $invoiceModel->createInvoice([
    'invoice_type'     => 'tax',
    'invoice_date'     => '2026-09-26',
    'customer_id'      => $customerId,
    'order_id'         => $orderId,
    'subtotal'         => 15000.0,
    'discount'         => 0.0,
    'cgst_amount'      => 0.0,
    'sgst_amount'      => 0.0,
    'igst_amount'      => 0.0,
    'total_amount'     => 15000.0,
    'advance_received' => 0.0,
    'balance_amount'   => 15000.0,
    'remarks'          => 'Tax invoice for Order 1',
], [
    [
        'trip_id'     => null,
        'material_id' => 1,
        'description' => 'Sand supply',
        'quantity'    => 5.0,
        'unit'        => 'trip',
        'rate'        => 3000.0,
        'amount'      => 15000.0,
    ]
]);

$custBalanceAfterInv = LedgerService::customerBalance($customerId);
$ledgerNetAfterInv = LedgerService::sumCustomerLedgerNet($customerId);
$invBalance = OutstandingService::invoiceBalance($invoiceId);
$invoiceOutAfterInv = OutstandingService::invoiceOutstandingTotal($customerId);

check('Scenario C: Invoice creates Dr Customer Receivable ₹15,000 in ledger', $ledgerNetAfterInv === 15000.0);
check('Scenario C: Customer current_balance matches invoice receivable (₹15,000)', $custBalanceAfterInv === 15000.0);
check('Scenario C: Invoice balance_amount is ₹15,000', $invBalance === 15000.0);
check('Scenario C: Invoice outstanding total is ₹15,000', $invoiceOutAfterInv === 15000.0);

// --- Scenario D: Payment clears invoice and customer balance ---
echo "\nTest D: Payment clears invoice and customer balance\n";
$paymentId = PaymentService::recordInvoicePayment([
    'invoice_id'   => $invoiceId,
    'amount'       => 15000.0,
    'payment_date' => '2026-09-26',
    'payment_mode' => 'cash',
    'reference_no' => 'PAY-INV-001',
]);

$custBalanceAfterPay = LedgerService::customerBalance($customerId);
$ledgerNetAfterPay = LedgerService::sumCustomerLedgerNet($customerId);
$invBalanceAfterPay = OutstandingService::invoiceBalance($invoiceId);
$invoiceOutAfterPay = OutstandingService::invoiceOutstandingTotal($customerId);
$cashReceipts = (float) Database::fetchColumn(
    "SELECT COALESCE(SUM(receipt), 0) FROM cash_book WHERE reference_type = 'customer_payment' AND reference_id = ?",
    [$paymentId]
);

check('Scenario D: Cash book recorded receipt of ₹15,000', $cashReceipts === 15000.0);
check('Scenario D: Invoice balance cleared to ₹0', $invBalanceAfterPay === 0.0);
check('Scenario D: Customer current_balance cleared to ₹0', $custBalanceAfterPay === 0.0);
check('Scenario D: Customer ledger net cleared to ₹0', $ledgerNetAfterPay === 0.0);
check('Scenario D: Invoice outstanding total is ₹0', $invoiceOutAfterPay === 0.0);

// --- Scenario E: Advance + future invoice + allocation works correctly ---
echo "\nTest E: Advance + future invoice + allocation works correctly\n";
// Create Customer 2
$customer2Id = $customerModel->createCustomer([
    'name'            => 'Suresh Sharma',
    'mobile'          => '9811122233',
    'opening_balance' => 0,
    'balance_type'    => 'dr',
]);

// Suresh places an order with ₹5,000 advance
$order2Id = $orderModel->createOrder([
    'customer_id'   => $customer2Id,
    'material_id'   => 1,
    'order_date'    => '2026-09-26',
    'quantity'      => 4.0,
    'unit'          => 'trip',
    'rate'          => 2500.0,
    'advance_amount'=> 5000.0,
    'advance_mode'  => 'cash',
    'remarks'       => 'Order 2 with advance',
]);

// 1. Advance must be recorded in cash book and customer ledger
$advLedgerRows = Database::fetchAll(
    "SELECT * FROM customer_ledger WHERE customer_id = ? AND reference_type = 'payment'",
    [$customer2Id]
);
check('Scenario E: Customer ledger received credit for advance payment', count($advLedgerRows) === 1 && (float)$advLedgerRows[0]['credit'] === 5000.0);

$advCashRows = Database::fetchAll(
    "SELECT * FROM cash_book WHERE reference_type = 'customer_payment'",
    []
);
$advCashTotal = (float) Database::fetchColumn(
    "SELECT COALESCE(SUM(receipt), 0) FROM cash_book WHERE reference_type = 'customer_payment' AND reference_id = ?",
    [(int)$advLedgerRows[0]['reference_id']]
);
check('Scenario E: Cash book recorded advance receipt of ₹5,000', $advCashTotal === 5000.0);

// 2. Later, final invoice for ₹10,000 is created with the ₹5,000 advance allocated
$invoice2Id = $invoiceModel->createInvoice([
    'invoice_type'     => 'tax',
    'invoice_date'     => '2026-09-26',
    'customer_id'      => $customer2Id,
    'order_id'         => $order2Id,
    'subtotal'         => 10000.0,
    'discount'         => 0.0,
    'cgst_amount'      => 0.0,
    'sgst_amount'      => 0.0,
    'igst_amount'      => 0.0,
    'total_amount'     => 10000.0,
    'advance_received' => 5000.0,
    'balance_amount'   => 5000.0,
    'remarks'          => 'Invoice 2 with advance allocated',
], [
    [
        'trip_id'     => null,
        'material_id' => 1,
        'description' => 'Sand supply',
        'quantity'    => 4.0,
        'unit'        => 'trip',
        'rate'        => 2500.0,
        'amount'      => 10000.0,
    ]
]);

// Verify NO duplicate credit posted in customer_ledger
$invoiceLedgerCredits = (float) Database::fetchColumn(
    "SELECT COALESCE(SUM(credit), 0) FROM customer_ledger WHERE customer_id = ? AND reference_type = 'invoice'",
    [$customer2Id]
);
check('Scenario E: No duplicate advance credit posted by invoice in customer_ledger', $invoiceLedgerCredits === 0.0);

$cust2Balance = LedgerService::customerBalance($customer2Id);
$cust2LedgerNet = LedgerService::sumCustomerLedgerNet($customer2Id);
$inv2Balance = OutstandingService::invoiceBalance($invoice2Id);
check('Scenario E: Remaining invoice balance is exactly ₹5,000', $inv2Balance === 5000.0);
check('Scenario E: Customer current_balance is exactly ₹5,000', $cust2Balance === 5000.0);
check('Scenario E: Customer ledger net balance is exactly ₹5,000', $cust2LedgerNet === 5000.0);

// 3. Customer pays remaining ₹5,000
PaymentService::recordInvoicePayment([
    'invoice_id'   => $invoice2Id,
    'amount'       => 5000.0,
    'payment_date' => '2026-09-26',
    'payment_mode' => 'cash',
    'reference_no' => 'PAY-INV-002',
]);

$cust2FinalBalance = LedgerService::customerBalance($customer2Id);
$cust2FinalNet = LedgerService::sumCustomerLedgerNet($customer2Id);
$inv2FinalBalance = OutstandingService::invoiceBalance($invoice2Id);
check('Scenario E: Customer 2 fully settled — current_balance is ₹0', $cust2FinalBalance === 0.0);
check('Scenario E: Customer 2 fully settled — ledger net is ₹0', $cust2FinalNet === 0.0);
check('Scenario E: Customer 2 fully settled — invoice balance is ₹0', $inv2FinalBalance === 0.0);

// 4. Creating another order for Customer 2 must NOT recreate a customer due
$order3Id = $orderModel->createOrder([
    'customer_id'   => $customer2Id,
    'material_id'   => 1,
    'order_date'    => '2026-09-26',
    'quantity'      => 10.0,
    'unit'          => 'trip',
    'rate'          => 2500.0,
    'advance_amount'=> 0.0,
    'remarks'       => 'Order 3 - subsequent order',
]);

$cust2AfterOrder3 = LedgerService::customerBalance($customer2Id);
$cust2NetAfterOrder3 = LedgerService::sumCustomerLedgerNet($customer2Id);
check('Scenario E: Creating new order does NOT recreate customer due (balance remains ₹0)', $cust2AfterOrder3 === 0.0);
check('Scenario E: Creating new order does NOT recreate ledger net (ledger remains ₹0)', $cust2NetAfterOrder3 === 0.0);

// --- Scenario F: Reversed payment does not recreate incorrect balance ---
echo "\nTest F: Reversed payment does not recreate incorrect balance\n";
// Customer 3
$customer3Id = $customerModel->createCustomer([
    'name'            => 'Anand Verma',
    'mobile'          => '9833344455',
    'opening_balance' => 0,
    'balance_type'    => 'dr',
]);

// Invoice for ₹8,000
$invoice3Id = $invoiceModel->createInvoice([
    'invoice_type'     => 'tax',
    'invoice_date'     => '2026-09-26',
    'customer_id'      => $customer3Id,
    'order_id'         => null,
    'subtotal'         => 8000.0,
    'discount'         => 0.0,
    'cgst_amount'      => 0.0,
    'sgst_amount'      => 0.0,
    'igst_amount'      => 0.0,
    'total_amount'     => 8000.0,
    'advance_received' => 0.0,
    'balance_amount'   => 8000.0,
    'remarks'          => 'Invoice 3',
], [
    [
        'trip_id'     => null,
        'material_id' => 1,
        'description' => 'Material supply',
        'quantity'    => 2.0,
        'unit'        => 'trip',
        'rate'        => 4000.0,
        'amount'      => 8000.0,
    ]
]);

// Payment of ₹8,000
$pay3Id = PaymentService::recordInvoicePayment([
    'invoice_id'   => $invoice3Id,
    'amount'       => 8000.0,
    'payment_date' => '2026-09-26',
    'payment_mode' => 'cash',
    'reference_no' => 'PAY-INV-003',
]);
check('Scenario F: Pre-reversal balance is ₹0', LedgerService::customerBalance($customer3Id) === 0.0);

// Reverse the payment
AccountingCorrectionService::reversePaymentTransaction($pay3Id, 'Cheque bounced / payment cancelled');

$inv3Reopened = OutstandingService::invoiceBalance($invoice3Id);
$cust3Reopened = LedgerService::customerBalance($customer3Id);
$cust3NetReopened = LedgerService::sumCustomerLedgerNet($customer3Id);
echo "DEBUG CUST 3: current_balance={$cust3Reopened}, ledger_net={$cust3NetReopened}, inv_bal={$inv3Reopened}\n";
$c3Rows = Database::fetchAll("SELECT id, reference_type, debit, credit, status FROM customer_ledger WHERE customer_id = ?", [$customer3Id]);
echo "CUST 3 ROWS: " . json_encode($c3Rows) . "\n";

check('Scenario F: Reversing payment restores invoice balance to ₹8,000', $inv3Reopened === 8000.0, "got {$inv3Reopened}");
check('Scenario F: Reversing payment restores customer current_balance to ₹8,000', $cust3Reopened === 8000.0, "got {$cust3Reopened}");
check('Scenario F: Reversing payment restores ledger net to ₹8,000', $cust3NetReopened === 8000.0, "got {$cust3NetReopened}");

// --- Scenario G: Customer UI, customer ledger, invoice outstanding and accounting show same financial position ---
echo "\nTest G: Multi-source financial consistency\n";
$customer1UI = LedgerService::customerBalance($customerId);
$customer1Ledger = LedgerService::sumCustomerLedgerNet($customerId);
$customer1Invoice = OutstandingService::invoiceOutstandingTotal($customerId);
check('Scenario G: Customer 1 (settled) — UI, ledger, invoice all agree on ₹0', $customer1UI === 0.0 && $customer1Ledger === 0.0 && $customer1Invoice === 0.0);

$customer2UI = LedgerService::customerBalance($customer2Id);
$customer2Ledger = LedgerService::sumCustomerLedgerNet($customer2Id);
$customer2Invoice = OutstandingService::invoiceOutstandingTotal($customer2Id);
check('Scenario G: Customer 2 (settled + new order) — UI, ledger, invoice all agree on ₹0', $customer2UI === 0.0 && $customer2Ledger === 0.0 && $customer2Invoice === 0.0);

$customer3UI = LedgerService::customerBalance($customer3Id);
$customer3Ledger = LedgerService::sumCustomerLedgerNet($customer3Id);
$customer3Invoice = OutstandingService::invoiceOutstandingTotal($customer3Id);
check('Scenario G: Customer 3 (reversed payment) — UI, ledger, invoice all agree on ₹8,000', $customer3UI === 8000.0 && $customer3Ledger === 8000.0 && $customer3Invoice === 8000.0);

// Reset Database singleton
Database::setInstance(null);

echo "\n====================================================================\n";
echo "  Regression Summary: {$pass} passed, {$fail} failed\n";
echo "====================================================================\n";

exit($fail > 0 ? 1 : 0);
