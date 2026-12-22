# Schema Upgrade Report — Legacy Database Import

**Date:** 2026-07-29  
**Application:** Bagde ERP v1.1 RC  
**Symptom:** Dashboard returns HTTP 500 after importing an older SQL dump via phpMyAdmin  
**Root cause (expected):** Imported database schema is behind `database/schema.sql` and migrations **001–015**.

---

## Executive summary

The current application code expects columns and tables added in migrations **002** (fleet), **011/012** (payment types), and **014** (delivery workflow). An older dump typically lacks these. When `OperationsService::dashboard()` runs, MySQL throws **“Unknown column”** or **“Table doesn’t exist”** errors, which surface as HTTP 500.

**Fix:** Run the non-destructive upgrade script:

```
database/migrations/016_upgrade_legacy_database.sql
```

Then verify with:

```
php tools/schema-audit.php
```

---

## 1. Comparison: schema.sql vs migrations 001–015

| Migration | Structural changes | Dashboard impact |
|-----------|-------------------|------------------|
| **001** | Settings rows; `reference_type` enum extensions; user roles | Low |
| **002** | `vehicles`, `vehicle_maintenance`; `trips.vehicle_id`; `diesel_purchases.vehicle_id` | **Critical** — `FleetService::fleetSummary()` |
| **003** | `lifecycle_status` (renamed from `operational_status`); fleet extras; `vehicle_driver_assignments`, `vehicle_events` | **Critical** — fleet SQL uses `lifecycle_status` |
| **004** | `labours.is_active` | Medium |
| **005** | Permissions only (DELETE/INSERT) | None |
| **006/007** | `customer_payments.invoice_id` | High — accounting reports |
| **008** | Permissions only | None |
| **009** | Branding setting | None |
| **010** | `orders.labour_charge_per_unit` | Medium — orders |
| **011/012** | `payment_type`, `transaction_reference`, `bank_reference`, `gateway_reference` | **Critical** — `todayAdvanceReceived`, `todayInvoicePayments` |
| **013** | `customer_ledger.status`, `cash_book.status`, `bank_book.status`; `accounting_corrections` table | Medium — accounting corrections |
| **014** | `orders.delivery_type`, `pickup_date`, `pickup_time`, `received_by`, `pickup_vehicle_no`, `pickup_remarks` | **Critical** — `DeliveryWorkflowService::dashboardStats()` |
| **015** | `invoices.active_order_key` + unique index | Low for dashboard; required for invoice integrity |

**Canonical target:** `database/schema.sql` (includes all of the above).

---

## 2. Missing schema detection (typical old dump)

After importing a pre-v1.1 dump, these gaps are most common:

### Missing tables

| Table | Added in | Breaks |
|-------|----------|--------|
| `vehicles` | 002 | Dashboard fleet panel |
| `vehicle_maintenance` | 002 | Fleet maintenance widgets |
| `vehicle_driver_assignments` | 003 | Fleet module (not dashboard index) |
| `vehicle_events` | 003 | Fleet timeline |
| `accounting_corrections` | 013 | Accounting corrections UI |

### Missing columns (Dashboard / Accounting)

| Table.Column | Migration | Referenced by |
|--------------|-----------|---------------|
| `customer_payments.payment_type` | 011/012 | `OperationsService::todayAdvanceReceived()`, `todayInvoicePayments()`; `AccountingService` |
| `orders.delivery_type` | 014 | `DeliveryWorkflowService::dashboardStats()` (5 queries) |
| `orders.pickup_date` | 014 | Pending/today pickup counts |
| `orders.received_by` | 014 | Pending pickup count |
| `vehicles.lifecycle_status` | 003 | `FleetService::countActiveFleet()`, `vehiclesInLifecycle()` |
| `trips.vehicle_id` | 002 | `OperationsService::todayTripsList()` JOIN `vehicles` |
| `customer_payments.invoice_id` | 006/007 | Payment–invoice linking |
| `customer_ledger.status` | 013 | Correction/reversal filters |
| `invoices.active_order_key` | 015 | Duplicate invoice guard |

### Missing indexes (non-fatal for dashboard, recommended)

