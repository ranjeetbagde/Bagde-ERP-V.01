<?php
/**
 * Order Model
 */

declare(strict_types=1);

class OrderModel extends Model
{
    protected string $table = 'orders';

    /** Get orders with filters */
    public function getList(int $page = 1, ?string $status = null, ?string $search = null): array
    {
        $offset = ($page - 1) * ITEMS_PER_PAGE;
        $sql = "SELECT o.*, c.name as customer_name, m.name as material_name
                FROM orders o
                JOIN customers c ON c.id = o.customer_id
                JOIN materials m ON m.id = o.material_id
                WHERE o.deleted_at IS NULL";

        $params = [];
        if ($status) {
            $sql .= ' AND o.status = ?';
            $params[] = $status;
        }
        if ($search) {
            $sql .= ' AND (o.order_no LIKE ? OR c.name LIKE ?)';
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $countSql = "SELECT COUNT(*)
                     FROM orders o
                     JOIN customers c ON c.id = o.customer_id
                     JOIN materials m ON m.id = o.material_id
                     WHERE o.deleted_at IS NULL";
        $countParams = $params;
        if ($status) {
            $countSql .= ' AND o.status = ?';
        }
        if ($search) {
            $countSql .= ' AND (o.order_no LIKE ? OR c.name LIKE ?)';
        }

        $sql .= ' ORDER BY o.created_at DESC LIMIT ? OFFSET ?';
        $queryParams = $params;
        $queryParams[] = ITEMS_PER_PAGE;
        $queryParams[] = $offset;

        $items = Database::fetchAll($sql, $queryParams);
        $total = (int) Database::fetchColumn($countSql, $countParams);

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => ITEMS_PER_PAGE,
            'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
        ];
    }

    /**
     * Create order with auto number.
     * Customer ledger posting respects BillingPolicy.
     * Advance creates full payment records.
     */
    public function createOrder(array $data): int
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $orderNo = AutoNumber::next('order');
            $totalAmount = (float) $data['quantity'] * (float) $data['rate'];
            $discount = (float) ($data['discount_amount'] ?? 0);
            $advance = (float) ($data['advance_amount'] ?? 0);
            $netAmount = $totalAmount - $discount;

            $orderData = [
                'order_no'        => $orderNo,
                'customer_id'     => $data['customer_id'],
                'material_id'     => $data['material_id'],
                'order_date'      => $data['order_date'],
                'quantity'        => $data['quantity'],
                'unit'            => $data['unit'],
                'rate'            => $data['rate'],
                'labour_charge_per_unit' => (float) ($data['labour_charge_per_unit'] ?? 0),
                'total_amount'    => $totalAmount,
                'advance_amount'  => $advance,
                'discount_amount' => $discount,
                'net_amount'      => $netAmount,
                'trips_completed' => 0,
                'trips_remaining' => $data['quantity'],
                'amount_received' => $advance,
                'balance_amount'  => $netAmount - $advance,
                'status'          => 'running',
                'delivery_type'   => in_array($data['delivery_type'] ?? '', ['customer_pickup', 'company_delivery'], true)
                    ? $data['delivery_type']
                    : 'company_delivery',
                'remarks'         => $data['remarks'] ?? '',
                'created_by'      => Auth::id(),
            ];

            $id = $this->create($orderData);

            // Business rule: ORDER is NOT a customer receivable.
            // Only POSTED INVOICE creates customer receivable. Orders never post ledger debits.

            // Advance: single gateway via PaymentService
            if ($advance > 0) {
                PaymentService::recordAdvance([
                    'customer_id'  => (int) $data['customer_id'],
                    'order_id'     => $id,
                    'amount'       => $advance,
                    'payment_date' => $data['order_date'],
                    'payment_mode' => $data['advance_mode'] ?? 'cash',
                    'remarks'      => "Advance for order $orderNo",
                ]);
            }

            Database::commitIfNeeded($owned);
            return $id;
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** @deprecated Use PaymentService::recordAdvance() — retained for backward compatibility only. */
    public function recordOrderAdvance(
        int $orderId,
        int $customerId,
        string $orderNo,
        float $amount,
        string $date,
        string $paymentMode = 'cash'
    ): int {
        return PaymentService::recordAdvance([
            'customer_id'  => $customerId,
            'order_id'     => $orderId,
            'amount'       => $amount,
            'payment_date' => $date,
            'payment_mode' => $paymentMode,
            'remarks'      => "Advance for order $orderNo",
        ]);
    }

