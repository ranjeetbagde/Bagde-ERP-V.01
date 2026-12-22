<?php
/**
 * Accounting Correction Service — Super Admin ledger corrections with full audit trail.
 * Only this module may UPDATE/DELETE ledger rows; all changes are logged immutably.
 */

declare(strict_types=1);

class AccountingCorrectionService
{
    private const LINKED_CUSTOMER_TYPES = ['invoice', 'payment', 'order', 'trip'];
    private const LINKED_CASH_BANK_TYPES = [
        'customer_payment', 'expense', 'diesel', 'stock_purchase',
        'driver_advance', 'driver_payment', 'labour_advance', 'labour_payment',
        'trip_income', 'order', 'invoice', 'payment', 'trip',
    ];

    /** List ledger entries across customer / cash / bank books. */
    public static function listEntries(
        string $from,
        string $to,
        string $ledgerType = '',
        string $search = '',
        string $status = ''
    ): array {
        $entries = [];

        if ($ledgerType === '' || $ledgerType === 'customer') {
            $sql = 'SELECT cl.*, c.name as party_name, "customer" as ledger_type
                    FROM customer_ledger cl
                    JOIN customers c ON c.id = cl.customer_id
                    WHERE cl.transaction_date BETWEEN ? AND ?';
            $params = [$from, $to];
            if ($status !== '') {
                $sql .= ' AND cl.status = ?';
                $params[] = $status;
            }
            if ($search !== '') {
                $term = '%' . $search . '%';
                $sql .= ' AND (cl.reference_no LIKE ? OR cl.description LIKE ? OR c.name LIKE ?)';
                array_push($params, $term, $term, $term);
            }
            $sql .= ' ORDER BY cl.transaction_date DESC, cl.id DESC';
            foreach (Database::fetchAll($sql, $params) as $row) {
                $entries[] = self::normalizeEntry($row, 'customer');
            }
        }

        if ($ledgerType === '' || $ledgerType === 'cash') {
            $sql = 'SELECT cb.*, "Cash Book" as party_name, "cash" as ledger_type
                    FROM cash_book cb
                    WHERE cb.transaction_date BETWEEN ? AND ?';
            $params = [$from, $to];
            if ($status !== '') {
                $sql .= ' AND cb.status = ?';
                $params[] = $status;
            }
            if ($search !== '') {
                $term = '%' . $search . '%';
                $sql .= ' AND (cb.reference_no LIKE ? OR cb.description LIKE ?)';
                array_push($params, $term, $term);
            }
            $sql .= ' ORDER BY cb.transaction_date DESC, cb.id DESC';
            foreach (Database::fetchAll($sql, $params) as $row) {
                $entries[] = self::normalizeEntry($row, 'cash');
            }
        }

        if ($ledgerType === '' || $ledgerType === 'bank') {
            $sql = 'SELECT bb.*, "Bank Book" as party_name, "bank" as ledger_type
                    FROM bank_book bb
                    WHERE bb.transaction_date BETWEEN ? AND ?';
            $params = [$from, $to];
            if ($status !== '') {
                $sql .= ' AND bb.status = ?';
                $params[] = $status;
            }
            if ($search !== '') {
                $term = '%' . $search . '%';
                $sql .= ' AND (bb.reference_no LIKE ? OR bb.description LIKE ?)';
                array_push($params, $term, $term);
            }
            $sql .= ' ORDER BY bb.transaction_date DESC, bb.id DESC';
            foreach (Database::fetchAll($sql, $params) as $row) {
                $entries[] = self::normalizeEntry($row, 'bank');
            }
        }

        usort($entries, fn($a, $b) => [$b['transaction_date'], $b['id']] <=> [$a['transaction_date'], $a['id']]);

        return $entries;
    }

    public static function getEntry(string $ledgerType, int $id): ?array
    {
        $row = match ($ledgerType) {
            'customer' => Database::fetchOne(
                'SELECT cl.*, c.name as party_name FROM customer_ledger cl
                 JOIN customers c ON c.id = cl.customer_id WHERE cl.id = ?',
                [$id]
            ),
            'cash' => Database::fetchOne('SELECT *, "Cash Book" as party_name FROM cash_book WHERE id = ?', [$id]),
            'bank' => Database::fetchOne('SELECT *, "Bank Book" as party_name FROM bank_book WHERE id = ?', [$id]),
            default => null,
        };

        return $row ? self::normalizeEntry($row, $ledgerType) : null;
    }