| Index | Table | Migration |
|-------|-------|-----------|
| `idx_cp_type` | `customer_payments` | schema / 012 |
| `idx_cp_invoice` | `customer_payments` | 006/007 |
| `idx_trips_vehicle` | `trips` | 002 |
| `idx_invoices_active_order` | `invoices` | 015 |

Foreign keys from 002 are optional for dashboard load; **016** adds columns and indexes without requiring FK recreation.

---

## 3. Dashboard query map (code references)

### OperationsService::dashboard()

Calls, in order:

1. Trip/order stats — core tables (`trips`, `orders`, `invoices`, `customer_payments`)
2. **`todayAdvanceReceived()`** — requires `customer_payments.payment_type`
3. **`todayInvoicePayments()`** — requires `customer_payments.payment_type`
4. **`DeliveryWorkflowService::dashboardStats()`** — requires `orders.delivery_type`, `pickup_date`, `received_by`
5. **`FleetService::fleetSummary()`** — requires `vehicles` table + `lifecycle_status`; uses `trips.vehicle_id`
6. **`todayTripsList()`** — `LEFT JOIN vehicles v ON v.id = t.vehicle_id`

Any failure in steps 2–6 produces an uncaught PDO exception → HTTP 500.

### AccountingService (not on dashboard index, but same schema)

Uses `customer_payments.payment_type` in date-range payment reports.

---

## 4. Required migrations

**Single recommended path:** run **016** only (includes 001–015 structural changes).

| Step | Action |
|------|--------|
| 1 | Backup database (phpMyAdmin Export) |
| 2 | Import `database/migrations/016_upgrade_legacy_database.sql` |
| 3 | Run `php tools/schema-audit.php` — expect exit 0 |
| 4 | Reload Dashboard; check `storage/logs/php-errors.log` if still failing |
| 5 | Run **017** + `php tools/data-migration-audit.php --apply` — see `docs/DATA_INTEGRITY_REPORT.md` |

**Alternative (not recommended):** run migrations 002 → 003 → 004 → 006 → 007 → 010 → 011 → 012 → 013 → 014 → 015 individually. **016** is equivalent and idempotent.

**Skipped intentionally in 016 (non-destructive):**

- `005_operator_v1_permissions.sql` DELETE statements
- `010_rc_production_fixes.sql` permission DELETE
- Any `DROP TABLE` / `DROP COLUMN`

---

## 5. SQL upgrade script

**File:** `database/migrations/016_upgrade_legacy_database.sql`

Properties:

- `CREATE TABLE IF NOT EXISTS` for missing fleet/corrections tables
- `information_schema` checks before every `ADD COLUMN` / `ADD INDEX`
- Renames `operational_status` → `lifecycle_status` when present (003)
- Backfills `vehicles` from `trips.tractor_number` and links `trips.vehicle_id`
- Backfills `payment_type` from existing `invoice_id` / `order_id` links
- Sets `orders.delivery_type = 'company_delivery'` for legacy rows
- Adds `invoices.active_order_key` only when no duplicate active order invoices exist
- **Never drops** tables, columns, or production rows

---

## 6. Verification checklist

- [ ] `php tools/schema-audit.php` reports **0 structural gaps**
- [ ] Dashboard loads without HTTP 500
- [ ] Fleet summary shows on dashboard (confirms `vehicles` + `lifecycle_status`)
- [ ] No new errors in `storage/logs/php-errors.log`
- [ ] Optional: run `php tools/p0-regression.php` after **015** logic is applied

---

## 7. If Dashboard still fails after 016

1. Read `storage/logs/php-errors.log` for the exact SQL error and column name.
2. Re-run `php tools/schema-audit.php` and fix any remaining gaps manually.
3. If error mentions duplicate invoices blocking `idx_invoices_active_order`, resolve duplicate active invoices per order before re-running the index section of **015/016**.

---

## Files delivered

| File | Purpose |
|------|---------|
| `database/migrations/016_upgrade_legacy_database.sql` | Non-destructive upgrade script |
| `tools/schema-audit.php` | Live DB vs schema.sql comparison |
| `docs/SCHEMA_UPGRADE_REPORT.md` | This report |
