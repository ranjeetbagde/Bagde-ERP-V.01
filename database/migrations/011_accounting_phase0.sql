-- Phase 0: Accounting workflow — payment types and duplicate-reference tracking
-- Safe to re-run on production (idempotent checks in 012 apply script)

ALTER TABLE `customer_payments`
    ADD COLUMN IF NOT EXISTS `payment_type` ENUM('advance','invoice','general') NOT NULL DEFAULT 'general' AFTER `invoice_id`,
    ADD COLUMN IF NOT EXISTS `transaction_reference` VARCHAR(100) DEFAULT NULL AFTER `reference_no`,
    ADD COLUMN IF NOT EXISTS `bank_reference` VARCHAR(100) DEFAULT NULL AFTER `transaction_reference`,
    ADD COLUMN IF NOT EXISTS `gateway_reference` VARCHAR(100) DEFAULT NULL AFTER `bank_reference`;

-- Backfill payment types from existing links
UPDATE `customer_payments` SET `payment_type` = 'invoice'
WHERE `invoice_id` IS NOT NULL AND `payment_type` = 'general';

UPDATE `customer_payments` SET `payment_type` = 'advance'
WHERE `order_id` IS NOT NULL AND `invoice_id` IS NULL AND `payment_type` = 'general';

UPDATE `customer_payments` SET `transaction_reference` = `reference_no`
WHERE `transaction_reference` IS NULL AND `reference_no` IS NOT NULL AND `reference_no` != '';

-- Default billing policy to invoice mode for Phase 0 workflow
UPDATE `settings` SET `setting_value` = 'invoice' WHERE `setting_key` = 'billing_policy';
