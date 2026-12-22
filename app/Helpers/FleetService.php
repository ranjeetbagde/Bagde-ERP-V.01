<?php
/**
 * Fleet Service — production fleet intelligence.
 * All KPIs calculated from trips, diesel, labour, maintenance & assignments.
 * Never duplicates financial values.
 */

declare(strict_types=1);

class FleetService
{
    private const DOC_FIELDS = [
        'rc_expiry'        => 'RC',
        'insurance_expiry' => 'Insurance',
        'puc_expiry'       => 'PUC',
        'fitness_expiry'   => 'Fitness',
        'permit_expiry'    => 'Permit',
    ];

    // ─── Lifecycle ───────────────────────────────────────────────────

    /**
     * Resolve live lifecycle: sold → inactive → maintenance → breakdown → on_trip → available → active
     * Stored lifecycle_status is manual override for maintenance/breakdown/inactive/sold.
     */
    public static function liveStatus(array $vehicle, ?string $date = null): string
    {
        $date = $date ?? date('Y-m-d');
        $id = (int) $vehicle['id'];
        $stored = $vehicle['lifecycle_status'] ?? $vehicle['operational_status'] ?? 'active';

        if ($stored === 'sold') {
            return 'sold';
        }
        if ($stored === 'inactive' || empty($vehicle['is_active'])) {
            return 'inactive';
        }
        if ($stored === 'maintenance') {
            return 'maintenance';
        }
        if ($stored === 'breakdown') {
            return 'breakdown';
        }

        $onTrip = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips
             WHERE vehicle_id = ? AND trip_date = ? AND deleted_at IS NULL AND status != ?',
            [$id, $date, 'cancelled']
        );

