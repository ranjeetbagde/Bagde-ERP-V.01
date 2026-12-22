<?php
/**
 * Canonical trip P&L rebuild.
 *
 * Source of truth:
 * - Labour: SUM(trip_labours.amount) → trips.labour_cost cache
 * - Diesel: if active diesel_purchases.trip_id exist, SUM(purchases) overrides
 *           trips.diesel_amount (no double-count). Else manual trip diesel_amount.
 * - Linked expenses: SUM(expenses where trip_id) added to total_expense
 *           without mutating trips.other_expense (manual field).
 * - Other trip cost fields (royalty, loading, unloading, driver_payment, other_expense)
 *   remain as stored on the trip row.
 */

declare(strict_types=1);

class TripProfitService
{
    /**
     * Active diesel purchases linked to a trip.
     *
     * @return array{amount: float, litres: float, count: int, has_purchases: bool}
     */
    public static function linkedDieselTotals(int $tripId): array
    {
        if ($tripId <= 0) {
            return ['amount' => 0.0, 'litres' => 0.0, 'count' => 0, 'has_purchases' => false];
        }

        $row = Database::fetchOne(
            'SELECT COALESCE(SUM(amount), 0) as amount, COALESCE(SUM(litres), 0) as litres, COUNT(*) as cnt
             FROM diesel_purchases
             WHERE trip_id = ? AND deleted_at IS NULL',
            [$tripId]
        );

        $count = (int) ($row['cnt'] ?? 0);

        return [
            'amount'        => round((float) ($row['amount'] ?? 0), 2),
            'litres'        => round((float) ($row['litres'] ?? 0), 2),
            'count'         => $count,
            'has_purchases' => $count > 0,
        ];
    }

    public static function linkedExpenseTotal(int $tripId): float
    {
        if ($tripId <= 0) {
            return 0.0;
        }

        return round((float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses
             WHERE trip_id = ? AND deleted_at IS NULL',
            [$tripId]
        ), 2);
    }

    /**
     * Overlay canonical diesel + linked expenses onto trip payload before calculateAmounts().
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function applyCanonicalCosts(array $data, int $tripId): array
    {
        $diesel = self::linkedDieselTotals($tripId);
        if ($diesel['has_purchases']) {
            $data['diesel_amount'] = $diesel['amount'];
            $data['diesel_litres'] = $diesel['litres'];
            $data['diesel_source'] = 'purchase';
        } else {
            $data['diesel_source'] = 'manual';
        }
        $data['linked_expense'] = self::linkedExpenseTotal($tripId);

        return $data;
    }

    /**
     * Recalculate and persist trip labour_cost, diesel cache, total_expense, net_profit.
     * Does not reverse or re-post trip ledgers (those stay on create/update/cancel).
     */
    public static function rebuild(int $tripId): void
    {
        if ($tripId <= 0) {
            return;
        }

        $trip = Database::fetchOne(
            'SELECT * FROM trips WHERE id = ? AND deleted_at IS NULL',
            [$tripId]
        );
        if (!$trip || ($trip['status'] ?? '') === 'cancelled') {
            return;
        }

        $labours = TripLabourService::rowsForTrip($tripId);
        $data = TripLabourService::applyLabourCostToData($trip, $labours);
        $data = self::applyCanonicalCosts($data, $tripId);
        $amounts = (new TripModel())->calculateAmounts($data);

        Database::update('trips', [
            'labour_cost'    => $data['labour_cost'],
            'diesel_amount'  => round((float) ($data['diesel_amount'] ?? 0), 2),
            'diesel_litres'  => round((float) ($data['diesel_litres'] ?? 0), 2),
            'total_expense'  => $amounts['total_expense'],
            'net_profit'     => $amounts['net_profit'],
        ], 'id = ?', [$tripId]);
    }

    /** Rebuild P&L for all non-cancelled trips. */
    public static function rebuildAll(): int
    {
        $ids = Database::fetchAll(
            "SELECT id FROM trips WHERE deleted_at IS NULL AND status != 'cancelled'"
        );
        $count = 0;
        foreach ($ids as $row) {
            self::rebuild((int) $row['id']);
            $count++;
        }

        return $count;
    }

    /** Unlink diesel/expense from a cancelled trip without reversing cash (fuel/expense still occurred). */
    public static function unlinkSourcesOnCancel(int $tripId): void
    {
        if ($tripId <= 0) {
            return;
        }

        Database::query(
            'UPDATE diesel_purchases SET trip_id = NULL WHERE trip_id = ? AND deleted_at IS NULL',
            [$tripId]
        );
        Database::query(
            'UPDATE expenses SET trip_id = NULL WHERE trip_id = ? AND deleted_at IS NULL',
            [$tripId]
        );
    }

    /**
     * Company-level expenses that are NOT already inside trip net_profit.
     */
    public static function unlinkedExpenseTotal(string $from, string $to): float
    {
        return round((float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses
             WHERE deleted_at IS NULL AND expense_date BETWEEN ? AND ?
             AND (trip_id IS NULL OR trip_id = 0)',
            [$from, $to]
        ), 2);
    }

    /** Count trips whose cached diesel differs from linked purchases. */
    public static function countDieselMismatches(): int
    {
        return (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM trips t
             WHERE t.deleted_at IS NULL AND t.status != 'cancelled'
             AND EXISTS (
                 SELECT 1 FROM diesel_purchases dp
                 WHERE dp.trip_id = t.id AND dp.deleted_at IS NULL
             )
             AND ABS(t.diesel_amount - COALESCE((
                 SELECT SUM(dp.amount) FROM diesel_purchases dp
                 WHERE dp.trip_id = t.id AND dp.deleted_at IS NULL
             ), 0)) > 0.01"
        );
    }

    /** Count trips whose total_expense omits linked expenses. */
    public static function countExpenseMismatches(): int
    {
        $ids = Database::fetchAll(
            "SELECT t.id, t.quantity, t.rate, t.diesel_amount, t.royalty, t.loading_charge,
                    t.unloading_charge, t.other_expense, t.labour_cost, t.driver_payment, t.total_expense
             FROM trips t
             WHERE t.deleted_at IS NULL AND t.status != 'cancelled'
             AND EXISTS (
                 SELECT 1 FROM expenses e WHERE e.trip_id = t.id AND e.deleted_at IS NULL
             )"
        );
        $model = new TripModel();
        $count = 0;
        foreach ($ids as $trip) {
            $data = self::applyCanonicalCosts($trip, (int) $trip['id']);
            $expected = $model->calculateAmounts($data);
            if (abs((float) $trip['total_expense'] - $expected['total_expense']) > 0.01) {
                $count++;
            }
        }

        return $count;
    }
}
