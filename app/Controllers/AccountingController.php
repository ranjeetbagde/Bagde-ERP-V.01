<?php
/**
 * Accounting Controller — historical books, ledgers, reconciliation.
 */

declare(strict_types=1);

class AccountingController extends Controller
{
    /** Accounting overview dashboard for selected period */
    public function index(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $summary = AccountingService::periodSummary($filters['from'], $filters['to']);
        $balances = AccountingService::periodBalances($filters['from'], $filters['to']);

        $this->renderPage('overview', [
            'pageTitle' => 'Accounting Overview',
            'summary'   => array_merge($summary, $balances),
        ]);
    }

    /** Income summary */
    public function income(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $summary = AccountingService::periodSummary($filters['from'], $filters['to']);
        $entries = AccountingService::filterIncomeEntries(
            AccountingService::incomeEntries($filters['from'], $filters['to']),
            $filters['search']
        );
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);

        $this->renderPage('income', [
            'pageTitle'  => 'Income',
            'summary'    => $summary,
            'entries'    => $pagination['items'],
            'pagination' => $pagination,
        ]);
    }

    /** Expense register */
    public function expenses(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $entries = AccountingService::expenseEntries($filters['from'], $filters['to'], $filters['search']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);
        $total = array_sum(array_column($entries, 'amount'));

        $this->renderPage('expenses', [
            'pageTitle'  => 'Expenses',
            'entries'    => $pagination['items'],
            'total'      => $total,
            'pagination' => $pagination,
        ]);
    }

    /** Cash book */
    public function cashBook(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $filter = LedgerService::cashBankActiveFilter('cash_book');
        $entries = Database::fetchAll(
            "SELECT * FROM cash_book WHERE transaction_date BETWEEN ? AND ? {$filter} ORDER BY transaction_date ASC, id ASC",
            [$filters['from'], $filters['to']]
        );
        $entries = AccountingService::filterBookEntries($entries, $filters['search'], ['description', 'reference_no', 'particulars']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);

        $openingBalance = $this->getCashOpeningBalance($filters['from']);
        $closingBalance = !empty($entries)
            ? (float) end($entries)['balance']
            : $openingBalance;

        $this->renderPage('cash-book', [
            'pageTitle'      => 'Cash Book',
            'entries'        => $pagination['items'],
            'openingBalance' => $openingBalance,
            'closingBalance' => $closingBalance,
            'totalReceipts'  => array_sum(array_column($entries, 'receipt')),
            'totalPayments'  => array_sum(array_column($entries, 'payment')),
            'pagination'     => $pagination,
        ]);
    }

    /** Bank book */
    public function bankBook(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $filter = LedgerService::cashBankActiveFilter('bank_book');
        $entries = Database::fetchAll(
            "SELECT * FROM bank_book WHERE transaction_date BETWEEN ? AND ? {$filter} ORDER BY transaction_date ASC, id ASC",
            [$filters['from'], $filters['to']]
        );
        $entries = AccountingService::filterBookEntries($entries, $filters['search'], ['description', 'reference_no', 'particulars']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);

        $openingBalance = $this->getBankOpeningBalance($filters['from']);
        $closingBalance = !empty($entries)
            ? (float) end($entries)['balance']
            : $openingBalance;

        $this->renderPage('bank-book', [
            'pageTitle'      => 'Bank Book',
            'entries'        => $pagination['items'],
            'openingBalance' => $openingBalance,
            'closingBalance' => $closingBalance,
            'totalDeposits'  => array_sum(array_column($entries, 'deposit')),
            'totalWithdrawals' => array_sum(array_column($entries, 'withdrawal')),
            'pagination'     => $pagination,
        ]);
    }

    /** Day book */
    public function dayBook(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $date = $this->query('date') ?: $filters['from'];

        $entries = AccountingService::dayBookEntries($date);
        if ($filters['search'] !== '') {
            $entries = AccountingService::filterBookEntries(
                $entries,
                $filters['search'],
                ['particulars', 'reference_no', 'description']
            );
        }
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);
        $summary = AccountingService::dayBookSummary($date);

        $trips = Database::fetchAll(
            'SELECT t.trip_no, t.amount, t.total_expense, t.net_profit, c.name as customer_name
             FROM trips t JOIN customers c ON c.id = t.customer_id
             WHERE t.trip_date = ? AND t.deleted_at IS NULL AND t.status != ? ORDER BY t.id',
            [$date, 'cancelled']
        );

        $this->renderPage('day-book', [
            'pageTitle'  => 'Day Book',
            'date'       => $date,
            'entries'    => $pagination['items'],
            'summary'    => $summary,
            'trips'      => $trips,
            'pagination' => $pagination,
        ]);
    }

    /** Customer ledger */
    public function customerLedger(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $entries = AccountingService::customerLedgerEntries($filters['from'], $filters['to'], $filters['search']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);

        $this->renderPage('customer-ledger', [
            'pageTitle'  => 'Customer Ledger',
            'entries'    => $pagination['items'],
            'pagination' => $pagination,
        ]);
    }

    /** Supplier ledger (expense-based) */
    public function supplierLedger(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $entries = AccountingService::supplierLedgerEntries($filters['from'], $filters['to'], $filters['search']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);

        $this->renderPage('supplier-ledger', [
            'pageTitle'  => 'Supplier Ledger',
            'entries'    => $pagination['items'],
            'pagination' => $pagination,
        ]);
    }

    /** Outstanding invoices for period */
    public function outstanding(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $entries = AccountingService::outstandingInvoices($filters['from'], $filters['to'], $filters['search']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);
        $totalOutstanding = array_sum(array_column($entries, 'balance_amount'));

        $this->renderPage('outstanding', [
            'pageTitle'        => 'Outstanding',
            'entries'          => $pagination['items'],
            'totalOutstanding' => $totalOutstanding,
            'pagination'       => $pagination,
        ]);
    }

    /** Advance payments report */
    public function advances(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $entries = PaymentService::advancePayments($filters['from'], $filters['to'], $filters['search']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);
        $total = array_sum(array_column($entries, 'amount'));

        $this->renderPage('advances', [
            'pageTitle'  => 'Advance Report',
            'entries'    => $pagination['items'],
            'total'      => $total,
            'pagination' => $pagination,
        ]);
    }

    /** Invoice payments report */
    public function invoicePayments(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $entries = PaymentService::invoicePayments($filters['from'], $filters['to'], $filters['search']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);
        $total = array_sum(array_column($entries, 'amount'));

        $this->renderPage('invoice-payments', [
            'pageTitle'  => 'Invoice Payment Report',
            'entries'    => $pagination['items'],
            'total'      => $total,
            'pagination' => $pagination,
        ]);
    }

    /** Reconciliation audit */
    public function reconciliation(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $audit = ReconciliationService::run();

        $this->renderPage('reconciliation', [
            'pageTitle' => 'Reconciliation',
            'audit'     => $audit,
        ]);
    }

    /**
     * Full financial integrity audit — READ ONLY (admin).
     * Audit runs only when ?run=1 (Run Audit button).
     */
    public function financialReconciliation(): void
    {
        Auth::requireRole(['admin']);
        if (!Auth::hasPermission('accounting.corrections.view')) {
            http_response_code(403);
            View::render('errors/403', [], 'main');
            exit;
        }

        $run = isset($_GET['run']) && (string) $_GET['run'] === '1';
        $detailKey = trim((string) ($this->query('detail') ?? ''));
        $report = null;
        $detailItem = null;

        if ($run) {
            try {
                $report = ReconciliationService::financialIntegrityReport();
            } catch (Throwable $e) {
                error_log('[BagdeERP] financialIntegrityReport: ' . $e->getMessage());
                Session::flash('error', 'Audit failed: ' . $e->getMessage());
            }
        }

        if ($report !== null && $detailKey !== '') {
            foreach ($report['categories'] ?? [] as $items) {
                foreach ($items as $item) {
                    $key = ($item['category'] ?? '') . ':' . ($item['record_type'] ?? '') . ':' . ($item['record_id'] ?? 0);
                    if ($key === $detailKey) {
                        $detailItem = $item;
                        break 2;
                    }
                }
            }
        }

        $this->renderPage('financial-reconciliation', [
            'pageTitle'   => 'Financial Integrity Audit',
            'report'      => $report,
            'auditRan'    => $run,
            'detailItem'  => $detailItem,
            'detailKey'   => $detailKey,
        ]);
    }

    /** Accounting audit log */
    public function auditLog(): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $entries = AccountingService::auditLogEntries($filters['from'], $filters['to'], $filters['search']);
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);

        $this->renderPage('audit-log', [
            'pageTitle'  => 'Audit Log',
            'entries'    => $pagination['items'],
            'pagination' => $pagination,
        ]);
    }

    /** Export current accounting page as CSV */
    public function export(string $page): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $filename = 'accounting-' . $page . '-' . $filters['from'] . '-to-' . $filters['to'] . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');

        match ($page) {
            'income' => $this->exportIncome($output, $filters),
            'expenses' => $this->exportExpenses($output, $filters),
            'cash-book' => $this->exportCashBook($output, $filters),
            'bank-book' => $this->exportBankBook($output, $filters),
            'day-book' => $this->exportDayBook($output, $filters),
            'customer-ledger' => $this->exportCustomerLedger($output, $filters),
            'supplier-ledger' => $this->exportSupplierLedger($output, $filters),
            'outstanding' => $this->exportOutstanding($output, $filters),
            'advances' => $this->exportAdvances($output, $filters),
            'invoice-payments' => $this->exportInvoicePayments($output, $filters),
            'overview' => $this->exportOverview($output, $filters),
            default => fputcsv($output, ['Unsupported export page']),
        };

        fclose($output);
        exit;
    }

    /** Render accounting page with shared filter context */
    private function renderPage(string $view, array $data): void
    {
        $filters = AccountingService::resolveFilters($_GET);
        $routeMap = [
            'overview'         => 'accounting',
            'income'           => 'accounting/income',
            'expenses'         => 'accounting/expenses',
            'cash-book'        => 'accounting/cash-book',
            'bank-book'        => 'accounting/bank-book',
            'day-book'         => 'accounting/day-book',
            'customer-ledger'  => 'accounting/customer-ledger',
            'supplier-ledger'  => 'accounting/supplier-ledger',
            'outstanding'      => 'accounting/outstanding',
            'advances'         => 'accounting/advances',
            'invoice-payments' => 'accounting/invoice-payments',
            'reconciliation'   => $this->resolveReconciliationRoute(),
            'financial-reconciliation' => 'accounting/financial-reconciliation',
            'audit-log'        => 'accounting/audit-log',
        ];

        $this->view('accounting/' . $view, array_merge($data, [
            'filters'      => $filters,
            'accountPage'  => $view,
            'accountRoute' => $routeMap[$view] ?? 'accounting',
            'from'         => $filters['from'],
            'to'           => $filters['to'],
            'search'       => $filters['search'],
            'period'       => $filters['period'],
            'page'         => $filters['page'],
        ]));
    }

    /** Keep reconciliation filters on reports/reconciliation when entered from Reports menu. */
    private function resolveReconciliationRoute(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $urlParam = (string) ($_GET['url'] ?? '');

        if (str_contains($uri, 'reports/reconciliation') || str_starts_with($urlParam, 'reports/reconciliation')) {
            return 'reports/reconciliation';
        }

        return 'accounting/reconciliation';
    }

    private function getCashOpeningBalance(string $fromDate): float
    {
        $filter = LedgerService::cashBankActiveFilter('cash_book');
        $balance = Database::fetchColumn(
            "SELECT balance FROM cash_book WHERE transaction_date < ? {$filter} ORDER BY transaction_date DESC, id DESC LIMIT 1",
            [$fromDate]
        );

        return $balance !== false && $balance !== null
            ? (float) $balance
            : (float) setting('cash_in_hand', 0);
    }

    private function getBankOpeningBalance(string $fromDate): float
    {
        $filter = LedgerService::cashBankActiveFilter('bank_book');
        $balance = Database::fetchColumn(
            "SELECT balance FROM bank_book WHERE transaction_date < ? {$filter} ORDER BY transaction_date DESC, id DESC LIMIT 1",
            [$fromDate]
        );

        return $balance !== false && $balance !== null
            ? (float) $balance
            : (float) setting('bank_balance', 0);
    }

    private function exportOverview($output, array $filters): void
    {
        $summary = array_merge(
            AccountingService::periodSummary($filters['from'], $filters['to']),
            AccountingService::periodBalances($filters['from'], $filters['to'])
        );
        fputcsv($output, ['Metric', 'Amount']);
        foreach ($summary as $key => $value) {
            fputcsv($output, [ucwords(str_replace('_', ' ', $key)), $value]);
        }
    }

    private function exportIncome($output, array $filters): void
    {
        fputcsv($output, ['Date', 'Source', 'Reference', 'Customer', 'Amount']);
        $entries = AccountingService::filterIncomeEntries(
            AccountingService::incomeEntries($filters['from'], $filters['to']),
            $filters['search']
        );
        foreach ($entries as $row) {
            fputcsv($output, [
                $row['transaction_date'],
                AccountingService::sourceLabel($row['source'] ?? ''),
                $row['reference_no'] ?? '',
                $row['customer_name'] ?? '',
                $row['amount'],
            ]);
        }
    }

    private function exportExpenses($output, array $filters): void
    {
        fputcsv($output, ['Date', 'Category', 'Description', 'Amount', 'Mode', 'Reference']);
        foreach (AccountingService::expenseEntries($filters['from'], $filters['to'], $filters['search']) as $row) {
            fputcsv($output, [
                $row['expense_date'],
                $row['category_name'] ?? '',
                $row['description'] ?? '',
                $row['amount'],
                $row['payment_mode'] ?? '',
                $row['reference_no'] ?? '',
            ]);
        }
    }

    private function exportCashBook($output, array $filters): void
    {
        fputcsv($output, ['Date', 'Particulars', 'Reference', 'Receipt', 'Payment', 'Balance']);
        $filter = LedgerService::cashBankActiveFilter('cash_book');
        $entries = Database::fetchAll(
            "SELECT * FROM cash_book WHERE transaction_date BETWEEN ? AND ? {$filter} ORDER BY transaction_date ASC, id ASC",
            [$filters['from'], $filters['to']]
        );
        foreach (AccountingService::filterBookEntries($entries, $filters['search'], ['description', 'reference_no']) as $row) {
            fputcsv($output, [
                $row['transaction_date'],
                $row['description'] ?? '',
                $row['reference_no'] ?? '',
                $row['receipt'] ?? 0,
                $row['payment'] ?? 0,
                $row['balance'] ?? 0,
            ]);
        }
    }

    private function exportBankBook($output, array $filters): void
    {
        fputcsv($output, ['Date', 'Particulars', 'Reference', 'Deposit', 'Withdrawal', 'Balance']);
        $filter = LedgerService::cashBankActiveFilter('bank_book');
        $entries = Database::fetchAll(
            "SELECT * FROM bank_book WHERE transaction_date BETWEEN ? AND ? {$filter} ORDER BY transaction_date ASC, id ASC",
            [$filters['from'], $filters['to']]
        );
        foreach (AccountingService::filterBookEntries($entries, $filters['search'], ['description', 'reference_no']) as $row) {
            fputcsv($output, [
                $row['transaction_date'],
                $row['description'] ?? '',
                $row['reference_no'] ?? '',
                $row['deposit'] ?? 0,
                $row['withdrawal'] ?? 0,
                $row['balance'] ?? 0,
            ]);
        }
    }

    private function exportDayBook($output, array $filters): void
    {
        $date = $_GET['date'] ?? $filters['from'];
        fputcsv($output, ['Date', 'Type', 'Reference', 'Particulars', 'Debit', 'Credit']);
        foreach (AccountingService::dayBookEntries($date) as $row) {
            fputcsv($output, [
                $row['transaction_date'],
                $row['type'] ?? '',
                $row['reference_no'] ?? '',
                $row['particulars'] ?? '',
                $row['debit'] ?? 0,
                $row['credit'] ?? 0,
            ]);
        }
    }

    private function exportCustomerLedger($output, array $filters): void
    {
        fputcsv($output, ['Date', 'Customer', 'Reference', 'Description', 'Debit', 'Credit']);
        foreach (AccountingService::customerLedgerEntries($filters['from'], $filters['to'], $filters['search']) as $row) {
            fputcsv($output, [
                $row['transaction_date'],
                $row['customer_name'] ?? '',
                $row['reference_no'] ?? '',
                $row['description'] ?? '',
                $row['debit'] ?? 0,
                $row['credit'] ?? 0,
            ]);
        }
    }

    private function exportSupplierLedger($output, array $filters): void
    {
        fputcsv($output, ['Supplier', 'Entries', 'Total Amount']);
        foreach (AccountingService::supplierLedgerEntries($filters['from'], $filters['to'], $filters['search']) as $row) {
            fputcsv($output, [$row['supplier_name'], $row['entry_count'], $row['total_amount']]);
        }
    }

    private function exportOutstanding($output, array $filters): void
    {
        fputcsv($output, ['Invoice Date', 'Invoice No', 'Customer', 'Total', 'Advance', 'Balance']);
        foreach (AccountingService::outstandingInvoices($filters['from'], $filters['to'], $filters['search']) as $row) {
            fputcsv($output, [
                $row['invoice_date'],
                $row['invoice_no'],
                $row['customer_name'] ?? '',
                $row['total_amount'],
                $row['advance_received'] ?? 0,
                $row['balance_amount'],
            ]);
        }
    }

    private function exportAdvances($output, array $filters): void
    {
        fputcsv($output, ['Date', 'Payment No', 'Customer', 'Order', 'Amount', 'Mode', 'Reference']);
        foreach (PaymentService::advancePayments($filters['from'], $filters['to'], $filters['search']) as $row) {
            fputcsv($output, [
                $row['payment_date'],
                $row['payment_no'],
                $row['customer_name'] ?? '',
                $row['order_no'] ?? '',
                $row['amount'],
                $row['payment_mode'] ?? '',
                $row['reference_no'] ?? '',
            ]);
        }
    }

    private function exportInvoicePayments($output, array $filters): void
    {
        fputcsv($output, ['Date', 'Payment No', 'Customer', 'Invoice', 'Amount', 'Mode', 'Reference']);
        foreach (PaymentService::invoicePayments($filters['from'], $filters['to'], $filters['search']) as $row) {
            fputcsv($output, [
                $row['payment_date'],
                $row['payment_no'],
                $row['customer_name'] ?? '',
                $row['invoice_no'] ?? '',
                $row['amount'],
                $row['payment_mode'] ?? '',
                $row['reference_no'] ?? '',
            ]);
        }
    }
}
