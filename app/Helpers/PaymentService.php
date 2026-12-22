<?php
/**
 * Payment Service — advance vs invoice payments, duplicate protection, balance recalculation.
 */

declare(strict_types=1);

class PaymentService
{
    /** Reject duplicate payment_no or reference numbers already in use. */
    public static function assertNotDuplicate(array $data, ?int $excludeId = null): void
    {
        $excludeSql = $excludeId ? ' AND id != ?' : '';
        $excludeParams = $excludeId ? [$excludeId] : [];

        $paymentNo = trim((string) ($data['payment_no'] ?? ''));
        if ($paymentNo !== '') {
            $exists = Database::fetchColumn(
                'SELECT id FROM customer_payments WHERE payment_no = ? AND deleted_at IS NULL' . $excludeSql . ' LIMIT 1',
                array_merge([$paymentNo], $excludeParams)
            );
            if ($exists) {
                throw new RuntimeException('Payment already received.');
            }
        }

        $refs = array_unique(array_filter([
            trim((string) ($data['reference_no'] ?? '')),
            trim((string) ($data['transaction_reference'] ?? '')),
            trim((string) ($data['bank_reference'] ?? '')),
            trim((string) ($data['gateway_reference'] ?? '')),
            trim((string) ($data['cheque_no'] ?? '')),
        ]));

        foreach ($refs as $ref) {
            $exists = Database::fetchColumn(
                'SELECT id FROM customer_payments WHERE deleted_at IS NULL' . $excludeSql . '
                 AND (reference_no = ? OR transaction_reference = ? OR bank_reference = ?
                      OR gateway_reference = ? OR cheque_no = ?) LIMIT 1',
                array_merge([$ref, $ref, $ref, $ref, $ref], $excludeParams)
            );
            if ($exists) {
                throw new RuntimeException('Payment already received.');
            }
        }
    }

    /**
     * Block rapid duplicate advance from double-submit (same order, amount, date within 2 minutes).
     * Legitimate separate payments on different days or after cooldown are allowed.
     */
    public static function assertNoRecentDuplicateAdvance(?int $orderId, float $amount, string $paymentDate, int $customerId = 0): void
    {
        $active = SchemaCompat::activePaymentFilter('customer_payments');
        $typeSql = SchemaCompat::hasPaymentTypeColumn() ? " AND payment_type = 'advance'" : '';

        if (!empty($orderId)) {
            $existing = Database::fetchColumn(
                "SELECT id FROM customer_payments
                 WHERE order_id = ? AND amount = ? AND payment_date = ?
                 AND deleted_at IS NULL{$typeSql}{$active}
                 AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
                 LIMIT 1",
                [$orderId, $amount, $paymentDate]
            );
        } elseif ($customerId > 0) {
            $existing = Database::fetchColumn(
                "SELECT id FROM customer_payments
                 WHERE customer_id = ? AND order_id IS NULL AND amount = ? AND payment_date = ?
                 AND deleted_at IS NULL{$typeSql}{$active}
                 AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
                 LIMIT 1",
                [$customerId, $amount, $paymentDate]
            );
        } else {
            $existing = false;
        }

        if ($existing) {
            throw new RuntimeException('Duplicate advance payment detected. Please refresh before retrying.');
        }
    }

    /** Normalize reference fields from form input. */
    public static function normalizeReferences(array $input): array
    {
        $referenceNo = trim((string) ($input['reference_no'] ?? ''));
        $chequeNo = trim((string) ($input['cheque_no'] ?? ''));
        $mode = (string) ($input['payment_mode'] ?? 'cash');

        return [
            'reference_no'          => $referenceNo,
            'transaction_reference' => $referenceNo !== '' ? $referenceNo : null,
            'bank_reference'        => $mode === 'bank' && $referenceNo !== '' ? $referenceNo : null,
            'gateway_reference'     => $mode === 'upi' && $referenceNo !== '' ? $referenceNo : null,
            'cheque_no'             => $chequeNo !== '' ? $chequeNo : null,
        ];
    }

