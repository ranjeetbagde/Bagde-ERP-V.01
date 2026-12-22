<?php
/**
 * Financial lock — prevents ledger corrections when accounting period is closed.
 */

declare(strict_types=1);

class FinancialLockService
{
    public static function isLocked(): bool
    {
        return (int) setting('accounting_financial_lock', 0) === 1;
    }

    public static function lockInfo(): array
    {
        return [
            'locked'  => self::isLocked(),
            'reason'  => (string) setting('accounting_financial_lock_reason', ''),
            'locked_at' => (string) setting('accounting_financial_lock_at', ''),
            'locked_by' => (int) setting('accounting_financial_lock_by', 0),
        ];
    }

    public static function assertUnlocked(): void
    {
        if (self::isLocked()) {
            throw new RuntimeException(
                'Accounting is financially locked. Unlock temporarily (Super Admin only) before making corrections.'
            );
        }
    }

    public static function lock(string $reason, int $userId): void
    {
        self::validateReason($reason);

        Database::update('settings', ['setting_value' => '1'], 'setting_key = ?', ['accounting_financial_lock']);
        Database::update('settings', ['setting_value' => $reason], 'setting_key = ?', ['accounting_financial_lock_reason']);
        Database::update('settings', ['setting_value' => date('Y-m-d H:i:s')], 'setting_key = ?', ['accounting_financial_lock_at']);
        Database::update('settings', ['setting_value' => (string) $userId], 'setting_key = ?', ['accounting_financial_lock_by']);

        AccountingCorrectionService::logCorrection(
            'system',
            0,
            'lock',
            null,
            ['locked' => true, 'reason' => $reason],
            $reason
        );
    }

    public static function unlock(string $reason, int $userId): void
    {
        self::validateReason($reason);

        $old = self::lockInfo();

        Database::update('settings', ['setting_value' => '0'], 'setting_key = ?', ['accounting_financial_lock']);
        Database::update('settings', ['setting_value' => ''], 'setting_key = ?', ['accounting_financial_lock_reason']);
        Database::update('settings', ['setting_value' => ''], 'setting_key = ?', ['accounting_financial_lock_at']);
        Database::update('settings', ['setting_value' => ''], 'setting_key = ?', ['accounting_financial_lock_by']);

        AccountingCorrectionService::logCorrection(
            'system',
            0,
            'unlock',
            $old,
            ['locked' => false],
            $reason
        );
    }

    public static function validateReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw new RuntimeException('Correction reason is required (minimum 10 characters).');
        }
    }

    /** Completed trips are locked for full edit — use Labour Payment or Accounting Correction. */
    public static function isTripFinanciallyLocked(array $trip): bool
    {
        return ($trip['status'] ?? '') === 'completed';
    }

    /** Invoices with payments received cannot be edited directly. */
    public static function isInvoiceFinanciallyLocked(array $invoice): bool
    {
        $received = (float) ($invoice['amount_received'] ?? 0);
        $status = strtolower((string) ($invoice['status'] ?? ''));

        return $received > 0.01 || in_array($status, ['paid', 'partial'], true);
    }

    public static function assertTripNotFinanciallyLockedForFullEdit(array $trip): void
    {
        if (self::isTripFinanciallyLocked($trip)) {
            throw new RuntimeException(
                'This trip is financially locked. Use Labour Payment correction or Accounting Correction.'
            );
        }
    }

    public static function assertInvoiceNotFinanciallyLocked(array $invoice): void
    {
        if (self::isInvoiceFinanciallyLocked($invoice)) {
            throw new RuntimeException(
                'This invoice is financially locked. Use Accounting Correction to modify financial records.'
            );
        }
    }
}
