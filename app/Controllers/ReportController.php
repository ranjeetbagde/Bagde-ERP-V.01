<?php
/**
 * Report Controller
 */

declare(strict_types=1);

class ReportController extends Controller
{
    /** Reports dashboard */
    public function index(): void
    {
        $this->view('reports/index', ['pageTitle' => 'Reports']);
    }

    /** Daily report */
    public function daily(): void
    {
        $date = $this->query('date') ?: date('Y-m-d');

        $trips = Database::fetchAll(
            'SELECT t.*, c.name as customer_name, m.name as material_name
             FROM trips t JOIN customers c ON c.id = t.customer_id JOIN materials m ON m.id = t.material_id
             WHERE t.deleted_at IS NULL AND t.status != ? AND t.trip_date = ? ORDER BY t.id',
            ['cancelled', $date]
        );

        $summary = [
            'trips'             => count($trips),
            'trip_revenue'      => array_sum(array_column($trips, 'amount')),
            'expense'           => array_sum(array_column($trips, 'total_expense')),
            'profit'            => array_sum(array_column($trips, 'net_profit')),
            'invoice_revenue'   => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE deleted_at IS NULL AND invoice_date = ?',
                [$date]
            ),
            'payments_received' => SchemaCompat::sumActivePaymentsForDate($date),
            'outstanding'       => OutstandingService::invoiceOutstandingTotal(),
            'expenses'          => TripProfitService::unlinkedExpenseTotal($date, $date),
        ];

