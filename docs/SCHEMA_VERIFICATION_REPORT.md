# Schema Verification Report

**Production errors:**

1. `Unknown column 'delivery_type'` — INSERT INTO `orders`
2. `Unknown column 'payment_type'` — Dashboard / Invoice Preview

**Root cause:** Migrations **014** and **018** were not applied (or failed silently) on the imported legacy database.

---

## Migration audit

### 014 — `014_delivery_workflow.sql`

| Item | Detail |
|------|--------|
| Adds | `orders.delivery_type`, `pickup_date`, `pickup_time`, `received_by`, `pickup_vehicle_no`, `pickup_remarks` |
| Method | `INFORMATION_SCHEMA` + `PREPARE`/`EXECUTE` |
| Risk | Uses `AFTER status` — fails if `status` column missing or script not run |
| Backfill | `delivery_type = 'company_delivery'` for NULL rows |

**Verdict:** Correct logic, but production never received it.

### 018 — `018_payment_type_hotfix.sql`

| Item | Detail |
|------|--------|
| Adds | `customer_payments.invoice_id`, `payment_type`, index `idx_cp_type` |
| Method | Same idempotent pattern |
| Risk | `payment_type AFTER invoice_id` — 018 adds `invoice_id` first (OK) |
| Backfill | Classifies invoice/advance; links orphan payments |

**Verdict:** Correct logic, but production never received it.

### Why 016 did not fix production

Migration **016** includes both 014 and 018 sections. If only partial import occurred, or phpMyAdmin timed out, columns may still be missing. **019** is a focused re-run with safer `AFTER` fallbacks.

---

## Single migration to run

```
database/migrations/019_production_schema_hotfix.sql
```

Properties:

- Non-destructive (ADD COLUMN only, UPDATE backfills)
- `INFORMATION_SCHEMA` check before every `ALTER`
- Skips columns that already exist (`SELECT 1` no-op)
- Falls back to `ADD COLUMN` without `AFTER` if anchor column missing
- Backfill UPDATEs guarded — run only when target column exists

---

## Required columns checklist

| Table | Column | Expected type | Fixes |
|-------|--------|---------------|-------|
| `orders` | `delivery_type` | `ENUM('company_delivery','customer_pickup') NOT NULL DEFAULT 'company_delivery'` | Order INSERT |
| `orders` | `pickup_date` | `DATE NULL` | Pickup workflow |
| `orders` | `pickup_time` | `TIME NULL` | Pickup workflow |
| `orders` | `received_by` | `VARCHAR(100) NULL` | Pickup workflow |
| `customer_payments` | `invoice_id` | `INT UNSIGNED NULL` | Prerequisite for payment_type |
| `customer_payments` | `payment_type` | `ENUM('advance','invoice','general') NOT NULL DEFAULT 'general'` | Dashboard, Invoice Preview |

---

## Post-migration verification

### phpMyAdmin SQL tab

```sql
SHOW COLUMNS FROM `orders`;
SHOW COLUMNS FROM `customer_payments`;
```

### Targeted check

```sql
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('orders', 'customer_payments')
  AND COLUMN_NAME IN (
    'delivery_type', 'pickup_date', 'pickup_time', 'received_by',
    'invoice_id', 'payment_type'
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

**Expected:** 6 rows returned, all columns present.

### CLI verification

```bash
php tools/schema-column-verify.php
```

Exit code **0** = all required columns present.

Also run:

```bash
php tools/payment-type-regression.php
php tools/schema-audit.php
```

---

## Functional verification

After **019**:

- [ ] Create new order — no `delivery_type` error
- [ ] Dashboard loads — no `payment_type` error
- [ ] Invoice Preview (`invoices/create?order_id=X`) loads
- [ ] `SHOW COLUMNS FROM orders` shows `delivery_type`
- [ ] `SHOW COLUMNS FROM customer_payments` shows `payment_type`

---

## Deploy steps

1. Backup database (phpMyAdmin Export).
2. Import **`019_production_schema_hotfix.sql`** (full file, one execution).
3. Run verification SQL above.
4. Run `php tools/schema-column-verify.php`.
5. Test order create + invoice preview in browser.

---

*Live column status is written by `schema-column-verify.php` on each run.*

## Live verification results

_Run `php tools/schema-column-verify.php` after migration 019._
