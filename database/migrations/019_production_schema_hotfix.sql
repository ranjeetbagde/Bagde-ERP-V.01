-- Bagde ERP — Production schema hotfix (019)
-- Fixes: INSERT orders (delivery_type) + Dashboard/Invoice Preview (payment_type)
-- Consolidates idempotent logic from migrations 014 + 018 with robust INFORMATION_SCHEMA checks.
-- Safe to re-run. Never DROPs tables or columns. Never DELETEs data.

SET NAMES utf8mb4;
SET @db = DATABASE();

-- =====================================================
-- ORDERS — delivery workflow columns (migration 014)
-- =====================================================

-- delivery_type
SET @exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_type');
SET @after_status = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'status');
SET @sql = IF(@exists > 0, 'SELECT 1',
    IF(@after_status > 0,
        "ALTER TABLE `orders` ADD COLUMN `delivery_type`
            ENUM('company_delivery','customer_pickup') NOT NULL DEFAULT 'company_delivery' AFTER `status`",
        "ALTER TABLE `orders` ADD COLUMN `delivery_type`
            ENUM('company_delivery','customer_pickup') NOT NULL DEFAULT 'company_delivery'"
    ));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- pickup_date
SET @exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_date');
SET @after_dt = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_type');
SET @sql = IF(@exists > 0, 'SELECT 1',
    IF(@after_dt > 0,
        'ALTER TABLE `orders` ADD COLUMN `pickup_date` DATE DEFAULT NULL AFTER `delivery_type`',
        'ALTER TABLE `orders` ADD COLUMN `pickup_date` DATE DEFAULT NULL'
    ));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- pickup_time
SET @exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_time');
SET @after_pd = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_date');
SET @sql = IF(@exists > 0, 'SELECT 1',
    IF(@after_pd > 0,
        'ALTER TABLE `orders` ADD COLUMN `pickup_time` TIME DEFAULT NULL AFTER `pickup_date`',
        'ALTER TABLE `orders` ADD COLUMN `pickup_time` TIME DEFAULT NULL'
    ));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- received_by
SET @exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'received_by');
SET @after_pt = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_time');
SET @sql = IF(@exists > 0, 'SELECT 1',
    IF(@after_pt > 0,
        'ALTER TABLE `orders` ADD COLUMN `received_by` VARCHAR(100) DEFAULT NULL AFTER `pickup_time`',
        'ALTER TABLE `orders` ADD COLUMN `received_by` VARCHAR(100) DEFAULT NULL'
    ));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- pickup_vehicle_no (014 — optional but included for schema parity)
SET @exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_vehicle_no');
SET @after_rb = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'received_by');
SET @sql = IF(@exists > 0, 'SELECT 1',
    IF(@after_rb > 0,
        'ALTER TABLE `orders` ADD COLUMN `pickup_vehicle_no` VARCHAR(30) DEFAULT NULL AFTER `received_by`',
        'ALTER TABLE `orders` ADD COLUMN `pickup_vehicle_no` VARCHAR(30) DEFAULT NULL'
    ));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- pickup_remarks (014 — optional but included for schema parity)
SET @exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_remarks');
SET @after_pv = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_vehicle_no');
SET @sql = IF(@exists > 0, 'SELECT 1',
    IF(@after_pv > 0,
        'ALTER TABLE `orders` ADD COLUMN `pickup_remarks` TEXT DEFAULT NULL AFTER `pickup_vehicle_no`',
        'ALTER TABLE `orders` ADD COLUMN `pickup_remarks` TEXT DEFAULT NULL'
    ));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill delivery_type on existing rows (only when column exists)
SET @has_dt = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_type');
SET @sql = IF(@has_dt > 0,
    "UPDATE `orders` SET `delivery_type` = 'company_delivery'
     WHERE `delivery_type` IS NULL OR `delivery_type` = ''",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =====================================================
-- CUSTOMER_PAYMENTS — payment_type (migration 018)
-- =====================================================

-- Prerequisite: invoice_id
SET @exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'invoice_id');
SET @after_oid = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'order_id');
SET @sql = IF(@exists > 0, 'SELECT 1',
    IF(@after_oid > 0,
        'ALTER TABLE `customer_payments` ADD COLUMN `invoice_id` INT UNSIGNED DEFAULT NULL AFTER `order_id`',
        'ALTER TABLE `customer_payments` ADD COLUMN `invoice_id` INT UNSIGNED DEFAULT NULL'
    ));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND INDEX_NAME = 'idx_cp_invoice');
SET @sql = IF(@idx = 0,
    'ALTER TABLE `customer_payments` ADD INDEX `idx_cp_invoice` (`invoice_id`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- payment_type
SET @exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'payment_type');
SET @after_iid = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'invoice_id');
SET @sql = IF(@exists > 0, 'SELECT 1',
    IF(@after_iid > 0,
        "ALTER TABLE `customer_payments` ADD COLUMN `payment_type`
            ENUM('advance','invoice','general') NOT NULL DEFAULT 'general' AFTER `invoice_id`",
        "ALTER TABLE `customer_payments` ADD COLUMN `payment_type`
            ENUM('advance','invoice','general') NOT NULL DEFAULT 'general'"
    ));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND INDEX_NAME = 'idx_cp_type');
SET @sql = IF(@idx = 0,
    'ALTER TABLE `customer_payments` ADD INDEX `idx_cp_type` (`payment_type`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfills (only when payment_type exists)
SET @has_pt = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'payment_type');

SET @sql = IF(@has_pt > 0,
    "UPDATE `customer_payments` SET `payment_type` = 'invoice'
     WHERE `deleted_at` IS NULL AND `invoice_id` IS NOT NULL AND `invoice_id` != 0
     AND (`payment_type` = 'general' OR `payment_type` IS NULL OR `payment_type` = '')",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_pt > 0,
    "UPDATE `customer_payments` SET `payment_type` = 'advance'
     WHERE `deleted_at` IS NULL AND `order_id` IS NOT NULL
     AND (`invoice_id` IS NULL OR `invoice_id` = 0)
     AND (`payment_type` = 'general' OR `payment_type` IS NULL OR `payment_type` = '')",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@has_pt > 0,
    "UPDATE `customer_payments` cp
     INNER JOIN `orders` o ON o.`id` = cp.`order_id` AND o.`deleted_at` IS NULL
     INNER JOIN `invoices` i ON i.`order_id` = o.`id` AND i.`deleted_at` IS NULL
     SET cp.`invoice_id` = i.`id`, cp.`payment_type` = 'invoice', cp.`order_id` = NULL, cp.`updated_at` = NOW()
     WHERE cp.`deleted_at` IS NULL AND (cp.`invoice_id` IS NULL OR cp.`invoice_id` = 0)
     AND cp.`payment_type` != 'advance'",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =====================================================
-- POST-MIGRATION VERIFICATION (run manually if needed)
-- =====================================================
-- SHOW COLUMNS FROM `orders` LIKE 'delivery_type';
-- SHOW COLUMNS FROM `orders` LIKE 'pickup_%';
-- SHOW COLUMNS FROM `orders` LIKE 'received_by';
-- SHOW COLUMNS FROM `customer_payments` LIKE 'payment_type';
-- php tools/schema-column-verify.php
