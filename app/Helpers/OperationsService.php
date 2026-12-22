<?php
/**
 * Operations Service — business intelligence from orders, trips, fleet & materials.
 * Accounting numbers are derived from operational data, never the other way around.
 */

declare(strict_types=1);

class OperationsService
{
    /** Full operations dashboard payload */
    public static function dashboard(): array
    {
        $today = date('Y-m-d');

        $stats = [
            'today_trips'              => self::todayTripCount($today),
            'today_revenue'            => self::todayRevenue($today),
            'today_expenses'           => self::todayExpenses($today),
            'today_profit'             => self::todayProfit($today),
            'pending_orders'           => self::pendingOrderCount(),
            'pending_deliveries'       => self::pendingDeliveryQty(),
            'waiting_customers'        => self::waitingCustomerCount(),
            'idle_vehicles'            => self::idleVehicleCount($today),
            'free_drivers'             => self::freeDriverCount($today),
            'active_sites'             => self::activeSiteCount($today),
            'pending_challans'         => self::pendingChallanCount(),
            'delayed_trips'            => self::delayedTripCount(),
            'outstanding_amount'       => OutstandingService::customerOutstandingTotal(),
            'today_diesel_litres'      => self::todayDieselLitres($today),
            'month_profit'             => self::monthProfit(),
            'today_invoice_revenue'    => self::todayInvoiceRevenue($today),
            'today_advance_received'   => self::todayAdvanceReceived($today),
            'today_invoice_payments'   => self::todayInvoicePayments($today),
            'today_payments_received'  => self::todayPaymentsReceived($today),
            'invoice_outstanding'      => OutstandingService::invoiceOutstandingTotal(),
            'customer_balance'         => OutstandingService::customerOutstandingTotal(),
            'cash_balance'             => self::cashBalance(),
            'bank_balance'             => self::bankBalance(),
        ];

        $stats = array_merge($stats, DeliveryWorkflowService::dashboardStats());

        return [
            'stats'            => $stats,
            'fleet'            => FleetService::fleetSummary(),
            'todayTrips'       => self::todayTripsList($today),
            'pendingOrders'    => self::pendingOrdersList(),
            'waitingCustomers' => self::waitingCustomersList(),
            'activeSites'      => self::activeSitesList($today),
            'lowMaterials'     => Inventory::isEnabled() ? self::lowMaterialsList() : [],
            'delayedTrips'     => self::delayedTripsList(),
        ];
    }

    /** Customer operational profile */
    public static function customerProfile(int $customerId): array
    {
        $tripStats = Database::fetchOne(
            'SELECT COUNT(*) as total_trips,
                    SUM(CASE WHEN t.trip_date = CURDATE() AND t.deleted_at IS NULL THEN 1 ELSE 0 END) as today_trips,
                    COALESCE(SUM(t.amount), 0) as total_revenue,
                    COALESCE(SUM(t.net_profit), 0) as total_profit
             FROM trips t
             WHERE t.customer_id = ? AND t.deleted_at IS NULL AND t.status != ?',
            [$customerId, 'cancelled']
        );

        $activeTrips = Database::fetchAll(
            'SELECT t.id, t.trip_no, t.trip_date, t.destination, t.quantity, t.unit, t.amount, m.name as material_name
             FROM trips t JOIN materials m ON m.id = t.material_id
             WHERE t.customer_id = ? AND t.deleted_at IS NULL AND t.trip_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
             ORDER BY t.trip_date DESC LIMIT 10',
            [$customerId]
        );

        $pendingChallans = Database::fetchAll(
            'SELECT t.id, t.trip_no, t.trip_date, t.destination, m.name as material_name
             FROM trips t JOIN materials m ON m.id = t.material_id
             WHERE t.customer_id = ? AND t.deleted_at IS NULL AND t.challan_generated = 0 AND t.status != ?
             ORDER BY t.trip_date DESC LIMIT 10',
            [$customerId, 'cancelled']
        );

        $invoices = Database::fetchAll(
            'SELECT id, invoice_no, invoice_date, total_amount, balance_amount
             FROM invoices WHERE customer_id = ? AND deleted_at IS NULL
             ORDER BY invoice_date DESC LIMIT 10',
            [$customerId]
        );

        $runningOrders = (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status = 'running' AND deleted_at IS NULL",
            [$customerId]
        );

        $completedTrips = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE customer_id = ? AND deleted_at IS NULL AND status != ?',
            [$customerId, 'cancelled']
        );

