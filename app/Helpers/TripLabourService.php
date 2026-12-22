<?php
/**
 * Trip labour — single source of truth from trip_labours rows.
 * trips.labour_cost is always derived; never authoritative from form input.
 */

declare(strict_types=1);

class TripLabourService
{
    /** Sum labour amounts from assignment rows. */
    public static function sumLabourCost(array $labours): float
    {
        $sum = 0.0;
        foreach ($labours as $labour) {
            if (empty($labour['labour_id'])) {
                continue;
            }
            $sum += (float) ($labour['amount'] ?? 0);
        }

        return round($sum, 2);
    }

    /** Set labour_cost on trip data from assignment rows before expense/profit calc. */
    public static function applyLabourCostToData(array $data, array $labours): array
    {
        $data['labour_cost'] = self::sumLabourCost($labours);

        return $data;
    }

    public static function hasSettlementColumns(): bool
    {
        return SchemaCompat::hasColumn('trip_labours', 'labour_payment_id');
    }

    /** SQL fragment: only unsettled trip_labours rows. */
    public static function unpaidSqlCondition(string $alias = 'tl'): string
    {
        if (!self::hasSettlementColumns()) {
            return '1=1';
        }

        return "({$alias}.labour_payment_id IS NULL OR {$alias}.labour_payment_id = 0)";
    }

    /** @return list<array<string, mixed>> */
    public static function paidRowsForTrip(int $tripId): array
    {
        if (!self::hasSettlementColumns()) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM trip_labours
             WHERE trip_id = ? AND labour_payment_id IS NOT NULL AND labour_payment_id > 0',
            [$tripId]
        );
    }

    public static function hasPaidRows(int $tripId): bool
    {
        return self::paidRowsForTrip($tripId) !== [];
    }

    /**
     * Prevent removing or changing amounts on weekly-settled assignments.
     *
     * @param list<array<string, mixed>> $paidRows
     * @param list<array{labour_id: int, amount: float}> $newLabours
     */
    public static function assertPaidRowsPreserved(array $paidRows, array $newLabours): void
    {
        if ($paidRows === []) {
            return;
        }

        $newByLabour = [];
        foreach ($newLabours as $row) {
            if (empty($row['labour_id'])) {
                continue;
            }
            $newByLabour[(int) $row['labour_id']] = round((float) ($row['amount'] ?? 0), 2);
        }

        foreach ($paidRows as $paid) {
            $labourId = (int) ($paid['labour_id'] ?? 0);
            $paidAmount = round((float) ($paid['amount'] ?? 0), 2);

            if (!isset($newByLabour[$labourId])) {
                throw new RuntimeException(
                    'Cannot remove labour assignment that was settled via weekly payment. Reverse the weekly payment first.'
                );
            }

            if (abs($newByLabour[$labourId] - $paidAmount) > 0.01) {
                throw new RuntimeException(
                    'Cannot change amount on labour assignment already settled via weekly payment.'
                );
            }
        }
    }

    /** @return list<array{labour_id: int, amount: float, is_override: int}> */
    public static function rowsForTrip(int $tripId): array
    {
        return Database::fetchAll(
            'SELECT labour_id, amount, is_override FROM trip_labours WHERE trip_id = ?',
            [$tripId]
        );
    }

    /** Sum labour_cost stored on trip vs trip_labours — for health checks. */
    public static function countLabourCostMismatches(): int
    {
        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips t
             WHERE t.deleted_at IS NULL AND t.status != ?
             AND ABS(t.labour_cost - COALESCE((
                 SELECT SUM(tl.amount) FROM trip_labours tl WHERE tl.trip_id = t.id
             ), 0)) > 0.01',
            ['cancelled']
        );
    }

    /** Mark trip_labours rows as settled by a weekly labour payment. */
    public static function markRowsPaid(array $tripLabourIds, int $paymentId, string $paidAt): int
    {
        if (!self::hasSettlementColumns() || $tripLabourIds === []) {
            return 0;
        }

        $ids = array_values(array_filter(array_map('intval', $tripLabourIds)));
        if ($ids === []) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        Database::query(
            "UPDATE trip_labours SET labour_payment_id = ?, paid_at = ?
             WHERE id IN ($placeholders) AND (labour_payment_id IS NULL OR labour_payment_id = 0)",
            array_merge([$paymentId, $paidAt], $ids)
        );

        return count($ids);
    }

    /** Clear weekly settlement marks so trip_labours can be paid again after reversal. */
    public static function unmarkRowsPaid(int $paymentId): int
    {
        if (!self::hasSettlementColumns() || $paymentId <= 0) {
            return 0;
        }

        Database::query(
            'UPDATE trip_labours SET labour_payment_id = NULL, paid_at = NULL
             WHERE labour_payment_id = ?',
            [$paymentId]
        );

        return 1;
    }

    /** @return list<int> unsettled trip_labours.id for weekly payment window */
    public static function unsettledRowIdsForWeek(int $labourId, string $weekStart, string $weekEnd): array
    {
        $unpaid = self::unpaidSqlCondition('tl');

        $rows = Database::fetchAll(
            "SELECT tl.id FROM trip_labours tl
             JOIN trips t ON t.id = tl.trip_id
             WHERE tl.labour_id = ? AND t.trip_date BETWEEN ? AND ?
             AND t.deleted_at IS NULL AND t.status != ?
             AND {$unpaid}",
            [$labourId, $weekStart, $weekEnd, 'cancelled']
        );

        return array_map(static fn(array $row): int => (int) $row['id'], $rows ?: []);
    }

    /** Resolve active labour IDs in one query (avoids N+1 in trip forms). */
    public static function resolveActiveLabourIds(array $labourIds, array $allowInactiveIds = []): array
    {
        $labourIds = array_values(array_unique(array_filter(array_map('intval', $labourIds))));
        if ($labourIds === []) {
            return [];
        }

        $allowInactiveIds = array_values(array_unique(array_filter(array_map('intval', $allowInactiveIds))));
        $placeholders = implode(',', array_fill(0, count($labourIds), '?'));

        if ($allowInactiveIds !== []) {
            $allowList = implode(',', $allowInactiveIds);
            $sql = "SELECT id FROM labours WHERE id IN ($placeholders) AND deleted_at IS NULL
                    AND (is_active = 1 OR id IN ($allowList))";
        } else {
            $sql = "SELECT id FROM labours WHERE id IN ($placeholders) AND deleted_at IS NULL AND is_active = 1";
        }

        $rows = Database::fetchAll($sql, $labourIds);

        return array_map(static fn(array $row): int => (int) $row['id'], $rows ?: []);
    }

    /** Detect trip_labours paid more than once (should never happen). */
    public static function countDoublePaidRows(): int
    {
        if (!self::hasSettlementColumns()) {
            return 0;
        }

        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM (
                SELECT tl.id FROM trip_labours tl
                WHERE tl.labour_payment_id IS NOT NULL AND tl.labour_payment_id > 0
                GROUP BY tl.id HAVING COUNT(tl.labour_payment_id) > 1
             ) x'
        );
    }
}
