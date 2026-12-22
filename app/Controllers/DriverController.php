<?php
/**
 * Driver Controller
 */

declare(strict_types=1);

class DriverController extends Controller
{
    /** List all drivers */
    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $search = $this->query('search');
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT * FROM drivers WHERE deleted_at IS NULL';
        $params = [];

        if ($search) {
            $sql .= ' AND (name LIKE ? OR mobile LIKE ? OR licence_number LIKE ?)';
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $sql .= ' ORDER BY name ASC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $drivers = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM drivers WHERE deleted_at IS NULL';
        $countParams = [];
        if ($search) {
            $countSql .= ' AND (name LIKE ? OR mobile LIKE ? OR licence_number LIKE ?)';
            $countParams = ["%$search%", "%$search%", "%$search%"];
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $this->view('drivers/index', [
            'pageTitle'  => 'Drivers',
            'drivers'    => $drivers,
            'pagination' => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'search' => $search,
        ]);
    }

    /** Show create form */
    public function create(): void
    {
        $this->view('drivers/form', ['pageTitle' => 'Add Driver', 'driver' => null]);
    }

    /** Store new driver */
    public function store(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'drivers/create');
        }

        $data = [
            'name'            => trim($_POST['name'] ?? ''),
            'mobile'          => trim($_POST['mobile'] ?? ''),
            'address'         => trim($_POST['address'] ?? ''),
            'licence_number'  => trim($_POST['licence_number'] ?? ''),
            'licence_expiry'  => $_POST['licence_expiry'] ?: null,
            'bank_name'       => trim($_POST['bank_name'] ?? ''),
            'account_number'  => trim($_POST['account_number'] ?? ''),
            'ifsc_code'       => trim($_POST['ifsc_code'] ?? ''),
        ];

