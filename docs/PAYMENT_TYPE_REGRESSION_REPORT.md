# payment_type Regression Report

**Root cause (confirmed):** Dashboard HTTP 500 — `SQLSTATE[42S22] Unknown column 'payment_type' in 'WHERE'`

**Stack:** `OperationsService::todayAdvanceReceived()` → `OperationsService::dashboard()` → `DashboardController::index()`

---

## 1. Migration 016 — verification

Migration **016** (`database/migrations/016_upgrade_legacy_database.sql`, section 011/012) adds:

| Property | Value |
|----------|--------|
| **Column** | `customer_payments.payment_type` |
| **Type** | `ENUM('advance','invoice','general')` |
| **Null** | `NOT NULL` |
| **Default** | `'general'` |
| **Position** | `AFTER invoice_id` |
| **Index** | `idx_cp_type` on (`payment_type`) |

**Prerequisite:** `invoice_id` is added in section 006/007 before `payment_type`.

**Backfill in 016:**

```sql
-- Invoice payments
UPDATE customer_payments SET payment_type = 'invoice'
WHERE invoice_id IS NOT NULL AND (payment_type = 'general' OR payment_type IS NULL);

-- Advance payments
UPDATE customer_payments SET payment_type = 'advance'
WHERE order_id IS NOT NULL AND invoice_id IS NULL AND (payment_type = 'general' OR payment_type IS NULL);
```

---

## 2. SQL upgrade script (production hotfix)

If **016** was not applied, run the minimal hotfix:

```
database/migrations/018_payment_type_hotfix.sql
```

Then optional full data sync:

```
database/migrations/017_data_backfill_legacy.sql
php tools/data-migration-audit.php --apply
```

---

## 3. Backfill rules

| Condition | `payment_type` |
|-----------|----------------|
| `invoice_id` set | `invoice` |
| `order_id` set, no `invoice_id` | `advance` |
| Neither / unclassified legacy | `general` (default) |
| Post-invoice payment still on `order_id` | Link to `invoice_id`, set `invoice`, clear `order_id` |

**Never DELETE** production payment rows.

---

## 4. Code guard (deploy with hotfix)

`app/Helpers/SchemaCompat.php`:

- `hasColumn()` — cached `information_schema` check
- `sumPaymentsByTypeForDate()` — returns **0.0** when `payment_type` column missing
- `isMissingColumnError()` — catches `42S22` / `Unknown column`

**Updated callers:**

- `OperationsService::todayAdvanceReceived()` / `todayInvoicePayments()`
- `DeliveryWorkflowService::dashboardStats()` — returns zeros if `delivery_type` missing

Dashboard loads with **zero KPIs** for missing columns until migration runs; no HTTP 500.

---

## 5. Regression test

```bash
php tools/payment-type-regression.php
```

Expect exit **0** after hotfix. Report regenerated at this path on each run.

---

## 6. Manual verification

- [ ] Dashboard loads (no HTTP 500)
- [ ] `php tools/payment-type-regression.php` → all PASS
- [ ] Payments list shows Advance / Invoice / General badges
- [ ] Today’s advance / invoice payment KPIs show real totals (not stuck at 0)

---

*Run `php tools/payment-type-regression.php` on the server to populate live test results below.*

## Live test results

_Awaiting server run._
