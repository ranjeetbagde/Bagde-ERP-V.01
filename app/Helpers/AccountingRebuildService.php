<?php
/**
 * Accounting rebuild — full financial state recalculation after corrections.
 * Never uses incremental delta updates; always rebuilds from source tables.
 */

declare(strict_types=1);

class AccountingRebuildService
{
    /** Full rebuild after any accounting correction entry change. */
    public static function rebuildFromCorrectionEntry(array $entry): void
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            self::syncLinkedBusinessRecords($entry);

            $customerIds = self::collectCustomerIds($entry);

            foreach (array_unique($customerIds) as $customerId) {
                if ($customerId > 0) {
                    PaymentService::rebuildCustomerFinancialState($customerId);
                }
            }

            $ledgerType = (string) ($entry['ledger_type'] ?? '');
            if ($ledgerType === 'cash' || $ledgerType === 'bank') {
                AccountingCorrectionService::rebuildCashBookBalances();
                AccountingCorrectionService::rebuildBankBookBalances();
            } elseif (PaymentService::resolvePaymentIdFromLedgerEntry($entry) > 0) {
                AccountingCorrectionService::rebuildCashBookBalances();
                AccountingCorrectionService::rebuildBankBookBalances();
            }

            Database::commitIfNeeded($owned);
        } catch (Throwable $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** Sync customer_payments / ledger / cash-book from a corrected ledger row. */
    public static function syncLinkedBusinessRecords(array $entry): void
    {
        $ledgerType = (string) ($entry['ledger_type'] ?? '');

        if ($ledgerType === 'customer') {
            PaymentService::syncFromCustomerLedgerCorrection($entry);
            $refType = (string) ($entry['reference_type'] ?? '');
            $refId = (int) ($entry['reference_id'] ?? 0);
            $status = (string) ($entry['status'] ?? 'active');

            if ($refType === 'invoice' && $refId > 0) {
                if (in_array($status, ['reversed', 'deleted'], true)) {
                    $inv = Database::fetchOne('SELECT id, order_id FROM invoices WHERE id = ? AND deleted_at IS NULL', [$refId]);
                    if ($inv) {
                        Database::update('invoices', [
                            'balance_amount' => 0,
                            'deleted_at'     => date('Y-m-d H:i:s'),
                            'updated_at'     => date('Y-m-d H:i:s'),
                        ], 'id = ?', [$refId]);
                        Database::query('UPDATE trips SET invoice_generated = 0 WHERE id IN (SELECT trip_id FROM invoice_items WHERE invoice_id = ? AND trip_id IS NOT NULL)', [$refId]);
                        if (!empty($inv['order_id'])) {
                            PaymentService::syncOrderBalance((int) $inv['order_id']);
                        }
                    }
                } else {
                    PaymentService::syncInvoiceBalance($refId);
                }
            }
        }

        if ($ledgerType === 'cash' || $ledgerType === 'bank') {
            PaymentService::syncFromCashBankCorrection($entry);
            $source = FinancialTransactionService::resolveFromLedgerEntry($entry);
            if ($source !== null && ($entry['status'] ?? '') !== 'active') {
                FinancialTransactionService::markSourceReversed($source['kind'], $source['id']);
                FinancialTransactionService::rebuildPartyBalance($source['kind'], $source['id']);
            }
        }
    }

    /** @return list<int> */
    private static function collectCustomerIds(array $entry): array
    {
        $ids = [];

        if (!empty($entry['customer_id'])) {
            $ids[] = (int) $entry['customer_id'];
        }

        $paymentId = self::resolvePaymentId($entry);
        if ($paymentId > 0) {
            $row = Database::fetchOne(
                'SELECT customer_id FROM customer_payments WHERE id = ? AND deleted_at IS NULL',
                [$paymentId]
            );
            if ($row) {
                $ids[] = (int) $row['customer_id'];
            }
        }

        foreach (self::collectInvoiceIds($entry) as $invoiceId) {
            $row = Database::fetchOne(
                'SELECT customer_id FROM invoices WHERE id = ? AND deleted_at IS NULL',
                [$invoiceId]
            );
            if ($row) {
                $ids[] = (int) $row['customer_id'];
            }
        }

        return $ids;
    }

    /** @return list<int> */
    private static function collectInvoiceIds(array $entry): array
    {
        $ids = [];
        $refType = (string) ($entry['reference_type'] ?? '');
        $refId = (int) ($entry['reference_id'] ?? 0);

        if ($refType === 'invoice' && $refId > 0) {
            $ids[] = $refId;
        }

        $paymentId = self::resolvePaymentId($entry);
        if ($paymentId > 0) {
            $payment = Database::fetchOne(
                'SELECT invoice_id FROM customer_payments WHERE id = ? AND deleted_at IS NULL',
                [$paymentId]
            );
            if (!empty($payment['invoice_id'])) {
                $ids[] = (int) $payment['invoice_id'];
            }
        }

        return $ids;
    }

    private static function resolvePaymentId(array $entry): int
    {
        return PaymentService::resolvePaymentIdFromLedgerEntry($entry);
    }
}
