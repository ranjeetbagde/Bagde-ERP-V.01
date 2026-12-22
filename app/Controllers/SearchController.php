<?php
/**
 * Search Controller
 */

declare(strict_types=1);

class SearchController extends Controller
{
    /** Global search page */
    public function index(): void
    {
        $query = trim($this->query('q', ''));
        $results = [];

        if (strlen($query) >= 2) {
            $results = $this->groupResults($this->performSearch($query));
        }

        $this->view('search/index', [
            'pageTitle' => 'Search',
            'query'     => $query,
            'results'   => $results,
        ]);
    }

    /** AJAX search API */
    public function api(): void
    {
        $query = trim($this->query('q', ''));

        if (strlen($query) < 2) {
            $this->json(['results' => []]);
        }

        $this->json(['results' => $this->performSearch($query, 5)]);
    }

    /** Perform global search across modules */
    private function performSearch(string $query, int $limit = 10): array
    {
        $term = '%' . $query . '%';
        $results = [];

        $customers = Database::fetchAll(
            'SELECT id, customer_code, name, mobile, "customer" as type FROM customers
             WHERE deleted_at IS NULL AND (name LIKE ? OR mobile LIKE ? OR customer_code LIKE ?)
             ORDER BY name LIMIT ?',
            [$term, $term, $term, $limit]
        );
        foreach ($customers as $row) {
            $results[] = [
                'type'  => 'customer',
                'id'    => $row['id'],
                'title' => $row['name'],
                'subtitle' => $row['customer_code'] . ($row['mobile'] ? ' • ' . $row['mobile'] : ''),
                'url'   => 'customers/' . $row['id'],
            ];
        }

        $orders = Database::fetchAll(
            'SELECT o.id, o.order_no, c.name as customer_name, "order" as type
             FROM orders o JOIN customers c ON c.id = o.customer_id
             WHERE o.deleted_at IS NULL AND (o.order_no LIKE ? OR c.name LIKE ?)
             ORDER BY o.created_at DESC LIMIT ?',
            [$term, $term, $limit]
        );
        foreach ($orders as $row) {
            $results[] = [
                'type'  => 'order',
                'id'    => $row['id'],
                'title' => $row['order_no'],
                'subtitle' => $row['customer_name'],
                'url'   => 'orders/' . $row['id'],
            ];
        }

        $trips = Database::fetchAll(
            'SELECT t.id, t.trip_no, t.trip_date, c.name as customer_name, "trip" as type
             FROM trips t JOIN customers c ON c.id = t.customer_id
             WHERE t.deleted_at IS NULL AND (t.trip_no LIKE ? OR c.name LIKE ? OR t.tractor_number LIKE ?)
             ORDER BY t.trip_date DESC LIMIT ?',
            [$term, $term, $term, $limit]
        );
        foreach ($trips as $row) {
            $results[] = [
                'type'  => 'trip',
                'id'    => $row['id'],
                'title' => $row['trip_no'],
                'subtitle' => $row['customer_name'] . ' • ' . format_date($row['trip_date']),
                'url'   => 'trips/' . $row['id'],
            ];
        }

        $labours = Database::fetchAll(
            'SELECT id, name, mobile, "labour" as type FROM labours
             WHERE deleted_at IS NULL AND (name LIKE ? OR mobile LIKE ?)
             ORDER BY name LIMIT ?',
            [$term, $term, $limit]
        );
        foreach ($labours as $row) {
            $results[] = [
                'type'  => 'labour',
                'id'    => $row['id'],
                'title' => $row['name'],
                'subtitle' => $row['mobile'] ?? '',
                'url'   => 'labours/' . $row['id'],
            ];
        }

        $drivers = Database::fetchAll(
            'SELECT id, name, mobile, "driver" as type FROM drivers
             WHERE deleted_at IS NULL AND (name LIKE ? OR mobile LIKE ?)
             ORDER BY name LIMIT ?',
            [$term, $term, $limit]
        );
        foreach ($drivers as $row) {
            $results[] = [
                'type'  => 'driver',
                'id'    => $row['id'],
                'title' => $row['name'],
                'subtitle' => $row['mobile'] ?? '',
                'url'   => 'drivers/' . $row['id'],
            ];
        }

        $invoices = Database::fetchAll(
            'SELECT i.id, i.invoice_no, c.name as customer_name, "invoice" as type
             FROM invoices i JOIN customers c ON c.id = i.customer_id
             WHERE i.deleted_at IS NULL AND (i.invoice_no LIKE ? OR c.name LIKE ?)
             ORDER BY i.invoice_date DESC LIMIT ?',
            [$term, $term, $limit]
        );
        foreach ($invoices as $row) {
            $results[] = [
                'type'  => 'invoice',
                'id'    => $row['id'],
                'title' => $row['invoice_no'],
                'subtitle' => $row['customer_name'],
                'url'   => 'invoices/' . $row['id'],
            ];
        }

        return $results;
    }

    /** Group flat search results by module for the view */
    private function groupResults(array $results): array
    {
        $grouped = [
            'customers' => [],
            'orders'    => [],
            'trips'     => [],
            'labours'   => [],
            'drivers'   => [],
            'invoices'  => [],
        ];

        foreach ($results as $item) {
            $key = match ($item['type']) {
                'customer' => 'customers',
                'order'    => 'orders',
                'trip'     => 'trips',
                'labour'   => 'labours',
                'driver'   => 'drivers',
                'invoice'  => 'invoices',
                default    => null,
            };
            if ($key) {
                $grouped[$key][] = $item;
            }
        }

        return $grouped;
    }
}