    /** Record advance against an order or independent customer advance. */
    public static function recordAdvance(array $input): int
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $paymentId = self::recordAdvanceInternal($input);
            Database::commitIfNeeded($owned);

            return $paymentId;
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** @internal */
    private static function recordAdvanceInternal(array $input): int
    {
        $customerId = (int) ($input['customer_id'] ?? 0);
        $orderId = !empty($input['order_id']) ? (int) $input['order_id'] : null;
        $amount = (float) ($input['amount'] ?? 0);

        if (!$customerId || $amount <= 0) {
            throw new RuntimeException('Customer and amount are required for advance payment.');
        }

        $order = null;
        if ($orderId) {
            $order = Database::fetchOne(
                'SELECT o.*, c.name as customer_name FROM orders o
                 JOIN customers c ON c.id = o.customer_id
                 WHERE o.id = ? AND o.deleted_at IS NULL',
                [$orderId]
            );
            if (!$order || (int) $order['customer_id'] !== $customerId) {
                throw new RuntimeException('Invalid order for this customer.');
            }

            $invoice = Database::fetchOne(
                'SELECT id FROM invoices WHERE order_id = ? AND deleted_at IS NULL LIMIT 1',
                [$orderId]
            );
            if ($invoice) {
                throw new RuntimeException('This order is already invoiced. Collect payment on the invoice page.');
            }
        }

        $refs = self::normalizeReferences($input);
        $paymentDate = (string) ($input['payment_date'] ?? date('Y-m-d'));
        $paymentMode = (string) ($input['payment_mode'] ?? 'cash');
        $paymentNo = AutoNumber::next('customer_payment');

        self::assertNotDuplicate(array_merge(['payment_no' => $paymentNo], $refs, [
            'cheque_no' => $refs['cheque_no'],
        ]));

        self::assertNoRecentDuplicateAdvance($orderId, $amount, $paymentDate, $customerId);

        $paymentId = Database::insert('customer_payments', [
            'payment_no'            => $paymentNo,
            'customer_id'           => $customerId,
            'order_id'              => $orderId ?: null,
            'invoice_id'            => null,
            'payment_type'          => 'advance',
            'payment_date'          => $paymentDate,
            'amount'                => $amount,
            'payment_mode'          => $paymentMode,
            'reference_no'          => $refs['reference_no'] ?: null,
            'transaction_reference' => $refs['transaction_reference'],
            'bank_reference'        => $refs['bank_reference'],
            'gateway_reference'     => $refs['gateway_reference'],
            'bank_name'             => trim((string) ($input['bank_name'] ?? '')) ?: null,
            'cheque_no'             => $refs['cheque_no'],
            'cheque_date'           => ($input['cheque_date'] ?? '') ?: null,
            'remarks'               => trim((string) ($input['remarks'] ?? '')) ?: null,
            'created_by'            => Auth::id(),
            'created_at'            => date('Y-m-d H:i:s'),
        ]);

        $narration = $order
            ? 'Advance Received Against Order ' . $order['order_no']
            : 'Customer Advance Payment ' . $paymentNo;

        // Canonical flow: Customer Advance -> Dr Cash/Bank, Cr Customer Advance.
        // Customer ledger credit is recorded immediately upon receipt.
        LedgerService::addCustomerEntry(
            $customerId, $paymentDate, 'payment', $paymentId, $paymentNo,
            $narration, 0, $amount
        );

        LedgerService::postPaymentReceipt(
            $paymentDate, 'customer_payment', $paymentId, $paymentNo,
            $narration, $amount, $paymentMode
        );

        if ($orderId) {
            Database::insert('order_payments', [
                'order_id'            => $orderId,
                'customer_payment_id' => $paymentId,
                'amount'              => $amount,
                'payment_date'        => $paymentDate,
            ]);

            self::syncOrderBalance($orderId);
        } else {
            self::recalculateCustomerBalance($customerId);
        }

        return $paymentId;
    }

