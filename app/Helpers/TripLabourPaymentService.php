<?php
/**
 * Per-trip labour payment — add/edit/reverse with ledger recalculation and audit trail.
 */

declare(strict_types=1);

class TripLabourPaymentService
{
    /** @return array{labour_cost: float, labours: list<array{labour_id: int, amount: float, labour_name?: string}>, trip_no?: string, net_profit?: float} */
    public static function snapshot(array $trip): array
    {
        $labours = [];
        foreach ($trip['labours'] ?? [] as $row) {
            $labours[] = [
                'labour_id'   => (int) $row['labour_id'],
                'labour_name' => (string) ($row['labour_name'] ?? ''),
                'amount'      => round((float) ($row['amount'] ?? 0), 2),
            ];
        }

        return [
            'correction_type' => 'trip_labour_payment',
            'trip_id'         => (int) ($trip['id'] ?? 0),
            'trip_no'         => (string) ($trip['trip_no'] ?? ''),
            'labour_cost'     => TripLabourService::sumLabourCost($labours),
            'net_profit'      => round((float) ($trip['net_profit'] ?? 0), 2),
            'total_expense'   => round((float) ($trip['total_expense'] ?? 0), 2),
            'labours'         => $labours,
        ];
    }

    /**
     * @param list<array{labour_id: int, amount: float, is_override?: int}> $labours
     */
    public static function save(int $tripId, array $labours, ?string $reason = null): void
    {
        $model = new TripModel();
        $trip = $model->getTripDetails($tripId);
        if (!$trip) {
            throw new RuntimeException('Trip not found.');
        }

        if (!TripAccessService::canManageLabourPayment($trip)) {
            throw new RuntimeException('You do not have permission to manage labour payment for this trip.');
        }

        $wasCompleted = TripAccessService::isCompleted($trip);
        $oldSnapshot = self::snapshot($trip);

        if (TripAccessService::requiresCorrectionReason($trip)) {
            FinancialLockService::validateReason((string) $reason);
            FinancialLockService::assertUnlocked();
        }

        $labours = self::mergePaidLabours($tripId, $labours);
        $data = self::tripDataFromExisting($trip, $labours);
        $model->updateTrip($tripId, $data, $labours, true);

        $newTrip = $model->getTripDetails($tripId);
        if (!$newTrip) {
            return;
        }

        if ($wasCompleted || TripAccessService::mustLogCorrection()) {
            self::logCorrection($tripId, $oldSnapshot, self::snapshot($newTrip), (string) $reason);
        }

        ActivityLog::log(
            Auth::id(),
            'update',
            'Updated trip labour payment' . ($wasCompleted ? ' (post-completion correction)' : ''),
            'trips',
            $tripId
        );
    }

    public static function reverse(int $tripId, string $reason): void
    {
        $trip = (new TripModel())->getTripDetails($tripId);
        if (!$trip) {
            throw new RuntimeException('Trip not found.');
        }
        if (!TripAccessService::canReverseLabourPayment($trip)) {
            throw new RuntimeException('You do not have permission to reverse labour payment for this trip.');
        }

        if (TripLabourService::hasPaidRows($tripId)) {
            throw new RuntimeException(
                'Cannot reverse labour: some assignments were settled via weekly payment.'
            );
        }

        FinancialLockService::validateReason($reason);
        FinancialLockService::assertUnlocked();

        $oldSnapshot = self::snapshot($trip);
        $data = self::tripDataFromExisting($trip, []);

        (new TripModel())->updateTrip($tripId, $data, [], true);

        $newTrip = (new TripModel())->getTripDetails($tripId);
        if ($newTrip) {
            self::logCorrection($tripId, $oldSnapshot, self::snapshot($newTrip), $reason, 'reverse');
        }

        ActivityLog::log(Auth::id(), 'update', 'Reversed trip labour payment', 'trips', $tripId);
    }

