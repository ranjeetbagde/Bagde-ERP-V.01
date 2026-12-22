<?php
/**
 * Ledger Service — single gateway for ALL financial entries.
 * Append-only: never UPDATE or DELETE ledger rows; use reverse entries.
 */

declare(strict_types=1);

class LedgerService
{
    // ─── Customer Ledger ───────────────────────────────────────────

    public static function addCustomerEntry(
        int $customerId,
        string $date,
        string $refType,
        ?int $refId,
        ?string $refNo,
        string $description,
        float $debit,
        float $credit
    ): int {
        $debit = round($debit, 2);
        $credit = round($credit, 2);

        if ($refId !== null && $refType !== 'reversal') {
            $filter = self::customerLedgerActiveFilter('cl');
            $existing = Database::fetchColumn(
                "SELECT cl.id FROM customer_ledger cl
                 WHERE cl.customer_id = ? AND cl.reference_type = ? AND cl.reference_id = ?
                 AND ROUND(cl.debit, 2) = ? AND ROUND(cl.credit, 2) = ?
                 {$filter}
                 AND NOT EXISTS (
                     SELECT 1 FROM customer_ledger rev
                     WHERE rev.reference_type = 'reversal' AND rev.reference_no = CONCAT('REV-', cl.id)
                 )
                 LIMIT 1",
                [$customerId, $refType, $refId, $debit, $credit]
            );
            if ($existing) {
                return (int) $existing;
            }
        }

        $priorNet = self::sumCustomerLedgerNet($customerId);
        $rowBalance = round(max(0, $priorNet + $debit - $credit), 2);

        $id = Database::insert('customer_ledger', [
            'customer_id'      => $customerId,
            'transaction_date' => $date,
            'reference_type'   => $refType,
            'reference_id'     => $refId,
            'reference_no'     => $refNo,
            'description'      => $description,
            'debit'            => round($debit, 2),
            'credit'           => round($credit, 2),
            'balance'          => $rowBalance,
            'created_at'       => date('Y-m-d H:i:s'),
        ]);

        self::rebuildCustomerBalanceFromLedger($customerId);

        return $id;
    }

    /** Reverse all customer ledger entries for a reference (append-only) */
    public static function reverseCustomerEntries(string $refType, int $refId, string $date, string $reason): void
    {
        $entries = Database::fetchAll(
            'SELECT cl.* FROM customer_ledger cl
             WHERE cl.reference_type = ? AND cl.reference_id = ?
             AND NOT EXISTS (
                 SELECT 1 FROM customer_ledger rev
                 WHERE rev.reference_type = ? AND rev.reference_no = CONCAT("REV-", cl.id)
             )',
            [$refType, $refId, 'reversal']
        );

        foreach ($entries as $entry) {
            self::addCustomerEntry(
                (int) $entry['customer_id'],
                $date,
                'reversal',
                (int) $entry['id'],
                'REV-' . $entry['id'],
                "REV: $reason — {$entry['description']}",
                (float) $entry['credit'],
                (float) $entry['debit']
            );
        }
    }

    /** Cached customer balance — not source of truth; use sumCustomerLedgerNet() or rebuild. */
    public static function customerBalance(int $customerId): float
    {
        $row = Database::fetchOne('SELECT current_balance FROM customers WHERE id = ?', [$customerId]);
        return (float) ($row['current_balance'] ?? 0);
    }

    /** Authoritative net balance from active customer ledger rows. */
    public static function ledgerNetBalance(int $customerId): float
    {
        return self::sumCustomerLedgerNet($customerId);
    }

    /** Sum net balance from customer ledger (source of truth). Includes reversal mirrors; excludes deleted/reversed status rows. */
    public static function sumCustomerLedgerNet(int $customerId): float
    {
        $filter = self::customerLedgerActiveFilter();
        $net = Database::fetchColumn(
            "SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)
             FROM customer_ledger
             WHERE customer_id = ? {$filter}",
            [$customerId]
        );

        return round(max(0, (float) $net), 2);
    }

