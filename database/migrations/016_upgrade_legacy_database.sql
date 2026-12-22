-- Bagde ERP v1.1 — Non-destructive legacy database upgrade
-- Run once via phpMyAdmin or CLI after importing an older SQL dump.
-- Safe to re-run: skips tables/columns/indexes that already exist. Never DROPs data.
-- Consolidates structural changes from migrations 001–015 for schema parity with schema.sql.

SET NAMES utf8mb4;
SET @db = DATABASE();

-- =====================================================
-- 001: Settings, enum extensions (non-destructive)
-- =====================================================

INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('billing_policy', 'invoice', 'accounting'),
('inventory_enabled', '0', 'accounting'),
('cgst_rate', '9', 'tax'),
('sgst_rate', '9', 'tax'),
('igst_rate', '18', 'tax')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

-- Extend enums only when tables exist (MODIFY is idempotent when definition matches)
SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_ledger');
SET @sql = IF(@tbl > 0,
    "ALTER TABLE `customer_ledger` MODIFY `reference_type` ENUM('opening','order','trip','payment','invoice','adjustment','reversal') NOT NULL",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'labour_ledger');
SET @sql = IF(@tbl > 0,
    "ALTER TABLE `labour_ledger` MODIFY `reference_type` ENUM('trip','advance','payment','deduction','adjustment','reversal') NOT NULL",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'driver_ledger');
SET @sql = IF(@tbl > 0,
    "ALTER TABLE `driver_ledger` MODIFY `reference_type` ENUM('trip','advance','payment','adjustment','reversal') NOT NULL",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'users');
SET @sql = IF(@tbl > 0,
    "ALTER TABLE `users` MODIFY `role` ENUM('admin','manager','accountant','operator','viewer') NOT NULL DEFAULT 'operator'",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'role_permissions');
