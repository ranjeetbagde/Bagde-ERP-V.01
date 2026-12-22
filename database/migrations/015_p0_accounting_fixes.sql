-- P0 Accounting Fixes: one active invoice per order (idempotent)

SET @db = DATABASE();

-- Generated column: non-null only for active invoices linked to an order
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'invoices' AND COLUMN_NAME = 'active_order_key');
SET @sql = IF(@col = 0,
    "ALTER TABLE `invoices` ADD COLUMN `active_order_key` INT UNSIGNED GENERATED ALWAYS AS (
        CASE WHEN `deleted_at` IS NULL AND `order_id` IS NOT NULL THEN `order_id` ELSE NULL END
    ) STORED AFTER `order_id`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Unique index only when no duplicate active order invoices exist
SET @dup = (
    SELECT COUNT(*) FROM (
        SELECT order_id FROM invoices
        WHERE deleted_at IS NULL AND order_id IS NOT NULL
        GROUP BY order_id HAVING COUNT(*) > 1
    ) dup_check
);

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'invoices' AND INDEX_NAME = 'idx_invoices_active_order');

SET @sql = IF(@dup = 0 AND @idx = 0,
    'CREATE UNIQUE INDEX `idx_invoices_active_order` ON `invoices` (`active_order_key`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
