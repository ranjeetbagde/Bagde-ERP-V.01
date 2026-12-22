-- Phase 2: Super Admin Accounting Correction Module (idempotent)

SET @db = DATABASE();

-- customer_ledger.status
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_ledger' AND COLUMN_NAME = 'status');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_ledger` ADD COLUMN `status` ENUM('active','reversed','deleted') NOT NULL DEFAULT 'active' AFTER `balance`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- cash_book.status
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cash_book' AND COLUMN_NAME = 'status');
SET @sql = IF(@col = 0,
    "ALTER TABLE `cash_book` ADD COLUMN `status` ENUM('active','reversed','deleted') NOT NULL DEFAULT 'active' AFTER `balance`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- bank_book.status
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bank_book' AND COLUMN_NAME = 'status');
SET @sql = IF(@col = 0,
    "ALTER TABLE `bank_book` ADD COLUMN `status` ENUM('active','reversed','deleted') NOT NULL DEFAULT 'active' AFTER `balance`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- accounting_corrections audit table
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
    INDEX `idx_ac_user` (`performed_by`),
    FOREIGN KEY (`performed_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Correction permissions — Super Admin (admin role) only; not granted to other roles
INSERT IGNORE INTO `role_permissions` (`role`, `permission`) VALUES
('admin', 'accounting.corrections.view'),
('admin', 'accounting.corrections.edit'),
('admin', 'accounting.corrections.reverse'),
('admin', 'accounting.corrections.delete');

-- Financial lock defaults
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('accounting_financial_lock', '0', 'accounting'),
('accounting_financial_lock_reason', '', 'accounting'),
('accounting_financial_lock_at', '', 'accounting'),
('accounting_financial_lock_by', '', 'accounting');