    /** Record payment against an invoice — never treated as advance. */
    public static function recordInvoicePayment(array $input): int
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $paymentId = self::recordInvoicePaymentInternal($input);
            Database::commitIfNeeded($owned);

            return $paymentId;
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** @internal */
    private static function recordInvoicePaymentInternal(array $input): int
    {
        $invoiceId = (int) ($input['invoice_id'] ?? 0);
        $amount = (float) ($input['amount'] ?? 0);

        if (!$invoiceId || $amount <= 0) {
            throw new RuntimeException('Invoice and amount are required.');
        }

        $invoice = Database::fetchOne(
            'SELECT i.*, c.name as customer_name FROM invoices i
             JOIN customers c ON c.id = i.customer_id
             WHERE i.id = ? AND i.deleted_at IS NULL',
            [$invoiceId]
        );
        if (!$invoice) {
            throw new RuntimeException('Invoice not found.');
        }

        $balance = OutstandingService::invoiceBalance($invoiceId);
        if ($amount > $balance + 0.01) {
            throw new RuntimeException('Payment cannot exceed outstanding balance.');
        }

        $customerId = (int) $invoice['customer_id'];
        $refs = self::normalizeReferences($input);
        $paymentDate = (string) ($input['payment_date'] ?? date('Y-m-d'));
        $paymentMode = (string) ($input['payment_mode'] ?? 'cash');
        $paymentNo = AutoNumber::next('customer_payment');

        self::assertNotDuplicate(array_merge(['payment_no' => $paymentNo], $refs, [
            'cheque_no' => $refs['cheque_no'],
        ]));

        $paymentId = Database::insert('customer_payments', [
            'payment_no'            => $paymentNo,
            'customer_id'           => $customerId,
            'order_id'              => null,
            'invoice_id'            => $invoiceId,
            'payment_type'          => 'invoice',
            'payment_date'          => $paymentDate,
            'amount'                => $amount,
            'payment_mode'          => $paymentMode,
            'reference_no'          => $refs['reference_no'] ?: null,
            'transaction_reference' => $refs['transaction_reference'],
            'bank_reference'        => $refs['bank_reference'],
            'gateway_reference'     => $refs['gateway_reference'],
            'bank_name'             => trim((string) ($input['bank_name'] ?? '')) ?: null,
            'cheque_no'             => $refs['cheque_no'],
            'cheque_date'           => ($input['cheque_date'] ?? '') ?: null,
            'remarks'               => trim((string) ($input['remarks'] ?? '')) ?: null,
            'created_by'            => Auth::id(),
            'created_at'            => date('Y-m-d H:i:s'),
        ]);

        LedgerService::addCustomerEntry(
            $customerId, $paymentDate, 'payment', $paymentId, $paymentNo,
            'Payment against invoice ' . $invoice['invoice_no'], 0, $amount
        );

        if ($paymentMode === 'cash') {
            LedgerService::addCashEntry(
                $paymentDate, 'customer_payment', $paymentId, $paymentNo,
                'Payment from ' . $invoice['customer_name'], $amount, 0
            );
        } else {
            LedgerService::addBankEntry(
                $paymentDate, 'customer_payment', $paymentId, $paymentNo,
                'Payment from ' . $invoice['customer_name'], $amount, 0
            );
        }

        self::syncInvoiceBalance($invoiceId);

        return $paymentId;
    }

    /** Recalculate customer current_balance from ledger (source of truth). */
    public static function recalculateCustomerBalance(int $customerId): void
    {
        LedgerService::rebuildCustomerBalanceFromLedger($customerId);
    }

    /**
     * Full rebuild for one customer — invoices, orders, then ledger cache.
     * Never uses incremental delta updates.
     */
    public static function rebuildCustomerFinancialState(int $customerId): void
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $invoices = Database::fetchAll(
                'SELECT id FROM invoices WHERE customer_id = ? AND deleted_at IS NULL',
                [$customerId]
            );
            foreach ($invoices as $invoice) {
                self::syncInvoiceBalance((int) $invoice['id']);
            }

