<?php
/**
 * Customer Accounting Reconciliation — analyze ledger vs expected state; safe repair plans.
 * READ-ONLY analysis methods never mutate data. applyRepair() runs in a transaction.
 */

declare(strict_types=1);

class CustomerAccountingReconciliationService
{
    public const TOLERANCE = 0.01;

    /** Reverse legacy order receivable debits before posting invoice (invoice billing policy). */
    public static function supersedeOrderReceivableBeforeInvoice(int $orderId, string $date, string $invoiceNo): void
    {
        if (!BillingPolicy::billOnInvoice() || $orderId <= 0) {
            return;
        }

        $filter = LedgerService::customerLedgerActiveFilter();
        $hasActiveOrderDebit = (bool) Database::fetchColumn(
            "SELECT id FROM customer_ledger
             WHERE reference_type = 'order' AND reference_id = ? {$filter}
             AND debit > ? LIMIT 1",
            [$orderId, self::TOLERANCE]
        );

        if (!$hasActiveOrderDebit) {
            return;
        }

        LedgerService::reverseCustomerEntries(
            'order',
            $orderId,
            $date,
            "Superseded by invoice {$invoiceNo} (invoice billing policy)"
        );
    }

    /** Reverse legacy trip receivable debits before posting invoice. */
    public static function supersedeTripReceivablesBeforeInvoice(int $invoiceId, string $date, string $invoiceNo): void
    {
        if ($invoiceId <= 0) {
            return;
        }

        $items = Database::fetchAll(
            'SELECT DISTINCT trip_id FROM invoice_items WHERE invoice_id = ? AND trip_id IS NOT NULL',
            [$invoiceId]
        );

        $filter = LedgerService::customerLedgerActiveFilter();
        foreach ($items as $item) {
            $tripId = (int) ($item['trip_id'] ?? 0);
            if ($tripId <= 0) {
                continue;
            }

            $hasActiveTripDebit = (bool) Database::fetchColumn(
                "SELECT id FROM customer_ledger
                 WHERE reference_type = 'trip' AND reference_id = ? {$filter}
                 AND debit > ? LIMIT 1",
                [$tripId, self::TOLERANCE]
            );

            if ($hasActiveTripDebit) {
                LedgerService::reverseCustomerEntries(
                    'trip',
                    $tripId,
                    $date,
                    "Superseded by invoice {$invoiceNo} (canonical invoice billing)"
                );
            }
        }
    }

    /** Full analysis for one customer — no writes. */
    public static function analyzeCustomer(int $customerId): array
    {
        $customer = Database::fetchOne(
            'SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL',
            [$customerId]
        );
        if (!$customer) {
            return ['error' => 'Customer not found', 'customer_id' => $customerId];
        }

        $currentBalance = round(max(0, (float) ($customer['current_balance'] ?? 0)), 2);
        $ledgerNet = LedgerService::sumCustomerLedgerNet($customerId);
        $expected = self::calculateExpectedBalance($customerId);
        $duplicates = self::detectDuplicateOrderInvoiceDebits($customerId);
        $paymentIssues = self::detectPaymentInconsistencies($customerId);
        $orphans = self::detectOrphanLedgerEntries($customerId);
        $staleCache = abs($currentBalance - $ledgerNet) > self::TOLERANCE;

        $repairPlan = self::buildRepairPlan($customerId, $duplicates, $paymentIssues, $staleCache);

        return [
            'customer_id'           => $customerId,
            'customer_code'         => $customer['customer_code'],
            'name'                  => $customer['name'],
            'billing_policy'        => BillingPolicy::active(),
            'current_balance'       => $currentBalance,
            'ledger_net'            => $ledgerNet,
            'expected_balance'      => $expected['ledger_outstanding'],
            'invoice_outstanding'   => $expected['invoice_outstanding'],
            'unbilled_exposure'     => $expected['unbilled_order_exposure'],
            'total_exposure'        => $expected['total_exposure'],
            'difference'            => round($currentBalance - $expected['ledger_outstanding'], 2),
            'payments_active_total' => $expected['payments_active'],
            'payments_visible_total'=> $expected['payments_visible'],
            'duplicate_order_invoice'=> $duplicates,
            'payment_issues'        => $paymentIssues,
            'orphan_ledger'         => $orphans,
            'stale_cache'           => $staleCache,
            'repair_plan'           => $repairPlan,
            'expected_detail'       => $expected,
        ];
    }

