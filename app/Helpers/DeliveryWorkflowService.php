<?php
/**
 * Delivery Workflow — company delivery vs customer pickup routing.
 */

declare(strict_types=1);

class DeliveryWorkflowService
{
    public const TYPE_COMPANY = 'company_delivery';
    public const TYPE_PICKUP = 'customer_pickup';

    public static function deliveryType(array $order): string
    {
        $type = (string) ($order['delivery_type'] ?? self::TYPE_COMPANY);

        return $type === self::TYPE_PICKUP ? self::TYPE_PICKUP : self::TYPE_COMPANY;
    }

    public static function isPickup(array $order): bool
    {
        return self::deliveryType($order) === self::TYPE_PICKUP;
    }

    public static function isCompanyDelivery(array $order): bool
    {
        return !self::isPickup($order);
    }

    public static function hasPickupDetails(array $order): bool
    {
        return !empty($order['pickup_date'])
            && trim((string) ($order['received_by'] ?? '')) !== '';
    }

    public static function deliveryTypeLabel(array $order): string
    {
        return self::isPickup($order) ? 'Customer Pickup' : 'Company Delivery';
    }

    /** Human-readable workflow status for order list/detail. */
    public static function displayStatus(array $order, array $billing = []): string
    {
        if (($order['status'] ?? '') === 'cancelled') {
            return 'Cancelled';
        }

        if (!empty($billing['invoice'])) {
            return 'Completed';
        }

        if (self::isPickup($order)) {
            if (self::hasPickupDetails($order)) {
                return 'Picked Up';
            }

            return 'Ready for Pickup';
        }

        $tripCount = (int) ($billing['trip_count'] ?? 0);
        if (($order['status'] ?? '') === 'completed') {
            return 'Completed';
        }
        if ($tripCount === 0) {
            return 'Pending';
        }

        $challanRemaining = (int) ($billing['challan_remaining'] ?? 0);
        if ($challanRemaining > 0) {
            return 'Dispatched';
        }

        $delivered = (float) ($billing['delivered_qty'] ?? 0);
        $ordered = (float) ($order['quantity'] ?? 0);
        if ($delivered < $ordered - 0.001) {
            return 'In Progress';
        }

        return 'Completed';
    }

    public static function pickupTimeline(int $orderId, array $order, array $billing): array
    {
        $invoice = $billing['invoice'] ?? null;
        $canInvoice = !empty($billing['can_invoice']);
        $hasPickup = self::hasPickupDetails($order);
        $outstanding = (float) ($billing['outstanding'] ?? 0);
        $lastPaymentId = $billing['last_payment_id'] ?? null;

        $timeline = [];
        $timeline[] = [
            'step'   => 'Order Created',
            'date'   => format_date($order['order_date']),
            'status' => 'done',
        ];

        $pickupActions = [];
        if (!$hasPickup && ($order['status'] ?? '') === 'running' && can('orders.edit')) {
            $pickupActions[] = [
                'label' => 'Record Pickup',
                'url'   => 'orders/' . $orderId . '/pickup',
                'class' => 'btn btn-sm btn-primary',
            ];
        } elseif ($hasPickup) {
            $pickupActions[] = [
                'label' => 'View Pickup',
                'url'   => 'orders/' . $orderId . '/pickup',
                'class' => 'btn btn-sm btn-outline-secondary',
            ];
        }

        $pickupDate = $hasPickup
            ? format_date($order['pickup_date']) . (!empty($order['pickup_time']) ? ' ' . substr((string) $order['pickup_time'], 0, 5) : '')
            : 'Pending';

        $timeline[] = [
            'step'    => 'Customer Pickup',
            'date'    => $hasPickup ? ($pickupDate . ' · ' . ($order['received_by'] ?? '')) : 'Awaiting pickup details',
            'status'  => $hasPickup ? 'done' : 'pending',
            'actions' => $pickupActions,
        ];

        $invoiceActions = [];
        if ($invoice) {
            $invoiceActions[] = [
                'label' => 'View Invoice',
                'url'   => 'invoices/' . $invoice['id'],
                'class' => 'btn btn-sm btn-outline-success',
            ];
        } elseif ($canInvoice && can('invoices.create')) {
            $invoiceActions[] = [
                'label' => 'Generate Invoice',
                'form'  => '<form method="POST" action="' . e(url('orders/' . $orderId . '/generate-invoice')) . '" class="d-inline" onsubmit="return confirm(\'Generate invoice?\')">'
                    . CSRF::field()
                    . '<button type="submit" class="btn btn-sm btn-success">Generate Invoice</button></form>',
            ];
        }

        $timeline[] = [
            'step'    => 'Invoice',
            'date'    => $invoice ? ($invoice['invoice_no'] ?? 'Generated') : ($canInvoice ? 'Ready to generate' : 'Save pickup details first'),
            'status'  => $invoice ? 'done' : ($canInvoice ? 'info' : 'pending'),
            'actions' => $invoiceActions,
        ];

        $paymentActions = [];
        if ($invoice) {
            if ($outstanding > 0.01 && can('payments.create')) {
                $paymentActions[] = [
                    'label' => 'Collect Payment',
                    'url'   => 'invoices/' . $invoice['id'] . '#collect-payment',
                    'class' => 'btn btn-sm btn-accent',
                ];
            }
            if ($lastPaymentId) {
                $paymentActions[] = [
                    'label' => 'View Receipt',
                    'url'   => 'payments/' . $lastPaymentId,
                    'class' => 'btn btn-sm btn-outline-secondary',
                ];
            }
        }

        $payStatus = $billing['payment_status'] ?? '—';
        $timeline[] = [
            'step'    => 'Payment',
            'date'    => format_money((float) ($billing['advance_received'] ?? 0)) . ' advance · ' . $payStatus,
            'status'  => $payStatus === 'Paid' ? 'done' : 'pending',
            'actions' => $paymentActions,
        ];

        return $timeline;
    }

