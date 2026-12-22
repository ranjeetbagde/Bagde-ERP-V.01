<?php
/**
 * Order Controller
 */

declare(strict_types=1);

class OrderController extends Controller
{
    private OrderModel $model;

    public function __construct()
    {
        $this->model = new OrderModel();
    }

    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $status = $this->query('status');
        $search = $this->query('search');
        $result = $this->model->getList($page, $status, $search);

        $this->view('orders/index', [
            'pageTitle'  => 'Orders',
            'orders'     => $result['items'],
            'pagination' => $result,
            'status'     => $status,
            'search'     => $search,
        ]);
    }

    public function create(): void
    {
        $customers = Database::fetchAll('SELECT id, name, customer_code FROM customers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name');
        $materials = Database::fetchAll('SELECT id, name, unit, default_rate FROM materials WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name');

        $this->view('orders/form', [
            'pageTitle' => 'New Order',
            'order'     => null,
            'customers' => $customers,
            'materials' => $materials,
        ]);
    }

    public function store(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'orders/create');
        }

        $data = [
            'customer_id'     => (int) ($_POST['customer_id'] ?? 0),
            'material_id'     => (int) ($_POST['material_id'] ?? 0),
            'order_date'      => $_POST['order_date'] ?? date('Y-m-d'),
            'quantity'        => (float) ($_POST['quantity'] ?? 0),
            'unit'            => $_POST['unit'] ?? 'trip',
            'rate'            => (float) ($_POST['rate'] ?? 0),
            'labour_charge_per_unit' => (float) ($_POST['labour_charge_per_unit'] ?? 0),
            'advance_amount'  => (float) ($_POST['advance_amount'] ?? 0),
            'advance_mode'    => $_POST['advance_mode'] ?? 'cash',
            'discount_amount' => (float) ($_POST['discount_amount'] ?? 0),
            'delivery_type'   => in_array($_POST['delivery_type'] ?? '', ['customer_pickup', 'company_delivery'], true)
                ? $_POST['delivery_type']
                : 'company_delivery',
            'remarks'         => trim($_POST['remarks'] ?? ''),
        ];

        if (!$data['customer_id'] || !$data['material_id'] || $data['quantity'] <= 0) {
            $this->flashRedirect('error', 'Please fill all required fields.', 'orders/create');
        }

        $id = $this->model->createOrder($data);
        ActivityLog::log(Auth::id(), 'create', 'Created order', 'orders', $id);
        $this->flashRedirect('success', 'Order created successfully.', 'orders/' . $id);
    }

    public function show(string $id): void
    {
        $order = Database::fetchOne(
            'SELECT o.*, c.name as customer_name, c.mobile, m.name as material_name
             FROM orders o JOIN customers c ON c.id = o.customer_id JOIN materials m ON m.id = o.material_id
             WHERE o.id = ? AND o.deleted_at IS NULL', [(int) $id]
        );
        if (!$order) $this->flashRedirect('error', 'Order not found.', 'orders');

        $trips = Database::fetchAll(
            'SELECT * FROM trips WHERE order_id = ? AND deleted_at IS NULL ORDER BY trip_date DESC', [(int) $id]
        );
        $payments = Database::fetchAll(
            'SELECT * FROM order_payments WHERE order_id = ? ORDER BY payment_date DESC', [(int) $id]
        );
        $progress = OperationsService::orderProgress((int) $id, $order);
        $billing = $this->model->getBillingSummary((int) $id, $order);
        $timeline = OperationsService::orderBillingTimeline((int) $id, $order, $billing);

        $this->view('orders/show', [
            'pageTitle' => 'Order ' . $order['order_no'],
            'order'     => $order,
            'trips'     => $trips,
            'payments'  => $payments,
            'progress'  => $progress,
            'billing'   => $billing,
            'timeline'  => $timeline,
        ]);
    }

    public function edit(string $id): void
    {
        $order = $this->model->find((int) $id);
        if (!$order) $this->flashRedirect('error', 'Order not found.', 'orders');

        $customers = Database::fetchAll('SELECT id, name, customer_code FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $materials = Database::fetchAll('SELECT id, name, unit, default_rate FROM materials WHERE deleted_at IS NULL ORDER BY name');

        $this->view('orders/form', [
            'pageTitle' => 'Edit Order',
            'order'     => $order,
            'customers' => $customers,
            'materials' => $materials,
        ]);
    }

    public function update(string $id): void
    {
        if (!$this->validateCsrf()) $this->flashRedirect('error', 'Invalid request.', 'orders/' . $id . '/edit');

        $this->model->update((int) $id, [
            'remarks' => trim($_POST['remarks'] ?? ''),
            'rate'    => (float) ($_POST['rate'] ?? 0),
        ]);

        ActivityLog::log(Auth::id(), 'update', 'Updated order', 'orders', (int) $id);
        $this->flashRedirect('success', 'Order updated.', 'orders/' . $id);
    }

    /** Increase order trips */
    public function increase(string $id): void
    {
        if (!$this->validateCsrf()) $this->flashRedirect('error', 'Invalid request.', 'orders/' . $id);

        $additionalQty = (float) ($_POST['additional_quantity'] ?? 0);
        $rate = (float) ($_POST['rate'] ?? 0);

        if ($additionalQty <= 0) {
            $this->flashRedirect('error', 'Invalid quantity.', 'orders/' . $id);
        }

        $this->model->increaseQuantity((int) $id, $additionalQty, $rate);
        ActivityLog::log(Auth::id(), 'update', "Increased order by $additionalQty trips", 'orders', (int) $id);
        $this->flashRedirect('success', "Order increased by $additionalQty trips.", 'orders/' . $id);
    }

    public function cancel(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'orders/' . $id);
        }

        $order = $this->model->find((int) $id);
        if (!$order) {
            $this->flashRedirect('error', 'Order not found.', 'orders');
        }

        if ($order['status'] === 'cancelled') {
            $this->flashRedirect('error', 'Order is already cancelled.', 'orders/' . $id);
        }

        $activeTrips = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
            [(int) $id, 'cancelled']
        );
        if ($activeTrips > 0) {
            $this->flashRedirect('error', 'Cannot cancel order with active trips. Cancel or complete trips first.', 'orders/' . $id);
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            LedgerService::reverseCustomerEntries('order', (int) $id, date('Y-m-d'), 'Order cancelled');
            $this->model->update((int) $id, ['status' => 'cancelled']);
            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'update', 'Cancelled order ' . $order['order_no'], 'orders', (int) $id);
            $this->flashRedirect('success', 'Order cancelled and ledger reversed.', 'orders/' . $id);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to cancel order: ' . $e->getMessage(), 'orders/' . $id);
        }
    }

    /** Get running orders for customer (AJAX) */
    public function byCustomer(string $customerId): void
    {
        $uninvoiced = ($this->query('uninvoiced') ?? '') === '1';
        $orders = (new OrderModel())->getRunningByCustomer((int) $customerId, $uninvoiced);
        $this->json(['orders' => $orders]);
    }

    /** Order details for trip creation prefill (AJAX) */
    public function tripPrefill(string $id): void
    {
        $data = (new OrderModel())->getTripPrefillData((int) $id);
        $this->json($data);
    }

    /** Manually close order — enables final invoice generation */
    public function close(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'orders/' . $id);
        }

        try {
            $this->model->closeOrder((int) $id);
            ActivityLog::log(Auth::id(), 'update', 'Closed order for billing', 'orders', (int) $id);
            $this->flashRedirect('success', 'Order marked as completed.', 'orders/' . $id);
        } catch (Exception $e) {
            $this->flashRedirect('error', $e->getMessage(), 'orders/' . $id);
        }
    }

    /** Generate one final invoice from all order challans */
    public function generateInvoice(string $id): void
    {
        LiveTrace::log('OrderController', 'generateInvoice() entered', [
            'order_id'    => $id,
            'REQUEST_URI' => $_SERVER['REQUEST_URI'] ?? '',
            'GET'         => $_GET,
            'POST'        => $_POST,
            'referer'     => $_SERVER['HTTP_REFERER'] ?? '',
        ]);

        if (!$this->validateCsrf()) {
            error_log('Redirecting from OrderController::generateInvoice() — CSRF invalid');
            error_log(print_r($_GET, true));
            error_log(print_r(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), true));
            $this->flashRedirect('error', 'Invalid request.', 'orders/' . $id);
        }

        try {
            $invoiceId = (new InvoiceModel())->createFromOrder((int) $id);
            ActivityLog::log(Auth::id(), 'create', 'Generated invoice from order', 'invoices', $invoiceId);
            $this->flashRedirect('success', 'Invoice generated successfully.', 'invoices/' . $invoiceId);
        } catch (Exception $e) {
            $redirect = str_contains($_SERVER['HTTP_REFERER'] ?? '', 'invoices/create') ? 'invoices/create?order_id=' . $id : 'orders/' . $id;
            $this->flashRedirect('error', $e->getMessage(), $redirect);
        }
    }

    /** JSON preview for order-based invoice generation */
    public function invoicePreview(string $id): void
    {
        try {
            $preview = $this->model->getInvoicePreview((int) $id);
            $this->json([
                'ok'       => true,
                'preview'  => $preview,
                'formatted'=> [
                    'subtotal'     => format_money($preview['subtotal']),
                    'discount'     => format_money($preview['discount']),
                    'cgst'         => format_money($preview['cgst_amount']),
                    'sgst'         => format_money($preview['sgst_amount']),
                    'igst'         => format_money($preview['igst_amount']),
                    'total'        => format_money($preview['total_amount']),
                    'advance'      => format_money($preview['advance']),
                    'outstanding'  => format_money($preview['outstanding']),
                    'delivered_qty'=> $preview['delivered_qty'] . ' ' . $preview['unit'],
                ],
            ]);
        } catch (Exception $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** Pickup details form (customer pickup orders) */
    public function pickup(string $id): void
    {
        $order = Database::fetchOne(
            'SELECT o.*, c.name as customer_name, m.name as material_name
             FROM orders o JOIN customers c ON c.id = o.customer_id JOIN materials m ON m.id = o.material_id
             WHERE o.id = ? AND o.deleted_at IS NULL',
            [(int) $id]
        );
        if (!$order) {
            $this->flashRedirect('error', 'Order not found.', 'orders');
        }
        if (!DeliveryWorkflowService::isPickup($order)) {
            $this->flashRedirect('error', 'This order uses company delivery workflow.', 'orders/' . $id);
        }

        $this->view('orders/pickup', [
            'pageTitle' => 'Pickup Details — ' . $order['order_no'],
            'order'     => $order,
            'readonly'  => (bool) $this->model->getOrderInvoice((int) $id),
        ]);
    }

    /** Save pickup details */
    public function pickupStore(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'orders/' . $id . '/pickup');
        }

        try {
            $this->model->savePickupDetails((int) $id, $_POST);
            ActivityLog::log(Auth::id(), 'update', 'Recorded customer pickup', 'orders', (int) $id);
            $this->flashRedirect('success', 'Pickup details saved. You can now generate the invoice.', 'orders/' . $id);
        } catch (Exception $e) {
            $this->flashRedirect('error', $e->getMessage(), 'orders/' . $id . '/pickup');
        }
    }
}
