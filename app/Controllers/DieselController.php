<?php
/**
 * Diesel Controller
 */

declare(strict_types=1);

class DieselController extends Controller
{
    /** List diesel purchases */
    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $from = $this->query('from');
        $to = $this->query('to');
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT dp.*, t.trip_no FROM diesel_purchases dp
                LEFT JOIN trips t ON t.id = dp.trip_id
                WHERE dp.deleted_at IS NULL';
        $params = [];

        if ($from) {
            $sql .= ' AND dp.purchase_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND dp.purchase_date <= ?';
            $params[] = $to;
        }

        $sql .= ' ORDER BY dp.purchase_date DESC, dp.id DESC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $purchases = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM diesel_purchases dp WHERE dp.deleted_at IS NULL';
        $countParams = [];
        if ($from) {
            $countSql .= ' AND dp.purchase_date >= ?';
            $countParams[] = $from;
        }
        if ($to) {
            $countSql .= ' AND dp.purchase_date <= ?';
            $countParams[] = $to;
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $summaryParams = [];
        if ($from) $summaryParams[] = $from;
        if ($to) $summaryParams[] = $to;

        $summary = Database::fetchOne(
            'SELECT COALESCE(SUM(litres), 0) as total_litres, COALESCE(SUM(amount), 0) as total_amount
             FROM diesel_purchases WHERE deleted_at IS NULL'
            . ($from ? ' AND purchase_date >= ?' : '')
            . ($to ? ' AND purchase_date <= ?' : ''),
            $summaryParams
        );

        $this->view('diesel/index', [
            'pageTitle'  => 'Diesel Purchases',
            'purchases'  => $purchases,
            'pagination' => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'from'    => $from,
            'to'      => $to,
            'summary' => $summary,
        ]);
    }

    /** Show create form */
    public function create(): void
    {
        $trips = Database::fetchAll(
            'SELECT id, trip_no, trip_date, tractor_number FROM trips
             WHERE deleted_at IS NULL ORDER BY trip_date DESC LIMIT 50'
        );

        $this->view('diesel/form', [
            'pageTitle' => 'Add Diesel Purchase',
            'trips'     => $trips,
        ]);
    }

    /** Store diesel purchase */
    public function store(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'diesel/create');
        }

        $litres = (float) ($_POST['litres'] ?? 0);
        $rate = (float) ($_POST['rate'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0) ?: ($litres * $rate);

        $data = [
            'purchase_date' => $_POST['purchase_date'] ?? date('Y-m-d'),
            'litres'        => $litres,
            'rate'          => $rate,
            'amount'        => $amount,
            'pump_name'     => trim($_POST['pump_name'] ?? ''),
            'vehicle_no'    => trim($_POST['vehicle_no'] ?? ''),
            'trip_id'       => (int) ($_POST['trip_id'] ?? 0) ?: null,
            'remarks'       => trim($_POST['remarks'] ?? ''),
            'created_by'    => Auth::id(),
            'created_at'    => date('Y-m-d H:i:s'),
        ];

        if ($litres <= 0 || $rate <= 0) {
            $this->flashRedirect('error', 'Litres and rate are required.', 'diesel/create');
        }

        $dup = Database::fetchOne(
            'SELECT id FROM diesel_purchases
             WHERE purchase_date = ? AND ROUND(litres, 2) = ? AND ROUND(amount, 2) = ?
             AND deleted_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
             AND ((trip_id IS NULL AND ? IS NULL) OR trip_id = ?)
             LIMIT 1',
            [$data['purchase_date'], round($litres, 2), round($amount, 2), $data['trip_id'], $data['trip_id']]
        );
        if ($dup) {
            $this->flashRedirect('error', 'A matching diesel purchase was just recorded. Refresh to confirm before submitting again.', 'diesel');
        }

        $paymentMode = $_POST['payment_mode'] ?? 'cash';

        $owned = Database::beginTransactionIfNeeded();
        try {
            $id = Database::insert('diesel_purchases', $data);

            if ($paymentMode === 'cash') {
                LedgerService::addCashEntry($data['purchase_date'], 'diesel', $id, null, 'Diesel purchase', 0, $amount);
            } else {
                LedgerService::addBankEntry($data['purchase_date'], 'diesel', $id, null, 'Diesel purchase', 0, $amount);
            }

            if (!empty($data['trip_id'])) {
                TripProfitService::rebuild((int) $data['trip_id']);
            }

            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'create', "Diesel purchase: {$litres}L for " . format_money($amount), 'diesel', $id);
            $this->flashRedirect('success', 'Diesel purchase recorded.', 'diesel');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Failed to save: ' . $e->getMessage(), 'diesel/create');
        }
    }

    /** Diesel consumption report */
    public function report(): void
    {
        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');

        $purchases = Database::fetchAll(
            'SELECT dp.*, t.trip_no FROM diesel_purchases dp
             LEFT JOIN trips t ON t.id = dp.trip_id
             WHERE dp.deleted_at IS NULL AND dp.purchase_date BETWEEN ? AND ?
             ORDER BY dp.purchase_date',
            [$from, $to]
        );

        $tripDiesel = Database::fetchAll(
            'SELECT trip_date, SUM(diesel_litres) as litres, SUM(diesel_amount) as amount, COUNT(*) as trips
             FROM trips WHERE deleted_at IS NULL AND trip_date BETWEEN ? AND ?
             GROUP BY trip_date ORDER BY trip_date',
            [$from, $to]
        );

        $summary = [
            'purchase_litres' => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(litres), 0) FROM diesel_purchases WHERE deleted_at IS NULL AND purchase_date BETWEEN ? AND ?',
                [$from, $to]
            ),
            'purchase_amount' => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(amount), 0) FROM diesel_purchases WHERE deleted_at IS NULL AND purchase_date BETWEEN ? AND ?',
                [$from, $to]
            ),
            'trip_litres' => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(diesel_litres), 0) FROM trips WHERE deleted_at IS NULL AND trip_date BETWEEN ? AND ?',
                [$from, $to]
            ),
            'trip_amount' => (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(diesel_amount), 0) FROM trips WHERE deleted_at IS NULL AND trip_date BETWEEN ? AND ?',
                [$from, $to]
            ),
        ];

        $this->view('diesel/report', [
            'pageTitle'  => 'Diesel Report',
            'purchases'  => $purchases,
            'tripDiesel' => $tripDiesel,
            'summary'    => $summary,
            'from'       => $from,
            'to'         => $to,
        ]);
    }
}
