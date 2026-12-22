-- P0: customer_payments.status for active/reversed tracking after corrections
-- Idempotent — safe to re-run on production.

SET @db = DATABASE();

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'status');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_payments`
     ADD COLUMN `status` ENUM('active','reversed','corrected') NOT NULL DEFAULT 'active' AFTER `amount`,
     ADD INDEX `idx_cp_status` (`status`)",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `customer_payments` SET `status` = 'active' WHERE `deleted_at` IS NULL AND (`status` IS NULL OR `status` = '');