            $orders = Database::fetchAll(
                'SELECT o.id FROM orders o
                 WHERE o.customer_id = ? AND o.deleted_at IS NULL
                 AND NOT EXISTS (
                     SELECT 1 FROM invoices i WHERE i.order_id = o.id AND i.deleted_at IS NULL
                 )',
                [$customerId]
            );
            foreach ($orders as $order) {
                self::syncOrderBalance((int) $order['id']);
            }

            LedgerService::rebuildCustomerBalanceFromLedger($customerId);
            Database::commitIfNeeded($owned);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** After customer ledger correction — sync customer_payments and cash/bank rows. */
    public static function syncFromCustomerLedgerCorrection(array $entry): void
    {
        if (($entry['reference_type'] ?? '') !== 'payment') {
            return;
        }

        $paymentId = (int) ($entry['reference_id'] ?? 0);
        if ($paymentId <= 0) {
            return;
        }

        $status = (string) ($entry['status'] ?? 'active');
        if (in_array($status, ['reversed', 'deleted'], true)) {
            self::markPaymentReversed($paymentId);
            return;
        }

        $amount = round((float) ($entry['credit'] ?? 0), 2);
        if ($amount <= 0) {
            $amount = round((float) ($entry['debit'] ?? 0), 2);
        }

        self::syncPaymentTransactionAmounts($paymentId, $amount);
    }

    /** After cash/bank correction — sync customer_payments + customer ledger payment row. */
    public static function syncFromCashBankCorrection(array $entry): void
    {
        if (($entry['reference_type'] ?? '') !== 'customer_payment') {
            return;
        }

        $paymentId = (int) ($entry['reference_id'] ?? 0);
        if ($paymentId <= 0) {
            return;
        }

        $ledgerType = (string) ($entry['ledger_type'] ?? '');
        $status = (string) ($entry['status'] ?? 'active');

        if (in_array($status, ['reversed', 'deleted'], true)) {
            self::markPaymentReversed($paymentId);
            return;
        }

        $amount = $ledgerType === 'bank'
            ? round((float) ($entry['deposit'] ?? 0), 2)
            : round((float) ($entry['receipt'] ?? 0), 2);

        if ($amount <= 0) {
            return;
        }

        self::syncPaymentTransactionAmounts($paymentId, $amount);
    }

    /** Resolve customer_payment ID from a ledger correction entry. */
    public static function resolvePaymentIdFromLedgerEntry(array $entry): int
    {
        $ledgerType = (string) ($entry['ledger_type'] ?? '');
        $refType = (string) ($entry['reference_type'] ?? '');
        $refId = (int) ($entry['reference_id'] ?? 0);

        if ($refId <= 0) {
            return 0;
        }

        if ($ledgerType === 'customer' && $refType === 'payment') {
            return $refId;
        }

        if (($ledgerType === 'cash' || $ledgerType === 'bank') && $refType === 'customer_payment') {
            return $refId;
        }

        return 0;
    }

    /** Whether a customer payment is already reversed. */
    public static function isPaymentReversed(int $paymentId): bool
    {
        if ($paymentId <= 0 || !SchemaCompat::hasPaymentStatusColumn()) {
            return false;
        }

        $status = Database::fetchColumn(
            'SELECT status FROM customer_payments WHERE id = ? AND deleted_at IS NULL',
            [$paymentId]
        );

        return $status === 'reversed';
    }

