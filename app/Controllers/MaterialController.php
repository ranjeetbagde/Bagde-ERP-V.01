<?php
/**
 * Material & Stock Controller
 */

declare(strict_types=1);

class MaterialController extends Controller
{
    /** List all materials */
    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $search = $this->query('search');
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT * FROM materials WHERE deleted_at IS NULL';
        $params = [];

        if ($search) {
            $sql .= ' AND (name LIKE ? OR code LIKE ?)';
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $sql .= ' ORDER BY name ASC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $materials = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM materials WHERE deleted_at IS NULL';
        $countParams = [];
        if ($search) {
            $countSql .= ' AND (name LIKE ? OR code LIKE ?)';
            $countParams = ["%$search%", "%$search%"];
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $this->view('materials/index', [
            'pageTitle'  => 'Materials',
            'materials'  => $materials,
            'pagination' => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'search' => $search,
        ]);
    }

    /** Show create form */
    public function create(): void
    {
        $this->view('materials/form', ['pageTitle' => 'Add Material', 'material' => null]);
    }

    /** Store new material */
    public function store(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'materials/create');
        }

        $data = [
            'name'          => trim($_POST['name'] ?? ''),
            'code'          => trim($_POST['code'] ?? ''),
            'unit'          => $_POST['unit'] ?? 'trip',
            'default_rate'  => (float) ($_POST['default_rate'] ?? 0),
            'opening_stock' => (float) ($_POST['opening_stock'] ?? 0),
            'current_stock' => (float) ($_POST['opening_stock'] ?? 0),
            'created_at'    => date('Y-m-d H:i:s'),
        ];

        $validator = new Validator($data);
        $validator->required('name');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('materials/create');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            $id = Database::insert('materials', $data);