    /** Expected ledger outstanding under current billing policy. */
    public static function calculateExpectedBalance(int $customerId): array
    {
        $invoiceOutstanding = OutstandingService::invoiceOutstandingTotal($customerId);

        $unbilledExposure = self::unbilledOrderExposure($customerId);

        $paymentsActive = self::sumActivePayments($customerId);
        $paymentsVisible = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM customer_payments
             WHERE customer_id = ? AND deleted_at IS NULL',
            [$customerId]
        );

        $ledgerFilter = LedgerService::customerLedgerActiveFilter();
        $openingNet = (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)
             FROM customer_ledger WHERE customer_id = ? AND reference_type = 'opening' {$ledgerFilter}",
            [$customerId]
        );
        $openingNet = round(max(0, $openingNet), 2);

        if (BillingPolicy::billOnInvoice()) {
            $ledgerExpected = round(max(0, $openingNet + $invoiceOutstanding), 2);
        } elseif (BillingPolicy::billOnOrder()) {
            $ledgerExpected = round(max(0, $openingNet + $unbilledExposure + $invoiceOutstanding), 2);
        } else {
            $ledgerExpected = LedgerService::sumCustomerLedgerNet($customerId);
        }

        return [
            'ledger_outstanding'      => $ledgerExpected,
            'invoice_outstanding'     => round($invoiceOutstanding, 2),
            'unbilled_order_exposure' => round($unbilledExposure, 2),
            'total_exposure'          => round($ledgerExpected + $unbilledExposure, 2),
            'opening_net'             => $openingNet,
            'payments_active'         => round($paymentsActive, 2),
            'payments_visible'        => round($paymentsVisible, 2),
        ];
    }

    /** Running/completed orders without invoice — operational exposure, not ledger unless legacy order debits exist. */
    public static function unbilledOrderExposure(int $customerId): float
    {
        if (BillingPolicy::billOnInvoice()) {
            return round((float) Database::fetchColumn(
                'SELECT COALESCE(SUM(o.balance_amount), 0) FROM orders o
                 WHERE o.customer_id = ? AND o.deleted_at IS NULL
                 AND o.status IN (\'running\', \'completed\')
                 AND NOT EXISTS (
                     SELECT 1 FROM invoices i WHERE i.order_id = o.id AND i.deleted_at IS NULL
                 )',
                [$customerId]
            ), 2);
        }

        return round((float) Database::fetchColumn(
            'SELECT COALESCE(SUM(o.balance_amount), 0) FROM orders o
             WHERE o.customer_id = ? AND o.deleted_at IS NULL AND o.status != ?',
            [$customerId, 'cancelled']
        ), 2);
    }

    /** Active payment total (excludes reversed/deleted status when column exists). */
    public static function sumActivePayments(int $customerId): float
    {
        $active = SchemaCompat::activePaymentFilter('cp');

        return (float) Database::fetchColumn(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_payments cp
             WHERE cp.customer_id = ? AND cp.deleted_at IS NULL{$active}",
            [$customerId]
        );
    }

    /**
     * Order ledger debit + invoice ledger debit for the same order (legacy policy migration artifact).
     *
     * @return list<array<string, mixed>>
     */
    public static function detectDuplicateOrderInvoiceDebits(int $customerId): array
    {
        $filter = LedgerService::customerLedgerActiveFilter('cl');
        $rows = Database::fetchAll(
            "SELECT cl.id as order_ledger_id, cl.reference_id as order_id, cl.reference_no as order_no,
                    cl.debit as order_debit, cl.transaction_date,
                    i.id as invoice_id, i.invoice_no, i.total_amount as invoice_total,
                    icl.id as invoice_ledger_id, icl.debit as invoice_debit
             FROM customer_ledger cl
             JOIN orders o ON o.id = cl.reference_id AND o.deleted_at IS NULL
             JOIN invoices i ON i.order_id = o.id AND i.deleted_at IS NULL
             LEFT JOIN customer_ledger icl ON icl.reference_type = 'invoice'
                 AND icl.reference_id = i.id AND icl.debit > ?
             WHERE cl.customer_id = ? AND cl.reference_type = 'order' AND cl.debit > ? {$filter}
             ORDER BY cl.id",
            [self::TOLERANCE, $customerId, self::TOLERANCE]
        );

        $duplicates = [];
        foreach ($rows as $row) {
            if ((float) ($row['invoice_debit'] ?? 0) <= self::TOLERANCE) {
                continue;
            }
            if (LedgerService::hasReversalMirror('customer', (int) $row['order_ledger_id'])) {
                continue;
            }
            $duplicates[] = [
                'order_id'          => (int) $row['order_id'],
                'order_no'          => $row['order_no'],
                'order_ledger_id'   => (int) $row['order_ledger_id'],
                'order_debit'       => (float) $row['order_debit'],
                'invoice_id'        => (int) $row['invoice_id'],
                'invoice_no'        => $row['invoice_no'],
                'invoice_total'     => (float) $row['invoice_total'],
                'invoice_ledger_id' => (int) ($row['invoice_ledger_id'] ?? 0),
                'duplicate_amount'  => round(min((float) $row['order_debit'], (float) $row['invoice_debit']), 2),
                'reason'            => 'Order receivable debit duplicated by invoice receivable for same order',
                'proposed_action'   => 'reverse_order_receivable',
            ];
        }

        return $duplicates;
    }

    /**
     * Detect unreversed legacy order or trip debits that improperly create customer receivables.
     * Enforces business rule: ORDER/TRIP is NOT a customer receivable. Only POSTED INVOICE creates receivable.
     *
     * @return list<array<string, mixed>>
     */
    public static function detectLegacyImproperReceivables(int $customerId): array
    {
        $filter = LedgerService::customerLedgerActiveFilter('cl');
        $rows = Database::fetchAll(
            "SELECT cl.id, cl.reference_type, cl.reference_id, cl.reference_no, cl.debit, cl.transaction_date
             FROM customer_ledger cl
             WHERE cl.customer_id = ? AND cl.reference_type IN ('order', 'trip') AND cl.debit > ? {$filter}
             ORDER BY cl.id",
            [$customerId, self::TOLERANCE]
        );

        $improper = [];
        foreach ($rows as $row) {
            if (LedgerService::hasReversalMirror('customer', (int) $row['id'])) {
                continue;
            }
            $improper[] = [
                'ledger_id'       => (int) $row['id'],
                'reference_type'  => (string) $row['reference_type'],
                'reference_id'    => (int) $row['reference_id'],
                'reference_no'    => (string) ($row['reference_no'] ?? ''),
                'debit'           => (float) $row['debit'],
                'reason'          => ucfirst((string) $row['reference_type']) . ' is not a customer receivable; only posted invoice creates receivable',
                'proposed_action' => 'reverse_legacy_receivable',
            ];
        }

        return $improper;
    }

    /** Payment / ledger / invoice sync issues. */
    public static function detectPaymentInconsistencies(int $customerId): array
    {
        $issues = [];
        $active = SchemaCompat::activePaymentFilter('cp');
        $payments = Database::fetchAll(
            "SELECT cp.* FROM customer_payments cp
             WHERE cp.customer_id = ? AND cp.deleted_at IS NULL",
            [$customerId]
        );

        $filter = LedgerService::customerLedgerActiveFilter();
        foreach ($payments as $payment) {
            $paymentId = (int) $payment['id'];
            $status = (string) ($payment['status'] ?? 'active');
            $amount = round((float) $payment['amount'], 2);

            $ledgerRows = Database::fetchAll(
                "SELECT id, debit, credit FROM customer_ledger
                 WHERE reference_type = 'payment' AND reference_id = ? {$filter}",
                [$paymentId]
            );

            $ledgerCredit = 0.0;
            foreach ($ledgerRows as $lr) {
                $ledgerCredit += (float) $lr['credit'] - (float) $lr['debit'];
            }
            $ledgerCredit = round($ledgerCredit, 2);

            if ($status === 'reversed' && abs($ledgerCredit) > self::TOLERANCE) {
                $issues[] = [
                    'type'       => 'reversed_payment_active_ledger',
                    'payment_id' => $paymentId,
                    'payment_no' => $payment['payment_no'],
                    'amount'     => $amount,
                    'ledger_net' => $ledgerCredit,
                    'proposed_action' => 'rebuild_financial_state',
                ];
            } elseif ($status === 'active' && abs($ledgerCredit - $amount) > self::TOLERANCE) {
                $issues[] = [
                    'type'       => 'payment_ledger_amount_mismatch',
                    'payment_id' => $paymentId,
                    'payment_no' => $payment['payment_no'],
                    'payment_amount' => $amount,
                    'ledger_credit'  => $ledgerCredit,
                    'proposed_action' => 'sync_payment_from_ledger_or_rebuild',
                ];
            }

            if ($status === 'active' && !empty($payment['invoice_id'])) {
                $invoiceId = (int) $payment['invoice_id'];
                $invoice = Database::fetchOne(
                    'SELECT amount_received, balance_amount, total_amount, advance_received FROM invoices WHERE id = ?',
                    [$invoiceId]
                );
                if ($invoice) {
                    $linked = SchemaCompat::sumInvoiceLinkedPayments($invoiceId);
                    $expectedReceived = round((float) ($invoice['advance_received'] ?? 0) + $linked, 2);
                    if (abs((float) $invoice['amount_received'] - $expectedReceived) > self::TOLERANCE) {
                        $issues[] = [
                            'type'        => 'invoice_received_stale',
                            'invoice_id'  => $invoiceId,
                            'payment_id'  => $paymentId,
                            'stored'      => (float) $invoice['amount_received'],
                            'expected'    => $expectedReceived,
                            'proposed_action' => 'sync_invoice_balance',
                        ];
                    }
                }
            }
        }

        return $issues;
    }

    /** Ledger rows pointing to missing business records. */
    public static function detectOrphanLedgerEntries(int $customerId): array
    {
        $filter = LedgerService::customerLedgerActiveFilter('cl');
        $orphans = [];

        $checks = [
            'payment' => ['table' => 'customer_payments', 'column' => 'id'],
            'invoice' => ['table' => 'invoices', 'column' => 'id'],
            'order'   => ['table' => 'orders', 'column' => 'id'],
            'trip'    => ['table' => 'trips', 'column' => 'id'],
        ];

        foreach ($checks as $refType => $meta) {
            $rows = Database::fetchAll(
                "SELECT cl.id, cl.reference_id, cl.reference_no FROM customer_ledger cl
                 LEFT JOIN {$meta['table']} x ON x.{$meta['column']} = cl.reference_id
                 WHERE cl.customer_id = ? AND cl.reference_type = ? {$filter} AND x.id IS NULL",
                [$customerId, $refType]
            );
            foreach ($rows as $row) {
                $orphans[] = [
                    'ledger_id'      => (int) $row['id'],
                    'reference_type' => $refType,
                    'reference_id'   => (int) $row['reference_id'],
                    'reference_no'   => $row['reference_no'],
                ];
            }
        }

        return $orphans;
    }

    /** @param list<array<string, mixed>> $duplicates */
    public static function buildRepairPlan(
        int $customerId,
        array $duplicates,
        array $paymentIssues,
        bool $staleCache
    ): array {
        $actions = [];

        foreach ($duplicates as $dup) {
            $actions[] = [
                'action'          => 'reverse_duplicate_order_debit',
                'order_id'        => $dup['order_id'],
                'order_no'        => $dup['order_no'],
                'order_ledger_id' => $dup['order_ledger_id'],
                'invoice_no'      => $dup['invoice_no'],
                'amount'          => $dup['duplicate_amount'],
                'reason'          => $dup['reason'],
                'description'     => "Reverse order receivable {$dup['order_no']} (₹{$dup['duplicate_amount']}) — invoice {$dup['invoice_no']} is canonical receivable",
            ];
        }

        $legacyImproper = self::detectLegacyImproperReceivables($customerId);
        $duplicateOrderLedgerIds = array_column($duplicates, 'order_ledger_id');
        foreach ($legacyImproper as $item) {
            if (in_array($item['ledger_id'], $duplicateOrderLedgerIds, true)) {
                continue;
            }
            $actions[] = [
                'action'         => 'reverse_legacy_receivable',
                'ledger_id'      => $item['ledger_id'],
                'reference_type' => $item['reference_type'],
                'reference_id'   => $item['reference_id'],
                'reference_no'   => $item['reference_no'],
                'amount'         => $item['debit'],
                'reason'         => $item['reason'],
                'description'    => "Reverse legacy {$item['reference_type']} receivable {$item['reference_no']} (₹{$item['debit']}) — only posted invoice is receivable",
            ];
        }

        if ($paymentIssues !== []) {
            $actions[] = [
                'action'      => 'rebuild_customer_financial_state',
                'customer_id' => $customerId,
                'issues'      => $paymentIssues,
                'reason'      => 'Synchronize customer_payments, ledger, invoices, and cash/bank after payment corrections',
            ];
        }

        if ($staleCache) {
            $actions[] = [
                'action'      => 'rebuild_customer_balance_cache',
                'customer_id' => $customerId,
                'reason'      => 'customers.current_balance does not match ledger net',
            ];
        }

        return $actions;
    }

    /** Scan all customers with financial activity. */
    public static function scanAllCustomers(): array
    {
        $ids = Database::fetchAll(
            'SELECT c.id, c.name, c.customer_code, c.current_balance
             FROM customers c WHERE c.deleted_at IS NULL
             AND (
                 c.current_balance > ? OR
                 EXISTS (SELECT 1 FROM customer_ledger cl WHERE cl.customer_id = c.id) OR
                 EXISTS (SELECT 1 FROM invoices i WHERE i.customer_id = c.id AND i.deleted_at IS NULL)
             )
             ORDER BY c.current_balance DESC',
            [self::TOLERANCE]
        );

        $results = [];
        foreach ($ids as $row) {
            try {
                $analysis = self::analyzeCustomer((int) $row['id']);
                if (isset($analysis['error'])) {
                    continue;
                }
                if ($analysis['repair_plan'] !== [] || abs($analysis['difference']) > self::TOLERANCE) {
                    $results[] = $analysis;
                }
            } catch (Throwable $e) {
                error_log('[BagdeERP] scanAllCustomers skipped customer ' . ($row['id'] ?? '') . ': ' . $e->getMessage());
            }
        }

        return $results;
    }

    /**
     * Apply repair plan for one customer inside a transaction.
     *
     * @param list<array<string, mixed>>|null $plan null = build from analysis
     */
    public static function applyRepair(int $customerId, ?array $plan = null, ?int $performedBy = null): array
    {
        FinancialLockService::assertUnlocked();

        $analysis = self::analyzeCustomer($customerId);
        if (isset($analysis['error'])) {
            throw new RuntimeException($analysis['error']);
        }

        $plan ??= $analysis['repair_plan'];
        if ($plan === []) {
            PaymentService::rebuildCustomerFinancialState($customerId);

            return [
                'customer_id'    => $customerId,
                'actions_applied'=> ['rebuild_customer_financial_state'],
                'balance_before' => $analysis['current_balance'],
                'balance_after'  => LedgerService::sumCustomerLedgerNet($customerId),
            ];
        }

        $performedBy ??= Auth::id() ?? 0;
        $balanceBefore = $analysis['current_balance'];
        $applied = [];

        $owned = Database::beginTransactionIfNeeded();
        try {
            foreach ($plan as $step) {
                $action = $step['action'] ?? '';
                match ($action) {
                    'reverse_duplicate_order_debit' => self::applyReverseDuplicateOrderDebit($step, $customerId, $performedBy),
                    'reverse_legacy_receivable'     => self::applyReverseLegacyReceivable($step, $customerId, $performedBy),
                    'rebuild_customer_financial_state',
                    'rebuild_customer_balance_cache' => null,
                    default => null,
                };
                $applied[] = $action;
            }

            PaymentService::rebuildCustomerFinancialState($customerId);
            $applied[] = 'rebuild_customer_financial_state';

            Database::commitIfNeeded($owned);

            $after = self::analyzeCustomer($customerId);

            return [
                'customer_id'     => $customerId,
                'actions_applied' => array_values(array_unique($applied)),
                'balance_before'  => $balanceBefore,
                'balance_after'   => $after['current_balance'],
                'expected_after'  => $after['expected_balance'],
                'difference_after'=> $after['difference'],
            ];
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** @param array<string, mixed> $step */
    private static function applyReverseDuplicateOrderDebit(array $step, int $customerId, int $performedBy): void
    {
        $orderId = (int) ($step['order_id'] ?? 0);
        $orderLedgerId = (int) ($step['order_ledger_id'] ?? 0);
        $invoiceNo = (string) ($step['invoice_no'] ?? '');
        $reason = (string) ($step['reason'] ?? 'P0 repair: duplicate order receivable');

        if ($orderId <= 0 || $orderLedgerId <= 0) {
            throw new RuntimeException('Invalid repair step: missing order reference.');
        }

        if (LedgerService::hasReversalMirror('customer', $orderLedgerId)) {
            return;
        }

        $entry = Database::fetchOne('SELECT * FROM customer_ledger WHERE id = ?', [$orderLedgerId]);
        if (!$entry) {
            return;
        }

        $repairReason = "P0 repair: {$reason} — superseded by invoice {$invoiceNo}";

        LedgerService::reverseCustomerEntries('order', $orderId, date('Y-m-d'), $repairReason);

        AccountingCorrectionService::logCorrection(
            'customer',
            $orderLedgerId,
            'reverse',
            [
                'customer_id'    => $customerId,
                'reference_type' => $entry['reference_type'] ?? '',
                'reference_id'   => $entry['reference_id'] ?? null,
                'reference_no'   => $entry['reference_no'] ?? '',
                'debit'          => (float) ($entry['debit'] ?? 0),
                'credit'         => (float) ($entry['credit'] ?? 0),
            ],
            [
                'customer_id'      => $customerId,
                'repair_type'      => 'duplicate_order_invoice_debit',
                'order_id'         => $orderId,
                'invoice_no'       => $invoiceNo,
                'duplicate_amount' => $step['amount'] ?? null,
            ],
            $repairReason
        );
    }

    /** @param array<string, mixed> $step */
    private static function applyReverseLegacyReceivable(array $step, int $customerId, int $performedBy): void
    {
        $refType = (string) ($step['reference_type'] ?? '');
        $refId = (int) ($step['reference_id'] ?? 0);
        $ledgerId = (int) ($step['ledger_id'] ?? 0);
        $reason = (string) ($step['reason'] ?? 'Legacy receivable reversal');

        if ($ledgerId <= 0 || !in_array($refType, ['order', 'trip'], true)) {
            return;
        }

        if (LedgerService::hasReversalMirror('customer', $ledgerId)) {
            return;
        }

        $entry = Database::fetchOne('SELECT * FROM customer_ledger WHERE id = ?', [$ledgerId]);
        if (!$entry) {
            return;
        }

        $repairReason = "P0 repair: {$reason} — {$refType} is not a receivable";
        LedgerService::reverseCustomerEntries($refType, $refId, date('Y-m-d'), $repairReason);

        AccountingCorrectionService::logCorrection(
            'customer',
            $ledgerId,
            'reverse',
            [
                'customer_id'    => $customerId,
                'reference_type' => $entry['reference_type'] ?? '',
                'reference_id'   => $entry['reference_id'] ?? null,
                'debit'          => (float) ($entry['debit'] ?? 0),
                'credit'         => (float) ($entry['credit'] ?? 0),
            ],
            [
                'customer_id'    => $customerId,
                'repair_type'    => 'legacy_' . $refType . '_reversal',
                'reference_type' => $refType,
                'reference_id'   => $refId,
                'amount'         => $step['amount'] ?? null,
            ],
            $repairReason,
            $performedBy
        );
    }
}
