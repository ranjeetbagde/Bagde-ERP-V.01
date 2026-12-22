-- Hotfix: customer_payments.payment_type (Dashboard HTTP 500 — SQLSTATE 42S22)
-- Run in phpMyAdmin if Dashboard fails on OperationsService::todayAdvanceReceived()
-- Safe to re-run. Never DELETEs data.
-- Full upgrade: database/migrations/016_upgrade_legacy_database.sql

SET NAMES utf8mb4;
SET @db = DATABASE();

-- Prerequisite: invoice_id (payment_type is added AFTER invoice_id)
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'invoice_id');
SET @sql = IF(@col = 0,
    'ALTER TABLE `customer_payments` ADD COLUMN `invoice_id` INT UNSIGNED DEFAULT NULL AFTER `order_id`',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND INDEX_NAME = 'idx_cp_invoice');
SET @sql = IF(@idx = 0,
    'ALTER TABLE `customer_payments` ADD INDEX `idx_cp_invoice` (`invoice_id`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- payment_type column
-- Type: ENUM('advance','invoice','general') NOT NULL DEFAULT 'general'
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND COLUMN_NAME = 'payment_type');
SET @sql = IF(@col = 0,
    "ALTER TABLE `customer_payments` ADD COLUMN `payment_type`
        ENUM('advance','invoice','general') NOT NULL DEFAULT 'general' AFTER `invoice_id`",
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Index for payment_type filters (dashboard, reports)
SET @idx = (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'customer_payments' AND INDEX_NAME = 'idx_cp_type');
SET @sql = IF(@idx = 0,
    'ALTER TABLE `customer_payments` ADD INDEX `idx_cp_type` (`payment_type`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ─── Backfill existing rows (safe UPDATE only) ───────────────────────

-- Invoice payments: linked to an invoice
UPDATE `customer_payments` SET `payment_type` = 'invoice'
WHERE `deleted_at` IS NULL
  AND `invoice_id` IS NOT NULL AND `invoice_id` != 0
  AND (`payment_type` = 'general' OR `payment_type` IS NULL OR `payment_type` = '');

-- Advance payments: linked to order only, not yet invoiced
UPDATE `customer_payments` SET `payment_type` = 'advance'
WHERE `deleted_at` IS NULL
  AND `order_id` IS NOT NULL
  AND (`invoice_id` IS NULL OR `invoice_id` = 0)
  AND (`payment_type` = 'general' OR `payment_type` IS NULL OR `payment_type` = '');

-- General payments: remain 'general' (default) — unclassified legacy receipts
-- No UPDATE needed; DEFAULT 'general' applies on column add.

-- Post-invoice payments still on order_id → link to invoice
UPDATE `customer_payments` cp
INNER JOIN `orders` o ON o.`id` = cp.`order_id` AND o.`deleted_at` IS NULL
INNER JOIN `invoices` i ON i.`order_id` = o.`id` AND i.`deleted_at` IS NULL
SET cp.`invoice_id` = i.`id`,
    cp.`payment_type` = 'invoice',
    cp.`order_id` = NULL,
    cp.`updated_at` = NOW()
WHERE cp.`deleted_at` IS NULL
  AND (cp.`invoice_id` IS NULL OR cp.`invoice_id` = 0)
  AND cp.`payment_type` != 'advance';

-- Verify: SELECT payment_type, COUNT(*) FROM customer_payments GROUP BY payment_type;