        $validator = new Validator($data);
        $validator->required('name')->required('mobile')->mobile('mobile');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('drivers/create');
        }

        if (!empty($_FILES['licence_file']['name'])) {
            $file = $this->uploadFile($_FILES['licence_file'], 'drivers');
            if ($file) {
                $data['licence_file'] = $file;
            }
        }

        $data['created_at'] = date('Y-m-d H:i:s');
        $id = Database::insert('drivers', $data);

        ActivityLog::log(Auth::id(), 'create', 'Created driver: ' . $data['name'], 'drivers', $id);
        $this->flashRedirect('success', 'Driver created successfully.', 'drivers/' . $id);
    }

    /** Show driver details */
    public function show(string $id): void
    {
        $driver = Database::fetchOne('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$driver) {
            $this->flashRedirect('error', 'Driver not found.', 'drivers');
        }

        $recentTrips = Database::fetchAll(
            'SELECT t.trip_no, t.trip_date, t.driver_payment, t.tractor_number, c.name as customer_name
             FROM trips t JOIN customers c ON c.id = t.customer_id
             WHERE t.driver_id = ? AND t.deleted_at IS NULL
             ORDER BY t.trip_date DESC LIMIT 10',
            [(int) $id]
        );

        $payments = Database::fetchAll(
            'SELECT * FROM driver_payments WHERE driver_id = ? AND deleted_at IS NULL ORDER BY payment_date DESC LIMIT 10',
            [(int) $id]
        );

        $this->view('drivers/show', [
            'pageTitle'   => $driver['name'],
            'driver'      => $driver,
            'recentTrips' => $recentTrips,
            'payments'    => $payments,
        ]);
    }

    /** Show edit form */
    public function edit(string $id): void
    {
        $driver = Database::fetchOne('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$driver) {
            $this->flashRedirect('error', 'Driver not found.', 'drivers');
        }

        $this->view('drivers/form', ['pageTitle' => 'Edit Driver', 'driver' => $driver]);
    }

    /** Update driver */
    public function update(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'drivers/' . $id . '/edit');
        }

        $driver = Database::fetchOne('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$driver) {
            $this->flashRedirect('error', 'Driver not found.', 'drivers');
        }

        $data = [
            'name'           => trim($_POST['name'] ?? ''),
            'mobile'         => trim($_POST['mobile'] ?? ''),
            'address'        => trim($_POST['address'] ?? ''),
            'licence_number' => trim($_POST['licence_number'] ?? ''),
            'licence_expiry' => $_POST['licence_expiry'] ?: null,
            'bank_name'      => trim($_POST['bank_name'] ?? ''),
            'account_number' => trim($_POST['account_number'] ?? ''),
            'ifsc_code'      => trim($_POST['ifsc_code'] ?? ''),
            'is_active'      => isset($_POST['is_active']) ? 1 : 0,
            'updated_at'     => date('Y-m-d H:i:s'),
        ];

        $validator = new Validator($data);
        $validator->required('name')->required('mobile')->mobile('mobile');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('drivers/' . $id . '/edit');
        }

        if (!empty($_FILES['licence_file']['name'])) {
            $file = $this->uploadFile($_FILES['licence_file'], 'drivers');
            if ($file) {
                $data['licence_file'] = $file;
            }
        }

        Database::update('drivers', $data, 'id = ?', [(int) $id]);
        ActivityLog::log(Auth::id(), 'update', 'Updated driver: ' . $data['name'], 'drivers', (int) $id);
        $this->flashRedirect('success', 'Driver updated successfully.', 'drivers/' . $id);
    }

    /** Driver ledger view */
    public function ledger(string $id): void
    {
        $driver = Database::fetchOne('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$driver) {
            $this->flashRedirect('error', 'Driver not found.', 'drivers');
        }

        $from = $this->query('from');
        $to = $this->query('to');

        $sql = 'SELECT * FROM driver_ledger WHERE driver_id = ?';
        $params = [(int) $id];
        if ($from) {
            $sql .= ' AND transaction_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND transaction_date <= ?';
            $params[] = $to;
        }
        $sql .= ' ORDER BY transaction_date ASC, id ASC';

        $this->view('drivers/ledger', [
            'pageTitle' => 'Ledger - ' . $driver['name'],
            'driver'    => $driver,
            'ledger'    => Database::fetchAll($sql, $params),
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    /** Advance payment form */
    public function advanceForm(): void
    {
        $drivers = Database::fetchAll(
            'SELECT id, name, mobile, current_balance FROM drivers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );

        $this->view('drivers/advance', [
            'pageTitle' => 'Driver Advance',
            'drivers'   => $drivers,
        ]);
    }

    /** Store advance payment */
    public function storeAdvance(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'drivers/advance');
        }

        $driverId = (int) ($_POST['driver_id'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0);
        $advanceDate = $_POST['advance_date'] ?? date('Y-m-d');
        $reason = trim($_POST['reason'] ?? '');
        $paymentMode = $_POST['payment_mode'] ?? 'cash';

        if (!$driverId || $amount <= 0) {
            $this->flashRedirect('error', 'Driver and valid amount are required.', 'drivers/advance');
        }

        $driver = Database::fetchOne('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL', [$driverId]);
        if (!$driver) {
            $this->flashRedirect('error', 'Driver not found.', 'drivers/advance');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            $advanceId = Database::insert('driver_advances', [
                'driver_id'    => $driverId,
                'advance_date' => $advanceDate,
                'amount'       => $amount,
                'reason'       => $reason,
                'created_by'   => Auth::id(),
                'created_at'   => date('Y-m-d H:i:s'),
            ]);

            LedgerService::addDriverEntry(
                $driverId, $advanceDate, 'advance', $advanceId, null,
                'Advance payment' . ($reason ? ": $reason" : ''), 0, $amount
            );

            if ($paymentMode === 'cash') {
                LedgerService::addCashEntry($advanceDate, 'driver_advance', $advanceId, null, "Advance to {$driver['name']}", 0, $amount);
            } else {
                LedgerService::addBankEntry($advanceDate, 'driver_advance', $advanceId, null, "Advance to {$driver['name']}", 0, $amount);
            }

            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'create', "Advance of " . format_money($amount) . " to {$driver['name']}", 'drivers', $driverId);
            $this->flashRedirect('success', 'Advance recorded successfully.', 'drivers/' . $driverId);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to record advance: ' . $e->getMessage(), 'drivers/advance');
        }
    }

    /** Payment form */
    public function paymentForm(): void
    {
        $drivers = Database::fetchAll(
            'SELECT id, name, mobile, current_balance FROM drivers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );

        $this->view('drivers/payment', [
            'pageTitle' => 'Driver Payment',
            'drivers'   => $drivers,
        ]);
    }

    /** Store driver payment */
    public function storePayment(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'drivers/payment');
        }

        $driverId = (int) ($_POST['driver_id'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0);
        $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');
        $paymentMode = $_POST['payment_mode'] ?? 'cash';
        $referenceNo = trim($_POST['reference_no'] ?? '');
        $remarks = trim($_POST['remarks'] ?? '');

        if (!$driverId || $amount <= 0) {
            $this->flashRedirect('error', 'Driver and valid amount are required.', 'drivers/payment');
        }

        $driver = Database::fetchOne('SELECT * FROM drivers WHERE id = ? AND deleted_at IS NULL', [$driverId]);
        if (!$driver) {
            $this->flashRedirect('error', 'Driver not found.', 'drivers/payment');
        }

        $dup = Database::fetchOne(
            'SELECT id FROM driver_payments
             WHERE driver_id = ? AND payment_date = ? AND ROUND(amount, 2) = ?
             AND deleted_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
             LIMIT 1',
            [$driverId, $paymentDate, round($amount, 2)]
        );
        if ($dup) {
            $this->flashRedirect('error', 'A matching driver payment was just recorded. Refresh before submitting again.', 'drivers/payment');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            $paymentNo = AutoNumber::next('driver_payment');

            $paymentId = Database::insert('driver_payments', [
                'payment_no'   => $paymentNo,
                'driver_id'    => $driverId,
                'payment_date' => $paymentDate,
                'amount'       => $amount,
                'payment_mode' => $paymentMode,
                'reference_no' => $referenceNo,
                'remarks'      => $remarks,
                'created_by'   => Auth::id(),
                'created_at'   => date('Y-m-d H:i:s'),
            ]);

            LedgerService::addDriverEntry(
                $driverId, $paymentDate, 'payment', $paymentId, $paymentNo,
                "Payment $paymentNo", 0, $amount
            );

            if ($paymentMode === 'cash') {
                LedgerService::addCashEntry($paymentDate, 'driver_payment', $paymentId, $paymentNo, "Payment to {$driver['name']}", 0, $amount);
            } else {
                LedgerService::addBankEntry($paymentDate, 'driver_payment', $paymentId, $paymentNo, "Payment to {$driver['name']}", 0, $amount);
            }

            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'create', "Driver payment $paymentNo to {$driver['name']}", 'drivers', $paymentId);
            $this->flashRedirect('success', 'Payment recorded successfully.', 'drivers/payment/' . $paymentId . '/receipt');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to record payment: ' . $e->getMessage(), 'drivers/payment');
        }
    }

    /** Payment receipt — read-only view of a saved payment. */
    public function paymentReceipt(string $id): void
    {
        $payment = PrintDocumentHelper::driverPaymentForPrint((int) $id);
        if (!$payment) {
            $this->flashRedirect('error', 'Payment not found.', 'drivers/payment');
        }

        $this->renderDriverPaymentPrint($payment, false);
    }

    /** PDF-friendly driver receipt (same layout, opens in new tab for Save as PDF). */
    public function paymentPdf(string $id): void
    {
        $payment = PrintDocumentHelper::driverPaymentForPrint((int) $id);
        if (!$payment) {
            $this->flashRedirect('error', 'Payment not found.', 'drivers/payment');
        }

        $this->renderDriverPaymentPrint($payment, false);
    }

    private function renderDriverPaymentPrint(array $payment, bool $autoPrint): void
    {
        $this->view('drivers/print', [
            'pageTitle'           => 'Receipt ' . $payment['payment_no'],
            'payment'             => $payment,
            'autoPrint'           => $autoPrint,
            'printToolbarActions' => PrintDocumentHelper::driverReceiptToolbar($payment),
        ], 'print');
    }

    /** AJAX driver list */
    public function apiList(): void
    {
        $term = $this->query('q', '');
        $sql = 'SELECT id, name, mobile, current_balance FROM drivers WHERE deleted_at IS NULL AND is_active = 1';
        $params = [];

        if ($term) {
            $sql .= ' AND (name LIKE ? OR mobile LIKE ?)';
            $params = ["%$term%", "%$term%"];
        }

        $sql .= ' ORDER BY name LIMIT 50';
        $this->json(Database::fetchAll($sql, $params));
    }
}
