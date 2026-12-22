<?php

/**

 * Customer Payment Controller

 */



declare(strict_types=1);



class PaymentController extends Controller

{

    /** List customer payments */
    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $from = $this->query('from');
        $to = $this->query('to');
        $type = $this->query('payment_type');
        $offset = ($page - 1) * ITEMS_PER_PAGE;
        $hasPaymentType = SchemaCompat::hasPaymentTypeColumn();

        $sql = 'SELECT cp.*, c.name as customer_name, o.order_no, i.invoice_no
                FROM customer_payments cp
                JOIN customers c ON c.id = cp.customer_id
                LEFT JOIN orders o ON o.id = cp.order_id
                LEFT JOIN invoices i ON i.id = cp.invoice_id
                WHERE cp.deleted_at IS NULL';
        $params = [];
        $sql .= SchemaCompat::activePaymentFilter('cp');

        if ($from) {
            $sql .= ' AND cp.payment_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND cp.payment_date <= ?';
            $params[] = $to;
        }

        if ($hasPaymentType && $type && in_array($type, ['advance', 'invoice', 'general'], true)) {
            $sql .= ' AND cp.payment_type = ?';
            $params[] = $type;
        } elseif (!$hasPaymentType && $type === 'advance') {
            $sql .= ' AND cp.order_id IS NOT NULL AND (cp.invoice_id IS NULL OR cp.invoice_id = 0)';
        } elseif (!$hasPaymentType && $type === 'invoice') {
            $sql .= ' AND cp.invoice_id IS NOT NULL AND cp.invoice_id != 0';
        }

