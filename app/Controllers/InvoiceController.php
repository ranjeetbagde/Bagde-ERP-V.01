<?php
/**
 * Invoice Controller
 */

declare(strict_types=1);

class InvoiceController extends Controller
{
    private InvoiceModel $model;

    public function __construct()
    {
        $this->model = new InvoiceModel();
    }

    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $from = $this->query('from');
        $to = $this->query('to');
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT i.*, c.name as customer_name, c.mobile as customer_mobile, o.order_no
                FROM invoices i
                JOIN customers c ON c.id = i.customer_id
                LEFT JOIN orders o ON o.id = i.order_id
                WHERE i.deleted_at IS NULL';
        $params = [];

        if ($from) {
            $sql .= ' AND i.invoice_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND i.invoice_date <= ?';
            $params[] = $to;
        }

        $sql .= ' ORDER BY i.invoice_date DESC, i.id DESC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $invoices = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM invoices i WHERE i.deleted_at IS NULL';
        $countParams = [];
        if ($from) {
            $countSql .= ' AND i.invoice_date >= ?';
            $countParams[] = $from;
        }
        if ($to) {
            $countSql .= ' AND i.invoice_date <= ?';
            $countParams[] = $to;
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $this->view('invoices/index', [
            'pageTitle'  => 'Invoices',
            'invoices'   => $invoices,
            'pagination' => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'from' => $from,
            'to'   => $to,
        ]);
    }

    /** Order-based invoice generation — select order, preview, generate */
    public function create(): void
    {
        $orderId = (int) ($_GET['order_id'] ?? 0);
        $preview = null;
        $previewError = null;
        $previewExceptionTrace = null;
        $debugContext = [
            'customerFound'         => false,
            'customerName'          => '',
            'orderFound'            => false,
            'orderNo'               => '',
            'eligibleChallansCount' => 0,
            'invoiceEligibility'    => null,
        ];

        $selectedOrder = null;

        if ($orderId > 0) {
            $selectedOrder = Database::fetchOne(
                'SELECT o.*, c.name as customer_name, c.gst_number FROM orders o
                 JOIN customers c ON c.id = o.customer_id
                 WHERE o.id = ? AND o.deleted_at IS NULL',
                [$orderId]
            );

            $debugContext['orderFound'] = $selectedOrder !== null;
            $debugContext['customerFound'] = $selectedOrder !== null;
            $debugContext['customerName'] = $selectedOrder['customer_name'] ?? '';
            $debugContext['orderNo'] = $selectedOrder['order_no'] ?? '';
            $debugContext['eligibleChallansCount'] = (int) Database::fetchColumn(
                'SELECT COUNT(*) FROM delivery_challans dc
                 JOIN trips t ON t.id = dc.trip_id
                 WHERE t.order_id = ? AND t.deleted_at IS NULL AND t.status != ?',
                [$orderId, 'cancelled']
            );

            if ($selectedOrder) {
                $orderModel = new OrderModel();
                $debugContext['invoiceEligibility'] = [
                    'can_invoice'     => $orderModel->canGenerateInvoice($orderId, $selectedOrder),
                    'invoice_message' => $orderModel->invoiceEligibilityMessage($orderId, $selectedOrder),
                ];
            }

            {
                try {
                    $preview = (new OrderModel())->getInvoicePreview($orderId);
                } catch (Throwable $e) {
                    $previewError = $e->getMessage();
                    error_log(
                        '[BagdeERP] Invoice preview failed order_id=' . $orderId . ': '
                        . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
                    );
                    if (defined('DEBUG') && DEBUG) {
                        $previewExceptionTrace = $e->getTraceAsString();
                    }
                }
            }
        }

        $orders = Database::fetchAll(
            'SELECT o.id, o.order_no, o.order_date, o.status, o.quantity, o.unit, c.name as customer_name
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             WHERE o.deleted_at IS NULL AND o.status != ?
             AND (
                 EXISTS (
                     SELECT 1 FROM trips t
                     JOIN delivery_challans dc ON dc.trip_id = t.id
                     WHERE t.order_id = o.id AND t.deleted_at IS NULL AND t.status != \'cancelled\'
                     AND (t.invoice_generated = 0 OR t.invoice_generated IS NULL)
                 )
                 OR (o.delivery_type = \'customer_pickup\' AND o.pickup_date IS NOT NULL
                     AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.order_id = o.id AND i.deleted_at IS NULL))
             )
             ORDER BY o.order_date DESC, o.id DESC
             LIMIT 200',
            ['cancelled']
        );