    /** Report date filters — same presets as accounting. */
    public static function resolveReportFilters(array $get): array
    {
        $filters = AccountingService::resolveFilters($get);

        return array_merge($filters, [
            'delivery_type' => (string) ($get['delivery_type'] ?? ''),
        ]);
    }

    public static function dashboardStats(): array
    {
        $empty = [
            'company_delivery_orders' => 0,
            'customer_pickup_orders'  => 0,
            'pending_pickups'         => 0,
            'completed_pickups'       => 0,
            'today_pickups'           => 0,
        ];

        if (!SchemaCompat::hasDeliveryTypeColumn()) {
            return $empty;
        }

        $today = date('Y-m-d');

        try {
            return [
                'company_delivery_orders' => (int) Database::fetchColumn(
                    "SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND delivery_type = 'company_delivery' AND status = 'running'"
                ),
                'customer_pickup_orders' => (int) Database::fetchColumn(
                    "SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND delivery_type = 'customer_pickup' AND status = 'running'"
                ),
                'pending_pickups' => (int) Database::fetchColumn(
                    "SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND delivery_type = 'customer_pickup'
                     AND status = 'running' AND (pickup_date IS NULL OR received_by IS NULL OR received_by = '')"
                ),
                'completed_pickups' => (int) Database::fetchColumn(
                    "SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND delivery_type = 'customer_pickup'
                     AND pickup_date IS NOT NULL AND received_by IS NOT NULL AND received_by != ''"
                ),
                'today_pickups' => (int) Database::fetchColumn(
                    "SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND delivery_type = 'customer_pickup' AND pickup_date = ?",
                    [$today]
                ),
            ];
        } catch (Throwable $e) {
            if (SchemaCompat::isMissingColumnError($e)) {
                return $empty;
            }
            throw $e;
        }
    }

    public static function ordersForReport(string $from, string $to, string $deliveryType, string $pickupFilter = '', string $dateField = 'order_date'): array
    {
        $allowedDateFields = ['order_date', 'pickup_date'];
        if (!in_array($dateField, $allowedDateFields, true)) {
            $dateField = 'order_date';
        }

        $sql = 'SELECT o.*, c.name as customer_name, c.mobile as customer_mobile, m.name as material_name
                FROM orders o
                JOIN customers c ON c.id = o.customer_id
                JOIN materials m ON m.id = o.material_id
                WHERE o.deleted_at IS NULL';
        $params = [];

        if ($dateField === 'pickup_date') {
            $sql .= ' AND o.pickup_date IS NOT NULL AND o.pickup_date BETWEEN ? AND ?';
        } else {
            $sql .= ' AND o.order_date BETWEEN ? AND ?';
        }
        $params[] = $from;
        $params[] = $to;

        if ($deliveryType !== '') {
            $sql .= ' AND o.delivery_type = ?';
            $params[] = $deliveryType;
        }

        if ($pickupFilter === 'pending') {
            $sql .= " AND o.delivery_type = 'customer_pickup' AND o.status = 'running'
                      AND (o.pickup_date IS NULL OR o.received_by IS NULL OR o.received_by = '')";
        } elseif ($pickupFilter === 'completed') {
            $sql .= " AND o.delivery_type = 'customer_pickup'
                      AND o.pickup_date IS NOT NULL AND o.received_by IS NOT NULL AND o.received_by != ''";
        } elseif ($pickupFilter === 'register') {
            $sql .= " AND o.delivery_type = 'customer_pickup'";
        }

        $sql .= ' ORDER BY o.order_date DESC, o.id DESC';

        return Database::fetchAll($sql, $params);
    }

    /** Simplified list status for delivery reports. */
    public static function reportStatus(array $order): string
    {
        if (($order['status'] ?? '') === 'cancelled') {
            return 'Cancelled';
        }

        if (self::isPickup($order)) {
            return self::hasPickupDetails($order) ? 'Picked Up' : 'Ready for Pickup';
        }

        if (($order['status'] ?? '') === 'completed') {
            return 'Completed';
        }

        $tripCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
            [(int) $order['id'], 'cancelled']
        );

        return $tripCount === 0 ? 'Pending' : 'In Progress';
    }
}
