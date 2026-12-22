# Migration Detection Report

**Date:** 2026-07-29  
**Component:** `MigrationDetector` + `MigrationService`  
**Issue fixed:** Migration Manager showed all 20 migrations as pending when they were applied manually via phpMyAdmin and `migration_history` was empty.

---

## Problem

`MigrationService::getPendingList()` only compared SQL files on disk against rows in `migration_history`. Legacy installations that imported migrations through phpMyAdmin had an empty history table, so every migration appeared pending even when the schema already matched.

---

## Solution

New **`MigrationDetector`** compares each migration file against **INFORMATION_SCHEMA** (and data markers) before building the pending list.

When all required objects for a migration already exist:

1. Inserts a row into `migration_history` (checksum preserved, `applied_by` = NULL)
2. Logs `Auto-detected: schema already reflects this migration (legacy/phpMyAdmin install).`
3. **Does not re-execute** the SQL file

Sync runs automatically on:

- `MigrationService::onStartup()` (every request)
- `MigrationService::getPendingList()` (admin UI)

---

## Detection model

Each migration has a manifest in `MigrationDetector::manifests()`:

| Check type | Source | Example |
|------------|--------|---------|
| **Tables** | `information_schema.TABLES` | `vehicles`, `migration_history` |
| **Columns** | `information_schema.COLUMNS` | `customer_payments.payment_type` |
| **Indexes** | `information_schema.STATISTICS` | `idx_cp_type` on `customer_payments` |
| **Foreign keys** | `information_schema.TABLE_CONSTRAINTS` | Optional; not required for most migrations |
| **Settings marker** | `settings.setting_key` | `billing_policy` (001) |
| **Permission marker** | `role_permissions` | `operator` + `payments.create` (005) |
| **Enum marker** | `COLUMN_TYPE` contains value | `users.role` includes `manager` (001) |
| **Column populated** | Row count / non-null check | `payment_type` backfill (017) |

A migration is **satisfied** when every manifest entry passes. Overlapping migrations (006/007, 011/012, 016/018/019) are checked independently so partial manual applies still register correctly.

---

## Per-migration detection summary

| File | Detection basis |
|------|-----------------|
| 001 | Settings + role enum |
| 002 | `vehicles`, `vehicle_maintenance`, trip/diesel columns |
| 003 | Fleet assignment/event tables + vehicle columns |
| 004 | `labours.is_active` + index |
| 005 | Operator permission marker (data) |
| 006 / 007 | `invoice_id` + index |
| 008 | Documents permission marker (data) |
| 009 | Branding setting marker (data) |
| 010 | `orders.labour_charge_per_unit` |
| 011 / 012 | Four payment columns on `customer_payments` |
| 013 | `accounting_corrections` + ledger status columns |
| 014 | Delivery workflow columns on `orders` |
| 015 | `invoices.active_order_key` |
| 016 | Consolidated schema (tables, key columns, `idx_cp_type`) |
| 017 | Requires 016 + `payment_type` populated (data) |
| 018 | `invoice_id`, `payment_type`, `idx_cp_type` |
| 019 | `delivery_type`, `pickup_date`, `payment_type`, index |
| 020 | `migration_history`, `migration_logs` |

---

## Typical production scenario

Manual phpMyAdmin imports of **012** and **019**:

- **012** → detected when `payment_type`, `transaction_reference`, etc. exist
- **019** → detected when `delivery_type` and `payment_type` exist
- **020** → detected when tracking tables exist (created by `ensureTables()`)
- Remaining files detected individually if their schema markers match

After first page load, `migration_history` is populated and pending count drops to only migrations whose schema is genuinely missing.

---

## Verification

On production:

```bash
php tools/migration-detection-report.php
```

Or in admin: **Settings → Database Migrations** — pending count should reflect only real gaps.

Programmatic report:

```php
MigrationService::detectionReport();
```

---

## Files

| File | Role |
|------|------|
| `app/Helpers/MigrationDetector.php` | Schema manifests, INFORMATION_SCHEMA cache, auto-register |
| `app/Helpers/MigrationService.php` | Calls sync on startup and pending list |
| `tools/migration-detection-report.php` | CLI detection report |
| `docs/MIGRATION_DETECTION_REPORT.md` | This document |

---

## Safety

- Auto-detection **never runs SQL** — read-only schema inspection only
- Manual **Apply** still runs migrations not in history and not schema-detected
- Idempotent migrations remain safe if applied twice; detection avoids unnecessary re-runs
- Failed detection leaves migration pending (conservative)