    public static function correctionHistory(string $ledgerType, int $ledgerId): array
    {
        return Database::fetchAll(
            'SELECT ac.*, u.name as user_name
             FROM accounting_corrections ac
             JOIN users u ON u.id = ac.performed_by
             WHERE ac.ledger_type = ? AND ac.ledger_id = ?
             ORDER BY ac.performed_at DESC, ac.id DESC',
            [$ledgerType, $ledgerId]
        );
    }

    public static function correctionReport(
        string $from,
        string $to,
        string $search = '',
        string $action = '',
        ?int $userId = null
    ): array {
        $sql = 'SELECT ac.*, u.name as user_name
                FROM accounting_corrections ac
                JOIN users u ON u.id = ac.performed_by
                WHERE ac.performed_at >= ? AND ac.performed_at < ?';
        $params = [$from . ' 00:00:00', date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00'];

        if ($action !== '') {
            $sql .= ' AND ac.action = ?';
            $params[] = $action;
        }
        if ($userId) {
            $sql .= ' AND ac.performed_by = ?';
            $params[] = $userId;
        }
        if ($search !== '') {
            $term = '%' . $search . '%';
            $sql .= ' AND (ac.reason LIKE ? OR u.name LIKE ? OR CAST(ac.ledger_id AS CHAR) LIKE ?)';
            array_push($params, $term, $term, $term);
        }

        $sql .= ' ORDER BY ac.performed_at DESC, ac.id DESC';

        $rows = Database::fetchAll($sql, $params);

        foreach ($rows as &$row) {
            $row['party_name'] = self::resolvePartyName($row['ledger_type'], (int) $row['ledger_id']);
            $row['old_amount'] = self::extractAmount($row['old_data'] ?? null);
            $row['new_amount'] = self::extractAmount($row['new_data'] ?? null);
            $row['status_label'] = self::statusLabel($row);
        }

        return $rows;
    }

    public static function canReverse(array $entry): bool
    {
        if (($entry['status'] ?? 'active') !== 'active') {
            return false;
        }
        if (($entry['reference_type'] ?? '') === 'reversal') {
            return false;
        }

        return !self::hasReversal((string) $entry['ledger_type'], (int) $entry['id']);
    }

    public static function canEdit(array $entry): bool
    {
        if (FinancialLockService::isLocked()) {
            return false;
        }
        if (($entry['status'] ?? 'active') !== 'active') {
            return false;
        }

        return true;
    }

    public static function canDelete(array $entry): bool
    {
        if (FinancialLockService::isLocked()) {
            return false;
        }
        if (($entry['status'] ?? 'active') !== 'active') {
            return false;
        }
        if (($entry['reference_type'] ?? '') === 'reversal') {
            return false;
        }
        if (self::hasReversal((string) $entry['ledger_type'], (int) $entry['id'])) {
            return false;
        }

        return !self::isLinked($entry);
    }

    public static function reverseEntry(string $ledgerType, int $id, string $reason): int
    {
        FinancialLockService::validateReason($reason);
        FinancialLockService::assertUnlocked();

        $entry = self::getEntry($ledgerType, $id);
        if (!$entry) {
            throw new RuntimeException('Ledger entry not found.');
        }

        $paymentId = PaymentService::resolvePaymentIdFromLedgerEntry($entry);
        if ($paymentId > 0) {
            return self::reversePaymentTransaction($paymentId, $reason);
        }

        $source = FinancialTransactionService::resolveFromLedgerEntry($entry);
        if ($source !== null) {
            return self::reverseLinkedBusinessTransaction($source['kind'], $source['id'], $reason);
        }

        if (!self::canReverse($entry)) {
            throw new RuntimeException('This entry cannot be reversed. It may already be reversed.');
        }

        return self::reverseSingleLedgerEntry($ledgerType, $id, $reason, $entry);
    }

    /**
     * Unified reversal — reverses ALL linked records for one customer payment atomically.
     * Idempotent: throws if payment already reversed.
     */
    public static function reversePaymentTransaction(int $paymentId, string $reason): int
    {
        FinancialLockService::validateReason($reason);
        FinancialLockService::assertUnlocked();

        if (PaymentService::isPaymentReversed($paymentId)) {
            throw new RuntimeException('Payment already reversed.');
        }

        $oldSnapshot = PaymentService::paymentTransactionSnapshot($paymentId);
        if (!$oldSnapshot) {
            throw new RuntimeException('Payment not found.');
        }

        $txn = PaymentService::resolvePaymentTransaction($paymentId);
        $payment = $txn['payment'];
        $mode = (string) ($payment['payment_mode'] ?? 'cash');

        $owned = Database::beginTransactionIfNeeded();
        try {
            $primaryReversalId = 0;
            $reversedEntries = [];

            foreach ($txn['customer_ledger'] as $row) {
                $entry = self::normalizeEntry($row, 'customer');
                if (!self::canReverse($entry)) {
                    continue;
                }
                $revId = self::reverseSingleLedgerEntry('customer', (int) $row['id'], $reason, $entry, false, false);
                $primaryReversalId = $primaryReversalId ?: $revId;
                $reversedEntries[] = ['customer', (int) $row['id'], $revId];
            }

            if ($mode === 'cash') {
                foreach ($txn['cash_book'] as $row) {
                    $entry = self::normalizeEntry($row, 'cash');
                    if (!self::canReverse($entry)) {
                        continue;
                    }
                    $revId = self::reverseSingleLedgerEntry('cash', (int) $row['id'], $reason, $entry, false, false);
                    $primaryReversalId = $primaryReversalId ?: $revId;
                    $reversedEntries[] = ['cash', (int) $row['id'], $revId];
                }
            } else {
                foreach ($txn['bank_book'] as $row) {
                    $entry = self::normalizeEntry($row, 'bank');
                    if (!self::canReverse($entry)) {
                        continue;
                    }
                    $revId = self::reverseSingleLedgerEntry('bank', (int) $row['id'], $reason, $entry, false, false);
                    $primaryReversalId = $primaryReversalId ?: $revId;
                    $reversedEntries[] = ['bank', (int) $row['id'], $revId];
                }
            }

            PaymentService::markPaymentReversed($paymentId);

            self::logCorrection(
                'system',
                $paymentId,
                'reverse',
                $oldSnapshot,
                ['status' => 'reversed', 'reversed_entries' => $reversedEntries],
                $reason
            );

            if (!empty($payment['customer_id'])) {
                PaymentService::rebuildCustomerFinancialState((int) $payment['customer_id']);
            }
            self::rebuildCashBookBalances();
            self::rebuildBankBookBalances();

            Database::commitIfNeeded($owned);

            return $primaryReversalId;
        } catch (Throwable $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /**
     * Complete reversal for historically partial corrections (payment already reversed but linked rows active).
     */
    public static function completePartialPaymentReversal(int $paymentId, string $reason): int
    {
        FinancialLockService::validateReason($reason);
        FinancialLockService::assertUnlocked();

        $txn = PaymentService::resolvePaymentTransaction($paymentId);
        if (!$txn['payment']) {
            throw new RuntimeException('Payment not found.');
        }

        if (!PaymentService::isPaymentReversed($paymentId)) {
            return self::reversePaymentTransaction($paymentId, $reason);
        }

        $payment = $txn['payment'];
        $mode = (string) ($payment['payment_mode'] ?? 'cash');
        $owned = Database::beginTransactionIfNeeded();
        try {
            $primaryReversalId = 0;

            foreach ($txn['customer_ledger'] as $row) {
                $entry = self::normalizeEntry($row, 'customer');
                if (!self::canReverse($entry)) {
                    continue;
                }
                $primaryReversalId = self::reverseSingleLedgerEntry('customer', (int) $row['id'], $reason, $entry, false, false) ?: $primaryReversalId;
            }

            if ($mode === 'cash') {
                foreach ($txn['cash_book'] as $row) {
                    $entry = self::normalizeEntry($row, 'cash');
                    if (!self::canReverse($entry)) {
                        continue;
                    }
                    $primaryReversalId = self::reverseSingleLedgerEntry('cash', (int) $row['id'], $reason, $entry, false, false) ?: $primaryReversalId;
                }
            } else {
                foreach ($txn['bank_book'] as $row) {
                    $entry = self::normalizeEntry($row, 'bank');
                    if (!self::canReverse($entry)) {
                        continue;
                    }
                    $primaryReversalId = self::reverseSingleLedgerEntry('bank', (int) $row['id'], $reason, $entry, false, false) ?: $primaryReversalId;
                }
            }

            if (!empty($payment['customer_id'])) {
                PaymentService::rebuildCustomerFinancialState((int) $payment['customer_id']);
            }
            self::rebuildCashBookBalances();
            self::rebuildBankBookBalances();

            Database::commitIfNeeded($owned);

            return $primaryReversalId;
        } catch (Throwable $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /**
     * Unified reverse for diesel / expense / stock / driver / labour cash-bank documents.
     * Reverses all sibling cash/bank rows, related ledgers, and the source document.
     */
    public static function reverseLinkedBusinessTransaction(string $kind, int $sourceId, string $reason): int
    {
        FinancialLockService::validateReason($reason);
        FinancialLockService::assertUnlocked();

        if (!in_array($kind, FinancialTransactionService::LINKED_KINDS, true) || $sourceId <= 0) {
            throw new RuntimeException('Unsupported business transaction.');
        }

        $sourceActive = FinancialTransactionService::isSourceActive($kind, $sourceId);
        $hasBooks = FinancialTransactionService::hasActiveBooks($kind, $sourceId);
        if (!$sourceActive && !$hasBooks) {
            throw new RuntimeException('Transaction already reversed.');
        }

        $oldSnapshot = FinancialTransactionService::sourceRow($kind, $sourceId);
        $owned = Database::beginTransactionIfNeeded();
        try {
            $primaryReversalId = 0;
            $reversedEntries = [];

            foreach (FinancialTransactionService::activeCashRows($kind, $sourceId) as $row) {
                $entry = self::normalizeEntry($row, 'cash');
                if (!self::canReverse($entry)) {
                    continue;
                }
                $revId = self::reverseSingleLedgerEntry('cash', (int) $row['id'], $reason, $entry, false, false);
                $primaryReversalId = $primaryReversalId ?: $revId;
                $reversedEntries[] = ['cash', (int) $row['id'], $revId];
            }

            foreach (FinancialTransactionService::activeBankRows($kind, $sourceId) as $row) {
                $entry = self::normalizeEntry($row, 'bank');
                if (!self::canReverse($entry)) {
                    continue;
                }
                $revId = self::reverseSingleLedgerEntry('bank', (int) $row['id'], $reason, $entry, false, false);
                $primaryReversalId = $primaryReversalId ?: $revId;
                $reversedEntries[] = ['bank', (int) $row['id'], $revId];
            }

            FinancialTransactionService::reverseRelatedLedgers($kind, $sourceId, $reason);
            FinancialTransactionService::markSourceReversed($kind, $sourceId);

            self::logCorrection(
                'system',
                $sourceId,
                'reverse',
                $oldSnapshot,
                ['kind' => $kind, 'status' => 'reversed', 'reversed_entries' => $reversedEntries],
                $reason
            );

            FinancialTransactionService::rebuildPartyBalance($kind, $sourceId);
            self::rebuildCashBookBalances();
            self::rebuildBankBookBalances();

            Database::commitIfNeeded($owned);

            return $primaryReversalId;
        } catch (Throwable $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** Reverse one ledger row (non-payment or building block for unified reversal). */
    private static function reverseSingleLedgerEntry(
        string $ledgerType,
        int $id,
        string $reason,
        ?array $entry = null,
        bool $recalculate = true,
        bool $auditLog = true
    ): int {
        $entry ??= self::getEntry($ledgerType, $id);
        if (!$entry) {
            throw new RuntimeException('Ledger entry not found.');
        }
        if (!self::canReverse($entry)) {
            throw new RuntimeException('This entry cannot be reversed. It may already be reversed.');
        }

        $date = date('Y-m-d');
        $reversalId = match ($ledgerType) {
            'customer' => LedgerService::addCustomerEntry(
                (int) $entry['customer_id'],
                $date,
                'reversal',
                $id,
                'REV-' . $id,
                'Reversal of Ledger Entry #' . $id . ' — ' . $reason,
                (float) $entry['credit'],
                (float) $entry['debit']
            ),
            'cash' => LedgerService::addCashEntry(
                $date,
                'reversal',
                $id,
                'REV-' . $id,
                'Reversal of Ledger Entry #' . $id . ' — ' . $reason,
                (float) ($entry['payment'] ?? 0),
                (float) ($entry['receipt'] ?? 0)
            ),
            'bank' => LedgerService::addBankEntry(
                $date,
                'reversal',
                $id,
                'REV-' . $id,
                'Reversal of Ledger Entry #' . $id . ' — ' . $reason,
                (float) ($entry['withdrawal'] ?? 0),
                (float) ($entry['deposit'] ?? 0)
            ),
            default => throw new RuntimeException('Invalid ledger type.'),
        };

        self::setStatus($ledgerType, $id, 'reversed');

        if ($auditLog) {
            self::logCorrection(
                $ledgerType,
                $id,
                'reverse',
                self::entrySnapshot($entry),
                ['reversal_id' => $reversalId, 'status' => 'reversed'],
                $reason
            );
        }

        if ($recalculate) {
            $entry['status'] = 'reversed';
            self::recalculateAfterCorrection($entry);
        }

        return $reversalId;
    }

    public static function editEntry(string $ledgerType, int $id, array $input, string $reason): void
    {
        FinancialLockService::validateReason($reason);
        FinancialLockService::assertUnlocked();

        $entry = self::getEntry($ledgerType, $id);
        if (!$entry) {
            throw new RuntimeException('Ledger entry not found.');
        }
        if (!self::canEdit($entry)) {
            throw new RuntimeException('This entry cannot be edited.');
        }

        $oldSnapshot = self::entrySnapshot($entry);
        $paymentId = PaymentService::resolvePaymentIdFromLedgerEntry($entry);
        $txnOldSnapshot = $paymentId > 0 ? PaymentService::paymentTransactionSnapshot($paymentId) : null;
        $updates = self::buildEditUpdates($ledgerType, $input);

        $owned = Database::beginTransactionIfNeeded();
        try {
            match ($ledgerType) {
                'customer' => Database::update('customer_ledger', $updates, 'id = ?', [$id]),
                'cash'     => Database::update('cash_book', $updates, 'id = ?', [$id]),
                'bank'     => Database::update('bank_book', $updates, 'id = ?', [$id]),
                default    => throw new RuntimeException('Invalid ledger type.'),
            };

            $newEntry = self::getEntry($ledgerType, $id);

            if ($paymentId > 0) {
                self::editPaymentTransaction($paymentId, $newEntry, $reason, $txnOldSnapshot);
            } else {
                $source = FinancialTransactionService::resolveFromLedgerEntry($newEntry);
                if ($source !== null) {
                    $amount = match ($ledgerType) {
                        'cash' => round(max((float) ($newEntry['receipt'] ?? 0), (float) ($newEntry['payment'] ?? 0)), 2),
                        'bank' => round(max((float) ($newEntry['deposit'] ?? 0), (float) ($newEntry['withdrawal'] ?? 0)), 2),
                        default => 0.0,
                    };
                    FinancialTransactionService::syncSourceAmount($source['kind'], $source['id'], $amount);
                }

                self::logCorrection(
                    $ledgerType,
                    $id,
                    'edit',
                    $oldSnapshot,
                    self::entrySnapshot($newEntry),
                    $reason
                );

                self::recalculateAfterCorrection($newEntry);
            }

            self::assertTestAbortPoint('audit_log');
            Database::commitIfNeeded($owned);
        } catch (Throwable $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /**
     * Unified edit — synchronize all linked payment transaction records to the new amount.
     */
    public static function editPaymentTransaction(int $paymentId, array $entry, string $reason, ?array $oldSnapshot = null): void
    {
        if (PaymentService::isPaymentReversed($paymentId)) {
            throw new RuntimeException('Cannot edit a reversed payment.');
        }

        $ledgerType = (string) ($entry['ledger_type'] ?? '');
        $amount = match ($ledgerType) {
            'customer' => round(max((float) ($entry['credit'] ?? 0), (float) ($entry['debit'] ?? 0)), 2),
            'cash'     => round(max((float) ($entry['receipt'] ?? 0), (float) ($entry['payment'] ?? 0)), 2),
            'bank'     => round(max((float) ($entry['deposit'] ?? 0), (float) ($entry['withdrawal'] ?? 0)), 2),
            default    => 0.0,
        };

        if ($amount <= 0) {
            throw new RuntimeException('Edited amount must be greater than zero.');
        }

        $owned = Database::beginTransactionIfNeeded();
        try {
            PaymentService::syncPaymentTransactionAmounts($paymentId, $amount);
            self::assertTestAbortPoint('payment_update');

            self::logCorrection(
                'system',
                $paymentId,
                'edit',
                $oldSnapshot ?? PaymentService::paymentTransactionSnapshot($paymentId),
                PaymentService::paymentTransactionSnapshot($paymentId),
                $reason
            );
            self::assertTestAbortPoint('audit_log');

            PaymentService::rebuildBalancesForPayment($paymentId);
            self::assertTestAbortPoint('rebuild');

            self::rebuildCashBookBalances();
            self::assertTestAbortPoint('cash_rebuild');

            self::rebuildBankBookBalances();
            self::assertTestAbortPoint('bank_rebuild');

            Database::commitIfNeeded($owned);
        } catch (Throwable $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** Test hook — only active when ACS_TEST_ABORT_AFTER is defined (CLI rollback tests). */
    private static function assertTestAbortPoint(string $point): void
    {
        if (!defined('ACS_TEST_ABORT_AFTER')) {
            return;
        }
        $target = (string) constant('ACS_TEST_ABORT_AFTER');
        if ($target === $point || $target === 'all') {
            throw new RuntimeException('ACS_TEST_ABORT at ' . $point);
        }
    }

    public static function deleteEntry(string $ledgerType, int $id, string $reason): void
    {
        FinancialLockService::validateReason($reason);
        FinancialLockService::assertUnlocked();

        $entry = self::getEntry($ledgerType, $id);
        if (!$entry) {
            throw new RuntimeException('Ledger entry not found.');
        }
        if (!self::canDelete($entry)) {
            throw new RuntimeException(
                'Ledger entry is linked with business transactions. Use Reverse Entry instead.'
            );
        }

        $oldSnapshot = self::entrySnapshot($entry);

        $owned = Database::beginTransactionIfNeeded();
        try {
            self::setStatus($ledgerType, $id, 'deleted');

            self::logCorrection(
                $ledgerType,
                $id,
                'delete',
                $oldSnapshot,
                ['status' => 'deleted'],
                $reason
            );

            $entry['status'] = 'deleted';
            self::recalculateAfterCorrection($entry);

            Database::commitIfNeeded($owned);
        } catch (Throwable $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** Immutable audit log — never UPDATE or DELETE these rows. */
    public static function logCorrection(
        string $ledgerType,
        int $ledgerId,
        string $action,
        ?array $oldData,
        ?array $newData,
        string $reason
    ): int {
        return Database::insert('accounting_corrections', [
            'ledger_type'  => $ledgerType,
            'ledger_id'    => $ledgerId,
            'action'       => $action,
            'old_data'     => $oldData !== null ? json_encode($oldData, JSON_UNESCAPED_UNICODE) : null,
            'new_data'     => $newData !== null ? json_encode($newData, JSON_UNESCAPED_UNICODE) : null,
            'reason'       => trim($reason),
            'performed_by' => Auth::id(),
            'performed_at' => date('Y-m-d H:i:s'),
            'ip_address'   => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent'   => isset($_SERVER['HTTP_USER_AGENT'])
                ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255)
                : null,
        ]);
    }

    public static function recalculateAfterCorrection(array $entry): void
    {
        AccountingRebuildService::rebuildFromCorrectionEntry($entry);
    }

    public static function rebuildCustomerLedgerBalances(int $customerId): void
    {
        LedgerService::rebuildCustomerBalanceFromLedger($customerId);
    }

    public static function rebuildCashBookBalances(): void
    {
        $filter = LedgerService::cashBankActiveFilter('cash_book');
        $all = Database::fetchAll(
            "SELECT id, receipt, payment FROM cash_book WHERE 1=1 {$filter} ORDER BY id ASC"
        );
        if (empty($all)) {
            return;
        }

        $hasPrior = Database::fetchColumn(
            "SELECT id FROM cash_book WHERE id < ? {$filter} LIMIT 1",
            [(int) $all[0]['id']]
        );
        $balance = $hasPrior ? self::lastActiveCashBalanceBefore((int) $all[0]['id']) : (float) setting('cash_in_hand', 0);

        foreach ($all as $row) {
            $balance += (float) $row['receipt'] - (float) $row['payment'];
            Database::update('cash_book', ['balance' => round($balance, 2)], 'id = ?', [(int) $row['id']]);
        }
    }

    public static function rebuildBankBookBalances(): void
    {
        $filter = LedgerService::cashBankActiveFilter('bank_book');
        $all = Database::fetchAll(
            "SELECT id, deposit, withdrawal FROM bank_book WHERE 1=1 {$filter} ORDER BY id ASC"
        );
        if (empty($all)) {
            return;
        }

        $hasPrior = Database::fetchColumn(
            "SELECT id FROM bank_book WHERE id < ? {$filter} LIMIT 1",
            [(int) $all[0]['id']]
        );
        $balance = $hasPrior ? self::lastActiveBankBalanceBefore((int) $all[0]['id']) : (float) setting('bank_balance', 0);

        foreach ($all as $row) {
            $balance += (float) $row['deposit'] - (float) $row['withdrawal'];
            Database::update('bank_book', ['balance' => round($balance, 2)], 'id = ?', [(int) $row['id']]);
        }
    }

    private static function isLinked(array $entry): bool
    {
        $type = (string) ($entry['ledger_type'] ?? '');
        $refType = (string) ($entry['reference_type'] ?? '');
        $refId = (int) ($entry['reference_id'] ?? 0);

        if ($type === 'customer') {
            if ($refId > 0 && in_array($refType, self::LINKED_CUSTOMER_TYPES, true)) {
                return true;
            }
        }

        if ($type === 'cash' || $type === 'bank') {
            if ($refId > 0 && in_array($refType, self::LINKED_CASH_BANK_TYPES, true)) {
                return true;
            }
        }

        return false;
    }

    private static function hasReversal(string $ledgerType, int $ledgerId): bool
    {
        return match ($ledgerType) {
            'customer' => (bool) Database::fetchColumn(
                "SELECT id FROM customer_ledger WHERE reference_type = 'reversal' AND reference_id = ? LIMIT 1",
                [$ledgerId]
            ),
            'cash' => (bool) Database::fetchColumn(
                "SELECT id FROM cash_book WHERE reference_type = 'reversal' AND reference_id = ? LIMIT 1",
                [$ledgerId]
            ),
            'bank' => (bool) Database::fetchColumn(
                "SELECT id FROM bank_book WHERE reference_type = 'reversal' AND reference_id = ? LIMIT 1",
                [$ledgerId]
            ),
            default => false,
        };
    }

    private static function setStatus(string $ledgerType, int $id, string $status): void
    {
        $table = match ($ledgerType) {
            'customer' => 'customer_ledger',
            'cash'     => 'cash_book',
            'bank'     => 'bank_book',
            default    => throw new RuntimeException('Invalid ledger type.'),
        };

        Database::update($table, ['status' => $status], 'id = ?', [$id]);
    }

    private static function buildEditUpdates(string $ledgerType, array $input): array
    {
        $date = (string) ($input['transaction_date'] ?? date('Y-m-d'));
        $description = trim((string) ($input['description'] ?? ''));

        if ($description === '') {
            throw new RuntimeException('Description is required.');
        }

        return match ($ledgerType) {
            'customer' => self::buildCustomerEdit($input, $date, $description),
            'cash'     => self::buildCashEdit($input, $date, $description),
            'bank'     => self::buildBankEdit($input, $date, $description),
            default    => throw new RuntimeException('Invalid ledger type.'),
        };
    }

    private static function buildCustomerEdit(array $input, string $date, string $description): array
    {
        $debit = round((float) ($input['debit'] ?? 0), 2);
        $credit = round((float) ($input['credit'] ?? 0), 2);
        if ($debit <= 0 && $credit <= 0) {
            throw new RuntimeException('Enter a debit or credit amount.');
        }

        return [
            'transaction_date' => $date,
            'description'      => $description,
            'debit'            => $debit,
            'credit'           => $credit,
        ];
    }

    private static function buildCashEdit(array $input, string $date, string $description): array
    {
        $receipt = round((float) ($input['receipt'] ?? 0), 2);
        $payment = round((float) ($input['payment'] ?? 0), 2);
        if ($receipt <= 0 && $payment <= 0) {
            throw new RuntimeException('Enter a receipt or payment amount.');
        }

        return [
            'transaction_date' => $date,
            'description'      => $description,
            'receipt'          => $receipt,
            'payment'          => $payment,
        ];
    }

    private static function buildBankEdit(array $input, string $date, string $description): array
    {
        $deposit = round((float) ($input['deposit'] ?? 0), 2);
        $withdrawal = round((float) ($input['withdrawal'] ?? 0), 2);
        if ($deposit <= 0 && $withdrawal <= 0) {
            throw new RuntimeException('Enter a deposit or withdrawal amount.');
        }

        return [
            'transaction_date' => $date,
            'description'      => $description,
            'deposit'          => $deposit,
            'withdrawal'       => $withdrawal,
        ];
    }

    private static function normalizeEntry(array $row, string $ledgerType): array
    {
        $row['ledger_type'] = $ledgerType;
        $row['status'] = $row['status'] ?? 'active';
        $row['debit_display'] = $ledgerType === 'customer'
            ? (float) ($row['debit'] ?? 0)
            : (float) ($row['receipt'] ?? $row['deposit'] ?? 0);
        $row['credit_display'] = $ledgerType === 'customer'
            ? (float) ($row['credit'] ?? 0)
            : (float) ($row['payment'] ?? $row['withdrawal'] ?? 0);

        return $row;
    }

    private static function entrySnapshot(?array $entry): ?array
    {
        if (!$entry) {
            return null;
        }

        return [
            'ledger_type'      => $entry['ledger_type'] ?? null,
            'id'               => $entry['id'] ?? null,
            'transaction_date' => $entry['transaction_date'] ?? null,
            'reference_type'   => $entry['reference_type'] ?? null,
            'reference_id'     => $entry['reference_id'] ?? null,
            'reference_no'     => $entry['reference_no'] ?? null,
            'description'      => $entry['description'] ?? null,
            'debit'            => $entry['debit'] ?? null,
            'credit'           => $entry['credit'] ?? null,
            'receipt'          => $entry['receipt'] ?? null,
            'payment'          => $entry['payment'] ?? null,
            'deposit'          => $entry['deposit'] ?? null,
            'withdrawal'       => $entry['withdrawal'] ?? null,
            'status'           => $entry['status'] ?? 'active',
            'customer_id'      => $entry['customer_id'] ?? null,
        ];
    }

    private static function resolvePartyName(string $ledgerType, int $ledgerId): string
    {
        if ($ledgerType === 'system' && $ledgerId > 0) {
            $trip = Database::fetchOne('SELECT trip_no FROM trips WHERE id = ? AND deleted_at IS NULL', [$ledgerId]);
            if ($trip) {
                return 'Trip ' . (string) $trip['trip_no'];
            }
            return 'Trip #' . $ledgerId;
        }

        if ($ledgerType === 'system') {
            return 'System';
        }

        $entry = self::getEntry($ledgerType, $ledgerId);

        return $entry['party_name'] ?? '—';
    }

    private static function extractAmount(?string $json): ?float
    {
        if (!$json) {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }

        foreach (['old_amount', 'new_amount', 'labour_cost', 'debit', 'credit', 'receipt', 'payment', 'deposit', 'withdrawal'] as $key) {
            if (isset($data[$key]) && (float) $data[$key] >= 0) {
                return (float) $data[$key];
            }
        }

        return null;
    }

    private static function statusLabel(array $row): string
    {
        return match ($row['action'] ?? '') {
            'reverse' => 'Reversed',
            'delete'  => 'Deleted',
            'edit'    => 'Edited',
            'lock'    => 'Locked',
            'unlock'  => 'Unlocked',
            default   => ucfirst((string) ($row['action'] ?? '')),
        };
    }

    private static function lastActiveCashBalanceBefore(int $id): float
    {
        $filter = LedgerService::cashBankActiveFilter('cash_book');
        $balance = Database::fetchColumn(
            "SELECT balance FROM cash_book WHERE id < ? {$filter} ORDER BY id DESC LIMIT 1",
            [$id]
        );

        return $balance !== false && $balance !== null ? (float) $balance : (float) setting('cash_in_hand', 0);
    }

    private static function lastActiveBankBalanceBefore(int $id): float
    {
        $filter = LedgerService::cashBankActiveFilter('bank_book');
        $balance = Database::fetchColumn(
            "SELECT balance FROM bank_book WHERE id < ? {$filter} ORDER BY id DESC LIMIT 1",
            [$id]
        );

        return $balance !== false && $balance !== null ? (float) $balance : (float) setting('bank_balance', 0);
    }
}
