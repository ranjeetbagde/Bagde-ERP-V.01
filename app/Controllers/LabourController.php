<?php
/**
 * Labour Controller
 */

declare(strict_types=1);

class LabourController extends Controller
{
    /** List all labours */
    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $search = $this->query('search');
        $status = $this->query('status', 'all');
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT * FROM labours WHERE deleted_at IS NULL';
        $params = [];

        if ($status === 'active') {
            $sql .= ' AND is_active = 1';
        } elseif ($status === 'inactive') {
            $sql .= ' AND is_active = 0';
        }

        if ($search) {
            $sql .= ' AND (name LIKE ? OR mobile LIKE ?)';
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $sql .= ' ORDER BY is_active DESC, name ASC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $labours = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM labours WHERE deleted_at IS NULL';
        $countParams = [];
        if ($status === 'active') {
            $countSql .= ' AND is_active = 1';
        } elseif ($status === 'inactive') {
            $countSql .= ' AND is_active = 0';
        }
        if ($search) {
            $countSql .= ' AND (name LIKE ? OR mobile LIKE ?)';
            $countParams = ["%$search%", "%$search%"];
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $this->view('labours/index', [
            'pageTitle'  => 'Labours',
            'labours'    => $labours,
            'pagination' => [
                'items'       => $labours,
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'search' => $search,
            'status' => $status,
        ]);
    }

    /** Show create form */
    public function create(): void
    {
        $this->view('labours/form', ['pageTitle' => 'Add Labour', 'labour' => null]);
    }

    /** Store new labour */
    public function store(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'labours/create');
        }

        $data = [
            'name'           => trim($_POST['name'] ?? ''),
            'mobile'         => trim($_POST['mobile'] ?? ''),
            'address'        => trim($_POST['address'] ?? ''),
            'aadhaar_number' => trim($_POST['aadhaar_number'] ?? ''),
            'bank_name'      => trim($_POST['bank_name'] ?? ''),
            'account_number' => trim($_POST['account_number'] ?? ''),
            'ifsc_code'      => trim($_POST['ifsc_code'] ?? ''),
            'is_active'      => labour_status_to_active($_POST['status'] ?? 'active'),
        ];

        $validator = new Validator($data);
        $validator->required('name');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('labours/create');
        }

        if (!empty($_FILES['photo']['name'])) {
            $photo = $this->uploadFile($_FILES['photo'], 'labours');
            if ($photo) {
                $data['photo'] = $photo;
            }
        }
        if (!empty($_FILES['aadhaar_file']['name'])) {
            $aadhaar = $this->uploadFile($_FILES['aadhaar_file'], 'labours');
            if ($aadhaar) {
                $data['aadhaar_file'] = $aadhaar;
            }
        }

        $data['created_at'] = date('Y-m-d H:i:s');
        $id = Database::insert('labours', $data);

