# P0 Customer Accounting Repair Report

**Date:** 2026-07-29  
**Version:** Bagde ERP v1.1  
**Status:** Code + repair tooling delivered — **production repair requires server dry-run and approved `--apply`**

---

## Executive Summary

Production forensic audit confirmed **duplicate customer ledger debits** when orders were created under **`billing_policy = order`** and later invoiced under **`billing_policy = invoice`**. Both an order receivable and an invoice receivable were posted for the same economic amount.

This release:

1. Fixes the **ledger reversal model** (cancellation reversals count correctly)
2. Prevents **future duplicates** on invoice creation
3. Adds **CustomerAccountingReconciliationService** for analysis and safe repair
4. Adds **admin repair UI** and **CLI dry-run/apply** tooling
5. Fixes **payment KPI filtering** (`status = 'active'`)

---

## Root Cause

| Layer | Cause |
|-------|--------|
| **Historical** | Settings migrated from `billing_policy=order` to `invoice` (migrations 011/012/016). Orders created earlier posted **order debits**. Invoices created later posted **invoice debits** for the same amount. |
| **Code gap** | `InvoiceModel::postLedger()` did not supersede legacy order receivables before posting invoice debits. |
| **Ledger filter** | `customerLedgerActiveFilter()` excluded all `reference_type='reversal'` rows, breaking **order cancellation** net-zero semantics when originals were not marked `status=reversed`. |
| **UI confusion** | Profile showed trip revenue − payments ≠ ledger outstanding (separate metrics). |

**Not the cause:** Unbilled order exposure (SHOHEB KHAN ₹28,000) — operational, not posted to ledger under invoice billing.

---

## Confirmed Cases

### ANIL PANCHESHWAR

| Item | Amount |
|------|--------|
| ORD-000004 debit | ₹12,600 |
| INV-000004 debit | ₹12,600 |
| Advance credit | ₹6,000 |
| CPY-000009 credit | ₹4,900 |
| **Ledger net (before repair)** | **₹14,300** |
| **Expected (invoice − payments)** | **₹1,700** |
| **Duplicate amount** | **₹12,600** |

**Repair:** Reverse order receivable; keep invoice + payments.

### BITTU PARDHI

| Item | Amount |
|------|--------|
| ORD-000007 + INV-000005 | ₹4,000 each |
| **Before** | ₹8,000 |
| **After repair** | ₹4,000 |

### GORU PANCHESHWAR / DEEPAK BAGDE

Order cancellation pairs (ORD debit + REV mirror) must net to **₹0**.

**Fix:** Ledger balance now **includes reversal mirror rows**; excludes only `status IN ('reversed','deleted')` on originals (correction module).

### PIYUSH SHENDE (CPY-000005)

Payment correction chain may desync `customer_payments`, ledger, invoice, cash/bank.

**Repair:** `applyRepair()` runs `PaymentService::rebuildCustomerFinancialState()` after duplicate fixes.

---

## Code Changes

| File | Change |
|------|--------|
| `app/Helpers/LedgerService.php` | Reversal-aware active filter; `hasReversalMirror()` |
| `app/Models/InvoiceModel.php` | Supersede order receivable before invoice post |
| `app/Helpers/CustomerAccountingReconciliationService.php` | **NEW** — analyze, plan, apply repair |
| `app/Controllers/CustomerAccountingRepairController.php` | **NEW** — admin preview/apply |
| `app/Views/accounting/customer-repair.php` | **NEW** — repair preview UI |
| `app/Controllers/OrderController.php` | Cancel always reverses order ledger |
| `app/Helpers/OperationsService.php` | Active payment total for KPI |
| `app/Models/CustomerModel.php` | Active payments in history tab |
| `config/routes.php` | Repair routes |
| `app/Views/accounting/_nav.php` | Repair nav tab |
| `tools/customer-accounting-repair.php` | **NEW** — CLI dry-run/apply |
| `tools/p0-customer-accounting-regression.php` | **NEW** — static regression |

---

## Repair Strategy

1. **Never delete** orders, trips, invoices, payments, or ledger rows.
2. **Reverse duplicate order debits** via `LedgerService::reverseCustomerEntries('order', ...)`.
3. Log each repair in **`accounting_corrections`** with `repair_type=duplicate_order_invoice_debit`.
4. Run **`PaymentService::rebuildCustomerFinancialState()`** per customer.
5. Verify with **`analyzeCustomer()`** — `difference` ≤ ₹0.01.

---

## Production Procedure

### Step 1 — Dry-run (all customers)

```bash
php tools/customer-accounting-repair.php --dry-run
```

### Step 2 — Dry-run (specific customer)

```bash
php tools/customer-accounting-repair.php --customer="ANIL PANCHESHWAR"
php tools/customer-accounting-repair.php --customer-id=<id>
```

### Step 3 — Review admin UI

`Accounting → Repair` (admin + `accounting.corrections.view`)

### Step 4 — Apply (one customer at a time)

```bash
php tools/customer-accounting-repair.php --apply --customer-id=<id> --confirm=YES
```

Or UI: type **YES** and click **Apply Repair**.

### Step 5 — Regression

```bash
php tools/p0-customer-accounting-regression.php
php tools/p0-correction-regression.php
php tools/customer-outstanding-audit.php --customer="ANIL PANCHESHWAR"
```

### Step 6 — Manual UAT

- Customer profile outstanding
- Accounting outstanding report
- Dashboard KPIs
- Payment form customer balance

---

## Expected Results (after approved repair)

| Customer | Before | After |
|----------|--------|-------|
| ANIL PANCHESHWAR | ₹14,300 | ₹1,700 |
| BITTU PARDHI | ₹8,000 | ₹4,000 |
| GORU PANCHESHWAR | ₹0 | ₹0 |
| DEEPAK BAGDE | ₹0 | ₹0 |
| PIYUSH SHENDE | TBD from correction trace | Fully synced |

---

## Accounting Rules (post-fix)

| Billing policy | Receivable posts at |
|----------------|---------------------|
| `invoice` | Invoice creation only (order debits superseded) |
| `order` | Order creation |
| `trip` | Trip creation |

**Customer balance canonical source:** `LedgerService::sumCustomerLedgerNet()`  
**Cache:** `customers.current_balance` via `rebuildCustomerBalanceFromLedger()`

**Separate metrics:**

- Ledger outstanding (`current_balance`)
- Invoice outstanding (`SUM(invoices.balance_amount)`)
- Unbilled order exposure (running orders without invoice)

---

## Regression Results (static)

```bash
php tools/p0-customer-accounting-regression.php
```

Run on deploy — all checks must PASS.

---

## Remaining Warnings

- Production **`--apply`** not executed in development (no `config.php` in repo).
- PIYUSH SHENDE requires production `--verbose` analysis before confirming final amounts.
- Global **`invoice_outstanding` vs `customer_outstanding`** KPI gap may persist for customers with opening balances or unbilled legacy order debits until individually repaired.

---

## Production Safety

- All repairs run in **DB transactions** (rollback on failure).
- **`FinancialLockService`** must be unlocked before apply.
- Requires admin role + **`accounting.corrections.edit`** for apply.
- Confirmation **`YES`** required (CLI and UI).
