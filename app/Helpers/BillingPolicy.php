<?php
/**
 * Billing Policy — ensures only ONE source posts customer ledger debits.
 * Order-based workflow: use `invoice` — revenue posts when final invoice is generated.
 * Values: order | trip | invoice
 */

declare(strict_types=1);

class BillingPolicy
{
    public const ORDER = 'order';
    public const TRIP = 'trip';
    public const INVOICE = 'invoice';

    /**
     * Get active billing policy.
     * In the canonical financial architecture, customer receivables are strictly
     * created only on POSTED INVOICE. Legacy settings may contain 'order' or 'trip',
     * but normal business workflow is permanently locked to 'invoice'.
     */
    public static function active(): string
    {
        return self::INVOICE;
    }

    /** Should order creation post customer ledger debit? NEVER. */
    public static function billOnOrder(): bool
    {
        return false;
    }

    /** Should trip creation post customer ledger debit? NEVER. */
    public static function billOnTrip(): bool
    {
        return false;
    }

    /** Should invoice creation post customer ledger debit? ALWAYS. */
    public static function billOnInvoice(): bool
    {
        return true;
    }

    /** Human-readable label */
    public static function label(?string $policy = null): string
    {
        return 'Billing by Invoice (Canonical)';
    }
}