        ActivityLog::log(Auth::id(), 'create', 'Created labour: ' . $data['name'], 'labours', $id);
        $this->flashRedirect('success', 'Labour created successfully.', 'labours/' . $id);
    }

    /** Show labour details */
    public function show(string $id): void
    {
        $labour = Database::fetchOne('SELECT * FROM labours WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$labour) {
            $this->flashRedirect('error', 'Labour not found.', 'labours');
        }

        $recentTrips = Database::fetchAll(
            'SELECT tl.amount, t.trip_no, t.trip_date, c.name as customer_name
             FROM trip_labours tl
             JOIN trips t ON t.id = tl.trip_id
             JOIN customers c ON c.id = t.customer_id
             WHERE tl.labour_id = ? AND t.deleted_at IS NULL
             ORDER BY t.trip_date DESC LIMIT 10',
            [(int) $id]
        );

        $payments = Database::fetchAll(
            'SELECT * FROM labour_payments WHERE labour_id = ? AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 10',
            [(int) $id]
        );

        $this->view('labours/show', [
            'pageTitle'   => $labour['name'],
            'labour'      => $labour,
            'recentTrips' => $recentTrips,
            'payments'    => $payments,
        ]);
    }

    /** Show edit form */
    public function edit(string $id): void
    {
        $labour = Database::fetchOne('SELECT * FROM labours WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$labour) {
            $this->flashRedirect('error', 'Labour not found.', 'labours');
        }

        $this->view('labours/form', ['pageTitle' => 'Edit Labour', 'labour' => $labour]);
    }

    /** Update labour */
    public function update(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'labours/' . $id . '/edit');
        }

        $labour = Database::fetchOne('SELECT * FROM labours WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$labour) {
            $this->flashRedirect('error', 'Labour not found.', 'labours');
        }

        $data = [
            'name'           => trim($_POST['name'] ?? ''),
            'mobile'         => trim($_POST['mobile'] ?? ''),
            'address'        => trim($_POST['address'] ?? ''),
            'aadhaar_number' => trim($_POST['aadhaar_number'] ?? ''),
            'bank_name'      => trim($_POST['bank_name'] ?? ''),
            'account_number' => trim($_POST['account_number'] ?? ''),
            'ifsc_code'      => trim($_POST['ifsc_code'] ?? ''),
            'is_active'      => labour_status_to_active($_POST['status'] ?? 'active'),
            'updated_at'     => date('Y-m-d H:i:s'),
        ];

        $validator = new Validator($data);
        $validator->required('name');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('labours/' . $id . '/edit');
        }

        if (!empty($_FILES['photo']['name'])) {
            $photo = $this->uploadFile($_FILES['photo'], 'labours');
            if ($photo) {
                $data['photo'] = $photo;
            }
        }
        if (!empty($_FILES['aadhaar_file']['name'])) {
            $aadhaar = $this->uploadFile($_FILES['aadhaar_file'], 'labours');
            if ($aadhaar) {
                $data['aadhaar_file'] = $aadhaar;
            }
        }

        Database::update('labours', $data, 'id = ?', [(int) $id]);
        ActivityLog::log(Auth::id(), 'update', 'Updated labour: ' . $data['name'], 'labours', (int) $id);
        $this->flashRedirect('success', 'Labour updated successfully.', 'labours/' . $id);
    }

    /** Activate labour (soft — no delete) */
    public function activate(string $id): void
    {
        $this->setLabourActive((int) $id, true);
    }

    /** Deactivate labour (soft — preserves trip history & settlements) */
    public function deactivate(string $id): void
    {
        $this->setLabourActive((int) $id, false);
    }

    /** Toggle labour active status */
    private function setLabourActive(int $id, bool $active): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'labours');
        }

        $labour = Database::fetchOne('SELECT * FROM labours WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$labour) {
            $this->flashRedirect('error', 'Labour not found.', 'labours');
        }

        Database::update('labours', [
            'is_active'  => $active ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$id]);

        $verb = $active ? 'Activated' : 'Deactivated';
        ActivityLog::log(Auth::id(), 'update', "$verb labour: {$labour['name']}", 'labours', $id);
        $this->flashRedirect('success', "Labour {$verb} successfully.", 'labours/' . $id);
    }

    /** Labour ledger view */
    public function ledger(string $id): void
    {
        $labour = Database::fetchOne('SELECT * FROM labours WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$labour) {
            $this->flashRedirect('error', 'Labour not found.', 'labours');
        }

        $from = $this->query('from');
        $to = $this->query('to');

        $sql = 'SELECT * FROM labour_ledger WHERE labour_id = ?';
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

        $this->view('labours/ledger', [
            'pageTitle' => 'Ledger - ' . $labour['name'],
            'labour'    => $labour,
            'ledger'    => Database::fetchAll($sql, $params),
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    /** Advance payment form */
    public function advanceForm(): void
    {
        $this->authorize('labours.advance');

        $labours = Database::fetchAll(
            'SELECT id, name, mobile, current_balance FROM labours WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );

        $this->view('labours/advance', [
            'pageTitle' => 'Labour Advance',
            'labours'   => $labours,
        ]);
    }

    /** Store advance payment */
    public function storeAdvance(): void
    {
        $this->authorize('labours.advance');

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'labours/advance');
        }

        $labourId = (int) ($_POST['labour_id'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0);
        $advanceDate = $_POST['advance_date'] ?? date('Y-m-d');
        $reason = trim($_POST['reason'] ?? '');
        $paymentMode = $_POST['payment_mode'] ?? 'cash';

        if (!$labourId || $amount <= 0) {
            $this->flashRedirect('error', 'Labour and valid amount are required.', 'labours/advance');
        }

        $labour = Database::fetchOne('SELECT * FROM labours WHERE id = ? AND deleted_at IS NULL', [$labourId]);
        if (!$labour) {
            $this->flashRedirect('error', 'Labour not found.', 'labours/advance');
        }
        if (empty($labour['is_active'])) {
            $this->flashRedirect('error', 'Cannot record advance for an inactive labour. Activate the labour first.', 'labours/advance');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            $advanceId = Database::insert('labour_advances', [
                'labour_id'    => $labourId,
                'advance_date' => $advanceDate,
                'amount'       => $amount,
                'reason'       => $reason,
                'created_by'   => Auth::id(),
                'created_at'   => date('Y-m-d H:i:s'),
            ]);

            LedgerService::addLabourEntry(
                $labourId, $advanceDate, 'advance', $advanceId, null,
                'Advance payment' . ($reason ? ": $reason" : ''), 0, $amount
            );

            if ($paymentMode === 'cash') {
                LedgerService::addCashEntry($advanceDate, 'labour_advance', $advanceId, null, "Advance to {$labour['name']}", 0, $amount);
            } else {
                LedgerService::addBankEntry($advanceDate, 'labour_advance', $advanceId, null, "Advance to {$labour['name']}", 0, $amount);
            }

            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'create', "Advance of " . format_money($amount) . " to {$labour['name']}", 'labours', $labourId);
            $this->flashRedirect('success', 'Advance recorded successfully.', 'labours/' . $labourId);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to record advance: ' . $e->getMessage(), 'labours/advance');
        }
    }

    /** Weekly payment form — includes inactive labours with outstanding balance for settlement */
    public function paymentForm(): void
    {
        $this->authorize('labours.payment');

        $labours = Database::fetchAll(
            'SELECT id, name, mobile, current_balance, is_active FROM labours
             WHERE deleted_at IS NULL AND (is_active = 1 OR current_balance > 0)
             ORDER BY is_active DESC, name'
        );

        $weekStart = $this->query('week_start') ?: date('Y-m-d', strtotime('monday this week'));
        $weekEnd = $this->query('week_end') ?: date('Y-m-d', strtotime('sunday this week'));

        $this->view('labours/payment', [
            'pageTitle'  => 'Labour Payment',
            'labours'    => $labours,
            'weekStart'  => $weekStart,
            'weekEnd'    => $weekEnd,
            'calculation' => null,
        ]);
    }

    /** Calculate weekly payment (form HTML or AJAX JSON) */
    public function calculatePayment(): void
    {
        $this->authorize('labours.payment');

        $wantsJson = $this->query('format') === 'json'
            || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

        if (!$this->validateCsrf()) {
            if ($wantsJson) {
                $this->json(['error' => 'Invalid request.'], 400);
            }
            $this->flashRedirect('error', 'Invalid request.', 'labours/payment');
        }

        $labourId = (int) ($_POST['labour_id'] ?? 0);
        $weekStart = $_POST['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
        $weekEnd = $_POST['week_end'] ?? date('Y-m-d', strtotime('sunday this week'));

        if (!$labourId) {
            if ($wantsJson) {
                $this->json(['error' => 'Labour is required.'], 400);
            }
            $this->flashRedirect('error', 'Labour is required.', 'labours/payment');
        }

        $labour = Database::fetchOne('SELECT * FROM labours WHERE id = ? AND deleted_at IS NULL', [$labourId]);
        if (!$labour) {
            if ($wantsJson) {
                $this->json(['error' => 'Labour not found.'], 404);
            }
            $this->flashRedirect('error', 'Labour not found.', 'labours/payment');
        }

        $otherDeduction = (float) ($_POST['other_deduction'] ?? 0);
        $calc = $this->computeLabourPayment($labourId, $weekStart, $weekEnd, $otherDeduction);

        $trips = $this->labourPaymentTrips($labourId, $weekStart, $weekEnd);

        $payload = [
            'labour_id'        => $labourId,
            'week_start'       => $weekStart,
            'week_end'         => $weekEnd,
            'trip_earnings'    => $calc['trip_earnings'],
            'advance_deducted' => $calc['advance_deducted'],
            'other_deduction'  => $calc['other_deduction'],
            'net_payable'      => $calc['net_payable'],
            'labour'           => $labour,
            'trips'            => $trips,
        ];

        if ($wantsJson) {
            $this->json($payload);
        }

        $labours = Database::fetchAll(
            'SELECT id, name, mobile, current_balance, is_active FROM labours
             WHERE deleted_at IS NULL AND (is_active = 1 OR current_balance > 0)
             ORDER BY is_active DESC, name'
        );
        $this->view('labours/payment', [
            'pageTitle'       => 'Labour Payment',
            'labours'         => $labours,
            'weekStart'       => $weekStart,
            'weekEnd'         => $weekEnd,
            'selectedLabourId'=> $labourId,
            'calculation'     => $payload,
        ]);
    }

    /** Store weekly payment */
    public function storePayment(): void
    {
        $this->authorize('labours.payment');

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'labours/payment');
        }

        $labourId = (int) ($_POST['labour_id'] ?? 0);
        $weekStart = $_POST['week_start'] ?? '';
        $weekEnd = $_POST['week_end'] ?? '';
        $otherDeduction = (float) ($_POST['other_deduction'] ?? 0);
        $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');
        $paymentMode = $_POST['payment_mode'] ?? 'cash';
        $remarks = trim($_POST['remarks'] ?? '');

        if (!$labourId || !$weekStart || !$weekEnd) {
            $this->flashRedirect('error', 'Invalid payment details.', 'labours/payment');
        }

        $labour = Database::fetchOne('SELECT * FROM labours WHERE id = ? AND deleted_at IS NULL', [$labourId]);
        if (!$labour) {
            $this->flashRedirect('error', 'Labour not found.', 'labours/payment');
        }

        $calc = $this->computeLabourPayment($labourId, $weekStart, $weekEnd, $otherDeduction);
        $tripEarnings = $calc['trip_earnings'];
        $advanceDeducted = $calc['advance_deducted'];
        $otherDeduction = $calc['other_deduction'];
        $netPayable = $calc['net_payable'];

        if ($netPayable <= 0) {
            $this->flashRedirect('error', 'No payable amount for the selected week.', 'labours/payment');
        }

        $existing = Database::fetchOne(
            'SELECT id, payment_no FROM labour_payments
             WHERE labour_id = ? AND week_start = ? AND week_end = ? AND deleted_at IS NULL AND is_paid = 1',
            [$labourId, $weekStart, $weekEnd]
        );
        if ($existing) {
            Session::flash('info', 'Payment for this week was already recorded as ' . $existing['payment_no'] . '.');
            $this->redirect('labours/payment/' . $existing['id'] . '/receipt', 'duplicate labour payment week');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            $paymentNo = AutoNumber::next('labour_payment');

            $paymentId = Database::insert('labour_payments', [
                'payment_no'       => $paymentNo,
                'labour_id'        => $labourId,
                'week_start'       => $weekStart,
                'week_end'         => $weekEnd,
                'trip_earnings'    => $tripEarnings,
                'advance_deducted' => $advanceDeducted,
                'other_deduction'  => $otherDeduction,
                'net_payable'      => $netPayable,
                'payment_date'     => $paymentDate,
                'payment_mode'     => $paymentMode,
                'is_paid'          => 1,
                'remarks'          => $remarks,
                'created_by'       => Auth::id(),
                'created_at'       => date('Y-m-d H:i:s'),
            ]);

            LedgerService::addLabourEntry(
                $labourId, $paymentDate, 'payment', $paymentId, $paymentNo,
                "Payment for week $weekStart to $weekEnd", 0, $netPayable
            );

            if ($otherDeduction > 0) {
                LedgerService::addLabourEntry(
                    $labourId, $paymentDate, 'deduction', $paymentId, $paymentNo,
                    "Other deduction for week $weekStart to $weekEnd" . ($remarks ? ": $remarks" : ''), 0, $otherDeduction
                );
            }

            if ($paymentMode === 'cash') {
                LedgerService::addCashEntry($paymentDate, 'labour_payment', $paymentId, $paymentNo, "Payment to {$labour['name']}", 0, $netPayable);
            } else {
                LedgerService::addBankEntry($paymentDate, 'labour_payment', $paymentId, $paymentNo, "Payment to {$labour['name']}", 0, $netPayable);
            }

            $unsettledIds = TripLabourService::unsettledRowIdsForWeek($labourId, $weekStart, $weekEnd);
            TripLabourService::markRowsPaid($unsettledIds, $paymentId, date('Y-m-d H:i:s'));

            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'create', "Labour payment $paymentNo to {$labour['name']}", 'labours', $paymentId);

            // Payment is fully committed before redirect — receipt page is read-only.
            Session::flash('success', 'Payment recorded successfully.');
            $this->redirect('labours/payment/' . $paymentId . '/receipt', 'labour payment saved');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to record payment: ' . $e->getMessage(), 'labours/payment');
        }
    }

    /** Payment receipt — read-only view of a saved payment (print optional). */
    public function paymentReceipt(string $id): void
    {
        $payment = PrintDocumentHelper::labourPaymentForPrint((int) $id);
        if (!$payment) {
            $this->flashRedirect('error', 'Payment not found or not yet finalized.', 'labours/payment');
        }

        $this->renderLabourPaymentPrint($payment, false);
    }

    /** PDF-friendly labour receipt (same layout, opens in new tab for Save as PDF). */
    public function paymentPdf(string $id): void
    {
        $payment = PrintDocumentHelper::labourPaymentForPrint((int) $id);
        if (!$payment) {
            $this->flashRedirect('error', 'Payment not found or not yet finalized.', 'labours/payment');
        }

        $this->renderLabourPaymentPrint($payment, false);
    }

    private function renderLabourPaymentPrint(array $payment, bool $autoPrint): void
    {
        $this->view('labours/print', [
            'pageTitle'           => 'Receipt ' . $payment['payment_no'],
            'payment'             => $payment,
            'autoPrint'           => $autoPrint,
            'printToolbarActions' => PrintDocumentHelper::labourReceiptToolbar($payment),
        ], 'print');
    }

    /** AJAX labour list */
    public function apiList(): void
    {
        $term = $this->query('q', '');
        $sql = 'SELECT id, name, mobile, current_balance FROM labours WHERE deleted_at IS NULL AND is_active = 1';
        $params = [];

        if ($term) {
            $sql .= ' AND (name LIKE ? OR mobile LIKE ?)';
            $params = ["%$term%", "%$term%"];
        }

        $sql .= ' ORDER BY name LIMIT 50';
        $this->json(Database::fetchAll($sql, $params));
    }

    /** Server-side weekly payment calculation — never trust browser POST totals */
    private function computeLabourPayment(int $labourId, string $weekStart, string $weekEnd, float $otherDeduction): array
    {
        $otherDeduction = max(0, $otherDeduction);
        $unpaid = TripLabourService::unpaidSqlCondition('tl');
        $tripEarnings = (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(tl.amount), 0) FROM trip_labours tl
             JOIN trips t ON t.id = tl.trip_id
             WHERE tl.labour_id = ? AND t.trip_date BETWEEN ? AND ?
             AND t.deleted_at IS NULL AND t.status != ?
             AND {$unpaid}",
            [$labourId, $weekStart, $weekEnd, 'cancelled']
        );
        $outstandingAdvance = LedgerService::labourOutstandingAdvance($labourId);
        $advanceDeducted = min($outstandingAdvance, max(0, $tripEarnings - $otherDeduction));
        $netPayable = max(0, $tripEarnings - $advanceDeducted - $otherDeduction);

        return [
            'trip_earnings'    => round($tripEarnings, 2),
            'advance_deducted' => round($advanceDeducted, 2),
            'other_deduction'  => round($otherDeduction, 2),
            'net_payable'      => round($netPayable, 2),
        ];
    }

    /** Trip rows included in a weekly labour payment */
    private function labourPaymentTrips(int $labourId, string $weekStart, string $weekEnd): array
    {
        $unpaid = TripLabourService::unpaidSqlCondition('tl');

        return Database::fetchAll(
            "SELECT t.trip_no, t.trip_date, tl.amount, c.name as customer_name
             FROM trip_labours tl
             JOIN trips t ON t.id = tl.trip_id
             JOIN customers c ON c.id = t.customer_id
             WHERE tl.labour_id = ? AND t.trip_date BETWEEN ? AND ?
             AND t.deleted_at IS NULL AND t.status != ?
             AND {$unpaid}
             ORDER BY t.trip_date",
            [$labourId, $weekStart, $weekEnd, 'cancelled']
        );
    }
}
