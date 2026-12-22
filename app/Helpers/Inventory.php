<?php
/**
 * Inventory helper — stock module respects inventory_enabled setting.
 */

declare(strict_types=1);

class Inventory
{
    /** Is inventory tracking enabled? */
    public static function isEnabled(): bool
    {
        return setting('inventory_enabled', '0') === '1';
    }
}
