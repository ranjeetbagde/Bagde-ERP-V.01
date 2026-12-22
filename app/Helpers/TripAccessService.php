<?php
/**
 * Trip access rules — role-based edit and labour payment on completed trips.
 */

declare(strict_types=1);

class TripAccessService
{
    public static function isCompleted(array $trip): bool
    {
        return ($trip['status'] ?? '') === 'completed';
    }

    public static function isCancelled(array $trip): bool
    {
        return ($trip['status'] ?? '') === 'cancelled';
    }

    public static function isPending(array $trip): bool
    {
        return ($trip['status'] ?? 'pending') === 'pending';
    }

    public static function role(): string
    {
        return (string) (Auth::role() ?? '');
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }

    public static function isManager(): bool
    {
        return self::role() === 'manager';
    }

    public static function isOperator(): bool
    {
        return self::role() === 'operator';
    }

    /** Admin / Super Admin — full override on completed trips. */
    public static function isSuperAdmin(): bool
    {
        return self::isAdmin();
    }

    public static function hasLabourPayment(array $trip): bool
    {
        if ((float) ($trip['labour_cost'] ?? 0) > 0) {
            return true;
        }

        return !empty($trip['labours']);
    }

    /** Full trip edit (all fields) — blocked for operators on completed trips. */
    public static function canEditFullTrip(array $trip): bool
    {
        if (self::isCancelled($trip)) {
            return false;
        }

        if (self::isAdmin()) {
            return true;
        }

        if (!Auth::hasPermission('trips.edit')) {
            return false;
        }

        if (self::isCompleted($trip) && self::isOperator()) {
            return false;
        }

        return true;
    }

    /**
     * Labour payment add/edit — operators lose access after trip completion.
     * Admin and manager retain access.
     */
    public static function canManageLabourPayment(array $trip): bool
    {
        if (self::isCancelled($trip)) {
            return false;
        }

        if (self::isAdmin()) {
            return true;
        }

        if (self::isCompleted($trip)) {
            return self::isManager() && Auth::hasPermission('trips.edit');
        }

        return Auth::hasPermission('trips.create') || Auth::hasPermission('trips.edit');
    }

    /** Admin can reverse labour payment on completed trips. */
    public static function canReverseLabourPayment(array $trip): bool
    {
        if (self::isCancelled($trip) || !self::hasLabourPayment($trip)) {
            return false;
        }

        return self::isAdmin();
    }

    public static function requiresCorrectionReason(array $trip): bool
    {
        return self::isCompleted($trip) && self::canManageLabourPayment($trip);
    }

    /** Super Admin (admin role) — every labour correction is audit-logged. */
    public static function mustLogCorrection(): bool
    {
        return self::isSuperAdmin();
    }

    public static function labourPaymentButtonLabel(array $trip): string
    {
        return self::hasLabourPayment($trip) ? 'Edit Labour Payment' : 'Add Labour Payment';
    }
}
