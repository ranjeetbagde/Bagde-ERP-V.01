<?php

/**

 * Delivery Challan Controller

 */



declare(strict_types=1);



class ChallanController extends Controller

{

    /** List challans */

    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $from = $this->query('from');
        $to = $this->query('to');
        $orderId = (int) ($this->query('order_id') ?? 0);
        $search = trim((string) ($this->query('search') ?? $this->query('q') ?? ''));
        $offset = ($page - 1) * ITEMS_PER_PAGE;

        $sql = 'SELECT dc.*, c.name as customer_name, m.name as material_name, t.trip_no
                FROM delivery_challans dc
                JOIN customers c ON c.id = dc.customer_id
                JOIN materials m ON m.id = dc.material_id
                JOIN trips t ON t.id = dc.trip_id
                WHERE 1=1';
        $params = [];

        if ($from) {
            $sql .= ' AND dc.challan_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND dc.challan_date <= ?';
            $params[] = $to;
        }
        if ($orderId > 0) {
            $sql .= ' AND t.order_id = ?';
            $params[] = $orderId;
        }
        if ($search !== '') {
            $sql .= ' AND (dc.challan_no LIKE ? OR c.name LIKE ? OR t.trip_no LIKE ?)';
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        $sql .= ' ORDER BY dc.challan_date DESC, dc.id DESC LIMIT ? OFFSET ?';
        $queryParams = $params;
        $queryParams[] = ITEMS_PER_PAGE;
        $queryParams[] = $offset;

        $challans = Database::fetchAll($sql, $queryParams);

        $countSql = 'SELECT COUNT(*) FROM delivery_challans dc
                     JOIN customers c ON c.id = dc.customer_id
                     JOIN materials m ON m.id = dc.material_id
                     JOIN trips t ON t.id = dc.trip_id
                     WHERE 1=1';
        $countParams = $params;
        if ($from) {
            $countSql .= ' AND dc.challan_date >= ?';
        }
        if ($to) {
            $countSql .= ' AND dc.challan_date <= ?';
        }
        if ($orderId > 0) {
            $countSql .= ' AND t.order_id = ?';
        }
        if ($search !== '') {
            $countSql .= ' AND (dc.challan_no LIKE ? OR c.name LIKE ? OR t.trip_no LIKE ?)';
        }
        $total = (int) Database::fetchColumn($countSql, $countParams);

        $this->view('challans/index', [
            'pageTitle'  => 'Delivery Challans',
            'challans'   => $challans,
            'pagination' => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => ITEMS_PER_PAGE,
                'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
            ],
            'from'    => $from,
            'to'      => $to,
            'orderId' => $orderId,
            'search'  => $search,
        ]);
    }



    /** Trip picker — preview/generate is the only creation workflow */

    public function create(): void

    {

        $tripId = (int) ($this->query('trip_id') ?? 0);

        if ($tripId > 0) {

            $this->redirect('challans/preview/' . $tripId);

        }



        $trips = Database::fetchAll(

            'SELECT t.id, t.trip_no, t.trip_date, t.quantity, t.unit, t.destination,

                    c.name as customer_name, m.name as material_name

             FROM trips t

             JOIN customers c ON c.id = t.customer_id

             JOIN materials m ON m.id = t.material_id

             WHERE t.deleted_at IS NULL AND t.challan_generated = 0 AND t.status != ?

             ORDER BY t.trip_date DESC LIMIT 50',

            ['cancelled']

        );



        $this->view('challans/form', [

            'pageTitle' => 'Generate Delivery Challan',

            'trips'     => $trips,

        ]);

    }



    /** Show challan preview (auto-filled from trip) */

    public function preview(string $tripId): void

    {

        $trip = $this->getTripForChallan((int) $tripId);

        if (!$trip) {

            $this->flashRedirect('error', 'Trip not found.', 'trips');

        }

        if ($trip['challan_generated']) {

            $challan = Database::fetchOne('SELECT id FROM delivery_challans WHERE trip_id = ? ORDER BY id DESC LIMIT 1', [(int) $tripId]);

            $this->flashRedirect('info', 'Challan already exists.', 'challans/' . ($challan['id'] ?? ''));

        }



        $existing = Database::fetchOne('SELECT id FROM delivery_challans WHERE trip_id = ? LIMIT 1', [(int) $tripId]);

        if ($existing) {

            Database::update('trips', ['challan_generated' => 1], 'id = ?', [(int) $tripId]);

            $this->flashRedirect('info', 'Challan already exists.', 'challans/' . $existing['id']);

        }



        $this->view('challans/preview', [

            'pageTitle'     => 'Preview Delivery Challan',

            'trip'          => $trip,

            'nextChallanNo' => AutoNumber::preview('challan'),

        ]);

    }



    /** One-click challan generation from trip data */

    public function generate(string $tripId): void

    {

        if (!$this->validateCsrf()) {

            $this->flashRedirect('error', 'Invalid request.', 'challans/preview/' . $tripId);

        }



        $this->persistFromTrip((int) $tripId);

    }



    /** Insert challan from trip data (CSRF must be validated by caller) */

    private function persistFromTrip(int $tripId): void

    {

        $trip = Database::fetchOne(

            'SELECT t.*, d.name as driver_name,
                    COALESCE(v.vehicle_number, t.tractor_number) as fleet_number
             FROM trips t
             LEFT JOIN drivers d ON d.id = t.driver_id
             LEFT JOIN vehicles v ON v.id = t.vehicle_id
             WHERE t.id = ? AND t.deleted_at IS NULL',

            [$tripId]

        );



        if (!$trip) {

            $this->flashRedirect('error', 'Trip not found.', 'trips');

        }



        if ($trip['challan_generated']) {

            $challan = Database::fetchOne('SELECT id FROM delivery_challans WHERE trip_id = ? ORDER BY id DESC LIMIT 1', [$tripId]);

            $this->flashRedirect('info', 'Challan already generated for this trip.', $challan ? 'challans/' . $challan['id'] : 'trips/' . $tripId);

        }



        $existing = Database::fetchOne('SELECT id FROM delivery_challans WHERE trip_id = ? LIMIT 1', [$tripId]);

        if ($existing) {

            Database::update('trips', ['challan_generated' => 1], 'id = ?', [$tripId]);

            $this->flashRedirect('info', 'Challan already exists.', 'challans/' . $existing['id']);

        }



        $owned = Database::beginTransactionIfNeeded();

        try {

            $challanNo = AutoNumber::next('challan');

            $challanDate = $_POST['challan_date'] ?? $trip['trip_date'];



            $challanId = Database::insert('delivery_challans', [

                'challan_no'    => $challanNo,

                'trip_id'       => $tripId,

                'challan_date'  => $challanDate,

                'customer_id'   => $trip['customer_id'],

                'material_id'   => $trip['material_id'],

                'quantity'      => $trip['quantity'],

                'unit'          => $trip['unit'],

                'vehicle_no'    => trim($_POST['vehicle_no'] ?? '') ?: ($trip['fleet_number'] ?? $trip['tractor_number'] ?? ''),

                'driver_name'   => trim($_POST['driver_name'] ?? '') ?: ($trip['driver_name'] ?? ''),

                'source'        => trim($_POST['source'] ?? '') ?: ($trip['source'] ?? ''),

                'destination'   => trim($_POST['destination'] ?? '') ?: ($trip['destination'] ?? ''),

                'receiver_name' => trim($_POST['receiver_name'] ?? ''),

                'remarks'       => trim($_POST['remarks'] ?? ''),

                'created_by'    => Auth::id(),

                'created_at'    => date('Y-m-d H:i:s'),

            ]);



            Database::update('trips', ['challan_generated' => 1], 'id = ?', [$tripId]);



            Database::commitIfNeeded($owned);

            ActivityLog::log(Auth::id(), 'create', "Created challan $challanNo", 'challans', $challanId);

            $this->flashRedirect('success', 'Delivery Challan generated successfully.', 'trips/' . $tripId);

        } catch (Exception $e) {

            Database::rollbackIfNeeded($owned);

            $this->flashRedirect('error', 'Failed to create challan: ' . $e->getMessage(), 'challans/preview/' . $tripId);

        }

    }



    /** Show challan details */

    public function show(string $id): void

    {

        $challan = $this->getChallanDetails((int) $id);

        if (!$challan) {

            $this->flashRedirect('error', 'Challan not found.', 'challans');

        }



        $this->view('challans/show', [

            'pageTitle' => 'Challan ' . $challan['challan_no'],

            'challan'   => $challan,

        ]);

    }



    /** PDF view (HTML print layout) */

    public function pdf(string $id): void

    {

        $challan = $this->getChallanDetails((int) $id);

        if (!$challan) {

            $this->flashRedirect('error', 'Challan not found.', 'challans');

        }



        $this->view('challans/print', [

            'pageTitle' => 'Challan ' . $challan['challan_no'],

            'challan'   => $challan,

            'autoPrint' => false,

        ], 'print');

    }



    /** Print view with auto-print */

    public function printView(string $id): void

    {

        $challan = $this->getChallanDetails((int) $id);

        if (!$challan) {

            $this->flashRedirect('error', 'Challan not found.', 'challans');

        }



        $this->view('challans/print', [

            'pageTitle' => 'Challan ' . $challan['challan_no'],

            'challan'   => $challan,

            'autoPrint' => true,

        ], 'print');

    }



    /** Get challan with related data */

    private function getChallanDetails(int $id): ?array

    {

        return Database::fetchOne(

            'SELECT dc.*, c.name as customer_name, c.mobile as customer_mobile, c.address as customer_address,

                    c.gst_number as customer_gst, m.name as material_name,
                    t.trip_no, t.trip_date, t.created_at as trip_time, t.rate, t.amount, t.remarks as trip_remarks,
                    COALESCE(v.vehicle_number, t.tractor_number) as trip_vehicle_no,
                    dr.name as trip_driver_name

             FROM delivery_challans dc

             JOIN customers c ON c.id = dc.customer_id

             JOIN materials m ON m.id = dc.material_id

             JOIN trips t ON t.id = dc.trip_id

             LEFT JOIN vehicles v ON v.id = t.vehicle_id

             LEFT JOIN drivers dr ON dr.id = t.driver_id

             WHERE dc.id = ?',

            [$id]

        );

    }



    /** Load trip with related names for challan generation */

    private function getTripForChallan(int $tripId): ?array

    {

        return Database::fetchOne(

            'SELECT t.*, c.name as customer_name, c.mobile as customer_mobile, c.address as customer_address,

                    m.name as material_name, d.name as driver_name, o.order_no,
                    COALESCE(v.vehicle_number, t.tractor_number) as fleet_number

             FROM trips t

             JOIN customers c ON c.id = t.customer_id

             JOIN materials m ON m.id = t.material_id

             LEFT JOIN drivers d ON d.id = t.driver_id

             LEFT JOIN vehicles v ON v.id = t.vehicle_id

             LEFT JOIN orders o ON o.id = t.order_id

             WHERE t.id = ? AND t.deleted_at IS NULL',

            [$tripId]

        );

    }

}