        $this->view('reports/daily', [
            'pageTitle' => 'Daily Report',
            'date'      => $date,
            'trips'     => $trips,
            'summary'   => $summary,
        ]);
    }

    /** Weekly report */
    public function weekly(): void
    {
        $weekStart = $this->query('week_start') ?: date('Y-m-d', strtotime('monday this week'));
        $weekEnd = $this->query('week_end') ?: date('Y-m-d', strtotime('sunday this week'));

        $dailyData = Database::fetchAll(
            'SELECT trip_date, COUNT(*) as trips, SUM(amount) as income, SUM(total_expense) as expense, SUM(net_profit) as profit
             FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?
             GROUP BY trip_date ORDER BY trip_date',
            ['cancelled', $weekStart, $weekEnd]
        );

        $summary = [
            'trips'           => (int) Database::fetchColumn('SELECT COUNT(*) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $weekStart, $weekEnd]),
            'trip_revenue'    => (float) Database::fetchColumn('SELECT COALESCE(SUM(amount), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $weekStart, $weekEnd]),
            'expense'         => (float) Database::fetchColumn('SELECT COALESCE(SUM(total_expense), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $weekStart, $weekEnd]),
            'profit'          => (float) Database::fetchColumn('SELECT COALESCE(SUM(net_profit), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $weekStart, $weekEnd]),
            'invoice_revenue' => (float) Database::fetchColumn('SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE deleted_at IS NULL AND invoice_date BETWEEN ? AND ?', [$weekStart, $weekEnd]),
            'payments_received' => SchemaCompat::sumActivePaymentsForRange($weekStart, $weekEnd),
        ];

        $this->view('reports/weekly', [
            'pageTitle' => 'Weekly Report',
            'weekStart' => $weekStart,
            'weekEnd'   => $weekEnd,
            'dailyData' => $dailyData,
            'summary'   => $summary,
        ]);
    }

    /** Monthly report */
    public function monthly(): void
    {
        $month = $this->query('month') ?: date('Y-m');
        $monthStart = $month . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));

        $dailyData = Database::fetchAll(
            'SELECT trip_date, COUNT(*) as trips, SUM(amount) as income, SUM(net_profit) as profit
             FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?
             GROUP BY trip_date ORDER BY trip_date',
            ['cancelled', $monthStart, $monthEnd]
        );

        $topCustomers = Database::fetchAll(
            'SELECT c.name, COUNT(t.id) as trips, SUM(t.amount) as total
             FROM trips t JOIN customers c ON c.id = t.customer_id
             WHERE t.deleted_at IS NULL AND t.status != ? AND t.trip_date BETWEEN ? AND ?
             GROUP BY t.customer_id ORDER BY total DESC LIMIT 10',
            ['cancelled', $monthStart, $monthEnd]
        );

        $summary = [
            'trips'             => (int) Database::fetchColumn('SELECT COUNT(*) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $monthStart, $monthEnd]),
            'trip_revenue'      => (float) Database::fetchColumn('SELECT COALESCE(SUM(amount), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $monthStart, $monthEnd]),
            'profit'            => (float) Database::fetchColumn('SELECT COALESCE(SUM(net_profit), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $monthStart, $monthEnd]),
            'invoice_revenue'   => (float) Database::fetchColumn('SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE deleted_at IS NULL AND invoice_date BETWEEN ? AND ?', [$monthStart, $monthEnd]),
            'payments_received' => SchemaCompat::sumActivePaymentsForRange($monthStart, $monthEnd),
            'outstanding'       => OutstandingService::invoiceOutstandingTotal(),
            'orders'            => (int) Database::fetchColumn('SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND order_date BETWEEN ? AND ?', [$monthStart, $monthEnd]),
        ];

        $this->view('reports/monthly', [
            'pageTitle'    => 'Monthly Report',
            'month'        => $month,
            'monthStart'   => $monthStart,
            'monthEnd'     => $monthEnd,
            'dailyData'    => $dailyData,
            'topCustomers' => $topCustomers,
            'summary'      => $summary,
        ]);
    }

    /** Customer-wise report */
    public function customer(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');

        $customers = Database::fetchAll(
            'SELECT c.id, c.name, c.customer_code, c.current_balance,
                    COUNT(t.id) as trip_count, COALESCE(SUM(t.amount), 0) as total_amount,
                    COALESCE(SUM(t.net_profit), 0) as total_profit
             FROM customers c
             LEFT JOIN trips t ON t.customer_id = c.id AND t.deleted_at IS NULL AND t.status != ? AND t.trip_date BETWEEN ? AND ?
             WHERE c.deleted_at IS NULL
             GROUP BY c.id ORDER BY total_amount DESC',
            ['cancelled', $from, $to]
        );

        $this->view('reports/customer', [
            'pageTitle' => 'Customer Report',
            'customers' => $customers,
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    /** Trip report */
    public function trip(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');
        $customerId = (int) ($this->query('customer_id') ?: 0);

        $sql = 'SELECT t.*, c.name as customer_name, m.name as material_name, d.name as driver_name
                FROM trips t
                JOIN customers c ON c.id = t.customer_id
                JOIN materials m ON m.id = t.material_id
                LEFT JOIN drivers d ON d.id = t.driver_id
                WHERE t.deleted_at IS NULL AND t.trip_date BETWEEN ? AND ?';
        $params = [$from, $to];

        if ($customerId) {
            $sql .= ' AND t.customer_id = ?';
            $params[] = $customerId;
        }

        $sql .= ' ORDER BY t.trip_date DESC, t.id DESC';
        $trips = Database::fetchAll($sql, $params);

        $customers = Database::fetchAll('SELECT id, name FROM customers WHERE deleted_at IS NULL ORDER BY name');

        $this->view('reports/trip', [
            'pageTitle'  => 'Trip Report',
            'trips'      => $trips,
            'customers'  => $customers,
            'customerId' => $customerId,
            'from'       => $from,
            'to'         => $to,
        ]);
    }

    /** Labour report */
    public function labour(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');
        $status = $this->query('status', 'all');

        $sql = 'SELECT l.id, l.name, l.mobile, l.current_balance, l.is_active,
                    COALESCE(SUM(tl.amount), 0) as trip_earnings,
                    (SELECT COALESCE(SUM(net_payable), 0) FROM labour_payments lp
                     WHERE lp.labour_id = l.id AND lp.deleted_at IS NULL AND lp.payment_date BETWEEN ? AND ?) as paid
             FROM labours l
             LEFT JOIN trip_labours tl ON tl.labour_id = l.id
             LEFT JOIN trips t ON t.id = tl.trip_id AND t.deleted_at IS NULL AND t.status != ? AND t.trip_date BETWEEN ? AND ?
             WHERE l.deleted_at IS NULL';
        $params = [$from, $to, 'cancelled', $from, $to];

        if ($status === 'active') {
            $sql .= ' AND l.is_active = 1';
        } elseif ($status === 'inactive') {
            $sql .= ' AND l.is_active = 0';
        }

        $sql .= ' GROUP BY l.id ORDER BY l.is_active DESC, trip_earnings DESC';

        $labours = Database::fetchAll($sql, $params);

        $this->view('reports/labour', [
            'pageTitle' => 'Labour Report',
            'labours'   => $labours,
            'from'      => $from,
            'to'        => $to,
            'status'    => $status,
        ]);
    }

    /** Driver report */
    public function driver(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');

        $drivers = Database::fetchAll(
            'SELECT d.id, d.name, d.mobile, d.current_balance,
                    COUNT(t.id) as trip_count,
                    COALESCE(SUM(t.driver_payment), 0) as trip_payments,
                    (SELECT COALESCE(SUM(amount), 0) FROM driver_payments dp
                     WHERE dp.driver_id = d.id AND dp.deleted_at IS NULL AND dp.payment_date BETWEEN ? AND ?) as paid
             FROM drivers d
             LEFT JOIN trips t ON t.driver_id = d.id AND t.deleted_at IS NULL AND t.status != ? AND t.trip_date BETWEEN ? AND ?
             WHERE d.deleted_at IS NULL
             GROUP BY d.id ORDER BY trip_payments DESC',
            [$from, $to, 'cancelled', $from, $to]
        );

        $this->view('reports/driver', [
            'pageTitle' => 'Driver Report',
            'drivers'   => $drivers,
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    /** Vehicle / fleet report */
    public function vehicle(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');

        $vehicles = FleetService::vehicleReport($from, $to);

        $this->view('reports/vehicle', [
            'pageTitle' => 'Vehicle Report',
            'vehicles'  => $vehicles,
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    /** Expense report */
    public function expense(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');

        $byCategory = Database::fetchAll(
            'SELECT ec.name as category, COUNT(e.id) as count, SUM(e.amount) as total
             FROM expenses e JOIN expense_categories ec ON ec.id = e.category_id
             WHERE e.deleted_at IS NULL AND e.expense_date BETWEEN ? AND ?
             GROUP BY e.category_id ORDER BY total DESC',
            [$from, $to]
        );

        $expenses = Database::fetchAll(
            'SELECT e.*, ec.name as category_name FROM expenses e
             JOIN expense_categories ec ON ec.id = e.category_id
             WHERE e.deleted_at IS NULL AND e.expense_date BETWEEN ? AND ?
             ORDER BY e.expense_date DESC',
            [$from, $to]
        );

        $this->view('reports/expense', [
            'pageTitle'  => 'Expense Report',
            'byCategory' => $byCategory,
            'expenses'   => $expenses,
            'from'       => $from,
            'to'         => $to,
        ]);
    }

    /** Diesel report */
    public function diesel(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');

        $purchases = Database::fetchAll(
            'SELECT purchase_date, SUM(litres) as litres, SUM(amount) as amount
             FROM diesel_purchases WHERE deleted_at IS NULL AND purchase_date BETWEEN ? AND ?
             GROUP BY purchase_date ORDER BY purchase_date',
            [$from, $to]
        );

        $tripUsage = Database::fetchAll(
            'SELECT trip_date, SUM(diesel_litres) as litres, SUM(diesel_amount) as amount
             FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?
             GROUP BY trip_date ORDER BY trip_date',
            ['cancelled', $from, $to]
        );

        $summary = [
            'purchase_litres' => (float) Database::fetchColumn('SELECT COALESCE(SUM(litres), 0) FROM diesel_purchases WHERE deleted_at IS NULL AND purchase_date BETWEEN ? AND ?', [$from, $to]),
            'purchase_amount' => (float) Database::fetchColumn('SELECT COALESCE(SUM(amount), 0) FROM diesel_purchases WHERE deleted_at IS NULL AND purchase_date BETWEEN ? AND ?', [$from, $to]),
            'trip_litres'     => (float) Database::fetchColumn('SELECT COALESCE(SUM(diesel_litres), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $from, $to]),
            'trip_amount'     => (float) Database::fetchColumn('SELECT COALESCE(SUM(diesel_amount), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $from, $to]),
        ];

        $this->view('reports/diesel', [
            'pageTitle' => 'Diesel Report',
            'purchases' => $purchases,
            'tripUsage' => $tripUsage,
            'summary'   => $summary,
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    /** Profit report */
    public function profit(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');

        $dailyProfit = Database::fetchAll(
            'SELECT trip_date, COUNT(*) as trips, SUM(amount) as income, SUM(total_expense) as expense, SUM(net_profit) as profit
             FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?
             GROUP BY trip_date ORDER BY trip_date',
            ['cancelled', $from, $to]
        );

        $expenseBreakdown = [
            'diesel'    => (float) Database::fetchColumn('SELECT COALESCE(SUM(diesel_amount), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $from, $to]),
            'royalty'   => (float) Database::fetchColumn('SELECT COALESCE(SUM(royalty), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $from, $to]),
            'labour'    => (float) Database::fetchColumn('SELECT COALESCE(SUM(labour_cost), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $from, $to]),
            'driver'    => (float) Database::fetchColumn('SELECT COALESCE(SUM(driver_payment), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $from, $to]),
            'loading'   => (float) Database::fetchColumn('SELECT COALESCE(SUM(COALESCE(loading_charge, 0) + COALESCE(unloading_charge, 0)), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $from, $to]),
            'other'     => (float) Database::fetchColumn('SELECT COALESCE(SUM(other_expense), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $from, $to]),
            'expenses'  => TripProfitService::unlinkedExpenseTotal($from, $to),
        ];

        $summary = [
            'trip_revenue'    => array_sum(array_column($dailyProfit, 'income')),
            'trip_expense'    => array_sum(array_column($dailyProfit, 'expense')),
            'net_profit'      => array_sum(array_column($dailyProfit, 'profit')),
            'invoice_revenue' => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE deleted_at IS NULL AND invoice_date BETWEEN ? AND ?',
                [$from, $to]
            ),
            'payments_received' => SchemaCompat::sumActivePaymentsForRange($from, $to),
            'outstanding' => OutstandingService::invoiceOutstandingTotal(),
        ];

        $this->view('reports/profit', [
            'pageTitle'        => 'Profit Report',
            'dailyProfit'      => $dailyProfit,
            'expenseBreakdown' => $expenseBreakdown,
            'summary'          => $summary,
            'from'             => $from,
            'to'               => $to,
        ]);
    }

    /** Outstanding report */
    public function outstanding(): void
    {
        $customers = OutstandingService::customersWithBalance();

        $labours = Database::fetchAll(
            'SELECT id, name, mobile, current_balance
             FROM labours WHERE deleted_at IS NULL AND current_balance > 0
             ORDER BY current_balance DESC'
        );

        $drivers = Database::fetchAll(
            'SELECT id, name, mobile, current_balance
             FROM drivers WHERE deleted_at IS NULL AND current_balance > 0
             ORDER BY current_balance DESC'
        );

        $summary = [
            'customer_total'    => array_sum(array_column($customers, 'current_balance')),
            'invoice_outstanding' => OutstandingService::invoiceOutstandingTotal(),
            'labour_total'      => array_sum(array_column($labours, 'current_balance')),
            'driver_total'      => array_sum(array_column($drivers, 'current_balance')),
        ];

        $this->view('reports/outstanding', [
            'pageTitle' => 'Outstanding Report',
            'customers' => $customers,
            'labours'   => $labours,
            'drivers'   => $drivers,
            'summary'   => $summary,
        ]);
    }

    /** Yearly report */
    public function yearly(): void
    {
        $year = (int) ($this->query('year') ?: date('Y'));
        $yearStart = "$year-01-01";
        $yearEnd = "$year-12-31";

        $monthlyData = Database::fetchAll(
            'SELECT DATE_FORMAT(trip_date, "%Y-%m") as month, COUNT(*) as trips,
                    SUM(amount) as income, SUM(total_expense) as expense, SUM(net_profit) as profit
             FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?
             GROUP BY DATE_FORMAT(trip_date, "%Y-%m") ORDER BY month',
            ['cancelled', $yearStart, $yearEnd]
        );

        $summary = [
            'trips'             => (int) Database::fetchColumn('SELECT COUNT(*) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $yearStart, $yearEnd]),
            'trip_revenue'      => (float) Database::fetchColumn('SELECT COALESCE(SUM(amount), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $yearStart, $yearEnd]),
            'profit'            => (float) Database::fetchColumn('SELECT COALESCE(SUM(net_profit), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?', ['cancelled', $yearStart, $yearEnd]),
            'invoice_revenue'   => (float) Database::fetchColumn('SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE deleted_at IS NULL AND invoice_date BETWEEN ? AND ?', [$yearStart, $yearEnd]),
            'payments_received' => SchemaCompat::sumActivePaymentsForRange($yearStart, $yearEnd),
            'outstanding'       => OutstandingService::invoiceOutstandingTotal(),
            'orders'            => (int) Database::fetchColumn('SELECT COUNT(*) FROM orders WHERE deleted_at IS NULL AND order_date BETWEEN ? AND ?', [$yearStart, $yearEnd]),
        ];

        $this->view('reports/yearly', [
            'pageTitle'   => "Yearly Report $year",
            'year'        => $year,
            'monthlyData' => $monthlyData,
            'summary'     => $summary,
        ]);
    }

    /** Orders report */
    public function orders(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');
        $status = $this->query('status');

        $sql = 'SELECT o.*, c.name as customer_name, m.name as material_name
                FROM orders o
                JOIN customers c ON c.id = o.customer_id
                JOIN materials m ON m.id = o.material_id
                WHERE o.deleted_at IS NULL AND o.order_date BETWEEN ? AND ?';
        $params = [$from, $to];

        if ($status) {
            $sql .= ' AND o.status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY o.order_date DESC, o.id DESC';
        $orders = Database::fetchAll($sql, $params);

        $summary = [
            'total_orders' => count($orders),
            'total_amount' => array_sum(array_column($orders, 'net_amount')),
            'received'     => array_sum(array_column($orders, 'amount_received')),
            'balance'      => array_sum(array_column($orders, 'balance_amount')),
        ];

        $this->view('reports/orders', [
            'pageTitle' => 'Orders Report',
            'orders'    => $orders,
            'summary'   => $summary,
            'from'      => $from,
            'to'        => $to,
            'status'    => $status,
        ]);
    }

    /** Company delivery orders in date range */
    public function companyDeliveryOrders(): void
    {
        $this->deliveryWorkflowReport(
            'company-delivery',
            'Company Delivery Orders',
            DeliveryWorkflowService::TYPE_COMPANY,
            '',
            'order_date'
        );
    }

    /** Customer pickup orders in date range */
    public function customerPickupOrders(): void
    {
        $this->deliveryWorkflowReport(
            'customer-pickup',
            'Customer Pickup Orders',
            DeliveryWorkflowService::TYPE_PICKUP,
            '',
            'order_date'
        );
    }

    /** All pickup orders with pickup detail columns */
    public function pickupRegister(): void
    {
        $this->deliveryWorkflowReport(
            'pickup-register',
            'Pickup Register',
            DeliveryWorkflowService::TYPE_PICKUP,
            'register',
            'order_date'
        );
    }

    /** Pickup orders awaiting customer collection */
    public function pendingPickups(): void
    {
        $this->deliveryWorkflowReport(
            'pending-pickup',
            'Pending Pickup Report',
            DeliveryWorkflowService::TYPE_PICKUP,
            'pending',
            'order_date'
        );
    }

    /** Completed pickups filtered by pickup date */
    public function completedPickups(): void
    {
        $this->deliveryWorkflowReport(
            'completed-pickup',
            'Completed Pickup Report',
            DeliveryWorkflowService::TYPE_PICKUP,
            'completed',
            'pickup_date'
        );
    }

    private function deliveryWorkflowReport(
        string $slug,
        string $title,
        string $deliveryType,
        string $pickupFilter,
        string $dateField
    ): void {
        $filters = DeliveryWorkflowService::resolveReportFilters($_GET);
        $orders = DeliveryWorkflowService::ordersForReport(
            $filters['from'],
            $filters['to'],
            $deliveryType,
            $pickupFilter,
            $dateField
        );

        $summary = [
            'Orders'      => count($orders),
            'Net Amount'  => array_sum(array_column($orders, 'net_amount')),
            'Received'    => array_sum(array_column($orders, 'amount_received')),
            'Balance'     => array_sum(array_column($orders, 'balance_amount')),
        ];

        $this->view('reports/delivery_workflow', [
            'pageTitle'    => $title,
            'reportTitle'  => $title,
            'reportSlug'   => $slug,
            'orders'       => $orders,
            'summary'      => $summary,
            'filters'      => $filters,
            'showPickupCols' => $deliveryType === DeliveryWorkflowService::TYPE_PICKUP,
        ]);
    }

    /** Export report as CSV */
    public function export(string $type): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');
        $date = $this->query('date') ?: date('Y-m-d');
        $filename = "bagde_{$type}_" . date('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');

        $typeMap = [
            'customer' => 'customers', 'customers' => 'customers',
            'trip' => 'trips', 'trips' => 'trips',
            'expense' => 'expenses', 'expenses' => 'expenses',
            'payment' => 'payments', 'payments' => 'payments',
        ];
        $type = $typeMap[$type] ?? $type;

        switch ($type) {
            case 'daily':
                fputcsv($output, ['Trip No', 'Date', 'Customer', 'Material', 'Qty', 'Amount', 'Expense', 'Profit']);
                $rows = Database::fetchAll(
                    'SELECT t.trip_no, t.trip_date, c.name as customer, m.name as material,
                            t.quantity, t.amount, t.total_expense, t.net_profit
                     FROM trips t JOIN customers c ON c.id = t.customer_id JOIN materials m ON m.id = t.material_id
                     WHERE t.deleted_at IS NULL AND t.status != "cancelled" AND t.trip_date = ? ORDER BY t.id',
                    [$date]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'weekly':
                $weekStart = $this->query('week_start') ?: date('Y-m-d', strtotime('monday this week'));
                $weekEnd = $this->query('week_end') ?: date('Y-m-d', strtotime('sunday this week'));
                fputcsv($output, ['Date', 'Trips', 'Income', 'Expense', 'Profit']);
                $rows = Database::fetchAll(
                    'SELECT trip_date, COUNT(*) as trips, SUM(amount) as income, SUM(total_expense) as expense, SUM(net_profit) as profit
                     FROM trips WHERE deleted_at IS NULL AND status != "cancelled" AND trip_date BETWEEN ? AND ?
                     GROUP BY trip_date ORDER BY trip_date',
                    [$weekStart, $weekEnd]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'monthly':
                $month = $this->query('month') ?: date('Y-m');
                $monthStart = $month . '-01';
                $monthEnd = date('Y-m-t', strtotime($monthStart));
                fputcsv($output, ['Date', 'Trips', 'Income', 'Profit']);
                $rows = Database::fetchAll(
                    'SELECT trip_date, COUNT(*) as trips, SUM(amount) as income, SUM(net_profit) as profit
                     FROM trips WHERE deleted_at IS NULL AND status != "cancelled" AND trip_date BETWEEN ? AND ?
                     GROUP BY trip_date ORDER BY trip_date',
                    [$monthStart, $monthEnd]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'yearly':
                $year = (int) ($this->query('year') ?: date('Y'));
                $yearStart = "$year-01-01";
                $yearEnd = "$year-12-31";
                fputcsv($output, ['Month', 'Trips', 'Income', 'Expense', 'Profit']);
                $rows = Database::fetchAll(
                    'SELECT DATE_FORMAT(trip_date, "%Y-%m") as month, COUNT(*) as trips,
                            SUM(amount) as income, SUM(total_expense) as expense, SUM(net_profit) as profit
                     FROM trips WHERE deleted_at IS NULL AND status != "cancelled" AND trip_date BETWEEN ? AND ?
                     GROUP BY DATE_FORMAT(trip_date, "%Y-%m") ORDER BY month',
                    [$yearStart, $yearEnd]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'orders':
                fputcsv($output, ['Order No', 'Date', 'Customer', 'Material', 'Qty', 'Rate', 'Net Amount', 'Received', 'Balance', 'Status']);
                $rows = Database::fetchAll(
                    'SELECT o.order_no, o.order_date, c.name as customer, m.name as material,
                            o.total_quantity, o.trip_rate, o.net_amount, o.amount_received, o.balance_amount, o.status
                     FROM orders o JOIN customers c ON c.id = o.customer_id JOIN materials m ON m.id = o.material_id
                     WHERE o.deleted_at IS NULL AND o.order_date BETWEEN ? AND ?
                     ORDER BY o.order_date DESC',
                    [$from, $to]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'trips':
                fputcsv($output, ['Trip No', 'Date', 'Customer', 'Material', 'Qty', 'Rate', 'Amount', 'Expense', 'Profit']);
                $rows = Database::fetchAll(
                    'SELECT t.trip_no, t.trip_date, c.name as customer, m.name as material,
                            t.quantity, t.rate, t.amount, t.total_expense, t.net_profit
                     FROM trips t JOIN customers c ON c.id = t.customer_id JOIN materials m ON m.id = t.material_id
                     WHERE t.deleted_at IS NULL AND t.status != "cancelled" AND t.trip_date BETWEEN ? AND ? ORDER BY t.trip_date',
                    [$from, $to]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'customers':
                fputcsv($output, ['Code', 'Name', 'Mobile', 'Trips', 'Total Amount', 'Profit', 'Balance']);
                $rows = Database::fetchAll(
                    'SELECT c.customer_code, c.name, c.mobile, COUNT(t.id) as trips,
                            COALESCE(SUM(t.amount), 0) as total_amount, COALESCE(SUM(t.net_profit), 0) as profit, c.current_balance
                     FROM customers c
                     LEFT JOIN trips t ON t.customer_id = c.id AND t.deleted_at IS NULL AND t.status != "cancelled" AND t.trip_date BETWEEN ? AND ?
                     WHERE c.deleted_at IS NULL GROUP BY c.id ORDER BY total_amount DESC',
                    [$from, $to]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'labour':
                fputcsv($output, ['Name', 'Mobile', 'Active', 'Trip Earnings', 'Paid', 'Balance']);
                $rows = Database::fetchAll(
                    'SELECT l.name, l.mobile, l.is_active,
                            COALESCE(SUM(tl.amount), 0) as trip_earnings,
                            (SELECT COALESCE(SUM(net_payable), 0) FROM labour_payments lp
                             WHERE lp.labour_id = l.id AND lp.deleted_at IS NULL AND lp.payment_date BETWEEN ? AND ?) as paid,
                            l.current_balance
                     FROM labours l
                     LEFT JOIN trip_labours tl ON tl.labour_id = l.id
                     LEFT JOIN trips t ON t.id = tl.trip_id AND t.deleted_at IS NULL AND t.status != "cancelled" AND t.trip_date BETWEEN ? AND ?
                     WHERE l.deleted_at IS NULL GROUP BY l.id ORDER BY l.name',
                    [$from, $to, $from, $to]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'driver':
                fputcsv($output, ['Name', 'Mobile', 'Trips', 'Trip Payments', 'Paid', 'Balance']);
                $rows = Database::fetchAll(
                    'SELECT d.name, d.mobile, COUNT(t.id) as trips,
                            COALESCE(SUM(t.driver_payment), 0) as trip_payments,
                            (SELECT COALESCE(SUM(amount), 0) FROM driver_payments dp
                             WHERE dp.driver_id = d.id AND dp.deleted_at IS NULL AND dp.payment_date BETWEEN ? AND ?) as paid,
                            d.current_balance
                     FROM drivers d
                     LEFT JOIN trips t ON t.driver_id = d.id AND t.deleted_at IS NULL AND t.status != "cancelled" AND t.trip_date BETWEEN ? AND ?
                     WHERE d.deleted_at IS NULL GROUP BY d.id ORDER BY d.name',
                    [$from, $to, $from, $to]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'vehicle':
                fputcsv($output, ['Vehicle No', 'Type', 'Trips', 'Income', 'Expense', 'Profit']);
                $vehicles = FleetService::vehicleReport($from, $to);
                foreach ($vehicles as $row) {
                    fputcsv($output, [
                        $row['vehicle_number'] ?? $row['vehicle_no'] ?? '',
                        $row['vehicle_type'] ?? '',
                        $row['trip_count'] ?? 0,
                        $row['revenue'] ?? 0,
                        $row['expenses'] ?? 0,
                        $row['profit'] ?? 0,
                    ]);
                }
                break;

            case 'diesel':
                fputcsv($output, ['Date', 'Purchase Litres', 'Purchase Amount', 'Trip Litres', 'Trip Amount']);
                $purchases = Database::fetchAll(
                    'SELECT purchase_date, SUM(litres) as litres, SUM(amount) as amount
                     FROM diesel_purchases WHERE deleted_at IS NULL AND purchase_date BETWEEN ? AND ?
                     GROUP BY purchase_date ORDER BY purchase_date',
                    [$from, $to]
                );
                $usage = Database::fetchAll(
                    'SELECT trip_date, SUM(diesel_litres) as litres, SUM(diesel_amount) as amount
                     FROM trips WHERE deleted_at IS NULL AND status != "cancelled" AND trip_date BETWEEN ? AND ?
                     GROUP BY trip_date ORDER BY trip_date',
                    [$from, $to]
                );
                $usageMap = [];
                foreach ($usage as $u) {
                    $usageMap[$u['trip_date']] = $u;
                }
                foreach ($purchases as $p) {
                    $u = $usageMap[$p['purchase_date']] ?? ['litres' => 0, 'amount' => 0];
                    fputcsv($output, [$p['purchase_date'], $p['litres'], $p['amount'], $u['litres'], $u['amount']]);
                }
                break;

            case 'profit':
                fputcsv($output, ['Date', 'Trips', 'Income', 'Expense', 'Profit']);
                $rows = Database::fetchAll(
                    'SELECT trip_date, COUNT(*) as trips, SUM(amount) as income, SUM(total_expense) as expense, SUM(net_profit) as profit
                     FROM trips WHERE deleted_at IS NULL AND status != "cancelled" AND trip_date BETWEEN ? AND ?
                     GROUP BY trip_date ORDER BY trip_date',
                    [$from, $to]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'outstanding':
                fputcsv($output, ['Type', 'Name', 'Mobile', 'Balance']);
                foreach (OutstandingService::customersWithBalance() as $row) {
                    fputcsv($output, ['Customer', $row['name'], $row['mobile'] ?? '', $row['current_balance']]);
                }
                $labours = Database::fetchAll(
                    'SELECT name, mobile, current_balance FROM labours WHERE deleted_at IS NULL AND current_balance > 0 ORDER BY current_balance DESC'
                );
                foreach ($labours as $row) {
                    fputcsv($output, ['Labour', $row['name'], $row['mobile'], $row['current_balance']]);
                }
                $drivers = Database::fetchAll(
                    'SELECT name, mobile, current_balance FROM drivers WHERE deleted_at IS NULL AND current_balance > 0 ORDER BY current_balance DESC'
                );
                foreach ($drivers as $row) {
                    fputcsv($output, ['Driver', $row['name'], $row['mobile'], $row['current_balance']]);
                }
                break;

            case 'payments':
                fputcsv($output, ['Payment No', 'Date', 'Customer', 'Amount', 'Mode']);
                $rows = Database::fetchAll(
                    'SELECT cp.payment_no, cp.payment_date, c.name, cp.amount, cp.payment_mode
                     FROM customer_payments cp JOIN customers c ON c.id = cp.customer_id
                     WHERE cp.deleted_at IS NULL AND cp.payment_date BETWEEN ? AND ? ORDER BY cp.payment_date',
                    [$from, $to]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'expenses':
                fputcsv($output, ['Date', 'Category', 'Amount', 'Description', 'Mode']);
                $rows = Database::fetchAll(
                    'SELECT e.expense_date, ec.name, e.amount, e.description, e.payment_mode
                     FROM expenses e JOIN expense_categories ec ON ec.id = e.category_id
                     WHERE e.deleted_at IS NULL AND e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date',
                    [$from, $to]
                );
                foreach ($rows as $row) {
                    fputcsv($output, array_values($row));
                }
                break;

            case 'company-delivery':
                fputcsv($output, ['Order No', 'Date', 'Customer', 'Mobile', 'Material', 'Qty', 'Net Amount', 'Received', 'Balance', 'Status']);
                foreach (DeliveryWorkflowService::ordersForReport($from, $to, DeliveryWorkflowService::TYPE_COMPANY) as $o) {
                    fputcsv($output, [
                        $o['order_no'], $o['order_date'], $o['customer_name'], $o['customer_mobile'], $o['material_name'],
                        $o['quantity'], $o['net_amount'], $o['amount_received'], $o['balance_amount'],
                        DeliveryWorkflowService::reportStatus($o),
                    ]);
                }
                break;

            case 'customer-pickup':
            case 'pickup-register':
                fputcsv($output, ['Order No', 'Order Date', 'Customer', 'Mobile', 'Material', 'Qty', 'Net Amount', 'Pickup Date', 'Time', 'Received By', 'Vehicle', 'Status']);
                $pickupFilter = $type === 'pickup-register' ? 'register' : '';
                foreach (DeliveryWorkflowService::ordersForReport($from, $to, DeliveryWorkflowService::TYPE_PICKUP, $pickupFilter) as $o) {
                    fputcsv($output, [
                        $o['order_no'], $o['order_date'], $o['customer_name'], $o['customer_mobile'], $o['material_name'],
                        $o['quantity'], $o['net_amount'], $o['pickup_date'] ?? '', $o['pickup_time'] ?? '',
                        $o['received_by'] ?? '', $o['pickup_vehicle_no'] ?? '', DeliveryWorkflowService::reportStatus($o),
                    ]);
                }
                break;

            case 'pending-pickup':
                fputcsv($output, ['Order No', 'Order Date', 'Customer', 'Mobile', 'Material', 'Qty', 'Net Amount', 'Status']);
                foreach (DeliveryWorkflowService::ordersForReport($from, $to, DeliveryWorkflowService::TYPE_PICKUP, 'pending') as $o) {
                    fputcsv($output, [
                        $o['order_no'], $o['order_date'], $o['customer_name'], $o['customer_mobile'], $o['material_name'],
                        $o['quantity'], $o['net_amount'], DeliveryWorkflowService::reportStatus($o),
                    ]);
                }
                break;

            case 'completed-pickup':
                fputcsv($output, ['Order No', 'Order Date', 'Customer', 'Mobile', 'Material', 'Qty', 'Net Amount', 'Pickup Date', 'Time', 'Received By', 'Vehicle']);
                foreach (DeliveryWorkflowService::ordersForReport($from, $to, DeliveryWorkflowService::TYPE_PICKUP, 'completed', 'pickup_date') as $o) {
                    fputcsv($output, [
                        $o['order_no'], $o['order_date'], $o['customer_name'], $o['customer_mobile'], $o['material_name'],
                        $o['quantity'], $o['net_amount'], $o['pickup_date'], $o['pickup_time'] ?? '',
                        $o['received_by'], $o['pickup_vehicle_no'] ?? '',
                    ]);
                }
                break;

            default:
                fputcsv($output, ['Error', 'Unknown export type']);
        }

        fclose($output);
        ActivityLog::log(Auth::id(), 'export', "Exported $type report", 'reports');
        exit;
    }
}
