-- Phase 3: Company Delivery vs Customer Pickup workflow (idempotent)

SET @db = DATABASE();

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_type');
SET @sql = IF(@col = 0,
    "ALTER TABLE `orders` ADD COLUMN `delivery_type` ENUM('company_delivery','customer_pickup') NOT NULL DEFAULT 'company_delivery' AFTER `status`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_date');
SET @sql = IF(@col = 0,
    "ALTER TABLE `orders` ADD COLUMN `pickup_date` DATE DEFAULT NULL AFTER `delivery_type`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_time');
SET @sql = IF(@col = 0,
    "ALTER TABLE `orders` ADD COLUMN `pickup_time` TIME DEFAULT NULL AFTER `pickup_date`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'received_by');
SET @sql = IF(@col = 0,
    "ALTER TABLE `orders` ADD COLUMN `received_by` VARCHAR(100) DEFAULT NULL AFTER `pickup_time`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_vehicle_no');
SET @sql = IF(@col = 0,
    "ALTER TABLE `orders` ADD COLUMN `pickup_vehicle_no` VARCHAR(30) DEFAULT NULL AFTER `received_by`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_remarks');
SET @sql = IF(@col = 0,
    "ALTER TABLE `orders` ADD COLUMN `pickup_remarks` TEXT DEFAULT NULL AFTER `pickup_vehicle_no`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `orders` SET `delivery_type` = 'company_delivery'
WHERE `delivery_type` IS NULL OR `delivery_type` = '';
