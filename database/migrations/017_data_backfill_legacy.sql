-- Bagde ERP v1.1 — Data backfill for legacy imports (UPDATE only)
-- Run AFTER 016_upgrade_legacy_database.sql
-- Safe to re-run. Never DELETEs rows.
-- For invoice/order balance sync and ledger rebuild, also run: php tools/data-migration-audit.php --apply

SET NAMES utf8mb4;

-- =====================================================
-- 1. Orders — delivery_type default for legacy rows
-- =====================================================

UPDATE `orders`
SET `delivery_type` = 'company_delivery'
WHERE `deleted_at` IS NULL
  AND (`delivery_type` IS NULL OR `delivery_type` = '');

-- =====================================================
-- 2. Labours / Drivers — active flags
-- =====================================================

UPDATE `labours` SET `is_active` = 1 WHERE `is_active` IS NULL;

UPDATE `drivers` SET `is_active` = 1 WHERE `is_active` IS NULL;

-- =====================================================
-- 3. Vehicles — lifecycle default; create from tractor_number
-- =====================================================

UPDATE `vehicles` SET `lifecycle_status` = 'active'
WHERE `lifecycle_status` IS NULL OR `lifecycle_status` = '';

INSERT IGNORE INTO `vehicles` (`vehicle_number`, `vehicle_type`, `lifecycle_status`, `created_at`)
SELECT DISTINCT UPPER(TRIM(`tractor_number`)), 'tractor', 'active', NOW()
FROM `trips`
WHERE `tractor_number` IS NOT NULL AND TRIM(`tractor_number`) != '' AND `deleted_at` IS NULL;

UPDATE `trips` t
JOIN `vehicles` v ON UPPER(TRIM(v.`vehicle_number`)) = UPPER(TRIM(t.`tractor_number`))
SET t.`vehicle_id` = v.`id`
WHERE t.`vehicle_id` IS NULL
  AND t.`deleted_at` IS NULL
  AND t.`tractor_number` IS NOT NULL AND TRIM(t.`tractor_number`) != '';

-- =====================================================
-- 4. Payments — payment_type classification
-- =====================================================

UPDATE `customer_payments` SET `payment_type` = 'invoice'
WHERE `deleted_at` IS NULL
  AND `invoice_id` IS NOT NULL
  AND (`payment_type` = 'general' OR `payment_type` IS NULL OR `payment_type` = '');

UPDATE `customer_payments` SET `payment_type` = 'advance'
WHERE `deleted_at` IS NULL
  AND `order_id` IS NOT NULL
  AND (`invoice_id` IS NULL OR `invoice_id` = 0)
  AND (`payment_type` = 'general' OR `payment_type` IS NULL OR `payment_type` = '');

UPDATE `customer_payments` SET `transaction_reference` = `reference_no`
WHERE (`transaction_reference` IS NULL OR `transaction_reference` = '')
  AND `reference_no` IS NOT NULL AND TRIM(`reference_no`) != '';

-- Link post-invoice payments still tied to order_id (orphan pattern)
UPDATE `customer_payments` cp
INNER JOIN `orders` o ON o.id = cp.`order_id` AND o.`deleted_at` IS NULL
INNER JOIN `invoices` i ON i.`order_id` = o.`id` AND i.`deleted_at` IS NULL
SET cp.`invoice_id` = i.`id`,
    cp.`payment_type` = 'invoice',
    cp.`order_id` = NULL,
    cp.`updated_at` = NOW()
WHERE cp.`deleted_at` IS NULL
  AND (cp.`invoice_id` IS NULL OR cp.`invoice_id` = 0)
  AND cp.`payment_type` != 'advance'
  AND (cp.`payment_type` IN ('invoice', 'general') OR cp.`payment_type` IS NULL OR cp.`payment_type` = '');

-- =====================================================
-- 5. Customer ledger — default status on legacy rows
-- =====================================================

UPDATE `customer_ledger` SET `status` = 'active'
WHERE `status` IS NULL OR `status` = '';

UPDATE `cash_book` SET `status` = 'active'
WHERE `status` IS NULL OR `status` = '';

UPDATE `bank_book` SET `status` = 'active'
WHERE `status` IS NULL OR `status` = '';

-- =====================================================
-- 6. Invoices — recalculate amount_received / balance_amount
-- =====================================================

UPDATE `invoices` i
SET
    i.`amount_received` = ROUND(
        i.`advance_received` + COALESCE((
            SELECT SUM(cp.`amount`)
            FROM `customer_payments` cp
            WHERE cp.`invoice_id` = i.`id`
              AND cp.`payment_type` IN ('invoice', 'general')
              AND cp.`deleted_at` IS NULL
        ), 0),
        2
    ),
    i.`updated_at` = NOW()
WHERE i.`deleted_at` IS NULL;

UPDATE `invoices` i
SET
    i.`balance_amount` = ROUND(GREATEST(0, i.`total_amount` - i.`amount_received`), 2),
    i.`updated_at` = NOW()
WHERE i.`deleted_at` IS NULL;

-- =====================================================
-- 7. Orders — sync balances from invoice or advances
-- =====================================================

-- Orders linked to an active invoice: mirror invoice balances
UPDATE `orders` o
INNER JOIN `invoices` i ON i.`order_id` = o.`id` AND i.`deleted_at` IS NULL
SET
    o.`amount_received` = i.`amount_received`,
    o.`balance_amount` = i.`balance_amount`,
    o.`updated_at` = NOW()
WHERE o.`deleted_at` IS NULL;

-- Pre-invoice orders: advance total vs net_amount
UPDATE `orders` o
SET
    o.`amount_received` = ROUND(COALESCE((
        SELECT SUM(cp.`amount`)
        FROM `customer_payments` cp
        WHERE cp.`order_id` = o.`id`
          AND cp.`payment_type` = 'advance'
          AND (cp.`invoice_id` IS NULL OR cp.`invoice_id` = 0)
          AND cp.`deleted_at` IS NULL
    ), 0), 2),
    o.`updated_at` = NOW()
WHERE o.`deleted_at` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `invoices` i
      WHERE i.`order_id` = o.`id` AND i.`deleted_at` IS NULL
  );

UPDATE `orders` o
SET
    o.`balance_amount` = ROUND(GREATEST(0, o.`net_amount` - o.`amount_received`), 2),
    o.`updated_at` = NOW()
WHERE o.`deleted_at` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `invoices` i
      WHERE i.`order_id` = o.`id` AND i.`deleted_at` IS NULL
  );

-- =====================================================
-- 8. Delivery challans — sync vehicle_no from trip/vehicle
-- =====================================================

UPDATE `delivery_challans` dc
INNER JOIN `trips` t ON t.`id` = dc.`trip_id`
LEFT JOIN `vehicles` v ON v.`id` = t.`vehicle_id`
SET dc.`vehicle_no` = COALESCE(v.`vehicle_number`, t.`tractor_number`, dc.`vehicle_no`)
WHERE (dc.`vehicle_no` IS NULL OR TRIM(dc.`vehicle_no`) = '')
  AND (v.`vehicle_number` IS NOT NULL OR t.`tractor_number` IS NOT NULL);

-- =====================================================
-- Ledger running balances + customers.current_balance:
-- php tools/data-migration-audit.php --apply
-- =====================================================