SET @sql = IF(@tbl > 0,
    "ALTER TABLE `role_permissions` MODIFY `role` ENUM('admin','manager','accountant','operator','viewer') NOT NULL",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =====================================================
-- 002: Fleet master (vehicles) + trip/diesel links
-- =====================================================

CREATE TABLE IF NOT EXISTS `vehicles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vehicle_number` VARCHAR(20) NOT NULL,
    `vehicle_type` ENUM('tractor','dumper','truck','pickup','tipper','other') NOT NULL DEFAULT 'tractor',
    `brand_model` VARCHAR(100) DEFAULT NULL,
    `registration_number` VARCHAR(30) DEFAULT NULL,
    `rc_expiry` DATE DEFAULT NULL,
    `insurance_expiry` DATE DEFAULT NULL,
    `puc_expiry` DATE DEFAULT NULL,
    `fitness_expiry` DATE DEFAULT NULL,
    `permit_expiry` DATE DEFAULT NULL,
    `owner_name` VARCHAR(100) DEFAULT NULL,
    `current_driver_id` INT UNSIGNED DEFAULT NULL,
    `lifecycle_status` ENUM('active','maintenance','breakdown','inactive','sold') NOT NULL DEFAULT 'active',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `notes` TEXT,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME DEFAULT NULL,
    `deleted_at` DATETIME DEFAULT NULL,
    UNIQUE KEY `uk_vehicles_number` (`vehicle_number`),
    INDEX `idx_vehicles_active` (`is_active`),
    INDEX `idx_vehicles_lifecycle` (`lifecycle_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `vehicle_maintenance` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vehicle_id` INT UNSIGNED NOT NULL,
    `maintenance_date` DATE NOT NULL,
    `maintenance_type` VARCHAR(50) NOT NULL,
    `description` TEXT,
    `vendor` VARCHAR(100) DEFAULT NULL,
    `cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `next_service_due` DATE DEFAULT NULL,
    `odometer` INT UNSIGNED DEFAULT NULL,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    `deleted_at` DATETIME DEFAULT NULL,
    INDEX `idx_vm_vehicle` (`vehicle_id`),
    INDEX `idx_vm_date` (`maintenance_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 003: Rename operational_status → lifecycle_status when present on legacy 002 installs
SET @has_op = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'operational_status');
SET @has_lc = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'lifecycle_status');
SET @sql = IF(@has_op > 0 AND @has_lc = 0,
    "ALTER TABLE `vehicles` CHANGE COLUMN `operational_status` `lifecycle_status`
        ENUM('active','maintenance','breakdown','inactive','sold') NOT NULL DEFAULT 'active'",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_lc = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'lifecycle_status');
SET @sql = IF(@has_lc = 0,
    "ALTER TABLE `vehicles` ADD COLUMN `lifecycle_status`
        ENUM('active','maintenance','breakdown','inactive','sold') NOT NULL DEFAULT 'active' AFTER `current_driver_id`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 003: Extra vehicle columns
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'current_odometer');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicles` ADD COLUMN `current_odometer` INT UNSIGNED DEFAULT NULL AFTER `notes`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'engine_hours');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicles` ADD COLUMN `engine_hours` INT UNSIGNED DEFAULT NULL AFTER `current_odometer`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'owner_id');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicles` ADD COLUMN `owner_id` INT UNSIGNED DEFAULT NULL AFTER `owner_name`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'fuel_card_no');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicles` ADD COLUMN `fuel_card_no` VARCHAR(50) DEFAULT NULL AFTER `owner_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'gps_device_id');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicles` ADD COLUMN `gps_device_id` VARCHAR(100) DEFAULT NULL AFTER `fuel_card_no`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'sold_date');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicles` ADD COLUMN `sold_date` DATE DEFAULT NULL AFTER `gps_device_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'documents_updated_at');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicles` ADD COLUMN `documents_updated_at` DATETIME DEFAULT NULL AFTER `sold_date`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `vehicle_driver_assignments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vehicle_id` INT UNSIGNED NOT NULL,
    `driver_id` INT UNSIGNED NOT NULL,
    `assigned_date` DATE NOT NULL,
    `released_date` DATE DEFAULT NULL,
    `notes` TEXT,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_vda_vehicle` (`vehicle_id`),
    INDEX `idx_vda_driver` (`driver_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `vehicle_events` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `vehicle_id` INT UNSIGNED NOT NULL,
    `event_type` ENUM(
        'trip_dispatched','trip_completed','maintenance',
        'driver_assigned','driver_released','document_updated','status_changed'
    ) NOT NULL,
    `event_date` DATETIME NOT NULL,
    `reference_type` VARCHAR(30) DEFAULT NULL,
    `reference_id` INT UNSIGNED DEFAULT NULL,
    `title` VARCHAR(150) NOT NULL,
    `description` TEXT,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_ve_vehicle` (`vehicle_id`),
    INDEX `idx_ve_date` (`event_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicle_maintenance' AND COLUMN_NAME = 'reminder_by');
SET @sql = IF(@col = 0,
    "ALTER TABLE `vehicle_maintenance` ADD COLUMN `reminder_by` ENUM('date','odometer','engine_hours') NOT NULL DEFAULT 'date' AFTER `next_service_due`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicle_maintenance' AND COLUMN_NAME = 'next_service_odometer');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicle_maintenance` ADD COLUMN `next_service_odometer` INT UNSIGNED DEFAULT NULL AFTER `reminder_by`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'vehicle_maintenance' AND COLUMN_NAME = 'next_service_engine_hours');
SET @sql = IF(@col = 0, 'ALTER TABLE `vehicle_maintenance` ADD COLUMN `next_service_engine_hours` INT UNSIGNED DEFAULT NULL AFTER `next_service_odometer`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- trips.vehicle_id
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'trips' AND COLUMN_NAME = 'vehicle_id');
SET @sql = IF(@col = 0, 'ALTER TABLE `trips` ADD COLUMN `vehicle_id` INT UNSIGNED DEFAULT NULL AFTER `tractor_number`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'trips' AND INDEX_NAME = 'idx_trips_vehicle');
SET @sql = IF(@idx = 0, 'ALTER TABLE `trips` ADD INDEX `idx_trips_vehicle` (`vehicle_id`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- diesel_purchases.vehicle_id
SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'diesel_purchases');
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'diesel_purchases' AND COLUMN_NAME = 'vehicle_id');
SET @sql = IF(@tbl > 0 AND @col = 0, 'ALTER TABLE `diesel_purchases` ADD COLUMN `vehicle_id` INT UNSIGNED DEFAULT NULL AFTER `vehicle_no`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'diesel_purchases' AND INDEX_NAME = 'idx_dp_vehicle');
SET @sql = IF(@tbl > 0 AND @idx = 0, 'ALTER TABLE `diesel_purchases` ADD INDEX `idx_dp_vehicle` (`vehicle_id`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill vehicles from historical trip tractor numbers (non-destructive)
INSERT IGNORE INTO `vehicles` (`vehicle_number`, `vehicle_type`, `lifecycle_status`, `created_at`)
SELECT DISTINCT UPPER(TRIM(`tractor_number`)), 'tractor', 'active', NOW()
FROM `trips`
WHERE `tractor_number` IS NOT NULL AND TRIM(`tractor_number`) != '' AND `deleted_at` IS NULL;

UPDATE `trips` t
JOIN `vehicles` v ON UPPER(TRIM(v.`vehicle_number`)) = UPPER(TRIM(t.`tractor_number`))
SET t.`vehicle_id` = v.`id`
WHERE t.`vehicle_id` IS NULL
  AND t.`tractor_number` IS NOT NULL AND TRIM(t.`tractor_number`) != '';

-- =====================================================
-- 004 / 010: labours.is_active, orders.labour_charge_per_unit
-- =====================================================

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'labours' AND COLUMN_NAME = 'is_active');
SET @sql = IF(@col = 0, 'ALTER TABLE `labours` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `current_balance`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'labours' AND INDEX_NAME = 'idx_labours_active');
SET @sql = IF(@idx = 0, 'ALTER TABLE `labours` ADD INDEX `idx_labours_active` (`is_active`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `labours` SET `is_active` = 1 WHERE `is_active` IS NULL;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'labour_charge_per_unit');
SET @sql = IF(@col = 0, 'ALTER TABLE `orders` ADD COLUMN `labour_charge_per_unit` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `rate`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =====================================================
-- 006 / 007: customer_payments.invoice_id
-- =====================================================

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'invoice_id');
SET @sql = IF(@col = 0, 'ALTER TABLE `customer_payments` ADD COLUMN `invoice_id` INT UNSIGNED DEFAULT NULL AFTER `order_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND INDEX_NAME = 'idx_cp_invoice');
SET @sql = IF(@idx = 0, 'ALTER TABLE `customer_payments` ADD INDEX `idx_cp_invoice` (`invoice_id`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =====================================================
-- 011 / 012: Accounting phase 0 payment columns
-- =====================================================

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'payment_type');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_payments` ADD COLUMN `payment_type` ENUM('advance','invoice','general') NOT NULL DEFAULT 'general' AFTER `invoice_id`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'transaction_reference');
SET @sql = IF(@col = 0, 'ALTER TABLE `customer_payments` ADD COLUMN `transaction_reference` VARCHAR(100) DEFAULT NULL AFTER `reference_no`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'bank_reference');
SET @sql = IF(@col = 0, 'ALTER TABLE `customer_payments` ADD COLUMN `bank_reference` VARCHAR(100) DEFAULT NULL AFTER `transaction_reference`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'gateway_reference');
SET @sql = IF(@col = 0, 'ALTER TABLE `customer_payments` ADD COLUMN `gateway_reference` VARCHAR(100) DEFAULT NULL AFTER `bank_reference`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND INDEX_NAME = 'idx_cp_type');
SET @sql = IF(@idx = 0, 'ALTER TABLE `customer_payments` ADD INDEX `idx_cp_type` (`payment_type`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `customer_payments` SET `payment_type` = 'invoice'
WHERE `invoice_id` IS NOT NULL AND (`payment_type` = 'general' OR `payment_type` IS NULL);

UPDATE `customer_payments` SET `payment_type` = 'advance'
WHERE `order_id` IS NOT NULL AND `invoice_id` IS NULL AND (`payment_type` = 'general' OR `payment_type` IS NULL);

UPDATE `customer_payments` SET `transaction_reference` = `reference_no`
WHERE (`transaction_reference` IS NULL OR `transaction_reference` = '')
  AND `reference_no` IS NOT NULL AND `reference_no` != '';

UPDATE `settings` SET `setting_value` = 'invoice' WHERE `setting_key` = 'billing_policy';

-- =====================================================
-- 013: Ledger status + accounting_corrections
-- =====================================================

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_ledger' AND COLUMN_NAME = 'status');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_ledger` ADD COLUMN `status` ENUM('active','reversed','deleted') NOT NULL DEFAULT 'active' AFTER `balance`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cash_book' AND COLUMN_NAME = 'status');
SET @sql = IF(@col = 0,
    "ALTER TABLE `cash_book` ADD COLUMN `status` ENUM('active','reversed','deleted') NOT NULL DEFAULT 'active' AFTER `balance`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bank_book' AND COLUMN_NAME = 'status');
SET @sql = IF(@col = 0,
    "ALTER TABLE `bank_book` ADD COLUMN `status` ENUM('active','reversed','deleted') NOT NULL DEFAULT 'active' AFTER `balance`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `accounting_corrections` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ledger_type` ENUM('customer','cash','bank','system') NOT NULL,
    `ledger_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `action` ENUM('edit','delete','reverse','lock','unlock') NOT NULL,
    `old_data` JSON DEFAULT NULL,
    `new_data` JSON DEFAULT NULL,
    `reason` VARCHAR(500) NOT NULL,
    `performed_by` INT UNSIGNED NOT NULL,
    `performed_at` DATETIME NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    INDEX `idx_ac_ledger` (`ledger_type`, `ledger_id`),
    INDEX `idx_ac_action` (`action`),
    INDEX `idx_ac_date` (`performed_at`),
    INDEX `idx_ac_user` (`performed_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('accounting_financial_lock', '0', 'accounting'),
('accounting_financial_lock_reason', '', 'accounting'),
('accounting_financial_lock_at', '', 'accounting'),
('accounting_financial_lock_by', '', 'accounting');

INSERT IGNORE INTO `role_permissions` (`role`, `permission`) VALUES
('admin', 'accounting.corrections.view'),
('admin', 'accounting.corrections.edit'),
('admin', 'accounting.corrections.reverse'),
('admin', 'accounting.corrections.delete');

-- =====================================================
-- 014: Delivery workflow columns on orders
-- =====================================================

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'delivery_type');
SET @sql = IF(@col = 0,
    "ALTER TABLE `orders` ADD COLUMN `delivery_type` ENUM('company_delivery','customer_pickup') NOT NULL DEFAULT 'company_delivery' AFTER `status`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_date');
SET @sql = IF(@col = 0, 'ALTER TABLE `orders` ADD COLUMN `pickup_date` DATE DEFAULT NULL AFTER `delivery_type`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_time');
SET @sql = IF(@col = 0, 'ALTER TABLE `orders` ADD COLUMN `pickup_time` TIME DEFAULT NULL AFTER `pickup_date`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'received_by');
SET @sql = IF(@col = 0, 'ALTER TABLE `orders` ADD COLUMN `received_by` VARCHAR(100) DEFAULT NULL AFTER `pickup_time`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_vehicle_no');
SET @sql = IF(@col = 0, 'ALTER TABLE `orders` ADD COLUMN `pickup_vehicle_no` VARCHAR(30) DEFAULT NULL AFTER `received_by`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'pickup_remarks');
SET @sql = IF(@col = 0, 'ALTER TABLE `orders` ADD COLUMN `pickup_remarks` TEXT DEFAULT NULL AFTER `pickup_vehicle_no`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `orders` SET `delivery_type` = 'company_delivery'
WHERE `delivery_type` IS NULL OR `delivery_type` = '';

-- =====================================================
-- 015: Invoice duplicate guard (generated column + unique index)
-- =====================================================

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'invoices' AND COLUMN_NAME = 'active_order_key');
SET @sql = IF(@col = 0,
    "ALTER TABLE `invoices` ADD COLUMN `active_order_key` INT UNSIGNED GENERATED ALWAYS AS (
        CASE WHEN `deleted_at` IS NULL AND `order_id` IS NOT NULL THEN `order_id` ELSE NULL END
    ) STORED AFTER `order_id`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @dup = (
    SELECT COUNT(*) FROM (
        SELECT `order_id` FROM `invoices`
        WHERE `deleted_at` IS NULL AND `order_id` IS NOT NULL
        GROUP BY `order_id` HAVING COUNT(*) > 1
    ) dup_check
);

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'invoices' AND INDEX_NAME = 'idx_invoices_active_order');
SET @sql = IF(@dup = 0 AND @idx = 0,
    'CREATE UNIQUE INDEX `idx_invoices_active_order` ON `invoices` (`active_order_key`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =====================================================
-- 009: Developer branding setting
-- =====================================================

INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('show_erp_footer_on_print', '1', 'branding')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

-- =====================================================
-- Permissions (002, 008, 010) — INSERT IGNORE only
-- =====================================================

INSERT IGNORE INTO `role_permissions` (`role`, `permission`) VALUES
('manager', 'vehicles.view'), ('manager', 'vehicles.create'), ('manager', 'vehicles.edit'), ('manager', 'vehicles.maintenance'),
('accountant', 'vehicles.view'), ('accountant', 'vehicles.create'), ('accountant', 'vehicles.maintenance'),
('operator', 'vehicles.view'),
('viewer', 'vehicles.view'),
('manager', 'documents.upload'), ('manager', 'documents.download'), ('manager', 'documents.delete'),
('accountant', 'documents.view'), ('accountant', 'documents.upload'), ('accountant', 'documents.download'), ('accountant', 'documents.delete'),
('operator', 'documents.view'), ('operator', 'documents.upload'),
('viewer', 'documents.view'), ('viewer', 'documents.download'),
('operator', 'challans.view'), ('operator', 'challans.create'),
('manager', 'labours.advance'), ('accountant', 'labours.advance'), ('admin', 'labours.advance'),
('operator', 'labours.advance');

-- Done. Re-run tools/schema-audit.php to verify parity with schema.sql.
