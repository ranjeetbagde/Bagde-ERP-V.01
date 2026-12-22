<?php
/**
 * Lightweight resolver for cash/bank-linked business documents.
 * Does not post customer payments (PaymentService remains the customer gateway).
 * AccountingCorrectionService remains the correction/reversal gateway.
 */

declare(strict_types=1);

class FinancialTransactionService
{
    /** Cash/bank reference_type values that map to a source document. */
    public const LINKED_KINDS = [
        'diesel',
        'expense',
        'stock_purchase',
        'driver_payment',
        'driver_advance',
        'labour_payment',
        'labour_advance',
    ];

    /**
     * @return array{kind: string, id: int}|null
     */
    public static function resolveFromLedgerEntry(array $entry): ?array
    {
        $ledgerType = (string) ($entry['ledger_type'] ?? '');
        $refType = (string) ($entry['reference_type'] ?? '');
        $refId = (int) ($entry['reference_id'] ?? 0);

        if (!in_array($ledgerType, ['cash', 'bank'], true)) {
            return null;
        }
        if ($refId <= 0 || !in_array($refType, self::LINKED_KINDS, true)) {
            return null;
        }

        return ['kind' => $refType, 'id' => $refId];
    }

    public static function sourceRow(string $kind, int $id): ?array
    {
        $table = self::sourceTable($kind);
        if ($table === null || $id <= 0) {
            return null;
        }

        return Database::fetchOne("SELECT * FROM {$table} WHERE id = ?", [$id]);
    }

    public static function isSourceActive(string $kind, int $id): bool
    {
        $row = self::sourceRow($kind, $id);
        if (!$row) {
            return false;
        }
        if (!empty($row['deleted_at'])) {
            return false;
        }
        if ($kind === 'labour_payment' && (int) ($row['is_paid'] ?? 1) !== 1) {
            return false;
        }

        return true;
    }

    /**
     * Soft-close the source document. Never hard-deletes financial history.
     */
    public static function markSourceReversed(string $kind, int $id): void
    {
        if ($id <= 0) {
            return;
        }
        if (!self::isSourceActive($kind, $id)) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $table = self::sourceTable($kind);
        if ($table === null) {
            return;
        }

        if ($kind === 'labour_payment') {
            Database::update($table, [
                'is_paid'    => 0,
                'deleted_at' => $now,
            ], 'id = ?', [$id]);
            TripLabourService::unmarkRowsPaid($id);
            return;
        }

        Database::update($table, ['deleted_at' => $now], 'id = ? AND deleted_at IS NULL', [$id]);
    }

    public static function reverseRelatedLedgers(string $kind, int $id, string $reason): void
    {
        $date = date('Y-m-d');
        match ($kind) {
            'driver_payment' => LedgerService::reverseDriverEntries('payment', $id, $date, $reason),
            'driver_advance' => LedgerService::reverseDriverEntries('advance', $id, $date, $reason),
            'labour_payment' => (function () use ($id, $date, $reason): void {
                LedgerService::reverseLabourEntries('payment', $id, $date, $reason);
                LedgerService::reverseLabourEntries('deduction', $id, $date, $reason);
            })(),
            'labour_advance' => LedgerService::reverseLabourEntries('advance', $id, $date, $reason),
            'stock_purchase' => LedgerService::reverseStockEntries('purchase', $id, $date, $reason),
            default => null,
        };
    }

    public static function rebuildPartyBalance(string $kind, int $id): void
    {
        $row = self::sourceRow($kind, $id);
        if (!$row) {
            return;
        }

        if (in_array($kind, ['driver_payment', 'driver_advance'], true) && !empty($row['driver_id'])) {
            LedgerService::rebuildDriverBalanceFromLedger((int) $row['driver_id']);
        }
        if (in_array($kind, ['labour_payment', 'labour_advance'], true) && !empty($row['labour_id'])) {
            LedgerService::rebuildLabourBalanceFromLedger((int) $row['labour_id']);
        }
        if ($kind === 'diesel' && !empty($row['trip_id'])) {
            TripProfitService::rebuild((int) $row['trip_id']);
        }
        if ($kind === 'expense' && !empty($row['trip_id'])) {
            TripProfitService::rebuild((int) $row['trip_id']);
        }
    }

    /**
     * After ACS amount edit on cash/bank, sync the source document amount.
     */
    public static function syncSourceAmount(string $kind, int $id, float $amount): void
    {
        if ($id <= 0 || $amount <= 0) {
            return;
        }
        $table = self::sourceTable($kind);
        if ($table === null || !self::isSourceActive($kind, $id)) {
            return;
        }

        $column = match ($kind) {
            'labour_payment' => 'net_payable',
            default => 'amount',
        };
        Database::update($table, [$column => round($amount, 2)], 'id = ?', [$id]);
        self::rebuildPartyBalance($kind, $id);
    }

    /** @return list<array<string, mixed>> */
    public static function activeCashRows(string $kind, int $id): array
    {
        $filter = LedgerService::cashBankActiveFilter('cash_book');

        return Database::fetchAll(
            "SELECT * FROM cash_book WHERE reference_type = ? AND reference_id = ? {$filter}",
            [$kind, $id]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function activeBankRows(string $kind, int $id): array
    {
        $filter = LedgerService::cashBankActiveFilter('bank_book');

        return Database::fetchAll(
            "SELECT * FROM bank_book WHERE reference_type = ? AND reference_id = ? {$filter}",
            [$kind, $id]
        );
    }

    public static function hasActiveBooks(string $kind, int $id): bool
    {
        return self::activeCashRows($kind, $id) !== [] || self::activeBankRows($kind, $id) !== [];
    }

    private static function sourceTable(string $kind): ?string
    {
        return match ($kind) {
            'diesel'          => 'diesel_purchases',
            'expense'         => 'expenses',
            'stock_purchase'  => 'stock_purchases',
            'driver_payment'  => 'driver_payments',
            'driver_advance'  => 'driver_advances',
            'labour_payment'  => 'labour_payments',
            'labour_advance'  => 'labour_advances',
            default           => null,
        };
    }
}