    /**
     * Rebuild per-row running balances and cache customers.current_balance from ledger.
     * Call after corrections, payments, or when cached balance may be stale.
     */
    public static function rebuildCustomerBalanceFromLedger(int $customerId): float
    {
        $filter = self::customerLedgerActiveFilter();
        $entries = Database::fetchAll(
            "SELECT id, debit, credit FROM customer_ledger
             WHERE customer_id = ? {$filter}
             ORDER BY transaction_date ASC, id ASC",
            [$customerId]
        );

        $balance = 0.0;
        foreach ($entries as $row) {
            $balance += (float) $row['debit'] - (float) $row['credit'];
            Database::update('customer_ledger', ['balance' => round($balance, 2)], 'id = ?', [(int) $row['id']]);
        }

        $balance = round(max(0, $balance), 2);
        Database::update('customers', [
            'current_balance' => $balance,
            'updated_at'      => date('Y-m-d H:i:s'),
        ], 'id = ?', [$customerId]);

        return $balance;
    }

    /** SQL fragment excluding deleted/reversed ledger rows when status column exists. */
    private static function activeLedgerStatusSql(string $table): string
    {
        static $cache = [];
        if (!isset($cache[$table])) {
            $cache[$table] = SchemaCompat::hasColumn($table, 'status')
                ? "AND status NOT IN ('deleted', 'reversed')"
                : '';
        }

        return $cache[$table];
    }