    /**
     * All records linked to one customer payment financial transaction.
     *
     * @return array{payment: ?array, customer_ledger: list<array>, cash_book: list<array>, bank_book: list<array>, order_payments: list<array>}
     */
    public static function resolvePaymentTransaction(int $paymentId): array
    {
        $payment = Database::fetchOne(
            'SELECT * FROM customer_payments WHERE id = ? AND deleted_at IS NULL',
            [$paymentId]
        );

        if (!$payment) {
            return [
                'payment'         => null,
                'customer_ledger' => [],
                'cash_book'       => [],
                'bank_book'       => [],
                'order_payments'  => [],
            ];
        }

        return [
            'payment'         => $payment,
            'customer_ledger' => Database::fetchAll(
                "SELECT * FROM customer_ledger WHERE reference_type = 'payment' AND reference_id = ?",
                [$paymentId]
            ),
            'cash_book' => Database::fetchAll(
                "SELECT * FROM cash_book WHERE reference_type = 'customer_payment' AND reference_id = ?",
                [$paymentId]
            ),
            'bank_book' => Database::fetchAll(
                "SELECT * FROM bank_book WHERE reference_type = 'customer_payment' AND reference_id = ?",
                [$paymentId]
            ),
            'order_payments' => Database::fetchAll(
                'SELECT * FROM order_payments WHERE customer_payment_id = ?',
                [$paymentId]
            ),
        ];
    }

    /** Mark customer payment reversed (used by unified correction). */
    public static function markPaymentReversed(int $paymentId): void
    {
        self::setPaymentRecordStatus($paymentId, 'reversed');
    }

    /** Snapshot for unified correction audit log. */
    public static function paymentTransactionSnapshot(int $paymentId): ?array
    {
        $txn = self::resolvePaymentTransaction($paymentId);
        if (!$txn['payment']) {
            return null;
        }

        return [
            'payment_id'   => $paymentId,
            'payment_no'   => $txn['payment']['payment_no'] ?? null,
            'amount'       => (float) ($txn['payment']['amount'] ?? 0),
            'payment_mode' => $txn['payment']['payment_mode'] ?? null,
            'status'       => $txn['payment']['status'] ?? 'active',
            'order_id'     => $txn['payment']['order_id'] ?? null,
            'invoice_id'   => $txn['payment']['invoice_id'] ?? null,
            'customer_id'  => $txn['payment']['customer_id'] ?? null,
            'ledger_ids'   => array_column($txn['customer_ledger'], 'id'),
            'cash_ids'     => array_column($txn['cash_book'], 'id'),
            'bank_ids'     => array_column($txn['bank_book'], 'id'),
        ];
    }

