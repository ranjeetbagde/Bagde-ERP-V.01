-- Idempotent apply for Phase 0 accounting columns (MySQL 5.7 / MariaDB compatible)

SET @db = DATABASE();

-- payment_type
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'payment_type');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_payments` ADD COLUMN `payment_type` ENUM('advance','invoice','general') NOT NULL DEFAULT 'general' AFTER `invoice_id`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- transaction_reference
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'transaction_reference');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_payments` ADD COLUMN `transaction_reference` VARCHAR(100) DEFAULT NULL AFTER `reference_no`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- bank_reference
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'bank_reference');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_payments` ADD COLUMN `bank_reference` VARCHAR(100) DEFAULT NULL AFTER `transaction_reference`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- gateway_reference
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'gateway_reference');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_payments` ADD COLUMN `gateway_reference` VARCHAR(100) DEFAULT NULL AFTER `bank_reference`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `customer_payments` SET `payment_type` = 'invoice'
WHERE `invoice_id` IS NOT NULL AND (`payment_type` = 'general' OR `payment_type` IS NULL);

UPDATE `customer_payments` SET `payment_type` = 'advance'
WHERE `order_id` IS NOT NULL AND `invoice_id` IS NULL AND (`payment_type` = 'general' OR `payment_type` IS NULL);

UPDATE `customer_payments` SET `transaction_reference` = `reference_no`
WHERE (`transaction_reference` IS NULL OR `transaction_reference` = '')
  AND `reference_no` IS NOT NULL AND `reference_no` != '';

UPDATE `settings` SET `setting_value` = 'invoice' WHERE `setting_key` = 'billing_policy';