    /** Increase order quantity (add more trips) */
    public function increaseQuantity(int $orderId, float $additionalQty, float $rate): void
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $order = $this->find($orderId);
            if (!$order || $order['status'] !== 'running') {
                throw new RuntimeException('Order not found or not running.');
            }

            $additionalAmount = $additionalQty * $rate;
            $newQty = (float) $order['quantity'] + $additionalQty;
            $newTotal = (float) $order['total_amount'] + $additionalAmount;
            $newNet = (float) $order['net_amount'] + $additionalAmount;
            $newBalance = $newNet - (float) $order['amount_received'];

            $this->update($orderId, [
                'quantity'        => $newQty,
                'total_amount'    => $newTotal,
                'net_amount'      => $newNet,
                'trips_remaining' => max(0, (float) $order['trips_remaining'] + $additionalQty),
                'balance_amount'  => $newBalance,
            ]);

            // Business rule: ORDER is NOT a customer receivable.
            // Order quantity increases do not post customer ledger debits.

            Database::commitIfNeeded($owned);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /**
     * Recalculate order progress from trips — quantity-based (SUM not COUNT).
     */
    public function recalculateProgress(int $orderId): void
    {
        $order = $this->find($orderId);
        if (!$order) {
            return;
        }

        if (DeliveryWorkflowService::isPickup($order)) {
            return;
        }

        $completedQty = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(quantity), 0) FROM trips WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
            [$orderId, 'cancelled']
        );

        $orderQty = (float) $order['quantity'];
        $remaining = max(0, $orderQty - $completedQty);
        $status = $remaining <= 0 ? 'completed' : 'running';

        if ($order['status'] === 'cancelled') {
            $status = 'cancelled';
        }

        $this->update($orderId, [
            'trips_completed' => (int) round($completedQty),
            'trips_remaining' => $remaining,
            'status'          => $status,
        ]);
    }

    /** Validate trip quantity against order remaining */
    public function validateTripQuantity(int $orderId, float $tripQty): bool
    {
        $order = $this->find($orderId);
        if (!$order) {
            return false;
        }
        return $tripQty <= (float) $order['trips_remaining'] + 0.001;
    }

    /** Get running orders for a customer */
    public function getRunningByCustomer(int $customerId, bool $uninvoicedOnly = false): array
    {
        $sql = "SELECT o.*, m.name as material_name FROM orders o
             JOIN materials m ON m.id = o.material_id
             WHERE o.customer_id = ? AND o.status = 'running' AND o.deleted_at IS NULL";
        if ($uninvoicedOnly) {
            $sql .= " AND NOT EXISTS (
                SELECT 1 FROM invoices i WHERE i.order_id = o.id AND i.deleted_at IS NULL
            )";
        }
        $sql .= ' ORDER BY o.created_at DESC';

        return Database::fetchAll($sql, [$customerId]);
    }

    /** Running orders with remaining quantity available for dispatch */
    public function getDispatchableOrders(): array
    {
        $orders = Database::fetchAll(
            "SELECT o.*, c.name as customer_name, c.city as customer_city, c.address as customer_address,
                    m.name as material_name
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             JOIN materials m ON m.id = o.material_id
             WHERE o.deleted_at IS NULL AND o.status = 'running'
             ORDER BY o.created_at DESC"
        );

        $dispatchable = [];
        foreach ($orders as $order) {
            if (DeliveryWorkflowService::isPickup($order)) {
                continue;
            }
            $progress = OperationsService::orderProgress((int) $order['id'], $order);
            if ($progress['remaining_qty'] <= 0) {
                continue;
            }
            $order['trips_remaining'] = $progress['remaining_qty'];
            $order['trips_completed'] = $progress['delivered_qty'];
            $dispatchable[] = $order;
        }

        return $dispatchable;
    }

    /**
     * Full order context for trip creation (AJAX prefill + server validation).
     *
     * @return array{dispatchable: bool, message: string, order?: array, summary?: array, prefill?: array}
     */
    public function getTripPrefillData(int $orderId): array
    {
        $order = Database::fetchOne(
            "SELECT o.*, c.name as customer_name, c.city as customer_city, c.address as customer_address,
                    c.pincode as customer_pincode, m.name as material_name
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             JOIN materials m ON m.id = o.material_id
             WHERE o.id = ? AND o.deleted_at IS NULL",
            [$orderId]
        );

        if (!$order) {
            return ['dispatchable' => false, 'message' => 'Order not found.'];
        }

        $progress = OperationsService::orderProgress($orderId, $order);
        $financials = $progress['financials'] ?? [];
        $remaining = $progress['remaining_qty'];
        $delivered = $progress['delivered_qty'];

        $message = '';
        $dispatchable = true;

        if (DeliveryWorkflowService::isPickup($order)) {
            return [
                'dispatchable' => false,
                'message'      => 'Customer pickup orders do not use trip dispatch. Record pickup details on the order page.',
            ];
        }

        if ($order['status'] === 'cancelled') {
            $dispatchable = false;
            $message = 'This order has been cancelled. Trip creation is not allowed.';
        } elseif ($order['status'] === 'completed') {
            $dispatchable = false;
            $message = 'This order is completed (closed). Trip creation is not allowed.';
        } elseif ($remaining <= 0) {
            $dispatchable = false;
            $message = 'This order has zero remaining trips. Trip creation is not allowed.';
        }

        $lastTrip = Database::fetchOne(
            'SELECT source, destination, quantity, labour_cost
             FROM trips
             WHERE order_id = ? AND deleted_at IS NULL AND status != ?
             ORDER BY trip_date DESC, id DESC LIMIT 1',
            [$orderId, 'cancelled']
        );

        $site = trim((string) ($lastTrip['destination'] ?? ''));
        if ($site === '') {
            $site = trim((string) ($order['customer_city'] ?? ''));
            if (!empty($order['customer_pincode'])) {
                $site = trim($site . ($site !== '' ? ' - ' : '') . $order['customer_pincode']);
            }
            if ($site === '' && !empty($order['customer_address'])) {
                $site = trim((string) $order['customer_address']);
            }
        }

        $source = trim((string) ($lastTrip['source'] ?? ''));
        if ($source === '') {
            $source = trim((string) setting('company_name', ''));
        }

        $destination = trim((string) ($lastTrip['destination'] ?? ''));
        if ($destination === '') {
            $destination = $site;
        }

        $unit = (string) $order['unit'];
        if ($lastTrip && (float) ($lastTrip['quantity'] ?? 0) > 0) {
            $tripQty = min((float) $lastTrip['quantity'], $remaining);
        } elseif ($unit === 'trip') {
            $tripQty = min(1.0, $remaining);
        } else {
            $tripQty = min(1.0, $remaining);
        }

        $labourCharge = 0.0;
        $labourPerUnit = (float) ($order['labour_charge_per_unit'] ?? 0);

        if ($labourPerUnit > 0) {
            if ($unit === 'trip') {
                $labourCharge = $labourPerUnit;
            } else {
                $labourCharge = round($labourPerUnit * $tripQty, 2);
            }
        } elseif ($lastTrip && (float) ($lastTrip['labour_cost'] ?? 0) > 0) {
            $labourCharge = (float) $lastTrip['labour_cost'];
        } else {
            $avgLabour = Database::fetchColumn(
                'SELECT AVG(t.labour_cost) FROM trips t
                 WHERE t.customer_id = ? AND t.material_id = ? AND t.deleted_at IS NULL
                   AND t.status != ? AND t.labour_cost > 0',
                [(int) $order['customer_id'], (int) $order['material_id'], 'cancelled']
            );
            $labourCharge = $avgLabour ? round((float) $avgLabour, 2) : 0.0;
        }

        $totalTrips = $unit === 'trip'
            ? (float) $order['quantity']
            : (float) ($financials['trip_count'] ?? 0);

        $completedTrips = $unit === 'trip'
            ? $delivered
            : (float) ($financials['trip_count'] ?? 0);

        return [
            'dispatchable' => $dispatchable,
            'message'      => $message,
            'order'        => [
                'id'              => (int) $order['id'],
                'order_no'        => $order['order_no'],
                'status'          => $order['status'],
                'customer_id'     => (int) $order['customer_id'],
                'customer_name'   => $order['customer_name'],
                'material_id'     => (int) $order['material_id'],
                'material_name'   => $order['material_name'],
                'quantity'        => (float) $order['quantity'],
                'unit'            => $unit,
                'rate'            => (float) $order['rate'],
                'trips_remaining' => $remaining,
                'trips_completed' => $delivered,
            ],
            'summary' => [
                'customer'        => $order['customer_name'],
                'material'        => $order['material_name'],
                'site'            => $site,
                'source'          => $source,
                'destination'     => $destination,
                'trip_rate'       => (float) $order['rate'],
                'labour_charge'   => $labourCharge,
                'total_trips'     => $totalTrips,
                'completed_trips' => $completedTrips,
                'remaining_trips' => $remaining,
                'order_status'    => $order['status'],
            ],
            'prefill' => [
                'customer_id'   => (int) $order['customer_id'],
                'material_id'   => (int) $order['material_id'],
                'site'          => $site,
                'source'        => $source,
                'destination'   => $destination,
                'quantity'      => $tripQty,
                'unit'          => $unit,
                'rate'          => (float) $order['rate'],
                'labour_charge' => $labourCharge,
                'order_status'  => $order['status'],
                'remaining'     => $remaining,
                'trip_date'     => date('Y-m-d'),
                'trip_status'   => 'pending',
            ],
        ];
    }

    /** Assert order can accept a new trip; throws on failure */
    public function assertDispatchable(int $orderId): array
    {
        $data = $this->getTripPrefillData($orderId);
        if (!$data['dispatchable']) {
            throw new RuntimeException($data['message'] ?: 'This order cannot accept new trips.');
        }
        return $data;
    }

    /** Billing summary for order show page */
    public function getBillingSummary(int $orderId, array $order): array
    {
        $progress = OperationsService::orderProgress($orderId, $order);

        $tripCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
            [$orderId, 'cancelled']
        );

        $challanCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM delivery_challans dc
             JOIN trips t ON t.id = dc.trip_id
             WHERE t.order_id = ? AND t.deleted_at IS NULL AND t.status != ?',
            [$orderId, 'cancelled']
        );

        $invoices = $this->getOrderInvoices($orderId);
        $invoice = $invoices ? end($invoices) : null;
        $advanceReceived = (float) ($order['amount_received'] ?? 0);

        $invoiceStatus = 'Not Generated';
        $outstanding = 0.0;
        $paymentStatus = '—';

        if ($invoices) {
            $invoiceStatus = count($invoices) === 1
                ? $invoice['invoice_no']
                : count($invoices) . ' invoices (' . $invoice['invoice_no'] . ' latest)';
            $outstanding = round(array_sum(array_map(
                static fn ($inv) => (float) $inv['balance_amount'],
                $invoices
            )), 2);
            $totalInvoiced = array_sum(array_map(static fn ($inv) => (float) $inv['total_amount'], $invoices));
            $paymentStatus = $outstanding <= 0.01
                ? 'Paid'
                : ($outstanding < $totalInvoiced - 0.01 ? 'Partially Paid' : 'Unpaid');
        } else {
            $outstanding = OutstandingService::orderOutstanding($orderId, $order);
        }

        return array_merge($progress, [
            'trip_count'       => $tripCount,
            'challan_count'    => $challanCount,
            'challan_remaining'=> DeliveryWorkflowService::isPickup($order) ? 0 : max(0, $tripCount - $challanCount),
            'invoice'          => $invoice,
            'invoices'         => $invoices,
            'invoice_status'   => $invoiceStatus,
            'advance_received' => $advanceReceived,
            'outstanding'      => $outstanding,
            'payment_status'   => $paymentStatus,
            'can_invoice'      => $this->canGenerateInvoice($orderId, $order),
            'invoice_message'  => $this->invoiceEligibilityMessage($orderId, $order),
            'delivery_status'  => DeliveryWorkflowService::displayStatus($order, [
                'trip_count' => $tripCount,
                'challan_remaining' => max(0, $tripCount - $challanCount),
                'delivered_qty' => $progress['delivered_qty'] ?? 0,
                'invoice' => $invoice,
            ]),
            'order_challans'   => DeliveryWorkflowService::isPickup($order) ? [] : $this->getOrderChallans($orderId),
            'pending_challan_trips' => DeliveryWorkflowService::isPickup($order) ? [] : $this->getPendingChallanTrips($orderId),
            'last_payment_id'  => $invoice ? $this->getLastInvoicePaymentId((int) $invoice['id']) : null,
        ]);
    }

    /** Delivery challans linked to this order */
    public function getOrderChallans(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT dc.id, dc.challan_no, dc.challan_date, t.trip_no, t.id as trip_id
             FROM delivery_challans dc
             JOIN trips t ON t.id = dc.trip_id
             WHERE t.order_id = ? AND t.deleted_at IS NULL AND t.status != ?
             ORDER BY dc.challan_date ASC, dc.id ASC',
            [$orderId, 'cancelled']
        );
    }

    /** Trips awaiting challan generation */
    public function getPendingChallanTrips(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT id, trip_no, trip_date FROM trips
             WHERE order_id = ? AND deleted_at IS NULL AND status != ? AND challan_generated = 0
             ORDER BY trip_date ASC, id ASC',
            [$orderId, 'cancelled']
        );
    }

    private function getLastInvoicePaymentId(int $invoiceId): ?int
    {
        $id = Database::fetchColumn(
            'SELECT id FROM customer_payments WHERE invoice_id = ? AND deleted_at IS NULL ORDER BY payment_date DESC, id DESC LIMIT 1',
            [$invoiceId]
        );
        return $id ? (int) $id : null;
    }

    /**
     * Whether an invoice can be generated now. Partial invoicing: any
     * challaned trip not yet invoiced can be billed, order need not be
     * complete and earlier invoices do not block a new one.
     */
    public function canGenerateInvoice(int $orderId, array $order): bool
    {
        if ($order['status'] === 'cancelled') {
            return false;
        }
        if (DeliveryWorkflowService::isPickup($order)) {
            return DeliveryWorkflowService::hasPickupDetails($order)
                && !$this->getOrderInvoice($orderId);
        }
        return !empty($this->getInvoiceableTrips($orderId));
    }

    /** All invoices for an order, oldest first */
    public function getOrderInvoices(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT * FROM invoices WHERE order_id = ? AND deleted_at IS NULL ORDER BY id ASC',
            [$orderId]
        );
    }

    public function invoiceEligibilityMessage(int $orderId, array $order): string
    {
        if ($order['status'] === 'cancelled') {
            return 'Cancelled orders cannot be invoiced.';
        }
        if (DeliveryWorkflowService::isPickup($order)) {
            if ($this->getOrderInvoice($orderId)) {
                return 'Invoice already generated for this pickup order.';
            }
            return $this->canGenerateInvoice($orderId, $order)
                ? ''
                : 'Save pickup details (date and received by) before generating invoice.';
        }
        if ($this->canGenerateInvoice($orderId, $order)) {
            return '';
        }
        $pendingChallan = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips
             WHERE order_id = ? AND deleted_at IS NULL AND status != ?
             AND (invoice_generated = 0 OR invoice_generated IS NULL)
             AND challan_generated = 0',
            [$orderId, 'cancelled']
        );
        if ($pendingChallan > 0) {
            return 'Generate delivery challan for the trip first, then invoice can be made for it.';
        }
        return $this->getOrderInvoice($orderId)
            ? 'All delivered trips are already invoiced. New trip ke baad agla invoice banega.'
            : 'Invoice ke liye pehle trip aur uska challan banao.';
    }

    /** Get the single invoice for an order, if any */
    public function getOrderInvoice(int $orderId): ?array
    {
        return Database::fetchOne(
            'SELECT * FROM invoices WHERE order_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1',
            [$orderId]
        );
    }

    /** Manually close order (allows early invoicing for company delivery) */
    public function closeOrder(int $orderId): void
    {
        $order = $this->find($orderId);
        if (!$order || $order['status'] === 'cancelled') {
            throw new RuntimeException('Order cannot be closed.');
        }
        if (DeliveryWorkflowService::isPickup($order)) {
            throw new RuntimeException('Customer pickup orders are completed via pickup details, not manual close.');
        }
        $this->update($orderId, ['status' => 'completed']);
    }

    /** Save customer pickup details — enables invoice generation */
    public function savePickupDetails(int $orderId, array $data): void
    {
        $order = $this->find($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if (!DeliveryWorkflowService::isPickup($order)) {
            throw new RuntimeException('This order is not a customer pickup order.');
        }
        if ($order['status'] === 'cancelled') {
            throw new RuntimeException('Cancelled orders cannot be updated.');
        }
        if ($this->getOrderInvoice($orderId)) {
            throw new RuntimeException('Invoice already generated. Pickup details cannot be changed.');
        }

        $pickupDate = trim((string) ($data['pickup_date'] ?? ''));
        $receivedBy = trim((string) ($data['received_by'] ?? ''));
        if ($pickupDate === '' || $receivedBy === '') {
            throw new RuntimeException('Pickup date and received by are required.');
        }

        $this->update($orderId, [
            'pickup_date'       => $pickupDate,
            'pickup_time'       => ($data['pickup_time'] ?? '') ?: null,
            'received_by'       => $receivedBy,
            'pickup_vehicle_no' => trim((string) ($data['pickup_vehicle_no'] ?? '')) ?: null,
            'pickup_remarks'    => trim((string) ($data['pickup_remarks'] ?? '')) ?: null,
            'status'            => 'completed',
            'trips_remaining'   => 0,
            'trips_completed'   => (int) round((float) $order['quantity']),
            'updated_at'        => date('Y-m-d H:i:s'),
        ]);
    }

    /** Trips with challans ready for order invoice */
    public function getInvoiceableTrips(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT t.*, dc.challan_no, dc.challan_date, m.name as material_name
             FROM trips t
             INNER JOIN delivery_challans dc ON dc.trip_id = t.id
             JOIN materials m ON m.id = t.material_id
             WHERE t.order_id = ? AND t.deleted_at IS NULL AND t.status != ?
             AND (t.invoice_generated = 0 OR t.invoice_generated IS NULL)
             ORDER BY t.trip_date ASC, t.id ASC',
            [$orderId, 'cancelled']
        );
    }

    /** Preview invoice totals from order challans — no trip picker required */
    public function getInvoicePreview(int $orderId): array
    {
        $order = $this->find($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }

        $customer = Database::fetchOne(
            'SELECT id, name, gst_number, state FROM customers WHERE id = ? AND deleted_at IS NULL',
            [(int) $order['customer_id']]
        );
        if (!$customer) {
            throw new RuntimeException('Customer not found for this order.');
        }

        $existingInvoice = $this->getOrderInvoice($orderId);
        $billing = $this->getBillingSummary($orderId, $order);

        if (DeliveryWorkflowService::isPickup($order)) {
            $customer = Database::fetchOne(
                'SELECT id, name, gst_number, state FROM customers WHERE id = ? AND deleted_at IS NULL',
                [(int) $order['customer_id']]
            );
            $subtotal = (float) $order['quantity'] * (float) $order['rate'];
            $discount = (float) ($order['discount_amount'] ?? 0);
            $invoiceType = !empty($customer['gst_number']) ? 'tax' : 'non_gst';
            $companyState = strtolower(trim((string) setting('company_state', '')));
            $customerState = strtolower(trim((string) ($customer['state'] ?? '')));
            $isInterState = $invoiceType === 'tax'
                && $companyState !== ''
                && $customerState !== ''
                && $companyState !== $customerState;
            $tax = (new InvoiceModel())->calculateTax(max(0, $subtotal - $discount), $invoiceType, $isInterState);
            $advance = min((float) $order['amount_received'], (float) $tax['total_amount']);
            if (class_exists('PaymentService')) {
                $advanceTotal = PaymentService::orderAdvanceTotal($orderId);
                if ($advanceTotal > 0) {
                    $advance = min($advanceTotal, (float) $tax['total_amount']);
                }
            }

            $materialName = (string) Database::fetchColumn(
                'SELECT name FROM materials WHERE id = ?',
                [(int) $order['material_id']]
            );
            $pickupDesc = ($materialName !== '' ? $materialName : 'Material') . ' — Customer Pickup';

            return [
                'order'            => $order,
                'customer'         => $customer,
                'challans'         => [],
                'items'            => [[
                    'description'   => $pickupDesc,
                    'material_name' => $materialName,
                    'quantity'      => (float) $order['quantity'],
                    'unit'          => $order['unit'],
                    'rate'          => (float) $order['rate'],
                    'amount'        => $subtotal,
                ]],
                'delivered_qty'    => DeliveryWorkflowService::hasPickupDetails($order) ? (float) $order['quantity'] : 0,
                'order_qty'        => (float) $order['quantity'],
                'unit'             => $order['unit'],
                'subtotal'         => $subtotal,
                'discount'         => $discount,
                'invoice_type'     => $invoiceType,
                'cgst_amount'      => $tax['cgst_amount'],
                'sgst_amount'      => $tax['sgst_amount'],
                'igst_amount'      => $tax['igst_amount'],
                'total_amount'     => $tax['total_amount'],
                'advance'          => $advance,
                'outstanding'      => max(0, (float) $tax['total_amount'] - $advance),
                'can_invoice'      => $billing['can_invoice'],
                'invoice_message'  => $billing['invoice_message'],
                'existing_invoice' => $existingInvoice,
                'is_pickup'        => true,
            ];
        }

        $challans = $this->getOrderChallans($orderId);
        $trips = $this->getInvoiceableTrips($orderId);

        $deliveredQty = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(quantity), 0) FROM trips
             WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
            [$orderId, 'cancelled']
        );

        $subtotal = array_sum(array_column($trips, 'amount'));
        $usedDiscount = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(discount),0) FROM invoices WHERE order_id = ? AND deleted_at IS NULL',
            [$orderId]
        );
        $discount = min($subtotal, max(0.0, (float) ($order['discount_amount'] ?? 0) - $usedDiscount));
        $invoiceType = !empty($customer['gst_number']) ? 'tax' : 'non_gst';
        $companyState = strtolower(trim((string) setting('company_state', '')));
        $customerState = strtolower(trim((string) ($customer['state'] ?? '')));
        $isInterState = $invoiceType === 'tax'
            && $companyState !== ''
            && $customerState !== ''
            && $companyState !== $customerState;

        $tax = (new InvoiceModel())->calculateTax(max(0, $subtotal - $discount), $invoiceType, $isInterState);
        $advanceTotal = class_exists('PaymentService')
            ? PaymentService::orderAdvanceTotal($orderId)
            : (float) $order['amount_received'];
        $usedAdvance = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE order_id = ? AND deleted_at IS NULL',
            [$orderId]
        );
        $advance = min(max(0.0, $advanceTotal - $usedAdvance), (float) $tax['total_amount']);
        $outstanding = max(0, (float) $tax['total_amount'] - $advance);

        $items = [];
        foreach ($trips as $trip) {
            $items[] = [
                'trip_no'       => $trip['trip_no'],
                'challan_no'    => $trip['challan_no'] ?? '',
                'material_name' => $trip['material_name'],
                'quantity'      => (float) $trip['quantity'],
                'unit'          => $trip['unit'],
                'rate'          => (float) $trip['rate'],
                'amount'        => (float) $trip['amount'],
                'destination'   => $trip['destination'] ?? '',
            ];
        }

        return [
            'order'          => $order,
            'customer'       => $customer,
            'challans'       => $challans,
            'items'          => $items,
            'delivered_qty'  => $deliveredQty,
            'order_qty'      => (float) $order['quantity'],
            'unit'           => $order['unit'],
            'subtotal'       => $subtotal,
            'discount'       => $discount,
            'invoice_type'   => $invoiceType,
            'cgst_amount'    => $tax['cgst_amount'],
            'sgst_amount'    => $tax['sgst_amount'],
            'igst_amount'    => $tax['igst_amount'],
            'total_amount'   => $tax['total_amount'],
            'advance'        => $advance,
            'outstanding'    => $outstanding,
            'can_invoice'    => $billing['can_invoice'],
            'invoice_message'=> $billing['invoice_message'],
            'existing_invoice' => $existingInvoice,
        ];
    }
}
