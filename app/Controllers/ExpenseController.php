<?php
/**
 * Expense Controller
 */

declare(strict_types=1);

class ExpenseController extends Controller
{
    /** List expenses */
    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $from = $this->query('from');
        $to = $this->query('to');
        $categoryId = (int) ($this->query('category_id') ?: $this->query('category') ?: 0);
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT e.*, ec.name as category_name, t.trip_no
                FROM expenses e
                JOIN expense_categories ec ON ec.id = e.category_id
                LEFT JOIN trips t ON t.id = e.trip_id
                WHERE e.deleted_at IS NULL';
        $params = [];

        if ($from) {
            $sql .= ' AND e.expense_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND e.expense_date <= ?';
            $params[] = $to;
        }
        if ($categoryId) {
            $sql .= ' AND e.category_id = ?';
            $params[] = $categoryId;
        }

        $sql .= ' ORDER BY e.expense_date DESC, e.id DESC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $expenses = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM expenses e WHERE e.deleted_at IS NULL';
        $countParams = [];
        if ($from) {
            $countSql .= ' AND e.expense_date >= ?';
            $countParams[] = $from;
        }
        if ($to) {
            $countSql .= ' AND e.expense_date <= ?';
            $countParams[] = $to;
        }
        if ($categoryId) {
            $countSql .= ' AND e.category_id = ?';
            $countParams[] = $categoryId;
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $categories = Database::fetchAll('SELECT * FROM expense_categories WHERE is_active = 1 ORDER BY name');
        $totalSql = 'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE deleted_at IS NULL';
        $totalParams = [];
        if ($from) {
            $totalSql .= ' AND expense_date >= ?';
            $totalParams[] = $from;
        }
        if ($to) {
            $totalSql .= ' AND expense_date <= ?';
            $totalParams[] = $to;
        }
        if ($categoryId) {
            $totalSql .= ' AND category_id = ?';
            $totalParams[] = $categoryId;
        }
        $totalAmount = (float) Database::fetchColumn($totalSql, $totalParams);

        $this->view('expenses/index', [
            'pageTitle'   => 'Expenses',
            'expenses'    => $expenses,
            'categories'  => $categories,
            'pagination'  => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'from'         => $from,
            'to'           => $to,
            'categoryId'   => $categoryId,
            'totalAmount'  => $totalAmount,
        ]);
    }

    /** Show create form */
    public function create(): void
    {
        $categories = Database::fetchAll('SELECT * FROM expense_categories WHERE is_active = 1 ORDER BY name');
        $trips = Database::fetchAll(
            'SELECT id, trip_no, trip_date FROM trips WHERE deleted_at IS NULL ORDER BY trip_date DESC LIMIT 30'
        );

        $this->view('expenses/form', [
            'pageTitle'  => 'Add Expense',
            'categories' => $categories,
            'trips'      => $trips,
        ]);
    }

    /** Store expense */
    public function store(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'expenses/create');
        }

        $amount = (float) ($_POST['amount'] ?? 0);
        $data = [
            'expense_date'  => $_POST['expense_date'] ?? date('Y-m-d'),
            'category_id'   => (int) ($_POST['category_id'] ?? 0),
            'amount'        => $amount,
            'description'   => trim($_POST['description'] ?? ''),
            'payment_mode'  => $_POST['payment_mode'] ?? 'cash',
            'reference_no'  => trim($_POST['reference_no'] ?? ''),
            'trip_id'       => (int) ($_POST['trip_id'] ?? 0) ?: null,
            'vehicle_no'    => trim($_POST['vehicle_no'] ?? ''),
            'created_by'    => Auth::id(),
            'created_at'    => date('Y-m-d H:i:s'),
        ];

        if (!$data['category_id'] || $amount <= 0) {
            $this->flashRedirect('error', 'Category and amount are required.', 'expenses/create');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            $id = Database::insert('expenses', $data);

            $category = Database::fetchOne('SELECT name FROM expense_categories WHERE id = ?', [$data['category_id']]);
            $desc = ($category['name'] ?? 'Expense') . ($data['description'] ? ': ' . $data['description'] : '');

            if ($data['payment_mode'] === 'cash') {
                LedgerService::addCashEntry($data['expense_date'], 'expense', $id, null, $desc, 0, $amount);
            } else {
                LedgerService::addBankEntry($data['expense_date'], 'expense', $id, null, $desc, 0, $amount);
            }

            if (!empty($data['trip_id'])) {
                TripProfitService::rebuild((int) $data['trip_id']);
            }

            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'create', "Expense: $desc - " . format_money($amount), 'expenses', $id);
            $this->flashRedirect('success', 'Expense recorded successfully.', 'expenses');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to save expense: ' . $e->getMessage(), 'expenses/create');
        }
    }

    /** Delete expense */
    public function delete(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'expenses');
        }

        $expense = Database::fetchOne('SELECT * FROM expenses WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$expense) {
            $this->flashRedirect('error', 'Expense not found.', 'expenses');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            AccountingCorrectionService::reverseLinkedBusinessTransaction('expense', (int) $id, 'Expense deleted');
            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'delete', 'Deleted expense ID: ' . $id, 'expenses', (int) $id);
            $this->flashRedirect('success', 'Expense deleted and cash/bank entries reversed.', 'expenses');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to delete expense: ' . $e->getMessage(), 'expenses');
        }
    }
}