        return $onTrip > 0 ? 'on_trip' : 'available';
    }

    /** Is vehicle dispatchable for a new trip? */
    public static function isDispatchable(array $vehicle): bool
    {
        $status = self::liveStatus($vehicle);
        return in_array($status, ['available', 'on_trip', 'active'], true)
            && !empty($vehicle['is_active'])
            && ($vehicle['lifecycle_status'] ?? 'active') !== 'sold';
    }

    // ─── Document alert engine ───────────────────────────────────────

    /** Classify days-left: green >30, yellow 15-30, orange 7-15, red expired */
    public static function documentAlertLevel(int $daysLeft): string
    {
        if ($daysLeft < 0) {
            return 'red';
        }
        if ($daysLeft <= 15) {
            return 'orange';
        }
        if ($daysLeft <= 30) {
            return 'yellow';
        }
        return 'green';
    }

    /** Fleet-wide document alert counters for dashboard */
    public static function documentAlertCounters(): array
    {
        $counters = ['green' => 0, 'yellow' => 0, 'orange' => 0, 'red' => 0];
        $vehicles = Database::fetchAll(
            'SELECT * FROM vehicles WHERE deleted_at IS NULL AND is_active = 1 AND lifecycle_status != ?',
            ['sold']
        );

        foreach ($vehicles as $v) {
            foreach (self::vehicleDocumentExpiries($v) as $doc) {
                if (isset($counters[$doc['alert_level']])) {
                    $counters[$doc['alert_level']]++;
                }
            }
        }
        return $counters;
    }

    public static function vehicleDocumentExpiries(array $vehicle): array
    {
        $docs = [];
        $today = strtotime(date('Y-m-d'));

        foreach (self::DOC_FIELDS as $field => $label) {
            $date = $vehicle[$field] ?? null;
            if (!$date) {
                continue;
            }
            $daysLeft = (int) floor((strtotime($date) - $today) / 86400);
            $level = self::documentAlertLevel($daysLeft);
            $docs[] = [
                'label'       => $label,
                'field'       => $field,
                'expiry_date' => $date,
                'days_left'   => $daysLeft,
                'alert_level' => $level,
                'status'      => $level === 'red' ? 'expired' : ($level === 'green' ? 'ok' : 'expiring'),
            ];
        }

        usort($docs, fn($a, $b) => ($a['days_left'] ?? 999) <=> ($b['days_left'] ?? 999));
        return $docs;
    }

    public static function documentAlerts(int $limit = 20): array
    {
        $alerts = [];
        $vehicles = Database::fetchAll(
            "SELECT * FROM vehicles WHERE deleted_at IS NULL AND is_active = 1 AND lifecycle_status NOT IN ('sold','inactive')"
        );

        foreach ($vehicles as $v) {
            foreach (self::vehicleDocumentExpiries($v) as $doc) {
                if ($doc['alert_level'] !== 'green') {
                    $alerts[] = array_merge($doc, [
                        'vehicle_id'     => (int) $v['id'],
                        'vehicle_number' => $v['vehicle_number'],
                    ]);
                }
            }
        }

        usort($alerts, fn($a, $b) => ($a['days_left'] ?? 999) <=> ($b['days_left'] ?? 999));
        return array_slice($alerts, 0, $limit);
    }

    public static function expiredDocuments(int $limit = 10): array
    {
        return array_values(array_filter(
            self::documentAlerts(50),
            fn($a) => $a['alert_level'] === 'red'
        ));
    }

    // ─── Maintenance scheduler ───────────────────────────────────────

    public static function maintenanceScheduler(): array
    {
        $today = date('Y-m-d');
        $weekEnd = date('Y-m-d', strtotime('+7 days'));

        $baseSql = 'SELECT vm.*, v.vehicle_number, v.id as vehicle_id
                    FROM vehicle_maintenance vm
                    JOIN vehicles v ON v.id = vm.vehicle_id
                    WHERE vm.deleted_at IS NULL AND v.deleted_at IS NULL
                    AND vm.next_service_due IS NOT NULL
                    AND vm.id = (
                        SELECT MAX(vm2.id) FROM vehicle_maintenance vm2
                        WHERE vm2.vehicle_id = vm.vehicle_id AND vm2.deleted_at IS NULL
                        AND vm2.next_service_due IS NOT NULL
                    )';

        return [
            'due_today' => Database::fetchAll($baseSql . ' AND vm.next_service_due = ?', [$today]),
            'due_week'  => Database::fetchAll(
                $baseSql . ' AND vm.next_service_due > ? AND vm.next_service_due <= ?',
                [$today, $weekEnd]
            ),
            'overdue'   => Database::fetchAll($baseSql . ' AND vm.next_service_due < ?', [$today]),
        ];
    }

    // ─── Fleet dashboard summary ─────────────────────────────────────

    public static function fleetSummary(): array
    {
        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');

        $totalFleet = self::countActiveFleet();
        $running = self::vehiclesOnTripToday($today);
        $maintenance = self::vehiclesInLifecycle('maintenance');
        $breakdown = self::vehiclesInLifecycle('breakdown');
        $inactive = self::vehiclesInLifecycle('inactive') + self::countInactiveFlag();
        $idle = max(0, $totalFleet - $running - $maintenance - $breakdown);

        $maint = self::maintenanceScheduler();
        $docCounters = self::documentAlertCounters();

        return [
            'total_fleet'            => $totalFleet,
            'running_vehicles'       => $running,
            'vehicles_running_list'  => self::vehiclesRunningToday($today),
            'idle_vehicles'          => $idle,
            'maintenance_vehicles'   => $maintenance,
            'breakdown_vehicles'     => $breakdown,
            'inactive_vehicles'      => $inactive,
            'document_alerts'        => self::documentAlerts(12),
            'document_counters'      => $docCounters,
            'expired_documents'      => self::expiredDocuments(8),
            'maintenance_due_today'  => $maint['due_today'],
            'maintenance_due_week'   => $maint['due_week'],
            'maintenance_overdue'    => $maint['overdue'],
            'top_profitable'         => self::topProfitableVehicles($monthStart, $today, 5),
            'highest_diesel'         => self::topDieselVehicles($monthStart, $today, 5),
            'lowest_utilization'     => self::lowestUtilizationVehicles($monthStart, $today, 5),
        ];
    }

    // ─── Vehicle profile ─────────────────────────────────────────────

    public static function vehicleProfile(int $vehicleId, array $vehicle, ?string $from = null, ?string $to = null): array
    {
        $from = $from ?: date('Y-m-01');
        $to = $to ?: date('Y-m-d');

        $costing = self::vehicleCosting($vehicleId, $from, $to);
        $util = self::utilizationMetrics($vehicleId, $from, $to);

        $activeTrips = Database::fetchAll(
            'SELECT t.id, t.trip_no, t.trip_date, t.destination, t.amount, t.net_profit,
                    t.challan_generated, t.invoice_generated, t.status, c.name as customer_name
             FROM trips t JOIN customers c ON c.id = t.customer_id
             WHERE t.vehicle_id = ? AND t.deleted_at IS NULL AND t.status != ?
             AND t.trip_date BETWEEN ? AND ?
             ORDER BY t.trip_date DESC, t.id DESC LIMIT 20',
            [$vehicleId, 'cancelled', $from, $to]
        );

        $pendingChallans = Database::fetchAll(
            'SELECT t.id, t.trip_no, t.trip_date, c.name as customer_name
             FROM trips t JOIN customers c ON c.id = t.customer_id
             WHERE t.vehicle_id = ? AND t.deleted_at IS NULL AND t.challan_generated = 0 AND t.status != ?
             ORDER BY t.trip_date DESC LIMIT 10',
            [$vehicleId, 'cancelled']
        );

        $lastTrip = Database::fetchOne(
            'SELECT id, trip_no, trip_date, destination, amount, net_profit
             FROM trips WHERE vehicle_id = ? AND deleted_at IS NULL AND status != ?
             ORDER BY trip_date DESC, id DESC LIMIT 1',
            [$vehicleId, 'cancelled']
        );

        $lastService = Database::fetchOne(
            'SELECT * FROM vehicle_maintenance WHERE vehicle_id = ? AND deleted_at IS NULL
             ORDER BY maintenance_date DESC LIMIT 1',
            [$vehicleId]
        );

        $runningOrders = (int) Database::fetchColumn(
            'SELECT COUNT(DISTINCT t.order_id) FROM trips t
             JOIN orders o ON o.id = t.order_id
             WHERE t.vehicle_id = ? AND t.deleted_at IS NULL AND o.status = ? AND o.deleted_at IS NULL',
            [$vehicleId, 'running']
        );

        return [
            'live_status'        => self::liveStatus($vehicle),
            'costing'            => $costing,
            'utilization'        => $util,
            'stats'              => array_merge($costing, $util, [
                'today_trips'    => self::tripCountOnDate($vehicleId, date('Y-m-d')),
                'month_trips'    => (int) ($costing['trip_count'] ?? 0),
                'total_trips'    => self::totalTripCount($vehicleId),
                'running_orders' => $runningOrders,
                'diesel_average' => ($costing['trip_count'] ?? 0) > 0
                    ? round(($costing['diesel_litres'] ?? 0) / $costing['trip_count'], 2) : 0,
            ]),
            'last_trip'          => $lastTrip,
            'last_service'       => $lastService,
            'active_trips'       => $activeTrips,
            'pending_challans'   => $pendingChallans,
            'maintenance_log'    => self::maintenanceHistory($vehicleId),
            'driver_history'     => self::driverHistory($vehicleId),
            'document_expiries'  => self::vehicleDocumentExpiries($vehicle),
            'timeline'           => self::vehicleTimeline($vehicleId),
            'date_from'          => $from,
            'date_to'            => $to,
        ];
    }

    /**
     * Vehicle P&L from operational records (date-filterable).
     * Net = Revenue − Diesel − Labour − Driver − Maintenance − Other
     */
    public static function vehicleCosting(int $vehicleId, string $from, string $to): array
    {
        $trips = Database::fetchOne(
            'SELECT COUNT(*) as trip_count,
                    COALESCE(SUM(amount), 0) as revenue,
                    COALESCE(SUM(diesel_amount), 0) as diesel_cost,
                    COALESCE(SUM(labour_cost), 0) as labour_cost,
                    COALESCE(SUM(driver_payment), 0) as driver_cost,
                    COALESCE(SUM(other_expense + royalty + loading_charge + unloading_charge), 0) as other_expenses,
                    COALESCE(SUM(diesel_litres), 0) as diesel_litres
             FROM trips
             WHERE vehicle_id = ? AND deleted_at IS NULL AND status != ?
             AND trip_date BETWEEN ? AND ?',
            [$vehicleId, 'cancelled', $from, $to]
        );

        $maintCost = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(cost), 0) FROM vehicle_maintenance
             WHERE vehicle_id = ? AND deleted_at IS NULL AND maintenance_date BETWEEN ? AND ?',
            [$vehicleId, $from, $to]
        );

        $purchaseDiesel = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM diesel_purchases
             WHERE vehicle_id = ? AND deleted_at IS NULL AND purchase_date BETWEEN ? AND ?
             AND (trip_id IS NULL OR trip_id = 0)',
            [$vehicleId, $from, $to]
        );

        $revenue = (float) ($trips['revenue'] ?? 0);
        $diesel = (float) ($trips['diesel_cost'] ?? 0) + $purchaseDiesel;
        $labour = (float) ($trips['labour_cost'] ?? 0);
        $driver = (float) ($trips['driver_cost'] ?? 0);
        $other = (float) ($trips['other_expenses'] ?? 0);
        $totalExpense = $diesel + $labour + $driver + $other + $maintCost;
        $netProfit = $revenue - $totalExpense;

        return [
            'trip_count'       => (int) ($trips['trip_count'] ?? 0),
            'revenue'          => $revenue,
            'diesel_cost'      => $diesel,
            'diesel_litres'    => (float) ($trips['diesel_litres'] ?? 0),
            'labour_cost'      => $labour,
            'driver_cost'      => $driver,
            'other_expenses'   => $other,
            'maintenance_cost' => $maintCost,
            'total_expense'    => $totalExpense,
            'net_profit'       => $netProfit,
        ];
    }

    /** Running days, idle days, revenue/day, profit/day */
    public static function utilizationMetrics(int $vehicleId, string $from, string $to): array
    {
        $runningDays = (int) Database::fetchColumn(
            'SELECT COUNT(DISTINCT trip_date) FROM trips
             WHERE vehicle_id = ? AND deleted_at IS NULL AND status != ?
             AND trip_date BETWEEN ? AND ?',
            [$vehicleId, 'cancelled', $from, $to]
        );

        $totalDays = max(1, (int) ((strtotime($to) - strtotime($from)) / 86400) + 1);
        $idleDays = max(0, $totalDays - $runningDays);
        $utilPct = round(($runningDays / $totalDays) * 100, 1);

        $costing = self::vehicleCosting($vehicleId, $from, $to);
        $revenuePerDay = $runningDays > 0 ? round($costing['revenue'] / $runningDays, 2) : 0;
        $profitPerDay = $runningDays > 0 ? round($costing['net_profit'] / $runningDays, 2) : 0;

        return [
            'running_days'    => $runningDays,
            'idle_days'       => $idleDays,
            'total_days'      => $totalDays,
            'utilization_pct' => $utilPct,
            'revenue_per_day' => $revenuePerDay,
            'profit_per_day'  => $profitPerDay,
        ];
    }

    // ─── Timeline (from operational records + event log) ─────────────

    public static function vehicleTimeline(int $vehicleId, int $limit = 30): array
    {
        $events = [];

        // Trips
        $trips = Database::fetchAll(
            'SELECT id, trip_no, trip_date, status, destination, created_at
             FROM trips WHERE vehicle_id = ? AND deleted_at IS NULL AND status != ?
             ORDER BY trip_date DESC, id DESC LIMIT 20',
            [$vehicleId, 'cancelled']
        );
        foreach ($trips as $t) {
            $events[] = [
                'type'  => 'trip_dispatched',
                'date'  => $t['trip_date'],
                'title' => 'Trip Dispatched — ' . $t['trip_no'],
                'detail'=> $t['destination'] ?: 'Delivery',
                'link'  => 'trips/' . $t['id'],
                'sort'  => $t['trip_date'] . ' ' . ($t['created_at'] ?? ''),
            ];
            if (($t['status'] ?? '') === 'completed') {
                $events[] = [
                    'type'  => 'trip_completed',
                    'date'  => $t['trip_date'],
                    'title' => 'Trip Completed — ' . $t['trip_no'],
                    'detail'=> '',
                    'link'  => 'trips/' . $t['id'],
                    'sort'  => $t['trip_date'] . ' 2',
                ];
            }
        }

        // Maintenance
        foreach (self::maintenanceHistory($vehicleId, 10) as $m) {
            $events[] = [
                'type'  => 'maintenance',
                'date'  => $m['maintenance_date'],
                'title' => 'Maintenance — ' . $m['maintenance_type'],
                'detail'=> ($m['vendor'] ? $m['vendor'] . ' · ' : '') . format_money($m['cost']),
                'link'  => null,
                'sort'  => $m['maintenance_date'],
            ];
        }

        // Driver assignments
        foreach (self::driverHistory($vehicleId, 10) as $a) {
            $events[] = [
                'type'  => 'driver_assigned',
                'date'  => $a['assigned_date'],
                'title' => 'Driver Assigned — ' . $a['driver_name'],
                'detail'=> '',
                'link'  => 'drivers/' . $a['driver_id'],
                'sort'  => $a['assigned_date'],
            ];
            if ($a['released_date']) {
                $events[] = [
                    'type'  => 'driver_released',
                    'date'  => $a['released_date'],
                    'title' => 'Driver Released — ' . $a['driver_name'],
                    'detail'=> '',
                    'link'  => null,
                    'sort'  => $a['released_date'],
                ];
            }
        }

        // Logged events (documents, status)
        $logged = Database::fetchAll(
            'SELECT * FROM vehicle_events WHERE vehicle_id = ? ORDER BY event_date DESC LIMIT 15',
            [$vehicleId]
        );
        foreach ($logged as $e) {
            $events[] = [
                'type'  => $e['event_type'],
                'date'  => date('Y-m-d', strtotime($e['event_date'])),
                'title' => $e['title'],
                'detail'=> $e['description'] ?? '',
                'link'  => null,
                'sort'  => $e['event_date'],
            ];
        }

        usort($events, fn($a, $b) => strcmp($b['sort'], $a['sort']));
        return array_slice($events, 0, $limit);
    }

    // ─── Driver assignment history ───────────────────────────────────

    public static function syncDriverAssignment(int $vehicleId, ?int $oldDriverId, ?int $newDriverId, ?int $userId = null): void
    {
        if ($oldDriverId === $newDriverId) {
            return;
        }

        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');

        if ($oldDriverId) {
            Database::query(
                'UPDATE vehicle_driver_assignments SET released_date = ?
                 WHERE vehicle_id = ? AND driver_id = ? AND released_date IS NULL',
                [$today, $vehicleId, $oldDriverId]
            );
            $oldName = Database::fetchColumn('SELECT name FROM drivers WHERE id = ?', [$oldDriverId]);
            self::logEvent($vehicleId, 'driver_released', $now, 'Driver Released — ' . ($oldName ?: ''), null, null, $userId);
        }

        if ($newDriverId) {
            Database::insert('vehicle_driver_assignments', [
                'vehicle_id'    => $vehicleId,
                'driver_id'     => $newDriverId,
                'assigned_date' => $today,
                'created_by'    => $userId,
                'created_at'    => $now,
            ]);
            $newName = Database::fetchColumn('SELECT name FROM drivers WHERE id = ?', [$newDriverId]);
            self::logEvent($vehicleId, 'driver_assigned', $now, 'Driver Assigned — ' . ($newName ?: ''), 'driver', $newDriverId, $userId);
        }
    }

    public static function driverHistory(int $vehicleId, int $limit = 20): array
    {
        return Database::fetchAll(
            'SELECT vda.*, d.name as driver_name, d.mobile as driver_mobile
             FROM vehicle_driver_assignments vda
             JOIN drivers d ON d.id = vda.driver_id
             WHERE vda.vehicle_id = ?
             ORDER BY vda.assigned_date DESC, vda.id DESC LIMIT ?',
            [$vehicleId, $limit]
        );
    }

    // ─── Trip lifecycle hooks ────────────────────────────────────────

    public static function onTripDispatched(int $vehicleId, int $tripId, string $tripNo): void
    {
        self::logEvent(
            $vehicleId,
            'trip_dispatched',
            date('Y-m-d H:i:s'),
            'Trip Dispatched — ' . $tripNo,
            'trip',
            $tripId,
            Auth::id()
        );
    }

    public static function onTripCompleted(int $vehicleId, int $tripId, string $tripNo): void
    {
        self::logEvent(
            $vehicleId,
            'trip_completed',
            date('Y-m-d H:i:s'),
            'Trip Completed — ' . $tripNo,
            'trip',
            $tripId,
            Auth::id()
        );
    }

    // ─── Vehicle report ──────────────────────────────────────────────

    public static function vehicleReport(string $from, string $to): array
    {
        $vehicles = Database::fetchAll(
            'SELECT v.*, d.name as driver_name FROM vehicles v
             LEFT JOIN drivers d ON d.id = v.current_driver_id
             WHERE v.deleted_at IS NULL ORDER BY v.vehicle_number'
        );

        $rows = [];
        foreach ($vehicles as $v) {
            $id = (int) $v['id'];
            $costing = self::vehicleCosting($id, $from, $to);
            $util = self::utilizationMetrics($id, $from, $to);
            $totalCost = $costing['total_expense'];
            $roi = $totalCost > 0 ? round(($costing['net_profit'] / $totalCost) * 100, 1) : 0;

            $rows[] = array_merge($v, [
                'live_status'      => self::liveStatus($v),
                'trip_count'       => $costing['trip_count'],
                'revenue'          => $costing['revenue'],
                'expenses'         => $costing['total_expense'],
                'profit'           => $costing['net_profit'],
                'diesel_litres'    => $costing['diesel_litres'],
                'maintenance_cost' => $costing['maintenance_cost'],
                'utilization_pct'  => $util['utilization_pct'],
                'running_days'     => $util['running_days'],
                'idle_days'        => $util['idle_days'],
                'revenue_per_day'  => $util['revenue_per_day'],
                'profit_per_day'   => $util['profit_per_day'],
                'roi_pct'          => $roi,
            ]);
        }

        usort($rows, fn($a, $b) => $b['profit'] <=> $a['profit']);
        return $rows;
    }

    /** Filter fleet list for index page */
    public static function filterFleet(array $filters, int $page = 1, int $perPage = ITEMS_PER_PAGE): array
    {
        $sql = 'SELECT v.*, d.name as driver_name FROM vehicles v
                LEFT JOIN drivers d ON d.id = v.current_driver_id
                WHERE v.deleted_at IS NULL';
        $params = [];

        if (!empty($filters['search'])) {
            $s = $filters['search'];
            $sql .= ' AND (v.vehicle_number LIKE ? OR v.registration_number LIKE ? OR v.brand_model LIKE ?)';
            $params[] = "%$s%"; $params[] = "%$s%"; $params[] = "%$s%";
        }
        if (!empty($filters['vehicle_type'])) {
            $sql .= ' AND v.vehicle_type = ?';
            $params[] = $filters['vehicle_type'];
        }
        if (!empty($filters['driver_id'])) {
            $sql .= ' AND v.current_driver_id = ?';
            $params[] = (int) $filters['driver_id'];
        }
        if (!empty($filters['lifecycle'])) {
            if ($filters['lifecycle'] === 'inactive') {
                $sql .= ' AND (v.lifecycle_status = ? OR v.is_active = 0)';
                $params[] = 'inactive';
            } else {
                $sql .= ' AND v.lifecycle_status = ?';
                $params[] = $filters['lifecycle'];
            }
        }
        if (!empty($filters['maintenance_due'])) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM vehicle_maintenance vm
                WHERE vm.vehicle_id = v.id AND vm.deleted_at IS NULL AND vm.next_service_due IS NOT NULL
                AND vm.next_service_due <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
            )';
        }
        if (!empty($filters['insurance_due'])) {
            $sql .= ' AND v.insurance_expiry IS NOT NULL AND v.insurance_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)';
        }
        if (!empty($filters['permit_due'])) {
            $sql .= ' AND v.permit_expiry IS NOT NULL AND v.permit_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)';
        }

        $countSql = str_replace('SELECT v.*, d.name as driver_name', 'SELECT COUNT(*)', $sql);
        $total = (int) Database::fetchColumn($countSql, $params);

        $offset = ($page - 1) * $perPage;
        $sql .= ' ORDER BY v.vehicle_number ASC LIMIT ? OFFSET ?';
        $params[] = $perPage;
        $params[] = $offset;

        $items = Database::fetchAll($sql, $params);
        foreach ($items as &$v) {
            $v['live_status'] = self::liveStatus($v);
            $v['utilization_pct'] = self::utilizationMetrics((int) $v['id'], date('Y-m-01'), date('Y-m-d'))['utilization_pct'];
            foreach (self::vehicleDocumentExpiries($v) as $doc) {
                if ($doc['field'] === 'insurance_expiry') {
                    $v['insurance_alert'] = $doc;
                    break;
                }
            }
        }
        unset($v);

        if (!empty($filters['live_status'])) {
            $items = array_values(array_filter($items, fn($v) => $v['live_status'] === $filters['live_status']));
        }

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    public static function resolveVehicleNumber(?int $vehicleId): string
    {
        if (!$vehicleId) {
            return '';
        }
        return (string) Database::fetchColumn(
            'SELECT vehicle_number FROM vehicles WHERE id = ? AND deleted_at IS NULL',
            [$vehicleId]
        );
    }

    public static function logEvent(
        int $vehicleId,
        string $type,
        string $eventDate,
        string $title,
        ?string $refType = null,
        ?int $refId = null,
        ?int $userId = null,
        ?string $description = null
    ): void {
        Database::insert('vehicle_events', [
            'vehicle_id'     => $vehicleId,
            'event_type'     => $type,
            'event_date'     => $eventDate,
            'reference_type' => $refType,
            'reference_id'   => $refId,
            'title'          => $title,
            'description'    => $description,
            'created_by'     => $userId,
            'created_at'     => date('Y-m-d H:i:s'),
        ]);
    }

    public static function logDocumentUpdate(int $vehicleId, ?int $userId = null): void
    {
        Database::update('vehicles', [
            'documents_updated_at' => date('Y-m-d H:i:s'),
            'updated_at'           => date('Y-m-d H:i:s'),
        ], 'id = ?', [$vehicleId]);

        self::logEvent($vehicleId, 'document_updated', date('Y-m-d H:i:s'), 'Documents Updated', null, null, $userId);
    }

    // ─── Private helpers ─────────────────────────────────────────────

    private static function countActiveFleet(): int
    {
        return (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM vehicles WHERE deleted_at IS NULL AND is_active = 1 AND lifecycle_status NOT IN ('sold','inactive')"
        );
    }

    private static function countInactiveFlag(): int
    {
        return (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM vehicles WHERE deleted_at IS NULL AND is_active = 0 AND lifecycle_status NOT IN ('sold')"
        );
    }

    private static function vehiclesOnTripToday(string $date): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(DISTINCT vehicle_id) FROM trips
             WHERE trip_date = ? AND vehicle_id IS NOT NULL AND deleted_at IS NULL AND status != ?',
            [$date, 'cancelled']
        );
    }

    private static function vehiclesRunningToday(string $date): array
    {
        return Database::fetchAll(
            'SELECT DISTINCT v.id, v.vehicle_number, d.name as driver_name,
                    COUNT(t.id) as trips_today
             FROM trips t
             JOIN vehicles v ON v.id = t.vehicle_id
             LEFT JOIN drivers d ON d.id = v.current_driver_id
             WHERE t.trip_date = ? AND t.deleted_at IS NULL AND t.status != ?
             GROUP BY v.id ORDER BY trips_today DESC LIMIT 10',
            [$date, 'cancelled']
        );
    }

    private static function vehiclesInLifecycle(string $status): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM vehicles WHERE deleted_at IS NULL AND lifecycle_status = ?',
            [$status]
        );
    }

    private static function topProfitableVehicles(string $from, string $to, int $limit): array
    {
        $rows = Database::fetchAll(
            'SELECT v.id, v.vehicle_number, COALESCE(SUM(t.amount), 0) as revenue,
                    COALESCE(SUM(t.diesel_amount + t.labour_cost + t.driver_payment + t.other_expense + t.royalty + t.loading_charge + t.unloading_charge), 0) as trip_expenses,
                    COALESCE(SUM(t.net_profit), 0) as trip_profit
             FROM vehicles v
             LEFT JOIN trips t ON t.vehicle_id = v.id AND t.deleted_at IS NULL AND t.status != ?
             AND t.trip_date BETWEEN ? AND ?
             WHERE v.deleted_at IS NULL AND v.is_active = 1
             GROUP BY v.id ORDER BY trip_profit DESC LIMIT ?',
            ['cancelled', $from, $to, $limit]
        );

        foreach ($rows as &$r) {
            $maint = (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(cost), 0) FROM vehicle_maintenance
                 WHERE vehicle_id = ? AND deleted_at IS NULL AND maintenance_date BETWEEN ? AND ?',
                [(int) $r['id'], $from, $to]
            );
            $r['profit'] = (float) $r['revenue'] - (float) $r['trip_expenses'] - $maint;
        }
        unset($r);

        return $rows;
    }

    private static function topDieselVehicles(string $from, string $to, int $limit): array
    {
        return Database::fetchAll(
            'SELECT v.id, v.vehicle_number, COALESCE(SUM(t.diesel_litres), 0) as diesel_litres
             FROM vehicles v
             LEFT JOIN trips t ON t.vehicle_id = v.id AND t.deleted_at IS NULL AND t.status != ?
             AND t.trip_date BETWEEN ? AND ?
             WHERE v.deleted_at IS NULL AND v.is_active = 1
             GROUP BY v.id ORDER BY diesel_litres DESC LIMIT ?',
            ['cancelled', $from, $to, $limit]
        );
    }

    private static function lowestUtilizationVehicles(string $from, string $to, int $limit): array
    {
        $vehicles = Database::fetchAll(
            'SELECT id, vehicle_number FROM vehicles WHERE deleted_at IS NULL AND is_active = 1'
        );
        $scored = [];
        foreach ($vehicles as $v) {
            $util = self::utilizationMetrics((int) $v['id'], $from, $to);
            $scored[] = array_merge($v, $util);
        }
        usort($scored, fn($a, $b) => ($a['utilization_pct'] ?? 0) <=> ($b['utilization_pct'] ?? 0));
        return array_slice($scored, 0, $limit);
    }

    private static function tripCountOnDate(int $vehicleId, string $date): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE vehicle_id = ? AND trip_date = ? AND deleted_at IS NULL AND status != ?',
            [$vehicleId, $date, 'cancelled']
        );
    }

    private static function totalTripCount(int $vehicleId): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips WHERE vehicle_id = ? AND deleted_at IS NULL AND status != ?',
            [$vehicleId, 'cancelled']
        );
    }

    private static function maintenanceHistory(int $vehicleId, int $limit = 15): array
    {
        return Database::fetchAll(
            'SELECT * FROM vehicle_maintenance WHERE vehicle_id = ? AND deleted_at IS NULL
             ORDER BY maintenance_date DESC LIMIT ?',
            [$vehicleId, $limit]
        );
    }
}
