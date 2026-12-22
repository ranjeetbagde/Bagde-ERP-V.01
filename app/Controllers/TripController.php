<?php
/**
 * Trip Controller - Most important module
 */

declare(strict_types=1);

class TripController extends Controller
{
    private TripModel $model;

    public function __construct()
    {
        $this->model = new TripModel();
    }

    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $from = $this->query('from');
        $to = $this->query('to');
        $search = $this->query('search');
        $result = $this->model->getList($page, $from, $to, $search);

        $this->view('trips/index', [
            'pageTitle'  => 'Trips',
            'trips'      => $result['items'],
            'pagination' => $result,
            'from'       => $from,
            'to'         => $to,
            'search'     => $search,
        ]);
    }

    public function create(): void
    {
        $drivers = Database::fetchAll('SELECT id, name, mobile FROM drivers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name');
        $vehicles = Database::fetchAll(
            'SELECT v.id, v.vehicle_number, v.vehicle_type, v.current_driver_id, d.name as driver_name
             FROM vehicles v LEFT JOIN drivers d ON d.id = v.current_driver_id
             WHERE v.deleted_at IS NULL AND v.is_active = 1 ORDER BY v.vehicle_number'
        );
        $labours = Database::fetchAll('SELECT id, name, mobile, is_active FROM labours WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name');
        $nextTripNo = AutoNumber::preview('trip');
        $dispatchableOrders = (new OrderModel())->getDispatchableOrders();
        $preselectedOrderId = (int) ($this->query('order_id') ?: 0);

        $this->view('trips/form', [
            'pageTitle'          => 'New Trip',
            'trip'               => null,
            'customers'          => [],
            'materials'          => [],
            'drivers'            => $drivers,
            'vehicles'           => $vehicles,
            'labours'            => $labours,
            'nextTripNo'         => $nextTripNo,
            'dispatchableOrders' => $dispatchableOrders,
            'isAdmin'            => Auth::role() === 'admin',
            'preselectedOrderId' => $preselectedOrderId,
        ]);
    }

    public function store(): void
    {
        if (!$this->validateCsrf()) $this->flashRedirect('error', 'Invalid request.', 'trips/create');

        $orderId = (int) ($_POST['order_id'] ?? 0);
        if (!$orderId) {
            $this->flashRedirect('error', 'Please select an order first.', 'trips/create');
        }

        $isAdmin = Auth::role() === 'admin';
        $orderModel = new OrderModel();

        try {
            $prefill = $orderModel->assertDispatchable($orderId);
        } catch (RuntimeException $e) {
            $this->flashRedirect('error', $e->getMessage(), 'trips/create');
        }

        $defaults = $prefill['prefill'];

        $data = [
            'trip_date'        => $isAdmin ? ($_POST['trip_date'] ?? date('Y-m-d')) : date('Y-m-d'),
            'customer_id'      => $isAdmin ? (int) ($_POST['customer_id'] ?? $defaults['customer_id']) : (int) $defaults['customer_id'],
            'order_id'         => $orderId,
            'material_id'      => $isAdmin ? (int) ($_POST['material_id'] ?? $defaults['material_id']) : (int) $defaults['material_id'],
            'quantity'         => $isAdmin ? (float) ($_POST['quantity'] ?? $defaults['quantity']) : (float) $defaults['quantity'],
            'unit'             => $isAdmin ? ($_POST['unit'] ?? $defaults['unit']) : $defaults['unit'],
            'rate'             => $isAdmin ? (float) ($_POST['rate'] ?? $defaults['rate']) : (float) $defaults['rate'],
            'source'           => $isAdmin ? trim($_POST['source'] ?? '') : (string) $defaults['source'],
            'destination'      => $isAdmin ? trim($_POST['destination'] ?? '') : (string) $defaults['destination'],
            'vehicle_id'       => (int) ($_POST['vehicle_id'] ?? 0) ?: null,
            'driver_id'        => (int) ($_POST['driver_id'] ?? 0) ?: null,
            'driver_payment'   => (float) ($_POST['driver_payment'] ?? 0),
            'diesel_litres'    => (float) ($_POST['diesel_litres'] ?? 0),
            'diesel_amount'    => (float) ($_POST['diesel_amount'] ?? 0),
            'royalty'          => (float) ($_POST['royalty'] ?? 0),
            'loading_charge'   => (float) ($_POST['loading_charge'] ?? 0),
            'unloading_charge' => (float) ($_POST['unloading_charge'] ?? 0),
            'other_expense'    => (float) ($_POST['other_expense'] ?? 0),
            'labour_cost'      => $isAdmin ? (float) ($_POST['labour_cost'] ?? $defaults['labour_charge']) : (float) $defaults['labour_charge'],
            'remarks'          => trim($_POST['remarks'] ?? ''),
            'status'           => 'pending',
        ];

        if (!$data['customer_id'] || !$data['material_id']) {
            $this->flashRedirect('error', 'Customer and material are required.', 'trips/create');
        }

        if ($data['quantity'] <= 0) {
            $this->flashRedirect('error', 'Trip quantity must be greater than zero.', 'trips/create');
        }

        if (empty($data['vehicle_id'])) {
            $this->flashRedirect('error', 'Vehicle is required for every trip.', 'trips/create');
        }

        // Parse labour assignments (batch validation — no N+1)
        $labours = [];
        $labourIds = $_POST['labour_ids'] ?? [];
        $labourAmounts = $_POST['labour_amounts'] ?? [];
        $requestedIds = array_filter(array_map('intval', $labourIds));
        $allowedIds = array_flip(TripLabourService::resolveActiveLabourIds($requestedIds));
        foreach ($labourIds as $i => $labourId) {
            if (!$labourId) {
                continue;
            }
            $labourId = (int) $labourId;
            if (!isset($allowedIds[$labourId])) {
                continue;
            }
            $labours[] = [
                'labour_id'   => $labourId,
                'amount'      => (float) ($labourAmounts[$i] ?? 0),
                'is_override' => isset($_POST['labour_override'][$i]) ? 1 : 0,
            ];
        }

        try {
            $id = $this->model->createTrip($data, $labours);
            ActivityLog::log(Auth::id(), 'create', 'Created trip', 'trips', $id);
            $this->flashRedirect('success', 'Trip saved successfully.', 'trips/' . $id);
        } catch (Exception $e) {
            $this->flashRedirect('error', 'Failed to save trip: ' . $e->getMessage(), 'trips/create');
        }
    }

    public function show(string $id): void
    {
        $trip = $this->model->getTripDetails((int) $id);
        if (!$trip) $this->flashRedirect('error', 'Trip not found.', 'trips');

        $context = OperationsService::tripContext((int) $id, $trip);

        $this->view('trips/show', [
            'pageTitle' => 'Trip ' . $trip['trip_no'],
            'trip'      => $trip,
            'context'   => $context,
        ]);
    }

    public function edit(string $id): void
    {
        $trip = $this->model->getTripDetails((int) $id);
        if (!$trip) $this->flashRedirect('error', 'Trip not found.', 'trips');

        if (!TripAccessService::canEditFullTrip($trip)) {
            $this->flashRedirect(
                'error',
                TripAccessService::isCompleted($trip)
                    ? 'Completed trips are view-only for operators. Use Labour Payment correction if you have admin access.'
                    : 'You do not have permission to edit this trip.',
                'trips/' . $id
            );
        }

        $customers = Database::fetchAll('SELECT id, name FROM customers WHERE deleted_at IS NULL ORDER BY name');
        $materials = Database::fetchAll('SELECT id, name, unit FROM materials WHERE deleted_at IS NULL ORDER BY name');
        $drivers = Database::fetchAll('SELECT id, name FROM drivers WHERE deleted_at IS NULL ORDER BY name');
        $vehicles = Database::fetchAll(
            'SELECT v.id, v.vehicle_number, v.current_driver_id, d.name as driver_name
             FROM vehicles v LEFT JOIN drivers d ON d.id = v.current_driver_id
             WHERE v.deleted_at IS NULL AND v.is_active = 1 ORDER BY v.vehicle_number'
        );
        $assignedIds = array_map(
            static fn(array $tl): int => (int) $tl['labour_id'],
            $trip['labours'] ?? []
        );
        if ($assignedIds) {
            $idList = implode(',', array_map('intval', $assignedIds));
            $labours = Database::fetchAll(
                "SELECT id, name, mobile, is_active FROM labours
                 WHERE deleted_at IS NULL AND (is_active = 1 OR id IN ($idList))
                 ORDER BY is_active DESC, name"
            );
        } else {
            $labours = Database::fetchAll(
                'SELECT id, name, mobile, is_active FROM labours WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
            );
        }

        $this->view('trips/form', [
            'pageTitle' => 'Edit Trip',
            'trip'      => $trip,
            'customers' => $customers,
            'materials' => $materials,
            'drivers'   => $drivers,
            'vehicles'  => $vehicles,
            'labours'   => $labours,
        ]);
    }

    public function update(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'trips/' . $id . '/edit');
        }

        $tripDetails = $this->model->getTripDetails((int) $id);
        if (!$tripDetails) {
            $this->flashRedirect('error', 'Trip not found.', 'trips');
        }
        if (!TripAccessService::canEditFullTrip($tripDetails)) {
            $this->flashRedirect(
                'error',
                'You do not have permission to edit this trip.',
                'trips/' . $id
            );
        }

        $data = [
            'trip_date'        => $_POST['trip_date'] ?? date('Y-m-d'),
            'customer_id'      => (int) ($_POST['customer_id'] ?? 0),
            'order_id'         => (int) ($_POST['order_id'] ?? 0) ?: null,
            'material_id'      => (int) ($_POST['material_id'] ?? 0),
            'quantity'         => (float) ($_POST['quantity'] ?? 1),
            'unit'             => $_POST['unit'] ?? 'trip',
            'rate'             => (float) ($_POST['rate'] ?? 0),
            'source'           => trim($_POST['source'] ?? ''),
            'destination'      => trim($_POST['destination'] ?? ''),
            'vehicle_id'       => (int) ($_POST['vehicle_id'] ?? 0) ?: null,
            'driver_id'        => (int) ($_POST['driver_id'] ?? 0) ?: null,
            'driver_payment'   => (float) ($_POST['driver_payment'] ?? 0),
            'diesel_litres'    => (float) ($_POST['diesel_litres'] ?? 0),
            'diesel_amount'    => (float) ($_POST['diesel_amount'] ?? 0),
            'royalty'          => (float) ($_POST['royalty'] ?? 0),
            'loading_charge'   => (float) ($_POST['loading_charge'] ?? 0),
            'unloading_charge' => (float) ($_POST['unloading_charge'] ?? 0),
            'other_expense'    => (float) ($_POST['other_expense'] ?? 0),
            'labour_cost'      => (float) ($_POST['labour_cost'] ?? 0),
            'remarks'          => trim($_POST['remarks'] ?? ''),
        ];

        $existingLabourIds = array_map(
            static fn(array $tl): int => (int) $tl['labour_id'],
            $tripDetails['labours'] ?? []
        );

        $requestedIds = array_filter(array_map('intval', $_POST['labour_ids'] ?? []));
        $allowedIds = array_flip(TripLabourService::resolveActiveLabourIds($requestedIds, $existingLabourIds));

        $labours = [];
        foreach ($_POST['labour_ids'] ?? [] as $i => $labourId) {
            if (!$labourId) {
                continue;
            }
            $labourId = (int) $labourId;
            if (!isset($allowedIds[$labourId])) {
                continue;
            }
            $labours[] = [
                'labour_id'   => $labourId,
                'amount'      => (float) (($_POST['labour_amounts'] ?? [])[$i] ?? 0),
                'is_override' => isset(($_POST['labour_override'] ?? [])[$i]) ? 1 : 0,
            ];
        }

        try {
            if (empty($data['vehicle_id'])) {
                throw new RuntimeException('Vehicle is required for every trip.');
            }
            if (TripAccessService::isCompleted($tripDetails)) {
                FinancialLockService::assertTripNotFinanciallyLockedForFullEdit($tripDetails);
            }
            $this->model->updateTrip((int) $id, $data, $labours);
            ActivityLog::log(Auth::id(), 'update', 'Updated trip', 'trips', (int) $id);
            $this->flashRedirect('success', 'Trip updated with ledger reversal applied.', 'trips/' . $id);
        } catch (Exception $e) {
            $this->flashRedirect('error', 'Failed to update trip: ' . $e->getMessage(), 'trips/' . $id . '/edit');
        }
    }

    public function delete(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'trips');
        }

        try {
            $this->model->cancelTrip((int) $id);
            ActivityLog::log(Auth::id(), 'delete', 'Cancelled trip with ledger reversal', 'trips', (int) $id);
            $this->flashRedirect('success', 'Trip cancelled and all financial entries reversed.', 'trips');
        } catch (Exception $e) {
            $this->flashRedirect('error', 'Failed to cancel trip: ' . $e->getMessage(), 'trips');
        }
    }

    /** Dedicated labour payment form — works on completed trips for admin/manager. */
    public function labourPaymentForm(string $id): void
    {
        $trip = $this->model->getTripDetails((int) $id);
        if (!$trip) {
            $this->flashRedirect('error', 'Trip not found.', 'trips');
        }
        if (!TripAccessService::canManageLabourPayment($trip)) {
            $this->flashRedirect('error', 'You do not have permission to manage labour payment for this trip.', 'trips/' . $id);
        }

        $assignedIds = array_map(
            static fn(array $tl): int => (int) $tl['labour_id'],
            $trip['labours'] ?? []
        );
        if ($assignedIds) {
            $idList = implode(',', array_map('intval', $assignedIds));
            $labours = Database::fetchAll(
                "SELECT id, name, mobile, is_active FROM labours
                 WHERE deleted_at IS NULL AND (is_active = 1 OR id IN ($idList))
                 ORDER BY is_active DESC, name"
            );
        } else {
            $labours = Database::fetchAll(
                'SELECT id, name, mobile, is_active FROM labours WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
            );
        }

        $this->view('trips/labour_payment', [
            'pageTitle'              => TripAccessService::labourPaymentButtonLabel($trip),
            'trip'                   => $trip,
            'labours'                => $labours,
            'requiresReason'         => TripAccessService::requiresCorrectionReason($trip),
            'canReverse'             => TripAccessService::canReverseLabourPayment($trip),
            'isCompleted'            => TripAccessService::isCompleted($trip),
        ]);
    }

    public function labourPaymentStore(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'trips/' . $id . '/labour-payment');
        }

        $trip = $this->model->getTripDetails((int) $id);
        if (!$trip) {
            $this->flashRedirect('error', 'Trip not found.', 'trips');
        }

        $existingLabourIds = array_map(
            static fn(array $tl): int => (int) $tl['labour_id'],
            $trip['labours'] ?? []
        );
        $labours = TripLabourPaymentService::parseLaboursFromPost($_POST, $existingLabourIds);
        $reason = trim($_POST['correction_reason'] ?? '');

        try {
            TripLabourPaymentService::save((int) $id, $labours, $reason);
            $this->flashRedirect(
                'success',
                TripAccessService::isCompleted($trip)
                    ? 'Labour payment saved. Trip cost, profit, and ledgers recalculated.'
                    : 'Labour payment saved.',
                'trips/' . $id
            );
        } catch (Exception $e) {
            $this->flashRedirect('error', $e->getMessage(), 'trips/' . $id . '/labour-payment');
        }
    }

    public function labourPaymentReverse(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'trips/' . $id);
        }

        $reason = trim($_POST['correction_reason'] ?? '');

        try {
            TripLabourPaymentService::reverse((int) $id, $reason);
            $this->flashRedirect('success', 'Labour payment reversed. Financials recalculated.', 'trips/' . $id);
        } catch (Exception $e) {
            $this->flashRedirect('error', $e->getMessage(), 'trips/' . $id . '/labour-payment');
        }
    }

    /** Mark trip as completed */
    public function complete(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'trips/' . $id);
        }

        try {
            $this->model->completeTrip((int) $id);
            ActivityLog::log(Auth::id(), 'update', 'Marked trip as completed', 'trips', (int) $id);
            $trip = $this->model->getTripDetails((int) $id);
            if ($trip && empty($trip['challan_generated'])) {
                $this->flashRedirect('success', 'Trip marked completed. Generate delivery challan next.', 'challans/preview/' . $id);
            } else {
                $this->flashRedirect('success', 'Trip marked as completed.', 'trips/' . $id);
            }
        } catch (Exception $e) {
            $this->flashRedirect('error', 'Failed to complete trip: ' . $e->getMessage(), 'trips/' . $id);
        }
    }
}
