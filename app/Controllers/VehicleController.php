<?php
/**
 * Vehicle Controller — Fleet Management Center (Production)
 */

declare(strict_types=1);

class VehicleController extends Controller
{
    public function index(): void
    {
        $page = (int) ($this->query('page') ?: 1);
        $filters = [
            'search'          => $this->query('search'),
            'live_status'     => $this->query('live_status'),
            'lifecycle'       => $this->query('lifecycle'),
            'vehicle_type'    => $this->query('vehicle_type'),
            'driver_id'       => $this->query('driver_id'),
            'maintenance_due' => $this->query('maintenance_due'),
            'insurance_due'   => $this->query('insurance_due'),
            'permit_due'      => $this->query('permit_due'),
        ];

        $result = FleetService::filterFleet($filters, $page);
        $fleet = FleetService::fleetSummary();
        $drivers = Database::fetchAll(
            'SELECT id, name FROM drivers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );

        $this->view('vehicles/index', [
            'pageTitle'  => 'Fleet',
            'vehicles'   => $result['items'],
            'fleet'      => $fleet,
            'drivers'    => $drivers,
            'filters'    => $filters,
            'pagination' => $result,
        ]);
    }

    public function create(): void
    {
        $drivers = Database::fetchAll(
            'SELECT id, name, mobile FROM drivers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );
        $this->view('vehicles/form', [
            'pageTitle' => 'Add Vehicle',
            'vehicle'   => null,
            'drivers'   => $drivers,
        ]);
    }

    public function store(): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'vehicles/create');
        }