        if ($orderId > 0 && !array_filter($orders, static fn(array $o): bool => (int) $o['id'] === $orderId)) {
            $selectedOrder = Database::fetchOne(
                'SELECT o.id, o.order_no, o.order_date, o.status, o.quantity, o.unit, c.name as customer_name
                 FROM orders o
                 JOIN customers c ON c.id = o.customer_id
                 WHERE o.id = ? AND o.deleted_at IS NULL',
                [$orderId]
            );
            if ($selectedOrder) {
                array_unshift($orders, $selectedOrder);
            }
        }

        $this->view('invoices/generate', [
            'pageTitle'             => 'Generate Invoice from Order',
            'orders'                => $orders,
            'orderId'               => $orderId,
            'preview'               => $preview,
            'previewError'          => $previewError,
            'previewExceptionTrace' => $previewExceptionTrace,
            'debugContext'          => $debugContext,
        ]);
    }

    /** Admin legacy manual invoice */
    public function legacyCreate(): void
    {
        if (Auth::role() !== 'admin') {
            $this->flashRedirect('error', 'Access denied.', 'invoices');
        }

        $customers = Database::fetchAll(
            'SELECT id, name, customer_code, gst_number FROM customers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );
        $materials = Database::fetchAll(
            'SELECT id, name, unit, default_rate FROM materials WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );
        $orders = Database::fetchAll(
            'SELECT id, order_no, customer_id FROM orders WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT 100'
        );

        $this->view('invoices/legacy', [
            'pageTitle'     => 'Legacy Manual Invoice',
            'customers'     => $customers,
            'materials'     => $materials,
            'orders'        => $orders,
            'nextInvoiceNo' => AutoNumber::preview('invoice'),
            'billingPolicy' => BillingPolicy::label(),
        ]);
    }

    public function legacyStore(): void
    {
        if (Auth::role() !== 'admin') {
            $this->flashRedirect('error', 'Access denied.', 'invoices');
        }
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'invoices/legacy/create');
        }
        $_POST['legacy_mode'] = '1';
        $this->persistManualInvoice('invoices/legacy/create');
    }

    public function store(): void
    {
        $this->flashRedirect('error', 'Select an order on the Generate Invoice page.', 'invoices/create');
    }

    private function persistManualInvoice(string $errorRedirect): void
    {
        try {
            $header = $this->parseHeaderFromPost();
            $items = $this->model->parseItemsFromPost($_POST);

            if (empty($items)) {
                $this->flashRedirect('error', 'At least one invoice item is required.', $errorRedirect);
            }

            $header['subtotal'] = array_sum(array_column($items, 'amount'));
            $tax = $this->model->calculateTax(
                $header['subtotal'] - $header['discount'],
                $header['invoice_type'],
                !empty($_POST['igst'])
            );
            $header = array_merge($header, $tax);
            $header['balance_amount'] = max(0, $header['total_amount'] - $header['advance_received']);

            $invoiceId = $this->model->createInvoice($header, $items);
            $invoice = $this->model->getDetails($invoiceId);

            ActivityLog::log(Auth::id(), 'create', 'Created legacy invoice ' . $invoice['invoice_no'], 'invoices', $invoiceId);
            $this->flashRedirect('success', 'Legacy invoice created.', 'invoices/' . $invoiceId);
        } catch (Exception $e) {
            $this->flashRedirect('error', 'Failed to create invoice: ' . $e->getMessage(), $errorRedirect);
        }
    }

    public function edit(string $id): void
    {
        $invoice = $this->model->getDetails((int) $id);
        if (!$invoice) {
            $this->flashRedirect('error', 'Invoice not found.', 'invoices');
        }

        if (FinancialLockService::isInvoiceFinanciallyLocked($invoice)) {
            $this->flashRedirect(
                'error',
                'This invoice is financially locked. Use Accounting Correction to modify.',
                'invoices/' . $id
            );
        }

        $customers = Database::fetchAll(
            'SELECT id, name, customer_code, gst_number FROM customers WHERE deleted_at IS NULL ORDER BY name'
        );
        $materials = Database::fetchAll(
            'SELECT id, name, unit, default_rate FROM materials WHERE deleted_at IS NULL ORDER BY name'
        );
        $orders = Database::fetchAll(
            'SELECT id, order_no, customer_id FROM orders WHERE deleted_at IS NULL ORDER BY created_at DESC'
        );

        $this->view('invoices/form', [
            'pageTitle'     => 'Edit Invoice ' . $invoice['invoice_no'],
            'invoice'       => $invoice,
            'customers'     => $customers,
            'materials'     => $materials,
            'orders'        => $orders,
            'nextInvoiceNo' => $invoice['invoice_no'],
            'billingPolicy' => BillingPolicy::label(),
        ]);
    }

    public function update(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'invoices/' . $id . '/edit');
        }

        try {
            $invoice = $this->model->getDetails((int) $id);
            if (!$invoice) {
                $this->flashRedirect('error', 'Invoice not found.', 'invoices');
            }

            FinancialLockService::assertInvoiceNotFinanciallyLocked($invoice);

            $header = $this->parseHeaderFromPost();
            $items = $this->model->parseItemsFromPost($_POST);

            if (empty($items)) {
                $this->flashRedirect('error', 'At least one invoice item is required.', 'invoices/' . $id . '/edit');
            }

            $header['subtotal'] = array_sum(array_column($items, 'amount'));
            $tax = $this->model->calculateTax(
                $header['subtotal'] - $header['discount'],
                $header['invoice_type'],
                !empty($_POST['igst'])
            );
            $header = array_merge($header, $tax);

            $this->model->updateInvoice((int) $id, $header, $items);

            ActivityLog::log(Auth::id(), 'update', 'Updated invoice ID ' . $id, 'invoices', (int) $id);
            $this->flashRedirect('success', 'Invoice updated successfully.', 'invoices/' . $id);
        } catch (Exception $e) {
            $this->flashRedirect('error', 'Failed to update invoice: ' . $e->getMessage(), 'invoices/' . $id . '/edit');
        }
    }

    public function show(string $id): void
    {
        if ($id === 'create' || str_starts_with($id, 'create?')) {
            $orderId = (int) ($this->query('order_id') ?? 0);
            if ($orderId <= 0 && str_contains($id, 'order_id=')) {
                parse_str(substr(strstr($id, '?') ?: '', 1), $bits);
                $orderId = (int) ($bits['order_id'] ?? 0);
            }
            $target = $orderId > 0 ? 'invoices/create?order_id=' . $orderId : 'invoices/create';
            $this->redirect($target);
            return;
        }

        if (!ctype_digit($id)) {
            $this->flashRedirect('error', 'Invalid invoice reference.', 'invoices');
        }

        $invoice = $this->model->getDetails((int) $id);
        if (!$invoice) {
            $this->flashRedirect('error', 'Invoice not found.', 'invoices');
        }

        $payments = $this->model->getPayments((int) $id);
        $paymentStatus = InvoiceModel::paymentStatusLabel($invoice);

        $this->view('invoices/show', [
            'pageTitle'     => 'Invoice ' . $invoice['invoice_no'],
            'invoice'       => $invoice,
            'payments'      => $payments,
            'paymentStatus' => $paymentStatus,
        ]);
    }

    /** Collect payment against invoice */
    public function storePayment(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'invoices/' . $id);
        }

        $invoice = $this->model->getDetails((int) $id);
        if (!$invoice) {
            $this->flashRedirect('error', 'Invoice not found.', 'invoices');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            $_POST['invoice_id'] = (int) $id;
            $paymentId = PaymentService::recordInvoicePayment($_POST);

            Database::commitIfNeeded($owned);

            $payment = Database::fetchOne('SELECT payment_no FROM customer_payments WHERE id = ?', [$paymentId]);
            ActivityLog::log(
                Auth::id(),
                'create',
                'Payment ' . ($payment['payment_no'] ?? $paymentId) . ' on invoice ' . $invoice['invoice_no'],
                'payments',
                $paymentId
            );
            $this->flashRedirect('success', 'Payment recorded successfully.', 'invoices/' . $id);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $msg = $e->getMessage();
            if (stripos($msg, 'payment_type') !== false || stripos($msg, 'Unknown column') !== false) {
                $msg = 'Database migration pending. Run database/migrations/012_apply_accounting_phase0.sql on the server.';
            }
            $this->flashRedirect(
                'error',
                $msg === 'Payment already received.' ? $msg : 'Failed to record payment: ' . $msg,
                'invoices/' . $id
            );
        }
    }

    /** Outstanding invoices for customer (AJAX payment form) */
    public function byCustomer(string $customerId): void
    {
        $invoices = Database::fetchAll(
            'SELECT id, invoice_no, invoice_date, total_amount, balance_amount, amount_received
             FROM invoices
             WHERE customer_id = ? AND deleted_at IS NULL AND balance_amount > 0.01
             ORDER BY invoice_date DESC, id DESC',
            [(int) $customerId]
        );
        $this->json(['invoices' => $invoices]);
    }

    public function pdf(string $id): void
    {
        $invoice = $this->model->getDetails((int) $id);
        if (!$invoice) {
            $this->flashRedirect('error', 'Invoice not found.', 'invoices');
        }

        $this->view('invoices/print', [
            'pageTitle' => 'Invoice ' . $invoice['invoice_no'],
            'invoice'   => $invoice,
            'autoPrint' => false,
        ], 'print');
    }

    public function printView(string $id): void
    {
        $invoice = $this->model->getDetails((int) $id);
        if (!$invoice) {
            $this->flashRedirect('error', 'Invoice not found.', 'invoices');
        }

        $this->view('invoices/print', [
            'pageTitle' => 'Invoice ' . $invoice['invoice_no'],
            'invoice'   => $invoice,
            'autoPrint' => true,
        ], 'print');
    }

    /** Removed — invoice items come from order challans only */
    public function tripsByCustomer(string $customerId): void
    {
        http_response_code(410);
        $this->json(['error' => 'Trip-based invoicing is disabled. Generate invoice from the order page.']);
    }

    private function parseHeaderFromPost(): array
    {
        $customerId = (int) ($_POST['customer_id'] ?? 0);
        if (!$customerId) {
            throw new RuntimeException('Customer is required.');
        }

        return [
            'customer_id'      => $customerId,
            'invoice_date'     => $_POST['invoice_date'] ?? date('Y-m-d'),
            'invoice_type'     => $_POST['invoice_type'] ?? 'non_gst',
            'order_id'         => (int) ($_POST['order_id'] ?? 0) ?: null,
            'discount'         => (float) ($_POST['discount'] ?? 0),
            'advance_received' => (float) ($_POST['advance_received'] ?? 0),
            'remarks'          => trim($_POST['remarks'] ?? ''),
        ];
    }
}