        $paymentTotal = CustomerAccountingReconciliationService::sumActivePayments($customerId);

        return [
            'trip_stats'       => $tripStats,
            'active_trips'     => $activeTrips,
            'pending_challans' => $pendingChallans,
            'invoices'         => $invoices,
            'running_orders'   => $runningOrders,
            'completed_trips'  => $completedTrips,
            'payment_total'    => $paymentTotal,
        ];
    }

    /** Order execution progress & financials from trips */
    public static function orderProgress(int $orderId, array $order): array
    {
        if (DeliveryWorkflowService::isPickup($order)) {
            $orderQty = (float) $order['quantity'];
            $hasPickup = DeliveryWorkflowService::hasPickupDetails($order);

            return [
                'delivered_qty'     => $hasPickup ? $orderQty : 0,
                'remaining_qty'     => $hasPickup ? 0 : $orderQty,
                'progress_pct'      => $hasPickup ? 100 : 0,
                'financials'        => [
                    'trip_count' => 0,
                    'trip_revenue' => 0,
                    'trip_expenses' => 0,
                    'trip_profit' => 0,
                ],
                'pending_challans'  => 0,
                'pending_invoices'  => Database::fetchOne(
                    'SELECT id FROM invoices WHERE order_id = ? AND deleted_at IS NULL LIMIT 1',
                    [$orderId]
                ) ? 0 : 1,
                'sites'             => [],
            ];
        }

        $deliveredQty = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(quantity), 0) FROM trips WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
            [$orderId, 'cancelled']
        );

        $orderQty = (float) $order['quantity'];
        $remaining = max(0, $orderQty - $deliveredQty);
        $progressPct = $orderQty > 0 ? min(100, round(($deliveredQty / $orderQty) * 100, 1)) : 0;

        $financials = Database::fetchOne(
            'SELECT COUNT(*) as trip_count,
                    COALESCE(SUM(amount), 0) as trip_revenue,
                    COALESCE(SUM(total_expense), 0) as trip_expenses,
                    COALESCE(SUM(net_profit), 0) as trip_profit,
                    COALESCE(SUM(diesel_amount), 0) as diesel_cost,
                    COALESCE(SUM(labour_cost), 0) as labour_cost,
                    COALESCE(SUM(driver_payment), 0) as driver_cost
             FROM trips WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
            [$orderId, 'cancelled']
        );

        $pendingChallans = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE order_id = ? AND deleted_at IS NULL AND challan_generated = 0 AND status != ?',
            [$orderId, 'cancelled']
        );

        $orderInvoice = Database::fetchOne(
            'SELECT id FROM invoices WHERE order_id = ? AND deleted_at IS NULL LIMIT 1',
            [$orderId]
        );
        $pendingInvoices = $orderInvoice ? 0 : 1;

        $sites = Database::fetchAll(
            'SELECT DISTINCT destination FROM trips
             WHERE order_id = ? AND deleted_at IS NULL AND destination IS NOT NULL AND destination != ""
             ORDER BY destination',
            [$orderId]
        );

        return [
            'delivered_qty'     => $deliveredQty,
            'remaining_qty'     => $remaining,
            'progress_pct'      => $progressPct,
            'financials'        => $financials,
            'pending_challans'  => $pendingChallans,
            'pending_invoices'  => $pendingInvoices,
            'sites'             => array_column($sites, 'destination'),
        ];
    }

    /** Order billing workflow timeline with actionable steps */
    public static function orderBillingTimeline(int $orderId, array $order, array $billing): array
    {
        if (DeliveryWorkflowService::isPickup($order)) {
            return DeliveryWorkflowService::pickupTimeline($orderId, $order, $billing);
        }

        $tripCount = (int) ($billing['trip_count'] ?? 0);
        $challanCount = (int) ($billing['challan_count'] ?? 0);
        $challanRemaining = (int) ($billing['challan_remaining'] ?? max(0, $tripCount - $challanCount));
        $invoice = $billing['invoice'] ?? null;
        $pendingTrips = $billing['pending_challan_trips'] ?? [];
        $canInvoice = !empty($billing['can_invoice']);
        $lastPaymentId = $billing['last_payment_id'] ?? null;
        $outstanding = (float) ($billing['outstanding'] ?? 0);

        $timeline = [];
        $timeline[] = [
            'step'   => 'Order Created',
            'date'   => format_date($order['order_date']),
            'status' => 'done',
        ];

        $dispatched = $tripCount > 0;
        $timeline[] = [
            'step'   => 'Trips Dispatched',
            'date'   => $dispatched ? $tripCount . ' trip(s)' : 'Pending',
            'status' => $dispatched ? 'done' : 'pending',
            'actions' => $dispatched ? [[
                'label' => 'View Trips',
                'url'   => 'orders/' . $orderId . '#tab-trips',
                'class' => 'btn btn-sm btn-outline-secondary',
            ]] : [],
        ];

        $challanActions = [];
        if ($challanCount > 0) {
            $challanActions[] = [
                'label' => 'View Challans',
                'url'   => 'challans?order_id=' . $orderId,
                'class' => 'btn btn-sm btn-outline-primary',
            ];
        }
        if ($challanRemaining > 0 && !empty($pendingTrips)) {
            $challanActions[] = [
                'label' => 'Generate Remaining',
                'url'   => 'challans/preview/' . $pendingTrips[0]['id'],
                'class' => 'btn btn-sm btn-primary',
            ];
        }
        $timeline[] = [
            'step'   => 'Delivery Challans',
            'date'   => 'Generated: ' . $challanCount . ' · Remaining: ' . $challanRemaining,
            'status' => ($tripCount > 0 && $challanRemaining === 0) ? 'done' : ($challanCount > 0 ? 'info' : 'pending'),
            'actions' => $challanActions,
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
                'form'  => '<form method="POST" action="' . e(url('orders/' . $orderId . '/generate-invoice')) . '" class="d-inline" onsubmit="return confirm(\'Generate final invoice?\')">'
                    . CSRF::field()
                    . '<button type="submit" class="btn btn-sm btn-success">Generate Invoice</button></form>',
            ];
        }
        $timeline[] = [
            'step'   => 'Invoice',
            'date'   => $invoice ? ($invoice['invoice_no'] ?? 'Generated') : ($canInvoice ? 'Ready to generate' : 'Not Generated'),
            'status' => $invoice ? 'done' : ($canInvoice ? 'info' : 'pending'),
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
        $advance = format_money((float) ($billing['advance_received'] ?? 0));
        $outStr = format_money($outstanding);
        $timeline[] = [
            'step'   => 'Payment',
            'date'   => "Advance {$advance} · Outstanding {$outStr} · {$payStatus}",
            'status' => $payStatus === 'Paid' ? 'done' : ($payStatus === 'Partially Paid' ? 'info' : 'pending'),
            'actions' => $paymentActions,
        ];

        return $timeline;
    }

    /** Trip execution timeline & linked documents */
    public static function tripContext(int $tripId, array $trip): array
    {
        $challan = Database::fetchOne(
            'SELECT id, challan_no, challan_date FROM delivery_challans WHERE trip_id = ? ORDER BY id DESC LIMIT 1',
            [$tripId]
        );

        if ($challan && empty($trip['challan_generated'])) {
            Database::update('trips', ['challan_generated' => 1], 'id = ?', [$tripId]);
            $trip['challan_generated'] = 1;
        }

        $dieselPurchases = Database::fetchAll(
            'SELECT id, purchase_date, litres, amount, pump_name
             FROM diesel_purchases WHERE trip_id = ? AND deleted_at IS NULL',
            [$tripId]
        );

        $timeline = [];
        if (!empty($trip['order_id'])) {
            $timeline[] = [
                'step'   => 'Order Placed',
                'date'   => $trip['order_no'] ?? '',
                'status' => 'done',
                'link'   => 'orders/' . $trip['order_id'],
            ];
        }
        $timeline[] = [
            'step'   => 'Trip Dispatched',
            'date'   => format_date($trip['trip_date']),
            'status' => 'done',
            'link'   => null,
        ];
        $timeline[] = [
            'step'   => 'Delivery Challan',
            'date'   => $challan ? $challan['challan_no'] : 'Pending',
            'status' => $challan ? 'done' : 'pending',
            'link'   => $challan ? 'challans/' . $challan['id'] : 'challans/preview/' . $tripId,
        ];

        return [
            'challan'         => $challan,
            'invoice'         => null,
            'diesel_purchases'=> $dieselPurchases,
            'timeline'        => $timeline,
        ];
    }

    // ─── Private query helpers ─────────────────────────────────────

    private static function todayTripCount(string $date): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
            [$date, 'cancelled']
        );
    }

    private static function todayRevenue(string $date): float
    {
        return (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
            [$date, 'cancelled']
        );
    }

    private static function todayExpenses(string $date): float
    {
        return (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(total_expense), 0) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
            [$date, 'cancelled']
        );
    }

    private static function todayProfit(string $date): float
    {
        return (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(net_profit), 0) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
            [$date, 'cancelled']
        );
    }

    private static function pendingOrderCount(): int
    {
        return (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM orders WHERE status = 'running' AND deleted_at IS NULL"
        );
    }

    private static function pendingDeliveryQty(): float
    {
        return (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(trips_remaining), 0) FROM orders WHERE status = 'running' AND deleted_at IS NULL"
        );
    }

    private static function waitingCustomerCount(): int
    {
        return (int) Database::fetchColumn(
            "SELECT COUNT(DISTINCT customer_id) FROM orders WHERE status = 'running' AND trips_remaining > 0 AND deleted_at IS NULL"
        );
    }

    private static function idleVehicleCount(string $date): int
    {
        return FleetService::fleetSummary()['idle_vehicles'];
    }

    private static function freeDriverCount(string $date): int
    {
        $total = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM drivers WHERE deleted_at IS NULL AND is_active = 1'
        );
        $busy = (int) Database::fetchColumn(
            'SELECT COUNT(DISTINCT driver_id) FROM trips
             WHERE trip_date = ? AND driver_id IS NOT NULL AND deleted_at IS NULL AND status != ?',
            [$date, 'cancelled']
        );
        return max(0, $total - $busy);
    }

    private static function activeSiteCount(string $date): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(DISTINCT destination) FROM trips
             WHERE trip_date = ? AND destination IS NOT NULL AND destination != "" AND deleted_at IS NULL AND status != ?',
            [$date, 'cancelled']
        );
    }

    private static function pendingChallanCount(): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE deleted_at IS NULL AND challan_generated = 0 AND status != ? AND trip_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)',
            ['cancelled']
        );
    }

    /** Trips dispatched but challan/doc pending beyond 2 days */
    private static function delayedTripCount(): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips
             WHERE deleted_at IS NULL AND status != ? AND challan_generated = 0
             AND trip_date <= DATE_SUB(CURDATE(), INTERVAL 2 DAY)',
            ['cancelled']
        );
    }

    private static function delayedTripsList(): array
    {
        return Database::fetchAll(
            'SELECT t.id, t.trip_no, t.trip_date, t.destination, c.name as customer_name, m.name as material_name
             FROM trips t
             JOIN customers c ON c.id = t.customer_id
             JOIN materials m ON m.id = t.material_id
             WHERE t.deleted_at IS NULL AND t.status != ? AND t.challan_generated = 0
             AND t.trip_date <= DATE_SUB(CURDATE(), INTERVAL 2 DAY)
             ORDER BY t.trip_date ASC LIMIT 8',
            ['cancelled']
        );
    }

    private static function customerOutstanding(): float
    {
        return OutstandingService::customerOutstandingTotal();
    }

    private static function todayDieselLitres(string $date): float
    {
        return (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(diesel_litres), 0) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
            [$date, 'cancelled']
        );
    }

    private static function monthProfit(): float
    {
        return (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(net_profit), 0) FROM trips WHERE trip_date >= ? AND deleted_at IS NULL AND status != ?',
            [date('Y-m-01'), 'cancelled']
        );
    }

    private static function todayInvoiceRevenue(string $date): float
    {
        return (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(total_amount), 0) FROM invoices
             WHERE deleted_at IS NULL AND invoice_date = ?',
            [$date]
        );
    }

    private static function todayPaymentsReceived(string $date): float
    {
        return SchemaCompat::sumActivePaymentsForDate($date);
    }

    private static function todayAdvanceReceived(string $date): float
    {
        return SchemaCompat::sumPaymentsByTypeForDate('advance', $date);
    }

    private static function todayInvoicePayments(string $date): float
    {
        return SchemaCompat::sumPaymentsByTypeForDate('invoice', $date);
    }

    private static function cashBalance(): float
    {
        return BalanceService::cashBalance();
    }

    private static function bankBalance(): float
    {
        return BalanceService::bankBalance();
    }

    private static function invoiceOutstanding(): float
    {
        return OutstandingService::invoiceOutstandingTotal();
    }

    private static function todayTripsList(string $date): array
    {
        return Database::fetchAll(
            'SELECT t.*, c.name as customer_name, m.name as material_name, o.order_no,
                    d.name as driver_name, COALESCE(v.vehicle_number, t.tractor_number) as tractor_number,
                    t.challan_generated, t.invoice_generated
             FROM trips t
             JOIN customers c ON c.id = t.customer_id
             JOIN materials m ON m.id = t.material_id
             LEFT JOIN orders o ON o.id = t.order_id
             LEFT JOIN drivers d ON d.id = t.driver_id
             LEFT JOIN vehicles v ON v.id = t.vehicle_id
             WHERE t.trip_date = ? AND t.deleted_at IS NULL AND t.status != ?
             ORDER BY t.created_at DESC',
            [$date, 'cancelled']
        );
    }

    private static function pendingOrdersList(): array
    {
        return Database::fetchAll(
            "SELECT o.*, c.name as customer_name, m.name as material_name
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             JOIN materials m ON m.id = o.material_id
             WHERE o.status = 'running' AND o.deleted_at IS NULL
             ORDER BY o.order_date ASC, o.trips_remaining DESC
             LIMIT 10"
        );
    }

    private static function waitingCustomersList(): array
    {
        return Database::fetchAll(
            "SELECT c.id, c.name, c.mobile, COUNT(o.id) as pending_orders,
                    SUM(o.trips_remaining) as qty_pending,
                    SUM(o.balance_amount) as balance_due
             FROM customers c
             JOIN orders o ON o.customer_id = c.id
             WHERE o.status = 'running' AND o.trips_remaining > 0 AND o.deleted_at IS NULL
             GROUP BY c.id
             ORDER BY qty_pending DESC
             LIMIT 8"
        );
    }

    private static function activeSitesList(string $date): array
    {
        return Database::fetchAll(
            'SELECT destination, COUNT(*) as trips, SUM(quantity) as qty, SUM(amount) as revenue
             FROM trips
             WHERE trip_date = ? AND destination IS NOT NULL AND destination != "" AND deleted_at IS NULL
             GROUP BY destination ORDER BY trips DESC LIMIT 8',
            [$date]
        );
    }

    private static function lowMaterialsList(): array
    {
        return Database::fetchAll(
            'SELECT name, unit, current_stock, opening_stock FROM materials
             WHERE deleted_at IS NULL AND is_active = 1 AND current_stock <= opening_stock * 0.2
             ORDER BY current_stock ASC LIMIT 6'
        );
    }
}