        $data = $this->parseVehiclePost();
        $validator = new Validator($data);
        $validator->required('vehicle_number');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('vehicles/create');
        }

        $exists = Database::fetchColumn(
            'SELECT id FROM vehicles WHERE UPPER(vehicle_number) = UPPER(?) AND deleted_at IS NULL',
            [$data['vehicle_number']]
        );
        if ($exists) {
            $this->flashRedirect('error', 'Vehicle number already exists.', 'vehicles/create');
        }

        $driverId = $data['current_driver_id'];
        unset($data['current_driver_id']);

        $data['created_at'] = date('Y-m-d H:i:s');
        $id = Database::insert('vehicles', $data);

        if ($driverId) {
            Database::update('vehicles', ['current_driver_id' => $driverId], 'id = ?', [$id]);
            FleetService::syncDriverAssignment((int) $id, null, (int) $driverId, Auth::id());
        }

        ActivityLog::log(Auth::id(), 'create', 'Added vehicle: ' . $data['vehicle_number'], 'vehicles', $id);
        $this->flashRedirect('success', 'Vehicle added to fleet.', 'vehicles/' . $id);
    }

    public function show(string $id): void
    {
        $vehicle = Database::fetchOne(
            'SELECT v.*, d.name as driver_name, d.mobile as driver_mobile
             FROM vehicles v LEFT JOIN drivers d ON d.id = v.current_driver_id
             WHERE v.id = ? AND v.deleted_at IS NULL',
            [(int) $id]
        );
        if (!$vehicle) {
            $this->flashRedirect('error', 'Vehicle not found.', 'vehicles');
        }

        $from = $this->query('from') ?: date('Y-m-01');
        $to = $this->query('to') ?: date('Y-m-d');
        $profile = FleetService::vehicleProfile((int) $id, $vehicle, $from, $to);

        $this->view('vehicles/show', [
            'pageTitle' => $vehicle['vehicle_number'],
            'vehicle'   => $vehicle,
            'profile'   => $profile,
            'from'      => $from,
            'to'        => $to,
        ]);
    }

    public function edit(string $id): void
    {
        $vehicle = Database::fetchOne('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$vehicle) {
            $this->flashRedirect('error', 'Vehicle not found.', 'vehicles');
        }

        $drivers = Database::fetchAll(
            'SELECT id, name, mobile FROM drivers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name'
        );

        $this->view('vehicles/form', [
            'pageTitle' => 'Edit Vehicle',
            'vehicle'   => $vehicle,
            'drivers'   => $drivers,
        ]);
    }

    public function update(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'vehicles/' . $id . '/edit');
        }

        $vehicle = Database::fetchOne('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$vehicle) {
            $this->flashRedirect('error', 'Vehicle not found.', 'vehicles');
        }

        $data = $this->parseVehiclePost();
        $validator = new Validator($data);
        $validator->required('vehicle_number');

        if (!$validator->passes()) {
            Session::flash('error', $validator->firstError());
            $this->redirect('vehicles/' . $id . '/edit');
        }

        $exists = Database::fetchColumn(
            'SELECT id FROM vehicles WHERE UPPER(vehicle_number) = UPPER(?) AND id != ? AND deleted_at IS NULL',
            [$data['vehicle_number'], (int) $id]
        );
        if ($exists) {
            $this->flashRedirect('error', 'Vehicle number already exists.', 'vehicles/' . $id . '/edit');
        }

        $newDriverId = $data['current_driver_id'];
        unset($data['current_driver_id']);

        $data['updated_at'] = date('Y-m-d H:i:s');
        $data['is_active'] = isset($_POST['is_active']) ? 1 : 0;
        $data['current_driver_id'] = $newDriverId;

        // Detect document field changes
        $docFields = ['rc_expiry', 'insurance_expiry', 'puc_expiry', 'fitness_expiry', 'permit_expiry'];
        $docsChanged = false;
        foreach ($docFields as $f) {
            if (($vehicle[$f] ?? null) != ($data[$f] ?? null)) {
                $docsChanged = true;
                break;
            }
        }

        $oldLifecycle = $vehicle['lifecycle_status'] ?? $vehicle['operational_status'] ?? 'active';
        $lifecycleChanged = ($data['lifecycle_status'] ?? 'active') !== $oldLifecycle;

        Database::update('vehicles', $data, 'id = ?', [(int) $id]);

        FleetService::syncDriverAssignment(
            (int) $id,
            $vehicle['current_driver_id'] ? (int) $vehicle['current_driver_id'] : null,
            $newDriverId ? (int) $newDriverId : null,
            Auth::id()
        );

        if ($docsChanged) {
            FleetService::logDocumentUpdate((int) $id, Auth::id());
        }

        if ($lifecycleChanged) {
            FleetService::logEvent(
                (int) $id,
                'status_changed',
                date('Y-m-d H:i:s'),
                'Status → ' . ucfirst($data['lifecycle_status']),
                null,
                null,
                Auth::id()
            );
        }

        ActivityLog::log(Auth::id(), 'update', 'Updated vehicle: ' . $data['vehicle_number'], 'vehicles', (int) $id);
        $this->flashRedirect('success', 'Vehicle updated.', 'vehicles/' . $id);
    }

    public function maintenanceForm(string $id): void
    {
        $vehicle = Database::fetchOne(
            'SELECT id, vehicle_number, current_odometer FROM vehicles WHERE id = ? AND deleted_at IS NULL',
            [(int) $id]
        );
        if (!$vehicle) {
            $this->flashRedirect('error', 'Vehicle not found.', 'vehicles');
        }

        $this->view('vehicles/maintenance', [
            'pageTitle' => 'Maintenance — ' . $vehicle['vehicle_number'],
            'vehicle'   => $vehicle,
        ]);
    }

    public function storeMaintenance(string $id): void
    {
        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'vehicles/' . $id . '/maintenance');
        }

        $vehicle = Database::fetchOne('SELECT id, vehicle_number FROM vehicles WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$vehicle) {
            $this->flashRedirect('error', 'Vehicle not found.', 'vehicles');
        }

        $reminderBy = $_POST['reminder_by'] ?? 'date';
        $data = [
            'vehicle_id'               => (int) $id,
            'maintenance_date'         => $_POST['maintenance_date'] ?? date('Y-m-d'),
            'maintenance_type'         => trim($_POST['maintenance_type'] ?? ''),
            'description'              => trim($_POST['description'] ?? ''),
            'vendor'                   => trim($_POST['vendor'] ?? ''),
            'cost'                     => (float) ($_POST['cost'] ?? 0),
            'next_service_due'         => $_POST['next_service_due'] ?: null,
            'reminder_by'              => in_array($reminderBy, ['date', 'odometer', 'engine_hours'], true) ? $reminderBy : 'date',
            'next_service_odometer'    => (int) ($_POST['next_service_odometer'] ?? 0) ?: null,
            'next_service_engine_hours'=> (int) ($_POST['next_service_engine_hours'] ?? 0) ?: null,
            'odometer'                 => (int) ($_POST['odometer'] ?? 0) ?: null,
            'created_by'               => Auth::id(),
            'created_at'               => date('Y-m-d H:i:s'),
        ];

        if ($data['maintenance_type'] === '') {
            $this->flashRedirect('error', 'Maintenance type is required.', 'vehicles/' . $id . '/maintenance');
        }

        $maintId = Database::insert('vehicle_maintenance', $data);

        if ($data['odometer']) {
            Database::update('vehicles', [
                'current_odometer' => $data['odometer'],
                'updated_at'       => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $id]);
        }

        if (in_array(strtolower($data['maintenance_type']), ['repair', 'breakdown', 'service'], true)) {
            Database::update('vehicles', [
                'lifecycle_status' => 'maintenance',
                'updated_at'       => date('Y-m-d H:i:s'),
            ], 'id = ?', [(int) $id]);
        }

        FleetService::logEvent(
            (int) $id,
            'maintenance',
            $data['maintenance_date'] . ' 12:00:00',
            'Maintenance — ' . $data['maintenance_type'],
            'maintenance',
            $maintId,
            Auth::id(),
            $data['vendor'] ?: null
        );

        ActivityLog::log(Auth::id(), 'create', 'Maintenance for ' . $vehicle['vehicle_number'], 'vehicles', $maintId);
        $this->flashRedirect('success', 'Maintenance record saved.', 'vehicles/' . $id);
    }

    public function apiList(): void
    {
        $vehicles = Database::fetchAll(
            'SELECT v.id, v.vehicle_number, v.vehicle_type, v.lifecycle_status,
                    d.name as driver_name, v.current_driver_id
             FROM vehicles v
             LEFT JOIN drivers d ON d.id = v.current_driver_id
             WHERE v.deleted_at IS NULL AND v.is_active = 1 AND v.lifecycle_status NOT IN (?, ?)
             ORDER BY v.vehicle_number',
            ['sold', 'inactive']
        );

        foreach ($vehicles as &$v) {
            $v['live_status'] = FleetService::liveStatus($v);
            $v['dispatchable'] = FleetService::isDispatchable($v);
        }
        unset($v);

        $this->json(['vehicles' => $vehicles]);
    }

    private function parseVehiclePost(): array
    {
        $lifecycle = $_POST['lifecycle_status'] ?? 'active';
        if (!in_array($lifecycle, ['active', 'maintenance', 'breakdown', 'inactive', 'sold'], true)) {
            $lifecycle = 'active';
        }

        return [
            'vehicle_number'      => strtoupper(trim($_POST['vehicle_number'] ?? '')),
            'vehicle_type'        => $_POST['vehicle_type'] ?? 'tractor',
            'brand_model'         => trim($_POST['brand_model'] ?? ''),
            'registration_number' => trim($_POST['registration_number'] ?? ''),
            'rc_expiry'           => $_POST['rc_expiry'] ?: null,
            'insurance_expiry'    => $_POST['insurance_expiry'] ?: null,
            'puc_expiry'          => $_POST['puc_expiry'] ?: null,
            'fitness_expiry'      => $_POST['fitness_expiry'] ?: null,
            'permit_expiry'       => $_POST['permit_expiry'] ?: null,
            'owner_name'          => trim($_POST['owner_name'] ?? ''),
            'current_driver_id'   => (int) ($_POST['current_driver_id'] ?? 0) ?: null,
            'lifecycle_status'    => $lifecycle,
            'sold_date'           => $_POST['sold_date'] ?: null,
            'current_odometer'    => (int) ($_POST['current_odometer'] ?? 0) ?: null,
            'notes'               => trim($_POST['notes'] ?? ''),
        ];
    }
}