    /**
     * Active customer ledger rows for balance calculation.
     * Includes reversal mirror rows (order cancellation, payment reversal, etc.).
     * Excludes rows with status deleted. For status reversed, if an append-only reversal
     * mirror (REV-{id}) exists, the original row must be retained so the mirror and original
     * offset to net zero; omitting the original while keeping the mirror produces a double-reversal.
     */
    public static function customerLedgerActiveFilter(string $alias = ''): string
    {
        if (!SchemaCompat::hasColumn('customer_ledger', 'status')) {
            return '';
        }

        $outerStatus = $alias !== '' ? $alias . '.status' : 'customer_ledger.status';
        $outerId = $alias !== '' ? $alias . '.id' : 'customer_ledger.id';

        return "AND ({$outerStatus} NOT IN ('deleted', 'reversed') OR EXISTS (
            SELECT 1 FROM customer_ledger rev
            WHERE rev.reference_type = 'reversal' AND rev.reference_no = CONCAT('REV-', {$outerId})
        ))";
    }

    /** Whether a ledger row has an append-only reversal mirror (REV-{id}). */
    public static function hasReversalMirror(string $ledgerType, int $ledgerEntryId): bool
    {
        $table = match ($ledgerType) {
            'customer' => 'customer_ledger',
            'cash'     => 'cash_book',
            'bank'     => 'bank_book',
            default    => null,
        };
        if ($table === null) {
            return false;
        }

        return (bool) Database::fetchColumn(
            "SELECT id FROM {$table} WHERE reference_type = 'reversal' AND reference_no = ? LIMIT 1",
            ['REV-' . $ledgerEntryId]
        );
    }

    /** Active cash/bank rows — includes reversal mirrors; balances offset to net zero. */
    public static function cashBankActiveFilter(string $table, string $alias = ''): string
    {
        if (!SchemaCompat::hasColumn($table, 'status')) {
            return '';
        }

        $outerStatus = $alias !== '' ? $alias . '.status' : "{$table}.status";
        $outerId = $alias !== '' ? $alias . '.id' : "{$table}.id";

        return "AND ({$outerStatus} NOT IN ('deleted', 'reversed') OR EXISTS (
            SELECT 1 FROM {$table} rev
            WHERE rev.reference_type = 'reversal' AND rev.reference_no = CONCAT('REV-', {$outerId})
        ))";
    }

    // ─── Labour Ledger ─────────────────────────────────────────────

    public static function addLabourEntry(
        int $labourId,
        string $date,
        string $refType,
        ?int $refId,
        ?string $refNo,
        string $description,
        float $debit,
        float $credit
    ): int {
        $balance = self::labourBalance($labourId) + $debit - $credit;

        $id = Database::insert('labour_ledger', [
            'labour_id'        => $labourId,
            'transaction_date' => $date,
            'reference_type'   => $refType,
            'reference_id'     => $refId,
            'reference_no'     => $refNo,
            'description'      => $description,
            'debit'            => round($debit, 2),
            'credit'           => round($credit, 2),
            'balance'          => round($balance, 2),
            'created_at'       => date('Y-m-d H:i:s'),
        ]);

        self::rebuildLabourBalanceFromLedger($labourId);
        return $id;
    }

    public static function reverseLabourEntries(string $refType, int $refId, string $date, string $reason): void
    {
        $entries = Database::fetchAll(
            'SELECT ll.* FROM labour_ledger ll
             WHERE ll.reference_type = ? AND ll.reference_id = ?
             AND NOT EXISTS (
                 SELECT 1 FROM labour_ledger rev
                 WHERE rev.reference_type = ? AND rev.reference_no = CONCAT("REV-", ll.id)
             )',
            [$refType, $refId, 'reversal']
        );

        foreach ($entries as $entry) {
            self::addLabourEntry(
                (int) $entry['labour_id'],
                $date,
                'reversal',
                (int) $entry['id'],
                'REV-' . $entry['id'],
                "REV: $reason — {$entry['description']}",
                (float) $entry['credit'],
                (float) $entry['debit']
            );
        }
    }

    public static function labourBalance(int $labourId): float
    {
        $row = Database::fetchOne('SELECT current_balance FROM labours WHERE id = ?', [$labourId]);
        return (float) ($row['current_balance'] ?? 0);
    }

    /** Rebuild labour cache from all ledger rows (reversal mirrors included). */
    public static function rebuildLabourBalanceFromLedger(int $labourId): void
    {
        $net = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)
             FROM labour_ledger WHERE labour_id = ?',
            [$labourId]
        );
        Database::update('labours', ['current_balance' => round($net, 2)], 'id = ?', [$labourId]);
    }

    /** Total outstanding advance for a labour (all time) */
    public static function labourOutstandingAdvance(int $labourId): float
    {
        $advances = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM labour_advances WHERE labour_id = ? AND deleted_at IS NULL',
            [$labourId]
        );
        $deducted = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(advance_deducted), 0) FROM labour_payments WHERE labour_id = ? AND deleted_at IS NULL AND is_paid = 1',
            [$labourId]
        );
        return max(0, $advances - $deducted);
    }

    // ─── Driver Ledger ─────────────────────────────────────────────

    public static function addDriverEntry(
        int $driverId,
        string $date,
        string $refType,
        ?int $refId,
        ?string $refNo,
        string $description,
        float $debit,
        float $credit
    ): int {
        $balance = self::driverBalance($driverId) + $debit - $credit;

        $id = Database::insert('driver_ledger', [
            'driver_id'        => $driverId,
            'transaction_date' => $date,
            'reference_type'   => $refType,
            'reference_id'     => $refId,
            'reference_no'     => $refNo,
            'description'      => $description,
            'debit'            => round($debit, 2),
            'credit'           => round($credit, 2),
            'balance'          => round($balance, 2),
            'created_at'       => date('Y-m-d H:i:s'),
        ]);

        self::rebuildDriverBalanceFromLedger($driverId);
        return $id;
    }

    public static function reverseDriverEntries(string $refType, int $refId, string $date, string $reason): void
    {
        $entries = Database::fetchAll(
            'SELECT dl.* FROM driver_ledger dl
             WHERE dl.reference_type = ? AND dl.reference_id = ?
             AND NOT EXISTS (
                 SELECT 1 FROM driver_ledger rev
                 WHERE rev.reference_type = ? AND rev.reference_no = CONCAT("REV-", dl.id)
             )',
            [$refType, $refId, 'reversal']
        );

        foreach ($entries as $entry) {
            self::addDriverEntry(
                (int) $entry['driver_id'],
                $date,
                'reversal',
                (int) $entry['id'],
                'REV-' . $entry['id'],
                "REV: $reason — {$entry['description']}",
                (float) $entry['credit'],
                (float) $entry['debit']
            );
        }
    }

    public static function driverBalance(int $driverId): float
    {
        $row = Database::fetchOne('SELECT current_balance FROM drivers WHERE id = ?', [$driverId]);
        return (float) ($row['current_balance'] ?? 0);
    }

    /** Rebuild driver cache from all ledger rows (reversal mirrors included). */
    public static function rebuildDriverBalanceFromLedger(int $driverId): void
    {
        $net = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)
             FROM driver_ledger WHERE driver_id = ?',
            [$driverId]
        );
        Database::update('drivers', ['current_balance' => round($net, 2)], 'id = ?', [$driverId]);
    }

    // ─── Cash Book ─────────────────────────────────────────────────

    public static function addCashEntry(
        string $date,
        string $refType,
        ?int $refId,
        ?string $refNo,
        string $description,
        float $receipt,
        float $payment
    ): int {
        if ($refId !== null && $refType !== 'reversal') {
            $filter = self::cashBankActiveFilter('cash_book', 'cb');
            $existing = Database::fetchColumn(
                "SELECT cb.id FROM cash_book cb
                 WHERE cb.reference_type = ? AND cb.reference_id = ?
                 AND ROUND(cb.receipt, 2) = ? AND ROUND(cb.payment, 2) = ?
                 {$filter}
                 AND NOT EXISTS (
                     SELECT 1 FROM cash_book rev
                     WHERE rev.reference_type = 'reversal' AND rev.reference_no = CONCAT('REV-', cb.id)
                 )
                 LIMIT 1",
                [$refType, $refId, round($receipt, 2), round($payment, 2)]
            );
            if ($existing) {
                return (int) $existing;
            }
        }

        $filter = self::cashBankActiveFilter('cash_book');
        $lastBalance = (float) Database::fetchColumn(
            "SELECT balance FROM cash_book WHERE 1=1 {$filter} ORDER BY id DESC LIMIT 1"
        );
        if ($lastBalance === 0.0 && !Database::fetchColumn('SELECT COUNT(*) FROM cash_book')) {
            $lastBalance = (float) setting('cash_in_hand', 0);
        }
        $balance = $lastBalance + $receipt - $payment;

        return Database::insert('cash_book', [
            'transaction_date' => $date,
            'reference_type'   => $refType,
            'reference_id'     => $refId,
            'reference_no'     => $refNo,
            'description'      => $description,
            'receipt'          => round($receipt, 2),
            'payment'          => round($payment, 2),
            'balance'          => round($balance, 2),
            'created_at'       => date('Y-m-d H:i:s'),
        ]);
    }

    public static function reverseCashEntries(string $refType, int $refId, string $date, string $reason): void
    {
        $entries = Database::fetchAll(
            'SELECT cb.* FROM cash_book cb
             WHERE cb.reference_type = ? AND cb.reference_id = ?
             AND NOT EXISTS (
                 SELECT 1 FROM cash_book rev
                 WHERE rev.reference_type = ? AND rev.reference_no = CONCAT("REV-", cb.id)
             )',
            [$refType, $refId, 'reversal']
        );

        foreach ($entries as $entry) {
            self::addCashEntry(
                $date,
                'reversal',
                (int) $entry['id'],
                'REV-' . $entry['id'],
                "REV: $reason — {$entry['description']}",
                (float) $entry['payment'],
                (float) $entry['receipt']
            );
        }
    }

    // ─── Bank Book ─────────────────────────────────────────────────

    public static function addBankEntry(
        string $date,
        string $refType,
        ?int $refId,
        ?string $refNo,
        string $description,
        float $deposit,
        float $withdrawal
    ): int {
        if ($refId !== null && $refType !== 'reversal') {
            $filter = self::cashBankActiveFilter('bank_book', 'bb');
            $existing = Database::fetchColumn(
                "SELECT bb.id FROM bank_book bb
                 WHERE bb.reference_type = ? AND bb.reference_id = ?
                 AND ROUND(bb.deposit, 2) = ? AND ROUND(bb.withdrawal, 2) = ?
                 {$filter}
                 AND NOT EXISTS (
                     SELECT 1 FROM bank_book rev
                     WHERE rev.reference_type = 'reversal' AND rev.reference_no = CONCAT('REV-', bb.id)
                 )
                 LIMIT 1",
                [$refType, $refId, round($deposit, 2), round($withdrawal, 2)]
            );
            if ($existing) {
                return (int) $existing;
            }
        }

        $filter = self::cashBankActiveFilter('bank_book');
        $lastBalance = (float) Database::fetchColumn(
            "SELECT balance FROM bank_book WHERE 1=1 {$filter} ORDER BY id DESC LIMIT 1"
        );
        if ($lastBalance === 0.0 && !Database::fetchColumn('SELECT COUNT(*) FROM bank_book')) {
            $lastBalance = (float) setting('bank_balance', 0);
        }
        $balance = $lastBalance + $deposit - $withdrawal;

        return Database::insert('bank_book', [
            'transaction_date' => $date,
            'reference_type'   => $refType,
            'reference_id'     => $refId,
            'reference_no'     => $refNo,
            'description'      => $description,
            'deposit'          => round($deposit, 2),
            'withdrawal'       => round($withdrawal, 2),
            'balance'          => round($balance, 2),
            'created_at'       => date('Y-m-d H:i:s'),
        ]);
    }

    public static function reverseBankEntries(string $refType, int $refId, string $date, string $reason): void
    {
        $entries = Database::fetchAll(
            'SELECT bb.* FROM bank_book bb
             WHERE bb.reference_type = ? AND bb.reference_id = ?
             AND NOT EXISTS (
                 SELECT 1 FROM bank_book rev
                 WHERE rev.reference_type = ? AND rev.reference_no = CONCAT("REV-", bb.id)
             )',
            [$refType, $refId, 'reversal']
        );

        foreach ($entries as $entry) {
            self::addBankEntry(
                $date,
                'reversal',
                (int) $entry['id'],
                'REV-' . $entry['id'],
                "REV: $reason — {$entry['description']}",
                (float) $entry['withdrawal'],
                (float) $entry['deposit']
            );
        }
    }

    /** Post receipt to cash or bank based on payment mode */
    public static function postPaymentReceipt(
        string $date,
        string $refType,
        int $refId,
        ?string $refNo,
        string $description,
        float $amount,
        string $paymentMode
    ): void {
        if ($paymentMode === 'cash') {
            self::addCashEntry($date, $refType, $refId, $refNo, $description, $amount, 0);
        } else {
            self::addBankEntry($date, $refType, $refId, $refNo, $description, $amount, 0);
        }
    }

    /** Post payment/disbursement to cash or bank */
    public static function postPaymentDisbursement(
        string $date,
        string $refType,
        int $refId,
        ?string $refNo,
        string $description,
        float $amount,
        string $paymentMode
    ): void {
        if ($paymentMode === 'cash') {
            self::addCashEntry($date, $refType, $refId, $refNo, $description, 0, $amount);
        } else {
            self::addBankEntry($date, $refType, $refId, $refNo, $description, 0, $amount);
        }
    }

    // ─── Stock Ledger ──────────────────────────────────────────────

    public static function addStockEntry(
        int $materialId,
        string $date,
        string $refType,
        ?int $refId,
        ?string $refNo,
        string $description,
        float $qtyIn,
        float $qtyOut,
        float $rate = 0
    ): int {
        $balance = self::stockBalance($materialId) + $qtyIn - $qtyOut;
        if ($qtyOut > 0 && $balance < -0.0001) {
            throw new RuntimeException('Insufficient stock for this material.');
        }

        $id = 0;
        if (Inventory::isEnabled()) {
            $id = Database::insert('stock_ledger', [
                'material_id'      => $materialId,
                'transaction_date' => $date,
                'reference_type'   => $refType,
                'reference_id'     => $refId,
                'reference_no'     => $refNo,
                'description'      => $description,
                'quantity_in'      => $qtyIn,
                'quantity_out'     => $qtyOut,
                'balance'          => $balance,
                'rate'             => $rate,
                'created_at'       => date('Y-m-d H:i:s'),
            ]);
        }

        Database::update('materials', ['current_stock' => $balance], 'id = ?', [$materialId]);
        return $id;
    }

    public static function reverseStockEntries(string $refType, int $refId, string $date, string $reason): void
    {
        if (!Inventory::isEnabled()) {
            if ($refType === 'trip') {
                $trip = Database::fetchOne(
                    'SELECT material_id, quantity FROM trips WHERE id = ?',
                    [$refId]
                );
                if ($trip) {
                    $materialId = (int) $trip['material_id'];
                    $balance = self::stockBalance($materialId) + (float) $trip['quantity'];
                    Database::update('materials', ['current_stock' => $balance], 'id = ?', [$materialId]);
                }
            }
            return;
        }

        $entries = Database::fetchAll(
            'SELECT sl.* FROM stock_ledger sl
             WHERE sl.reference_type = ? AND sl.reference_id = ?
             AND NOT EXISTS (
                 SELECT 1 FROM stock_ledger rev
                 WHERE rev.reference_type = ? AND rev.reference_no = CONCAT("REV-", sl.id)
             )',
            [$refType, $refId, 'reversal']
        );

        foreach ($entries as $entry) {
            self::addStockEntry(
                (int) $entry['material_id'],
                $date,
                'reversal',
                (int) $entry['id'],
                'REV-' . $entry['id'],
                "REV: $reason — {$entry['description']}",
                (float) $entry['quantity_out'],
                (float) $entry['quantity_in'],
                (float) $entry['rate']
            );
        }
    }

    public static function stockBalance(int $materialId): float
    {
        $row = Database::fetchOne('SELECT current_stock FROM materials WHERE id = ?', [$materialId]);
        return (float) ($row['current_stock'] ?? 0);
    }

    // ─── Trip reversal (orchestrates all ledgers for a trip) ───────

    public static function reverseTripFinancials(array $trip, string $reason = 'Trip cancelled/edited'): void
    {
        $tripId = (int) $trip['id'];
        $date = date('Y-m-d');
        $tripNo = $trip['trip_no'];

        // Reverse labour entries per trip_labours
        self::reverseLabourEntries('trip', $tripId, $date, $reason);

        // Reverse driver
        if (!empty($trip['driver_id']) && (float) $trip['driver_payment'] > 0) {
            self::reverseDriverEntries('trip', $tripId, $date, $reason);
        }

        // Reverse legacy customer entries for trip if any exist
        self::reverseCustomerEntries('trip', $tripId, $date, $reason);

        // Reverse stock
        self::reverseStockEntries('trip', $tripId, $date, $reason);

        // Reverse cash book trip income if posted
        self::reverseCashEntries('trip_income', $tripId, $date, $reason);
        self::reverseBankEntries('trip_income', $tripId, $date, $reason);
    }

    /** Apply trip financial effects (after create or re-apply after edit) */
    public static function applyTripFinancials(int $tripId, array $data, array $labours, string $tripNo): void
    {
        $amount = (float) $data['quantity'] * (float) $data['rate'];

        // Business rule: TRIP is NOT a customer receivable.
        // Only POSTED INVOICE creates customer receivable. Trips never post customer ledger debits.

        // Labour
        foreach ($labours as $labour) {
            if (empty($labour['labour_id']) || (float) $labour['amount'] <= 0) {
                continue;
            }
            self::addLabourEntry(
                (int) $labour['labour_id'],
                $data['trip_date'],
                'trip',
                $tripId,
                $tripNo,
                "Trip $tripNo earnings",
                (float) $labour['amount'],
                0
            );
        }

        // Driver
        if (!empty($data['driver_id']) && (float) ($data['driver_payment'] ?? 0) > 0) {
            self::addDriverEntry(
                (int) $data['driver_id'],
                $data['trip_date'],
                'trip',
                $tripId,
                $tripNo,
                "Trip $tripNo payment",
                (float) $data['driver_payment'],
                0
            );
        }

        // Stock — always adjust material quantity; ledger rows when inventory module is on
        self::addStockEntry(
            (int) $data['material_id'],
            $data['trip_date'],
            'trip',
            $tripId,
            $tripNo,
            "Trip $tripNo",
            0,
            (float) $data['quantity']
        );
    }
}