    /** Synchronize all linked payment transaction amounts after an edit. */
    public static function syncPaymentTransactionAmounts(int $paymentId, float $amount): void
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return;
        }

        self::updatePaymentAmount($paymentId, $amount);
        self::syncOrderPaymentAmount($paymentId, $amount);
        self::syncCashBankReceiptForPayment($paymentId, $amount);
        self::syncCustomerLedgerPaymentAmount($paymentId, $amount);
    }

    /** Rebuild order/invoice/customer balances for a payment. */
    public static function rebuildBalancesForPayment(int $paymentId): void
    {
        $payment = Database::fetchOne(
            'SELECT customer_id, order_id, invoice_id FROM customer_payments WHERE id = ? AND deleted_at IS NULL',
            [$paymentId]
        );
        if (!$payment) {
            return;
        }

        if (!empty($payment['invoice_id'])) {
            self::syncInvoiceBalance((int) $payment['invoice_id']);
        } elseif (!empty($payment['order_id'])) {
            self::syncOrderBalance((int) $payment['order_id']);
        } elseif (!empty($payment['customer_id'])) {
            self::rebuildCustomerFinancialState((int) $payment['customer_id']);
        }
    }

    private static function updatePaymentAmount(int $paymentId, float $amount): void
    {
        $updates = [
            'amount'     => round($amount, 2),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if (SchemaCompat::hasPaymentStatusColumn()) {
            $updates['status'] = 'active';
        }

        Database::update('customer_payments', $updates, 'id = ? AND deleted_at IS NULL', [$paymentId]);
    }

    private static function setPaymentRecordStatus(int $paymentId, string $status): void
    {
        if (!SchemaCompat::hasPaymentStatusColumn()) {
            return;
        }

        Database::update('customer_payments', [
            'status'     => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id = ? AND deleted_at IS NULL', [$paymentId]);
    }

    private static function syncCashBankReceiptForPayment(int $paymentId, float $amount): void
    {
        $filter = LedgerService::cashBankActiveFilter('cash_book');
        Database::update(
            'cash_book',
            ['receipt' => round($amount, 2)],
            "reference_type = 'customer_payment' AND reference_id = ? {$filter}",
            [$paymentId]
        );

        $bankFilter = LedgerService::cashBankActiveFilter('bank_book');
        Database::update(
            'bank_book',
            ['deposit' => round($amount, 2)],
            "reference_type = 'customer_payment' AND reference_id = ? {$bankFilter}",
            [$paymentId]
        );
    }

    private static function syncCustomerLedgerPaymentAmount(int $paymentId, float $amount): void
    {
        $filter = LedgerService::customerLedgerActiveFilter();
        Database::update(
            'customer_ledger',
            ['credit' => round($amount, 2), 'debit' => 0],
            "reference_type = 'payment' AND reference_id = ? {$filter}",
            [$paymentId]
        );
    }

    private static function syncOrderPaymentAmount(int $paymentId, float $amount): void
    {
        Database::update(
            'order_payments',
            ['amount' => round($amount, 2)],
            'customer_payment_id = ?',
            [$paymentId]
        );
    }

    /**
     * Allocate an unallocated customer advance to an invoice.
     * Enforces canonical rule: Advance allocation settles invoice receivable
     * without creating duplicate cash/bank entries or duplicate ledger credits.
     */
    public static function allocateCustomerAdvance(int $paymentId, int $invoiceId): void
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $payment = Database::fetchOne(
                'SELECT * FROM customer_payments WHERE id = ? AND deleted_at IS NULL',
                [$paymentId]
            );
            if (!$payment) {
                throw new RuntimeException('Advance payment not found.');
            }
            if (($payment['payment_type'] ?? '') !== 'advance') {
                throw new RuntimeException('Payment is not an advance payment.');
            }

            $invoice = Database::fetchOne(
                'SELECT * FROM invoices WHERE id = ? AND deleted_at IS NULL',
                [$invoiceId]
            );
            if (!$invoice) {
                throw new RuntimeException('Invoice not found.');
            }
            if ((int) $payment['customer_id'] !== (int) $invoice['customer_id']) {
                throw new RuntimeException('Advance and invoice must belong to the same customer.');
            }

            // Link advance to invoice
            Database::update('customer_payments', [
                'invoice_id' => $invoiceId,
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$paymentId]);

            self::syncInvoiceBalance($invoiceId);
            self::recalculateCustomerBalance((int) $payment['customer_id']);

            Database::commitIfNeeded($owned);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /**
     * Recalculate invoice amount_received / balance from advance + invoice payments.
     * Never overwrites payment history — reads from customer_payments.
     */
    public static function syncInvoiceBalance(int $invoiceId): void
    {
        $invoice = Database::fetchOne(
            'SELECT total_amount, advance_received, order_id, customer_id FROM invoices WHERE id = ? AND deleted_at IS NULL',
            [$invoiceId]
        );
        if (!$invoice) {
            return;
        }

        if (!empty($invoice['order_id'])) {
            // Partial invoicing: order advance is allocated to invoices in
            // order (FIFO) so the same advance is never counted twice.
            $advanceTotal = self::orderAdvanceTotal((int) $invoice['order_id']);
            $earlierTotals = (float) Database::fetchColumn(
                'SELECT COALESCE(SUM(total_amount),0) FROM invoices
                 WHERE order_id = ? AND deleted_at IS NULL AND id < ?',
                [(int) $invoice['order_id'], $invoiceId]
            );
            $advanceReceived = min(
                (float) $invoice['total_amount'],
                max(0.0, $advanceTotal - $earlierTotals)
            );
        } else {
            $advanceReceived = (float) ($invoice['advance_received'] ?? 0);
        }

        // Include any directly allocated advances for this invoice (where order_id is null)
        $activeFilter = SchemaCompat::activePaymentFilter('customer_payments');
        $directAdvances = (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
             WHERE invoice_id = ? AND payment_type = 'advance' AND (order_id IS NULL OR order_id = 0)
             AND deleted_at IS NULL {$activeFilter}",
            [$invoiceId]
        );
        $advanceReceived += $directAdvances;

        $invoicePayments = SchemaCompat::sumInvoiceLinkedPayments($invoiceId);

        $totalReceived = round($advanceReceived + $invoicePayments, 2);
        $balance = round(max(0, (float) $invoice['total_amount'] - $totalReceived), 2);

        Database::update('invoices', [
            'advance_received' => round($advanceReceived, 2),
            'amount_received'  => $totalReceived,
            'balance_amount'   => $balance,
            'updated_at'       => date('Y-m-d H:i:s'),
        ], 'id = ?', [$invoiceId]);

        if (!empty($invoice['order_id'])) {
            $orderId = (int) $invoice['order_id'];
            $orderReceived = round(
                self::orderAdvanceTotal($orderId)
                + (float) Database::fetchColumn(
                    "SELECT COALESCE(SUM(cp.amount),0) FROM customer_payments cp
                     JOIN invoices i ON i.id = cp.invoice_id
                     WHERE i.order_id = ? AND cp.deleted_at IS NULL
                     AND cp.payment_type IN ('invoice','general')",
                    [$orderId]
                ),
                2
            );
            $orderBalance = round((float) Database::fetchColumn(
                'SELECT COALESCE(SUM(balance_amount),0) FROM invoices WHERE order_id = ? AND deleted_at IS NULL',
                [$orderId]
            ), 2);
            Database::update('orders', [
                'amount_received' => $orderReceived,
                'balance_amount'  => $orderBalance,
                'updated_at'      => date('Y-m-d H:i:s'),
            ], 'id = ?', [$orderId]);
        }

        if (!empty($invoice['customer_id'])) {
            self::recalculateCustomerBalance((int) $invoice['customer_id']);
        }
    }

    /** Recalculate order balances from advances (pre-invoice) or linked invoice. */
    public static function syncOrderBalance(int $orderId): void
    {
        $order = Database::fetchOne(
            'SELECT net_amount, customer_id FROM orders WHERE id = ? AND deleted_at IS NULL',
            [$orderId]
        );
        if (!$order) {
            return;
        }

        $invoices = Database::fetchAll(
            'SELECT id FROM invoices WHERE order_id = ? AND deleted_at IS NULL ORDER BY id ASC',
            [$orderId]
        );

        if ($invoices) {
            foreach ($invoices as $invoice) {
                self::syncInvoiceBalance((int) $invoice['id']);
            }
            return;
        }

        $advance = self::orderAdvanceTotal($orderId);
        Database::update('orders', [
            'amount_received' => round($advance, 2),
            'balance_amount'  => round(max(0, (float) $order['net_amount'] - $advance), 2),
            'updated_at'      => date('Y-m-d H:i:s'),
        ], 'id = ?', [$orderId]);

        if (!empty($order['customer_id'])) {
            self::recalculateCustomerBalance((int) $order['customer_id']);
        }
    }

    /** Sum advance payments for an order (pre-invoice). */
    public static function orderAdvanceTotal(int $orderId): float
    {
        return SchemaCompat::sumOrderAdvanceTotal($orderId);
    }

    /** Advance payments in date range for reports. */
    public static function advancePayments(string $from, string $to, string $search = ''): array
    {
        return SchemaCompat::fetchAdvancePayments($from, $to, $search);
    }

    /** Invoice payments in date range for reports. */
    public static function invoicePayments(string $from, string $to, string $search = ''): array
    {
        return SchemaCompat::fetchInvoicePaymentRows($from, $to, $search);
    }
}
