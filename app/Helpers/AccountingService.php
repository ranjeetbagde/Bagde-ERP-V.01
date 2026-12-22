<?php
/**
 * Accounting Service — independent revenue, collection, and operational metrics.
 * Invoice revenue ≠ payments ≠ trip value. Never sum these into one "total income".
 */

declare(strict_types=1);

class AccountingService
{
    /** Period summary for accounting dashboards and income screen */
    public static function periodSummary(string $from, string $to): array
    {
        $invoiceRevenue = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(total_amount), 0) FROM invoices
             WHERE deleted_at IS NULL AND invoice_date BETWEEN ? AND ?',
            [$from, $to]
        );

        $advanceReceived = SchemaCompat::sumPaymentsByTypeForRange('advance', $from, $to);

        $invoicePayments = SchemaCompat::sumPaymentsByTypeForRange('invoice', $from, $to);

        $paymentsReceived = SchemaCompat::sumActivePaymentsForRange($from, $to);

        $customerBalance = OutstandingService::customerOutstandingTotal();

        $outstanding = OutstandingService::invoiceOutstandingTotal();

        $operationalTripValue = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM trips
             WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?',
            ['cancelled', $from, $to]
        );

        $tripExpenses = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(total_expense), 0) FROM trips
             WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?',
            ['cancelled', $from, $to]
        );

        $netProfit = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(net_profit), 0) FROM trips
             WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?',
            ['cancelled', $from, $to]
        );

        $otherExpenses = TripProfitService::unlinkedExpenseTotal($from, $to);

        $grossProfit = $invoiceRevenue - $tripExpenses;

        return [
            'invoice_revenue'        => $invoiceRevenue,
            'advance_received'       => $advanceReceived,
            'invoice_payments'       => $invoicePayments,
            'payments_received'      => $paymentsReceived,
            'outstanding'            => $outstanding,
            'customer_balance'       => $customerBalance,
            'operational_trip_value' => $operationalTripValue,
            'trip_expenses'          => $tripExpenses,
            'gross_profit'           => $grossProfit,
            'net_profit'             => $netProfit - $otherExpenses,
            'other_expenses'         => $otherExpenses,
        ];
    }

    /** Today snapshot for operations dashboard */
    public static function todaySnapshot(string $date): array
    {
        $period = self::periodSummary($date, $date);

        return array_merge($period, [
            'today_trips' => (int) Database::fetchColumn(
                'SELECT COUNT(*) FROM trips WHERE trip_date = ? AND deleted_at IS NULL AND status != ?',
                [$date, 'cancelled']
            ),
        ]);
    }

    /** Income breakdown entries — each source listed separately, never merged */
    public static function incomeEntries(string $from, string $to): array
    {
        $entries = [];

        $invoices = Database::fetchAll(
            'SELECT i.invoice_date, i.invoice_no, i.total_amount, c.name as customer_name
             FROM invoices i JOIN customers c ON c.id = i.customer_id
             WHERE i.deleted_at IS NULL AND i.invoice_date BETWEEN ? AND ?
             ORDER BY i.invoice_date, i.id',
            [$from, $to]
        );
        foreach ($invoices as $row) {
            $entries[] = [
                'transaction_date' => $row['invoice_date'],
                'source'           => 'invoice_revenue',
                'reference_no'     => $row['invoice_no'],
                'customer_name'    => $row['customer_name'],
                'amount'           => (float) $row['total_amount'],
            ];
        }

        $payments = SchemaCompat::fetchPaymentsForIncomeReport($from, $to);
        foreach ($payments as $row) {
            $source = match ($row['payment_type'] ?? 'general') {
                'advance' => 'advance_collection',
                'invoice' => 'invoice_payment_collection',
                default   => 'payment_collection',
            };
            $entries[] = [
                'transaction_date' => $row['payment_date'],
                'source'           => $source,
                'reference_no'     => $row['payment_no'] . ' (' . ucfirst($row['payment_mode'] ?? 'cash') . ')',
                'customer_name'    => $row['customer_name'],
                'amount'           => (float) $row['amount'],
            ];
        }

        $tripDays = Database::fetchAll(
            'SELECT trip_date, COUNT(*) as trip_count, SUM(amount) as trip_value
             FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?
             GROUP BY trip_date ORDER BY trip_date',
            ['cancelled', $from, $to]
        );
        foreach ($tripDays as $row) {
            $entries[] = [
                'transaction_date' => $row['trip_date'],
                'source'           => 'operational_trip',
                'reference_no'     => $row['trip_count'] . ' trip(s)',
                'customer_name'    => '—',
                'amount'           => (float) $row['trip_value'],
            ];
        }

        usort($entries, fn($a, $b) => strcmp($a['transaction_date'], $b['transaction_date']));

        return $entries;
    }

    /** Day book unified entries from customer ledger + cash/bank */
    public static function dayBookEntries(string $date): array
    {
        $entries = [];

        $clFilter = LedgerService::customerLedgerActiveFilter('cl');
        $customerEntries = Database::fetchAll(
            "SELECT cl.transaction_date, cl.reference_type, cl.reference_no, cl.description,
                    cl.debit, cl.credit, cl.created_at, c.name as customer_name
             FROM customer_ledger cl JOIN customers c ON c.id = cl.customer_id
             WHERE cl.transaction_date = ? {$clFilter}
             ORDER BY cl.id ASC",
            [$date]
        );
        foreach ($customerEntries as $row) {
            $entries[] = [
                'transaction_date' => $row['transaction_date'],
                'created_at'       => $row['created_at'],
                'type'             => 'customer',
                'reference_type'   => $row['reference_type'],
                'reference_no'     => $row['reference_no'],
                'particulars'      => $row['customer_name'] . ' — ' . $row['description'],
                'description'      => $row['description'],
                'debit'            => (float) $row['debit'],
                'credit'           => (float) $row['credit'],
            ];
        }

        $cbFilter = LedgerService::cashBankActiveFilter('cash_book');
        $cashEntries = Database::fetchAll(
            "SELECT * FROM cash_book WHERE transaction_date = ? {$cbFilter} ORDER BY id ASC",
            [$date]
        );
        foreach ($cashEntries as $row) {
            $entries[] = [
                'transaction_date' => $row['transaction_date'],
                'created_at'       => $row['created_at'] ?? $row['transaction_date'],
                'type'             => 'cash',
                'reference_type'   => $row['reference_type'] ?? 'cash',
                'reference_no'     => $row['reference_no'] ?? '',
                'particulars'      => $row['description'] ?? '',
                'description'      => $row['description'] ?? '',
                'debit'            => (float) ($row['receipt'] ?? 0),
                'credit'           => (float) ($row['payment'] ?? 0),
            ];
        }

        usort($entries, fn($a, $b) => strcmp($a['created_at'] ?? '', $b['created_at'] ?? ''));

        return $entries;
    }

    /** Day book summary cards */
    public static function dayBookSummary(string $date): array
    {
        $period = self::periodSummary($date, $date);

        $cbFilter = LedgerService::cashBankActiveFilter('cash_book');
        $cashReceipts = (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(receipt), 0) FROM cash_book WHERE transaction_date = ? {$cbFilter}",
            [$date]
        );
        $cashPayments = (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(payment), 0) FROM cash_book WHERE transaction_date = ? {$cbFilter}",
            [$date]
        );

        return [
            'invoice_revenue'        => $period['invoice_revenue'],
            'payments_received'      => $period['payments_received'],
            'operational_trip_value' => $period['operational_trip_value'],
            'net_profit'             => $period['net_profit'],
            'cash_receipts'          => $cashReceipts,
            'cash_payments'          => $cashPayments,
        ];
    }

    public static function sourceLabel(string $source): string
    {
        return match ($source) {
            'invoice_revenue'            => 'Invoice Revenue',
            'advance_collection'         => 'Advance Received',
            'invoice_payment_collection' => 'Invoice Payment',
            'payment_collection'         => 'Payment Collection',
            'operational_trip'           => 'Operational Trip Value',
            default                      => ucfirst(str_replace('_', ' ', $source)),
        };
    }

    /** Resolve common accounting filter bar parameters from GET input. */
    public static function resolveFilters(array $get): array
    {
        $period = (string) ($get['period'] ?? '');
        $search = trim((string) ($get['q'] ?? ''));
        $page = max(1, (int) ($get['page'] ?? 1));

        if ($period === '' && isset($get['from'], $get['to'])) {
            $period = 'custom';
        }
        if ($period === '') {
            $period = 'this_month';
        }

        switch ($period) {
            case 'today':
                $from = $to = date('Y-m-d');
                break;
            case 'yesterday':
                $from = $to = date('Y-m-d', strtotime('-1 day'));
                break;
            case 'this_week':
                $from = date('Y-m-d', strtotime('monday this week'));
                $to = date('Y-m-d', strtotime('sunday this week'));
                break;
            case 'this_month':
                $from = date('Y-m-01');
                $to = date('Y-m-d');
                break;
            case 'financial_year':
                $from = fy_start_date();
                $to = fy_end_date();
                break;
            case 'custom':
            default:
                $from = (string) ($get['from'] ?? date('Y-m-01'));
                $to = (string) ($get['to'] ?? date('Y-m-d'));
                break;
        }

        return [
            'from'     => $from,
            'to'       => $to,
            'period'   => $period,
            'search'   => $search,
            'page'     => $page,
            'per_page' => defined('ITEMS_PER_PAGE') ? ITEMS_PER_PAGE : 25,
        ];
    }

    /** Cash and bank closing balances for overview KPIs. */
    public static function periodBalances(string $from, string $to): array
    {
        return BalanceService::periodBalances($to);
    }

    /** Paginate an in-memory result set. */
    public static function paginate(array $rows, int $page, int $perPage): array
    {
        $total = count($rows);
        $offset = ($page - 1) * $perPage;

        return [
            'items'       => array_slice($rows, $offset, $perPage),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /** Filter income entries by search term. */
    public static function filterIncomeEntries(array $entries, string $search): array
    {
        if ($search === '') {
            return $entries;
        }

        $term = strtolower($search);
        return array_values(array_filter($entries, static function (array $row) use ($term): bool {
            $haystack = strtolower(implode(' ', [
                $row['reference_no'] ?? '',
                $row['customer_name'] ?? '',
                self::sourceLabel($row['source'] ?? ''),
            ]));
            return str_contains($haystack, $term);
        }));
    }

    /** Expense rows for accounting expenses screen. */
    public static function expenseEntries(string $from, string $to, string $search = ''): array
    {
        $sql = 'SELECT e.*, ec.name as category_name
                FROM expenses e
                LEFT JOIN expense_categories ec ON ec.id = e.category_id
                WHERE e.deleted_at IS NULL AND e.expense_date BETWEEN ? AND ?';
        $params = [$from, $to];

        if ($search !== '') {
            $term = '%' . $search . '%';
            $sql .= ' AND (e.description LIKE ? OR ec.name LIKE ? OR e.reference_no LIKE ?)';
            array_push($params, $term, $term, $term);
        }

        $sql .= ' ORDER BY e.expense_date DESC, e.id DESC';

        return Database::fetchAll($sql, $params);
    }

    /** Customer ledger rows for period. */
    public static function customerLedgerEntries(string $from, string $to, string $search = ''): array
    {
        $sql = 'SELECT cl.*, c.name as customer_name, c.customer_code
                FROM customer_ledger cl
                JOIN customers c ON c.id = cl.customer_id
                WHERE cl.transaction_date BETWEEN ? AND ?';
        $params = [$from, $to];

        if ($search !== '') {
            $term = '%' . $search . '%';
            $sql .= ' AND (c.name LIKE ? OR c.customer_code LIKE ? OR cl.reference_no LIKE ? OR cl.description LIKE ?)';
            array_push($params, $term, $term, $term, $term);
        }

        $sql .= ' ORDER BY cl.transaction_date DESC, cl.id DESC';

        return Database::fetchAll($sql, $params);
    }

    /** Supplier-wise expense summary grouped by category. */
    public static function supplierLedgerEntries(string $from, string $to, string $search = ''): array
    {
        $sql = 'SELECT COALESCE(ec.name, "General") as supplier_name,
                       COUNT(*) as entry_count,
                       COALESCE(SUM(e.amount), 0) as total_amount
                FROM expenses e
                LEFT JOIN expense_categories ec ON ec.id = e.category_id
                WHERE e.deleted_at IS NULL AND e.expense_date BETWEEN ? AND ?';
        $params = [$from, $to];

        if ($search !== '') {
            $term = '%' . $search . '%';
            $sql .= ' AND (ec.name LIKE ? OR e.description LIKE ?)';
            array_push($params, $term, $term);
        }

        $sql .= ' GROUP BY ec.name ORDER BY total_amount DESC';

        return Database::fetchAll($sql, $params);
    }

    /** Outstanding invoices as at end of selected period. */
    public static function outstandingInvoices(string $from, string $to, string $search = ''): array
    {
        $sql = 'SELECT i.*, c.name as customer_name, c.customer_code
                FROM invoices i
                JOIN customers c ON c.id = i.customer_id
                WHERE i.deleted_at IS NULL AND i.balance_amount > 0.01
                AND i.invoice_date BETWEEN ? AND ?';
        $params = [$from, $to];

        if ($search !== '') {
            $term = '%' . $search . '%';
            $sql .= ' AND (i.invoice_no LIKE ? OR c.name LIKE ? OR c.customer_code LIKE ?)';
            array_push($params, $term, $term, $term);
        }

        $sql .= ' ORDER BY i.invoice_date DESC, i.id DESC';

        return Database::fetchAll($sql, $params);
    }

    /** Accounting-related activity log entries. */
    public static function auditLogEntries(string $from, string $to, string $search = ''): array
    {
        $modules = ['invoices', 'payments', 'expenses', 'accounting', 'orders'];
        $placeholders = implode(',', array_fill(0, count($modules), '?'));
        $sql = "SELECT al.*, u.name as user_name
                FROM activity_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE DATE(al.created_at) BETWEEN ? AND ?
                AND (al.module IN ($placeholders) OR al.module IS NULL)";
        $params = array_merge([$from, $to], $modules);

        if ($search !== '') {
            $term = '%' . $search . '%';
            $sql .= ' AND (al.description LIKE ? OR al.action LIKE ? OR al.module LIKE ? OR u.name LIKE ?)';
            array_push($params, $term, $term, $term, $term);
        }

        $sql .= ' ORDER BY al.created_at DESC, al.id DESC LIMIT 500';

        return Database::fetchAll($sql, $params);
    }

    /** Filter cash/bank book rows by search. */
    public static function filterBookEntries(array $entries, string $search, array $fields): array
    {
        if ($search === '') {
            return $entries;
        }

        $term = strtolower($search);
        return array_values(array_filter($entries, static function (array $row) use ($term, $fields): bool {
            foreach ($fields as $field) {
                if (str_contains(strtolower((string) ($row[$field] ?? '')), $term)) {
                    return true;
                }
            }
            return false;
        }));
    }
}