    /** @return list<array{labour_id: int, amount: float, is_override: int}> */
    public static function parseLaboursFromPost(array $post, array $existingLabourIds = []): array
    {
        $labours = [];
        $requestedIds = array_filter(array_map('intval', $post['labour_ids'] ?? []));
        $allowedIds = array_flip(
            TripLabourService::resolveActiveLabourIds($requestedIds, $existingLabourIds)
        );

        foreach ($post['labour_ids'] ?? [] as $i => $labourId) {
            if (!$labourId) {
                continue;
            }

            $labourId = (int) $labourId;
            if (!isset($allowedIds[$labourId])) {
                continue;
            }

            $labours[] = [
                'labour_id'   => $labourId,
                'amount'      => (float) (($post['labour_amounts'] ?? [])[$i] ?? 0),
                'is_override' => isset(($post['labour_override'] ?? [])[$i]) ? 1 : 0,
            ];
        }

        return $labours;
    }

    /** Build update payload from existing trip row — labour_cost derived from assignments. */
    public static function tripDataFromExisting(array $trip, array $labours): array
    {
        $data = [
            'trip_date'        => $trip['trip_date'],
            'customer_id'      => (int) $trip['customer_id'],
            'order_id'         => (int) ($trip['order_id'] ?? 0) ?: null,
            'material_id'      => (int) $trip['material_id'],
            'quantity'         => (float) $trip['quantity'],
            'unit'             => (string) $trip['unit'],
            'rate'             => (float) $trip['rate'],
            'source'           => (string) ($trip['source'] ?? ''),
            'destination'      => (string) ($trip['destination'] ?? ''),
            'vehicle_id'       => !empty($trip['vehicle_id']) ? (int) $trip['vehicle_id'] : null,
            'driver_id'        => !empty($trip['driver_id']) ? (int) $trip['driver_id'] : null,
            'driver_payment'   => (float) ($trip['driver_payment'] ?? 0),
            'diesel_litres'    => (float) ($trip['diesel_litres'] ?? 0),
            'diesel_amount'    => (float) ($trip['diesel_amount'] ?? 0),
            'royalty'          => (float) ($trip['royalty'] ?? 0),
            'loading_charge'   => (float) ($trip['loading_charge'] ?? 0),
            'unloading_charge' => (float) ($trip['unloading_charge'] ?? 0),
            'other_expense'    => (float) ($trip['other_expense'] ?? 0),
            'remarks'          => (string) ($trip['remarks'] ?? ''),
        ];

        return TripLabourService::applyLabourCostToData($data, $labours);
    }

    /**
     * @param list<array{labour_id: int, amount: float, is_override?: int}> $labours
     * @return list<array{labour_id: int, amount: float, is_override: int}>
     */
    private static function mergePaidLabours(int $tripId, array $labours): array
    {
        $paidRows = TripLabourService::paidRowsForTrip($tripId);
        if ($paidRows === []) {
            return $labours;
        }

        $byLabourId = [];
        foreach ($labours as $row) {
            $byLabourId[(int) $row['labour_id']] = $row;
        }

        foreach ($paidRows as $paid) {
            $labourId = (int) $paid['labour_id'];
            if (!isset($byLabourId[$labourId])) {
                $byLabourId[$labourId] = [
                    'labour_id'   => $labourId,
                    'amount'      => (float) $paid['amount'],
                    'is_override' => (int) ($paid['is_override'] ?? 0),
                ];
            }
        }

        return array_values($byLabourId);
    }

    private static function logCorrection(
        int $tripId,
        array $oldSnapshot,
        array $newSnapshot,
        string $reason,
        string $action = 'edit'
    ): void {
        $reason = trim($reason);
        if ($reason === '') {
            $reason = $action === 'reverse'
                ? 'Labour payment reversed on completed trip'
                : 'Labour payment corrected on completed trip';
        }

        AccountingCorrectionService::logCorrection(
            'system',
            $tripId,
            $action,
            array_merge($oldSnapshot, ['old_amount' => $oldSnapshot['labour_cost'] ?? 0]),
            array_merge($newSnapshot, ['new_amount' => $newSnapshot['labour_cost'] ?? 0]),
            $reason
        );
    }
}
