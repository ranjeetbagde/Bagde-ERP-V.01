<?php
/**
 * Dashboard Controller — Operations Command Center
 */

declare(strict_types=1);

class DashboardController extends Controller
{
    /** Operations dashboard (order-centric command center) */
    public function index(): void
    {
        $data = OperationsService::dashboard();

        $this->view('dashboard/index', array_merge($data, [
            'pageTitle' => 'Operations Dashboard',
        ]));
    }

    /** AJAX stats endpoint */
    public function stats(): void
    {
        $today = date('Y-m-d');
        $this->json([
            'trips'            => (int) Database::fetchColumn(
                'SELECT COUNT(*) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
                [$today, 'cancelled']
            ),
            'trip_value'       => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(amount),0) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
                [$today, 'cancelled']
            ),
            'invoice_revenue'  => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE deleted_at IS NULL AND invoice_date = ?',
                [$today]
            ),
            'payments_received'=> SchemaCompat::sumActivePaymentsForDate($today),
            'expenses'         => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(total_expense),0) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
                [$today, 'cancelled']
            ),
            'profit'           => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(net_profit),0) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
                [$today, 'cancelled']
            ),
        ]);
    }

    /** Monthly profit chart data */
    public function chartData(): void
    {
        $months = [];
        $profits = [];
        $trips = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = date('Y-m', strtotime("-$i months"));
            $months[] = date('M Y', strtotime("-$i months"));
            $start = $date . '-01';
            $end = date('Y-m-t', strtotime($start));
            $profits[] = (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(net_profit),0) FROM trips WHERE trip_date BETWEEN ? AND ? AND deleted_at IS NULL AND status != ?',
                [$start, $end, 'cancelled']
            );
            $trips[] = (int) Database::fetchColumn(
                'SELECT COUNT(*) FROM trips WHERE trip_date BETWEEN ? AND ? AND deleted_at IS NULL AND status != ?',
                [$start, $end, 'cancelled']
            );
        }
        $this->json(['labels' => $months, 'data' => $profits, 'trips' => $trips]);
    }
}