        $sql .= ' ORDER BY cp.payment_date DESC, cp.id DESC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        try {
            $payments = Database::fetchAll($sql, $params);
        } catch (Throwable $e) {
            $payments = SchemaCompat::isMissingColumnError($e) ? [] : throw $e;
        }

        $countSql = 'SELECT COUNT(*) FROM customer_payments cp WHERE cp.deleted_at IS NULL'
            . SchemaCompat::activePaymentFilter('cp');
        $countParams = [];
        if ($from) {
            $countSql .= ' AND cp.payment_date >= ?';
            $countParams[] = $from;
        }
        if ($to) {
            $countSql .= ' AND cp.payment_date <= ?';
            $countParams[] = $to;
        }
        if ($hasPaymentType && $type && in_array($type, ['advance', 'invoice', 'general'], true)) {
            $countSql .= ' AND cp.payment_type = ?';
            $countParams[] = $type;
        } elseif (!$hasPaymentType && $type === 'advance') {
            $countSql .= ' AND cp.order_id IS NOT NULL AND (cp.invoice_id IS NULL OR cp.invoice_id = 0)';
        } elseif (!$hasPaymentType && $type === 'invoice') {
            $countSql .= ' AND cp.invoice_id IS NOT NULL AND cp.invoice_id != 0';
        }

        try {
            $total = (int) Database::fetchColumn($countSql, $countParams);
        } catch (Throwable $e) {
            $total = SchemaCompat::isMissingColumnError($e) ? 0 : throw $e;
        }

        $rangeFrom = $from ?: '1970-01-01';
        $rangeTo = $to ?: date('Y-m-d');
        $totalAdvance = SchemaCompat::sumPaymentsByTypeForRange('advance', $rangeFrom, $rangeTo);
        $totalInvoice = SchemaCompat::sumPaymentsByTypeForRange('invoice', $rangeFrom, $rangeTo);

        $totalReceived = SchemaCompat::sumActivePaymentsForRange(
            $from ?: '1970-01-01',
            $to ?: date('Y-m-d')
        );

        $this->view('payments/index', [
            'pageTitle'     => 'Customer Payments',
            'payments'      => $payments,
            'pagination'    => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => max(1, (int) ceil(max(1, $total) / ITEMS_PER_PAGE)),
            ],
            'from'            => $from,
            'to'              => $to,
            'payment_type'    => $type,
            'totalAdvance'    => $totalAdvance,
            'totalInvoice'    => $totalInvoice,
            'totalReceived'   => $totalReceived,
        ]);
    }



    /** Show create form */

    public function create(): void

    {

        $customers = Database::fetchAll(

            'SELECT id, name, customer_code, current_balance FROM customers

             WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'

        );

        $nextPaymentNo = AutoNumber::preview('customer_payment');



        $this->view('payments/form', [

            'pageTitle'     => 'Record Payment',

            'customers'     => $customers,

            'nextPaymentNo' => $nextPaymentNo,

            'orders'        => [],

        ]);

    }



    /** Store customer payment — advance or invoice only */

    public function store(): void

    {

        if (!$this->validateCsrf()) {

            $this->flashRedirect('error', 'Invalid request.', 'payments/create');

        }



        $paymentType = (string) ($_POST['payment_type'] ?? '');

        if (!in_array($paymentType, ['advance', 'invoice'], true)) {

            $this->flashRedirect('error', 'Select payment type: Advance or Invoice Payment.', 'payments/create');

        }



        $owned = Database::beginTransactionIfNeeded();

        try {

            if ($paymentType === 'advance') {

                $paymentId = PaymentService::recordAdvance($_POST);

                $target = 'payments/' . $paymentId;

            } else {

                $invoiceId = (int) ($_POST['invoice_id'] ?? 0);

                if (!$invoiceId) {

                    throw new RuntimeException('Invoice is required for invoice payment.');

                }

                $_POST['invoice_id'] = $invoiceId;

                $paymentId = PaymentService::recordInvoicePayment($_POST);

                $target = 'invoices/' . $invoiceId;

            }



            Database::commitIfNeeded($owned);

            $payment = Database::fetchOne('SELECT payment_no FROM customer_payments WHERE id = ?', [$paymentId]);

            ActivityLog::log(

                Auth::id(),

                'create',

                'Payment ' . ($payment['payment_no'] ?? $paymentId) . ' (' . $paymentType . ')',

                'payments',

                $paymentId

            );

            $this->flashRedirect('success', 'Payment recorded successfully.', $target);

        } catch (Exception $e) {

            Database::rollbackIfNeeded($owned);

            $msg = $e->getMessage();

            if (stripos($msg, 'payment_type') !== false || stripos($msg, 'Unknown column') !== false) {

                $msg = 'Database migration pending. Run database/migrations/012_apply_accounting_phase0.sql on the server.';

            }

            $this->flashRedirect('error', $msg === 'Payment already received.' ? $msg : 'Failed to record payment: ' . $msg, 'payments/create');

        }

    }



    /** Show payment details */

    public function show(string $id): void

    {

        $payment = Database::fetchOne(

            'SELECT cp.*, c.name as customer_name, c.mobile as customer_mobile, c.address as customer_address,

                    o.order_no, i.invoice_no, i.id as linked_invoice_id

             FROM customer_payments cp

             JOIN customers c ON c.id = cp.customer_id

             LEFT JOIN orders o ON o.id = cp.order_id

             LEFT JOIN invoices i ON i.id = cp.invoice_id

             WHERE cp.id = ? AND cp.deleted_at IS NULL',

            [(int) $id]

        );



        if (!$payment) {

            $this->flashRedirect('error', 'Payment not found.', 'payments');

        }



        $this->view('payments/show', [
            'pageTitle' => 'Payment ' . $payment['payment_no'],
            'payment'   => $payment,
        ]);
    }

    /** Printable payment receipt */
    public function printView(string $id): void
    {
        $payment = PrintDocumentHelper::paymentForPrint((int) $id);
        if (!$payment) {
            $this->flashRedirect('error', 'Payment not found.', 'payments');
        }

        $this->view('payments/print', [
            'pageTitle' => 'Receipt ' . $payment['payment_no'],
            'payment'   => $payment,
            'autoPrint' => true,
        ], 'print');
    }

    /** PDF-friendly payment receipt (same layout, no auto-print) */
    public function pdf(string $id): void
    {
        $payment = PrintDocumentHelper::paymentForPrint((int) $id);
        if (!$payment) {
            $this->flashRedirect('error', 'Payment not found.', 'payments');
        }

        $this->view('payments/print', [
            'pageTitle' => 'Receipt ' . $payment['payment_no'],
            'payment'   => $payment,
            'autoPrint' => false,
        ], 'print');
    }
}


