<?php
/**
 * Payment Correction Integrity — detect linkage/sync mismatches after corrections.
 * READ ONLY analysis; repair via AccountingCorrectionService::reversePaymentTransaction.
 */

declare(strict_types=1);

class PaymentCorrectionIntegrityService
{
    /** @return list<array<string, mixed>> */
    public static function auditAll(?string $date = null): array
    {
        $sql = "SELECT cp.*, c.name as customer_name, o.order_no, i.invoice_no
                FROM customer_payments cp
                JOIN customers c ON c.id = cp.customer_id
                LEFT JOIN orders o ON o.id = cp.order_id
                LEFT JOIN invoices i ON i.id = cp.invoice_id
                WHERE cp.deleted_at IS NULL";
        $params = [];

        if ($date !== null) {
            $sql .= ' AND cp.payment_date = ?';
            $params[] = $date;
        }

        $sql .= ' ORDER BY cp.id DESC LIMIT 500';

        $rows = [];
        foreach (Database::fetchAll($sql, $params) as $payment) {
            $issues = self::auditPayment((int) $payment['id']);
            foreach ($issues as $issue) {
                $rows[] = array_merge([
                    'payment_id'  => (int) $payment['id'],
                    'customer'    => $payment['customer_name'],
                    'payment_no'  => $payment['payment_no'],
                    'payment_type'=> $payment['payment_type'] ?? SchemaCompat::inferPaymentType(
                        (int) ($payment['order_id'] ?? 0),
                        (int) ($payment['invoice_id'] ?? 0)
                    ),
                    'amount'      => (float) $payment['amount'],
                    'mode'        => $payment['payment_mode'] ?? 'cash',
                ], $issue);
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public static function auditPayment(int $paymentId): array
    {
        $issues = [];
        $txn = PaymentService::resolvePaymentTransaction($paymentId);
        $payment = $txn['payment'];
        if (!$payment) {
            return [[
                'code'                 => 'payment_not_found',
                'payment_status'       => '—',
                'ledger_status'        => '—',
                'cash_status'          => '—',
                'bank_status'          => '—',
                'order_payment_status' => '—',
                'expected_state'       => '—',
                'actual_state'         => 'missing',
                'mismatch'             => 'Payment row not found',
                'severity'             => 'high',
                'recommended_action'   => 'Investigate orphan references',
            ]];
        }

        $paymentStatus = (string) ($payment['status'] ?? 'active');
        $mode = (string) ($payment['payment_mode'] ?? 'cash');
        $amount = round((float) $payment['amount'], 2);
        $isReversed = $paymentStatus === 'reversed';

        $ledgerActive = self::activeRows($txn['customer_ledger']);
        $cashActive = self::activeRows($txn['cash_book']);
        $bankActive = self::activeRows($txn['bank_book']);
        $orderPayments = $txn['order_payments'];

        $ledgerStatus = self::summarizeStatus($txn['customer_ledger']);
        $cashStatus = self::summarizeStatus($txn['cash_book']);
        $bankStatus = self::summarizeStatus($txn['bank_book']);

        if ($isReversed) {
            if ($ledgerActive !== []) {
                $issues[] = self::issue($payment, 'reversed_payment_active_ledger', $ledgerStatus, $cashStatus, $bankStatus, 'high',
                    'Reverse remaining active customer ledger rows via unified correction');
            }
            if ($mode === 'cash' && $cashActive !== []) {
                $issues[] = self::issue($payment, 'reversed_payment_active_cash', $ledgerStatus, $cashStatus, $bankStatus, 'high',
                    'Run unified payment reversal or reverse cash_book entry');
            }
            if ($mode !== 'cash' && $bankActive !== []) {
                $issues[] = self::issue($payment, 'reversed_payment_active_bank', $ledgerStatus, $cashStatus, $bankStatus, 'high',
                    'Run unified payment reversal or reverse bank_book entry');
            }
        } else {
            if ($ledgerActive === [] && $amount > 0) {
                $issues[] = self::issue($payment, 'payment_without_ledger', $ledgerStatus, $cashStatus, $bankStatus, 'medium',
                    'Rebuild customer financial state or post missing ledger credit');
            }
            if ($mode === 'cash' && $cashActive === [] && $amount > 0) {
                $issues[] = self::issue($payment, 'payment_without_cash', $ledgerStatus, $cashStatus, $bankStatus, 'high',
                    'Payment missing cash_book entry');
            }
            if ($mode !== 'cash' && $bankActive === [] && $amount > 0) {
                $issues[] = self::issue($payment, 'payment_without_bank', $ledgerStatus, $cashStatus, $bankStatus, 'high',
                    'Payment missing bank_book entry');
            }
            if (!empty($payment['order_id']) && $orderPayments === []) {
                $issues[] = self::issue($payment, 'advance_without_order_payment', $ledgerStatus, $cashStatus, $bankStatus, 'medium',
                    'Link order_payment or reverse and re-record advance');
            }
        }

        foreach ($orderPayments as $op) {
            if (!$isReversed && abs((float) $op['amount'] - $amount) > 0.02) {
                $issues[] = self::issue($payment, 'order_payment_amount_mismatch', $ledgerStatus, $cashStatus, $bankStatus, 'medium',
                    'Sync order_payment amount via payment edit');
            }
        }

        if ($isReversed && SchemaCompat::hasPaymentStatusColumn()) {
            $dbStatus = Database::fetchColumn(
                'SELECT status FROM customer_payments WHERE id = ?',
                [$paymentId]
            );
            if ($dbStatus === 'active') {
                $issues[] = self::issue($payment, 'payment_status_not_reversed', $ledgerStatus, $cashStatus, $bankStatus, 'high',
                    'Set customer_payments.status=reversed via unified reversal');
            }
        }

        return $issues;
    }

    private const REPAIRABLE_CODES = [
        'reversed_payment_active_ledger',
        'reversed_payment_active_cash',
        'reversed_payment_active_bank',
        'payment_status_not_reversed',
    ];

    /** Validate payment exists and issues are auto-repairable. */
    public static function buildRepairPlan(int $paymentId): array
    {
        self::assertRepairSchema();

        $txn = PaymentService::resolvePaymentTransaction($paymentId);
        if (!$txn['payment']) {
            throw new RuntimeException('Selected record is not a repairable payment transaction.');
        }

        $payment = $txn['payment'];
        $issues = self::auditPayment($paymentId);

        if ($issues === []) {
            return [
                'status'     => 'synced',
                'message'    => 'Payment is already synchronized.',
                'payment_id' => $paymentId,
                'payment_no' => $payment['payment_no'] ?? '',
                'steps'      => [],
            ];
        }

        $repairable = array_filter(
            $issues,
            static fn(array $i): bool => in_array($i['code'] ?? '', self::REPAIRABLE_CODES, true)
        );

        if ($repairable === []) {
            throw new RuntimeException(
                'Selected issue is not auto-repairable via unified payment reversal. Manual review required.'
            );
        }

        $steps = [];
        foreach ($repairable as $issue) {
            $steps[] = [
                'code'        => $issue['code'],
                'description' => $issue['recommended_action'] ?? $issue['code'],
            ];
        }

        return [
            'status'       => 'repairable',
            'payment_id'   => $paymentId,
            'payment_no'   => $payment['payment_no'] ?? '',
            'payment_mode' => $payment['payment_mode'] ?? 'cash',
            'amount'       => (float) ($payment['amount'] ?? 0),
            'current'      => [
                'payment_status' => $payment['status'] ?? 'active',
                'ledger'         => self::summarizeStatus($txn['customer_ledger']),
                'cash'           => self::summarizeStatus($txn['cash_book']),
                'bank'           => self::summarizeStatus($txn['bank_book']),
            ],
            'proposed'     => 'All linked records reversed/inactive; balances rebuilt',
            'steps'        => $steps,
        ];
    }

    /** Apply unified payment repair (transactional). */
    public static function applyRepair(int $paymentId, string $reason): array
    {
        $plan = self::buildRepairPlan($paymentId);
        if ($plan['status'] === 'synced') {
            return $plan;
        }

        FinancialLockService::validateReason($reason);
        FinancialLockService::assertUnlocked();

        try {
            AccountingCorrectionService::completePartialPaymentReversal($paymentId, $reason);
        } catch (Throwable $e) {
            error_log('[BagdeERP] Payment integrity repair failed for payment #' . $paymentId . ': ' . $e->getMessage());
            throw $e;
        }

        $remaining = self::auditPayment($paymentId);

        return [
            'status'           => $remaining === [] ? 'repaired' : 'partial',
            'message'          => $remaining === []
                ? 'Payment repair completed. All linked records are synchronized.'
                : 'Repair applied but ' . count($remaining) . ' issue(s) remain — review manually.',
            'payment_id'       => $paymentId,
            'payment_no'       => $plan['payment_no'],
            'remaining_issues' => count($remaining),
        ];
    }

    /** Required columns for payment repair workflow. */
    public static function assertRepairSchema(): void
    {
        if (!SchemaCompat::hasPaymentStatusColumn()) {
            throw new RuntimeException(
                'Required schema missing: customer_payments.status. Apply migration 021 via Settings → Migrations.'
            );
        }

        foreach (['customer_ledger', 'cash_book', 'bank_book'] as $table) {
            if (!SchemaCompat::hasColumn($table, 'status')) {
                throw new RuntimeException(
                    "Required schema missing: {$table}.status. Apply migration 013 via Settings → Migrations."
                );
            }
        }
    }

    /** Count integrity issues for system health. */
    public static function countIntegrityIssues(): int
    {
        try {
            return count(self::auditAll());
        } catch (Throwable $e) {
            error_log('[BagdeERP] Payment integrity count: ' . $e->getMessage());
            return 0;
        }
    }

    /** @param list<array> $rows */
    private static function activeRows(array $rows): array
    {
        return array_values(array_filter($rows, static fn(array $r): bool => ($r['status'] ?? 'active') === 'active'));
    }

    /** @param list<array> $rows */
    private static function summarizeStatus(array $rows): string
    {
        if ($rows === []) {
            return 'none';
        }
        $statuses = array_unique(array_map(static fn(array $r): string => (string) ($r['status'] ?? 'active'), $rows));
        return implode('/', $statuses);
    }

    /** @return array<string, mixed> */
    private static function issue(
        array $payment,
        string $code,
        string $ledgerStatus,
        string $cashStatus,
        string $bankStatus,
        string $severity,
        string $action
    ): array {
        $paymentStatus = (string) ($payment['status'] ?? 'active');

        return [
            'code'                 => $code,
            'payment_status'       => $paymentStatus,
            'ledger_status'        => $ledgerStatus,
            'cash_status'          => $cashStatus,
            'bank_status'          => $bankStatus,
            'order_payment_status' => !empty($payment['order_id']) ? 'linked' : 'n/a',
            'expected_state'       => $paymentStatus === 'reversed' ? 'all reversed/inactive' : 'all active/synced',
            'actual_state'         => "ledger={$ledgerStatus}, cash={$cashStatus}, bank={$bankStatus}",
            'mismatch'             => $code,
            'severity'             => $severity,
            'recommended_action'   => $action,
        ];
    }
}
