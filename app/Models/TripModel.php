<?php
/**
 * Trip Model - Core business module with reversible ledger entries
 */

declare(strict_types=1);

class TripModel extends Model
{
    protected string $table = 'trips';

    /** Get trips with filters */
    public function getList(int $page = 1, ?string $from = null, ?string $to = null, ?string $search = null): array
    {
        $offset = ($page - 1) * ITEMS_PER_PAGE;
        $sql = 'SELECT t.*, c.name as customer_name, m.name as material_name, d.name as driver_name,
                       v.vehicle_number as fleet_number
                FROM trips t
                JOIN customers c ON c.id = t.customer_id
                JOIN materials m ON m.id = t.material_id
                LEFT JOIN drivers d ON d.id = t.driver_id
                LEFT JOIN vehicles v ON v.id = t.vehicle_id
                WHERE t.deleted_at IS NULL';
        $params = [];

        if ($from) { $sql .= ' AND t.trip_date >= ?'; $params[] = $from; }
        if ($to) { $sql .= ' AND t.trip_date <= ?'; $params[] = $to; }
        if ($search) {
            $sql .= ' AND (t.trip_no LIKE ? OR c.name LIKE ? OR t.tractor_number LIKE ?)';
            $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
        }

        $sql .= ' ORDER BY t.trip_date DESC, t.id DESC LIMIT ? OFFSET ?';
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;

        $items = Database::fetchAll($sql, $params);

        $countSql = 'SELECT COUNT(*) FROM trips t JOIN customers c ON c.id = t.customer_id WHERE t.deleted_at IS NULL';
        $countParams = [];
        if ($from) { $countSql .= ' AND t.trip_date >= ?'; $countParams[] = $from; }
        if ($to) { $countSql .= ' AND t.trip_date <= ?'; $countParams[] = $to; }
        if ($search) {
            $countSql .= ' AND (t.trip_no LIKE ? OR c.name LIKE ? OR t.tractor_number LIKE ?)';
            $countParams[] = "%$search%"; $countParams[] = "%$search%"; $countParams[] = "%$search%";
        }

        $total = (int) Database::fetchColumn($countSql, $countParams);

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => ITEMS_PER_PAGE,
            'total_pages' => (int) ceil($total / ITEMS_PER_PAGE),
        ];
    }

    /** Calculate trip amounts — labour_cost must already be synced from trip_labours. */
    public function calculateAmounts(array $data): array
    {
        $amount = (float) $data['quantity'] * (float) $data['rate'];
        $dieselAmount = (float) ($data['diesel_amount'] ?? 0);
        $royalty = (float) ($data['royalty'] ?? 0);
        $loading = (float) ($data['loading_charge'] ?? 0);
        $unloading = (float) ($data['unloading_charge'] ?? 0);
        $other = (float) ($data['other_expense'] ?? 0);
        $labourCost = round((float) ($data['labour_cost'] ?? 0), 2);
        $driverPayment = (float) ($data['driver_payment'] ?? 0);
        $linkedExpense = round((float) ($data['linked_expense'] ?? 0), 2);
        $totalExpense = round($dieselAmount + $royalty + $loading + $unloading + $other + $labourCost + $driverPayment + $linkedExpense, 2);

        return [
            'amount'        => round($amount, 2),
            'total_expense' => $totalExpense,
            'net_profit'    => round($amount - $totalExpense, 2),
        ];
    }

    /** Sync labour_cost from trip_labours before expense/profit calculation. */
    private function syncLabourFromRows(array $data, array $labours): array
    {
        return TripLabourService::applyLabourCostToData($data, $labours);
    }

    /**
     * Create trip with full business logic and reversible ledger foundation.
     */
    public function createTrip(array $data, array $labours = []): int
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            // Validate order quantity if linked
            if (!empty($data['order_id'])) {
                $orderModel = new OrderModel();
                if (!$orderModel->validateTripQuantity((int) $data['order_id'], (float) $data['quantity'])) {
                    throw new RuntimeException('Trip quantity exceeds order remaining quantity.');
                }
            }

            $tripNo = AutoNumber::next('trip');
            $data = $this->syncLabourFromRows($data, $labours);
            $amounts = $this->calculateAmounts($data);
            $vehicleId = !empty($data['vehicle_id']) ? (int) $data['vehicle_id'] : null;
            $tractorNumber = FleetService::resolveVehicleNumber($vehicleId);

            $tripId = $this->create(array_merge([
                'trip_no'          => $tripNo,
                'trip_date'        => $data['trip_date'],
                'customer_id'      => $data['customer_id'],
                'order_id'         => $data['order_id'] ?: null,
                'material_id'      => $data['material_id'],
                'quantity'         => $data['quantity'],
                'unit'             => $data['unit'],
                'rate'             => $data['rate'],
                'source'           => $data['source'] ?? '',
                'destination'      => $data['destination'] ?? '',
                'tractor_number'   => $tractorNumber,
                'vehicle_id'       => $vehicleId,
                'driver_id'        => $data['driver_id'] ?: null,
                'driver_payment'   => (float) ($data['driver_payment'] ?? 0),
                'diesel_litres'    => $data['diesel_litres'] ?? 0,
                'diesel_amount'    => $data['diesel_amount'] ?? 0,
                'royalty'          => $data['royalty'] ?? 0,
                'loading_charge'   => $data['loading_charge'] ?? 0,
                'unloading_charge' => $data['unloading_charge'] ?? 0,
                'other_expense'    => $data['other_expense'] ?? 0,
                'labour_cost'      => $data['labour_cost'],
                'remarks'          => $data['remarks'] ?? '',
                'status'           => $data['status'] ?? 'pending',
                'created_by'       => Auth::id(),
            ], $amounts));

            // Save trip labours
            foreach ($labours as $labour) {
                if (empty($labour['labour_id'])) {
                    continue;
                }
                Database::insert('trip_labours', [
                    'trip_id'     => $tripId,
                    'labour_id'   => $labour['labour_id'],
                    'amount'      => $labour['amount'],
                    'is_override' => $labour['is_override'] ?? 0,
                ]);
            }

            $allLabours = TripLabourService::rowsForTrip($tripId);
            $data = $this->syncLabourFromRows($data, $allLabours);
            $data = TripProfitService::applyCanonicalCosts($data, $tripId);
            $this->update($tripId, $this->calculateAmounts($data) + [
                'labour_cost'   => $data['labour_cost'],
                'diesel_amount' => $data['diesel_amount'] ?? 0,
                'diesel_litres' => $data['diesel_litres'] ?? 0,
            ]);

            LedgerService::applyTripFinancials($tripId, $data, $allLabours, $tripNo);

            // Update order progress
            if (!empty($data['order_id'])) {
                (new OrderModel())->recalculateProgress((int) $data['order_id']);
            }

            Database::commitIfNeeded($owned);
            if ($vehicleId) {
                FleetService::onTripDispatched($vehicleId, $tripId, $tripNo);
            }
            return $tripId;
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /**
     * Update trip — reverse old financials, apply new.
     */
    public function updateTrip(int $tripId, array $data, array $labours = [], bool $labourCorrection = false): void
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $trip = $this->getTripDetails($tripId);
            if (!$trip) {
                throw new RuntimeException('Trip not found.');
            }

            if (!$labourCorrection) {
                FinancialLockService::assertTripNotFinanciallyLockedForFullEdit($trip);
            }

            if (!empty($data['order_id'])) {
                $orderModel = new OrderModel();
                $order = $orderModel->find((int) $data['order_id']);
                if ($order) {
                    $progress = OperationsService::orderProgress((int) $data['order_id'], $order);
                    $remaining = $progress['remaining_qty'];
                    if ((int) $data['order_id'] === (int) ($trip['order_id'] ?? 0)) {
                        $remaining += (float) $trip['quantity'];
                    }
                    if ((float) $data['quantity'] > $remaining + 0.001) {
                        throw new RuntimeException('Trip quantity exceeds order remaining quantity.');
                    }
                }
            }

            $oldOrderId = $trip['order_id'];

            $paidRows = TripLabourService::paidRowsForTrip($tripId);
            TripLabourService::assertPaidRowsPreserved($paidRows, $labours);

            LedgerService::reverseTripFinancials($trip, 'Trip edited');

            if (TripLabourService::hasSettlementColumns()) {
                Database::query(
                    'DELETE FROM trip_labours WHERE trip_id = ? AND (labour_payment_id IS NULL OR labour_payment_id = 0)',
                    [$tripId]
                );
            } else {
                Database::query('DELETE FROM trip_labours WHERE trip_id = ?', [$tripId]);
            }

            $paidLabourIds = array_map(static fn(array $r): int => (int) $r['labour_id'], $paidRows);
            $vehicleId = !empty($data['vehicle_id']) ? (int) $data['vehicle_id'] : null;
            $tractorNumber = FleetService::resolveVehicleNumber($vehicleId);

            foreach ($labours as $labour) {
                if (empty($labour['labour_id'])) {
                    continue;
                }
                if (in_array((int) $labour['labour_id'], $paidLabourIds, true)) {
                    continue;
                }
                Database::insert('trip_labours', [
                    'trip_id'     => $tripId,
                    'labour_id'   => $labour['labour_id'],
                    'amount'      => $labour['amount'],
                    'is_override' => $labour['is_override'] ?? 0,
                ]);
            }

            $allLabours = TripLabourService::rowsForTrip($tripId);
            $data = $this->syncLabourFromRows($data, $allLabours);
            $data = TripProfitService::applyCanonicalCosts($data, $tripId);
            $amounts = $this->calculateAmounts($data);

            $this->update($tripId, array_merge([
                'trip_date'        => $data['trip_date'],
                'source'           => $data['source'] ?? '',
                'destination'      => $data['destination'] ?? '',
                'tractor_number'   => $tractorNumber,
                'vehicle_id'       => $vehicleId,
                'driver_id'        => $data['driver_id'] ?: null,
                'quantity'         => $data['quantity'],
                'rate'             => $data['rate'],
                'driver_payment'   => (float) ($data['driver_payment'] ?? 0),
                'diesel_litres'    => $data['diesel_litres'] ?? 0,
                'diesel_amount'    => $data['diesel_amount'] ?? 0,
                'royalty'          => $data['royalty'] ?? 0,
                'loading_charge'   => $data['loading_charge'] ?? 0,
                'unloading_charge' => $data['unloading_charge'] ?? 0,
                'other_expense'    => $data['other_expense'] ?? 0,
                'labour_cost'      => $data['labour_cost'],
                'remarks'          => $data['remarks'] ?? '',
            ], $amounts));

            LedgerService::applyTripFinancials($tripId, $data, $allLabours, $trip['trip_no']);

            // Recalculate order progress for old and new order
            if ($oldOrderId) {
                (new OrderModel())->recalculateProgress((int) $oldOrderId);
            }
            if (!empty($data['order_id']) && (int) $data['order_id'] !== (int) $oldOrderId) {
                (new OrderModel())->recalculateProgress((int) $data['order_id']);
            } elseif (!empty($data['order_id'])) {
                (new OrderModel())->recalculateProgress((int) $data['order_id']);
            }

            Database::commitIfNeeded($owned);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /**
     * Mark trip as completed (delivery confirmed).
     */
    public function completeTrip(int $tripId): void
    {
        $trip = $this->getTripDetails($tripId);
        if (!$trip) {
            throw new RuntimeException('Trip not found.');
        }
        if ($trip['status'] === 'cancelled') {
            throw new RuntimeException('Cancelled trips cannot be completed.');
        }
        if ($trip['status'] === 'completed') {
            return;
        }

        $this->update($tripId, [
            'status'     => 'completed',
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        if (!empty($trip['vehicle_id'])) {
            FleetService::onTripCompleted((int) $trip['vehicle_id'], $tripId, $trip['trip_no']);
        }

        if (!empty($trip['order_id'])) {
            (new OrderModel())->recalculateProgress((int) $trip['order_id']);
        }
    }

    /**
     * Soft-delete trip with full ledger reversal.
     */
    public function cancelTrip(int $tripId): void
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $trip = $this->getTripDetails($tripId);
            if (!$trip) {
                throw new RuntimeException('Trip not found.');
            }

            LedgerService::reverseTripFinancials($trip, 'Trip deleted');
            TripProfitService::unlinkSourcesOnCancel($tripId);

            $this->update($tripId, ['status' => 'cancelled']);
            $this->delete($tripId);

            if (!empty($trip['order_id'])) {
                (new OrderModel())->recalculateProgress((int) $trip['order_id']);
            }

            Database::commitIfNeeded($owned);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** Get trip with related data */
    public function getTripDetails(int $id): ?array
    {
        $trip = Database::fetchOne(
            'SELECT t.*, c.name as customer_name, c.mobile as customer_mobile,
                    m.name as material_name, d.name as driver_name,
                    o.order_no, v.id as fleet_id, v.vehicle_number as fleet_number
             FROM trips t
             JOIN customers c ON c.id = t.customer_id
             JOIN materials m ON m.id = t.material_id
             LEFT JOIN drivers d ON d.id = t.driver_id
             LEFT JOIN orders o ON o.id = t.order_id
             LEFT JOIN vehicles v ON v.id = t.vehicle_id
             WHERE t.id = ? AND t.deleted_at IS NULL',
            [$id]
        );

        if ($trip) {
            $trip['labours'] = Database::fetchAll(
                'SELECT tl.*, l.name as labour_name FROM trip_labours tl
                 JOIN labours l ON l.id = tl.labour_id WHERE tl.trip_id = ?',
                [$id]
            );
        }

        return $trip;
    }
}