            if ($data['opening_stock'] > 0) {
                LedgerService::addStockEntry(
                    $id, date('Y-m-d'), 'opening', $id, $data['code'] ?: (string) $id,
                    'Opening stock', (float) $data['opening_stock'], 0
                );
            }

            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'create', 'Created material: ' . $data['name'], 'materials', $id);
            $this->flashRedirect('success', 'Material created successfully.', 'materials');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to create material: ' . $e->getMessage(), 'materials/create');
        }
    }

    /** Show edit form */
    public function edit(string $id): void
    {
        $material = Database::fetchOne('SELECT * FROM materials WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$material) {
            $this->flashRedirect('error', 'Material not found.', 'materials');
        }

        $this->view('materials/form', ['pageTitle' => 'Edit Material', 'material' => $material]);
    }

    /** Update material */
    public function update(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'materials/' . $id . '/edit');
        }

        $material = Database::fetchOne('SELECT * FROM materials WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$material) {
            $this->flashRedirect('error', 'Material not found.', 'materials');
        }

        $data = [
            'name'         => trim($_POST['name'] ?? ''),
            'code'         => trim($_POST['code'] ?? ''),
            'unit'         => $_POST['unit'] ?? 'trip',
            'default_rate' => (float) ($_POST['default_rate'] ?? 0),
            'is_active'    => isset($_POST['is_active']) ? 1 : 0,
            'updated_at'   => date('Y-m-d H:i:s'),
        ];

        $validator = new Validator($data);
        $validator->required('name');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('materials/' . $id . '/edit');
        }

        Database::update('materials', $data, 'id = ?', [(int) $id]);
        ActivityLog::log(Auth::id(), 'update', 'Updated material: ' . $data['name'], 'materials', (int) $id);
        $this->flashRedirect('success', 'Material updated successfully.', 'materials');
    }

    /** Stock overview */
    public function stock(): void
    {
        $materials = Database::fetchAll(
            'SELECT m.*,
                    (SELECT COUNT(*) FROM trips t WHERE t.material_id = m.id AND t.deleted_at IS NULL) as trip_count
             FROM materials m WHERE m.deleted_at IS NULL ORDER BY m.name'
        );

        $recentPurchases = Database::fetchAll(
            'SELECT sp.*, m.name as material_name FROM stock_purchases sp
             JOIN materials m ON m.id = sp.material_id
             WHERE sp.deleted_at IS NULL ORDER BY sp.purchase_date DESC LIMIT 10'
        );

        $this->view('materials/stock', [
            'pageTitle'       => 'Stock Overview',
            'materials'       => $materials,
            'recentPurchases' => $recentPurchases,
        ]);
    }

    /** Stock purchase form */
    public function purchaseForm(): void
    {
        $materials = Database::fetchAll(
            'SELECT id, name, unit, current_stock FROM materials WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );
        $nextPurchaseNo = AutoNumber::preview('stock_purchase');

        $this->view('materials/purchase', [
            'pageTitle'      => 'Stock Purchase',
            'materials'      => $materials,
            'nextPurchaseNo' => $nextPurchaseNo,
        ]);
    }

    /** Store stock purchase */
    public function storePurchase(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'stock/purchase');
        }

        $materialId = (int) ($_POST['material_id'] ?? 0);
        $quantity = (float) ($_POST['quantity'] ?? 0);
        $rate = (float) ($_POST['rate'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0) ?: ($quantity * $rate);
        $purchaseDate = $_POST['purchase_date'] ?? date('Y-m-d');
        $supplierName = trim($_POST['supplier_name'] ?? '');
        $remarks = trim($_POST['remarks'] ?? '');
        $paymentMode = $_POST['payment_mode'] ?? 'cash';

        if (!$materialId || $quantity <= 0) {
            $this->flashRedirect('error', 'Material and quantity are required.', 'stock/purchase');
        }

        $material = Database::fetchOne('SELECT * FROM materials WHERE id = ? AND deleted_at IS NULL', [$materialId]);
        if (!$material) {
            $this->flashRedirect('error', 'Material not found.', 'stock/purchase');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            $purchaseNo = AutoNumber::next('stock_purchase');

            $purchaseId = Database::insert('stock_purchases', [
                'purchase_no'   => $purchaseNo,
                'material_id'   => $materialId,
                'purchase_date' => $purchaseDate,
                'quantity'      => $quantity,
                'rate'          => $rate,
                'amount'        => $amount,
                'supplier_name' => $supplierName,
                'remarks'       => $remarks,
                'created_by'    => Auth::id(),
                'created_at'    => date('Y-m-d H:i:s'),
            ]);

            LedgerService::addStockEntry(
                $materialId, $purchaseDate, 'purchase', $purchaseId, $purchaseNo,
                "Purchase from $supplierName", $quantity, 0, $rate
            );

            if ($paymentMode === 'cash') {
                LedgerService::addCashEntry($purchaseDate, 'stock_purchase', $purchaseId, $purchaseNo, "Stock purchase $purchaseNo", 0, $amount);
            } else {
                LedgerService::addBankEntry($purchaseDate, 'stock_purchase', $purchaseId, $purchaseNo, "Stock purchase $purchaseNo", 0, $amount);
            }

            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'create', "Stock purchase $purchaseNo: {$material['name']}", 'stock', $purchaseId);
            $this->flashRedirect('success', 'Stock purchase recorded.', 'stock');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to record purchase: ' . $e->getMessage(), 'stock/purchase');
        }
    }

    /** Stock ledger for a material */
    public function stockLedger(string $id): void
    {
        $material = Database::fetchOne('SELECT * FROM materials WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$material) {
            $this->flashRedirect('error', 'Material not found.', 'stock');
        }

        $from = $this->query('from');
        $to = $this->query('to');

        $sql = 'SELECT * FROM stock_ledger WHERE material_id = ?';
        $params = [(int) $id];
        if ($from) {
            $sql .= ' AND transaction_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND transaction_date <= ?';
            $params[] = $to;
        }
        $sql .= ' ORDER BY transaction_date ASC, id ASC';

        $this->view('materials/ledger', [
            'pageTitle' => 'Stock Ledger - ' . $material['name'],
            'material'  => $material,
            'ledger'    => Database::fetchAll($sql, $params),
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    /** AJAX material list */
    public function apiList(): void
    {
        $term = $this->query('q', '');
        $sql = 'SELECT id, name, code, unit, default_rate, current_stock FROM materials WHERE deleted_at IS NULL AND is_active = 1';
        $params = [];

        if ($term) {
            $sql .= ' AND (name LIKE ? OR code LIKE ?)';
            $params = ["%$term%", "%$term%"];
        }

        $sql .= ' ORDER BY name LIMIT 50';
        $this->json(Database::fetchAll($sql, $params));
    }
}
