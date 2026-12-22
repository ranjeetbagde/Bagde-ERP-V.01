# Customer Outstanding Forensic Audit

**Date:** 2026-07-29  
**Scope:** READ-ONLY — no code, schema, or data changes  
**Project:** Bagde ERP (`D:\BAGDE ERP\BagdeERP`)  
**Case customer:** ANIL PANCHESHWAR (production observation)

---

## Executive Summary

The customer profile **Outstanding** figure is **not** calculated as `Total Revenue − Payments Received`. Those KPIs come from **different tables and formulas**. Outstanding is read directly from **`customers.current_balance`**, a cache rebuilt from the **customer ledger** (`customer_ledger` debits minus credits).

The observed discrepancy for ANIL PANCHESHWAR:

| Metric | Value (production UI) | Source |
|--------|----------------------|--------|
| Outstanding | ₹14,300 | `customers.current_balance` |
| Total Revenue | ₹12,600 | `SUM(trips.amount)` |
| Payments Received | ₹10,900 | `SUM(customer_payments.amount)` |
| Naive difference (Revenue − Payments) | ₹1,700 | **Not used anywhere in code** |

**Mathematical relationship from observed numbers:**

```
2 × Trip Revenue − Payments = 2 × 12,600 − 10,900 = ₹14,300 = Profile Outstanding
```

This matches the **double revenue posting hypothesis**: ledger debits may include **both trip-level and invoice-level** charges (~₹25,200 total debits) minus payments (~₹10,900 credits) = ₹14,300 net. **This hypothesis must be confirmed by running the audit tool against production data** — it is derived from the reported figures, not from direct DB inspection in this audit environment.

**Primary architectural finding:** The UI presents three metrics that **look** reconcilable but **are not designed to reconcile**. This creates user confusion and masks real data integrity issues (double ledger posting, stale cache, reversed payments still visible).

**No fix applied.** This document is Phase 1 forensic audit only.

---

## Observed Problem

Users expect:

```
Outstanding ≈ Total Revenue − Payments Received
```

For ANIL PANCHESHWAR: ₹12,600 − ₹10,900 = **₹1,700**, but UI shows **₹14,300**.

The same pattern appears on other customers (per production report).

---

## Phase 1 — Customer Profile Trace

### Route

```
GET customers/{id}
  → CustomerController::show()          [app/Controllers/CustomerController.php:74–96]
  → CustomerModel::find($id)            [customers.* including current_balance]
  → CustomerModel::getPayments($id)     [customer_payments tab]
  → OperationsService::customerProfile() [KPI metrics]
  → view customers/show.php
```

### Field-by-field source

| UI Label | View binding | Controller / Service | SQL / Formula |
|----------|--------------|---------------------|---------------|
| **Outstanding** | `$customer['current_balance']` | `CustomerModel::find()` | `SELECT * FROM customers WHERE id = ?` — column `current_balance` |
| **Total Revenue** | `$ops['trip_stats']['total_revenue']` | `OperationsService::customerProfile()` L59–67 | `SELECT COALESCE(SUM(t.amount), 0) FROM trips t WHERE customer_id = ? AND deleted_at IS NULL AND status != 'cancelled'` |
| **Profit** | `$ops['trip_stats']['total_profit']` | Same query | `COALESCE(SUM(t.net_profit), 0)` |
| **Payments Received** | `$ops['payment_total']` | `OperationsService::customerProfile()` L102–105 | `SELECT COALESCE(SUM(amount), 0) FROM customer_payments WHERE customer_id = ? AND deleted_at IS NULL` |
| **Invoice balances (tab)** | `$ops['invoices'][].balance_amount` | `OperationsService::customerProfile()` L85–90 | `SELECT ... balance_amount FROM invoices WHERE customer_id = ?` |
| **Payments (tab)** | `$payments` | `CustomerModel::getPayments()` L83–88 | `SELECT * FROM customer_payments WHERE customer_id = ? AND deleted_at IS NULL` |

### Code citations

**Outstanding display** — directly from customer row, not computed on page:

```27:27:app/Views/customers/show.php
    <?= ui('kpi_card', ['label' => 'Outstanding', 'value' => format_money($customer['current_balance']), ...
```

**Revenue / profit** — trip aggregate, all-time, non-cancelled:

```59:67:app/Helpers/OperationsService.php
        $tripStats = Database::fetchOne(
            'SELECT COUNT(*) as total_trips,
                    ...
                    COALESCE(SUM(t.amount), 0) as total_revenue,
                    COALESCE(SUM(t.net_profit), 0) as total_profit
             FROM trips t
             WHERE t.customer_id = ? AND t.deleted_at IS NULL AND t.status != ?',
            [$customerId, 'cancelled']
        );
```

**Payments Received KPI**:

```102:105:app/Helpers/OperationsService.php
        $paymentTotal = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM customer_payments WHERE customer_id = ? AND deleted_at IS NULL',
            [$customerId]
        );
```

---

## Phase 2 — Exact Source of ₹14,300

### Answer (proven from code)

**Customer Profile Outstanding = `customers.current_balance` (Option A + G)**

It is **not** computed on the profile page from invoices, trips, or payments.

### How `current_balance` is populated

```
customers.current_balance
  ← LedgerService::rebuildCustomerBalanceFromLedger($customerId)
  ← called after every LedgerService::addCustomerEntry()
  ← called after PaymentService::syncInvoiceBalance() → recalculateCustomerBalance()
  ← called after PaymentService::rebuildCustomerFinancialState()
  ← called after AccountingCorrectionService corrections
```

**Formula (authoritative in code):**

```
current_balance = MAX(0, SUM(active_debits) − SUM(active_credits))

WHERE active rows in customer_ledger satisfy:
  LedgerService::customerLedgerActiveFilter()
  = (status NOT IN ('deleted','reversed') IF status column exists)
  AND reference_type != 'reversal'
```

Source: `LedgerService::sumCustomerLedgerNet()` and `rebuildCustomerBalanceFromLedger()` in `app/Helpers/LedgerService.php` L100–141.

### What Outstanding is NOT on the profile page

| Option | Used on profile? |
|--------|------------------|
| B. Direct live SUM(ledger) at render time | No — uses cache column |
| C. SUM(invoices.balance_amount) | No — only in invoice tab |
| D. invoice total − payments | No |
| E. OutstandingService at render | No — OutstandingService reads `current_balance` anyway |

`OutstandingService::customerOutstandingTotal($customerId)` L28–36:

```php
SELECT current_balance FROM customers WHERE id = ?
return max(0, current_balance)
```

---

## Phase 3 — End-to-End Data Chain (ANIL PANCHESHWAR)

**Status:** Production database not accessible from audit environment. Run on server:

```bash
php tools/customer-outstanding-audit.php --customer="ANIL PANCHESHWAR" --verbose
```

The tool outputs (read-only):

- All `customer_payments` rows (ID, payment_no, amount, type, status)
- All `customer_ledger` rows (reference_type, debit, credit, status)
- All `invoices`, `trips`, `orders`
- Ledger breakdown by `reference_type`
- Flags for double-billing and cache mismatch

### Expected trace path

```
customers (current_balance, opening_balance)
  → orders (net_amount, amount_received, balance_amount)
  → trips (amount, net_profit, invoice_generated)
  → delivery_challans
  → invoices (total_amount, advance_received, amount_received, balance_amount)
  → customer_payments (CPY-000009, CPY-000006, …)
  → order_payments (advance links)
  → customer_ledger (opening | order | trip | invoice | payment debits/credits)
  → cash_book / bank_book (customer_payment receipts)
  → accounting_corrections (if any edits/reversals)
```

### Visible payments (user report)

| Payment No | Amount |
|------------|--------|
| CPY-000009 | ₹4,900 |
| CPY-000006 | ₹6,000 |
| **Total** | **₹10,900** |

These appear because `getPayments()` includes all non-deleted rows — **no `status = 'active'` filter**.

---

## Phase 4 — Reconciliation Framework

For each customer, the audit tool computes:

| # | Metric | SQL / Method |
|---|--------|--------------|
| 1 | Total invoice revenue | `SUM(invoices.total_amount)` |
| 2 | Active invoice payments | `SchemaCompat::sumInvoiceLinkedPayments()` per invoice |
| 3 | Active advance payments | `payment_type = 'advance'` or order-linked |
| 4 | Ledger debit | `SUM(debit)` with active filter |
| 5 | Ledger credit | `SUM(credit)` with active filter |
| 6 | Opening balance | `customers.opening_balance` + `reference_type = 'opening'` ledger |
| 7–10 | Reversals / corrections | `status IN ('reversed','deleted')`, `reference_type = 'reversal'` |
| 11 | `customers.current_balance` | Profile outstanding |
| 12 | `SUM(invoices.balance_amount)` | Invoice outstanding |
| 13 | `OutstandingService` results | Both invoice and customer totals |

### Comparison matrix

| Screen | Customer outstanding source | Invoice outstanding source |
|--------|----------------------------|---------------------------|
| Customer profile | `customers.current_balance` | Invoice tab: per-row `balance_amount` |
| Dashboard / Operations | `OutstandingService::customerOutstandingTotal()` → `current_balance` | `OutstandingService::invoiceOutstandingTotal()` → `SUM(invoices.balance_amount)` |
| Accounting → Outstanding | — | `AccountingService::outstandingInvoices()` → `invoices.balance_amount` |
| Reports → Outstanding | `OutstandingService::customersWithBalance()` → `current_balance` | Same service, invoice sum |
| Payment form dropdown | `customers.current_balance` | Invoice due from `invoices.balance_amount` |

**Known gap:** `customer_outstanding` (ledger cache) and `invoice_outstanding` (invoice cache) measure different things when billing policy posts at trip/order level or when ledger contains opening balances. `SystemHealthService` flags gaps > ₹1,000.

---

## Phase 5 — Duplication & Staleness Checks

### Confirmed code-level risks

| Risk | Evidence | Impact |
|------|----------|--------|
| **UI compares incompatible KPIs** | Revenue from trips; Outstanding from ledger cache | User sees ₹1,700 "expected" vs ₹14,300 actual |
| **Trip + Invoice ledger debits** | `BillingPolicy` is single setting, but historical rows may exist for both `reference_type='trip'` and `'invoice'` if policy changed | Inflates ledger debits ≈ 2× trip revenue |
| **Payments KPI ignores `status`** | `OperationsService` L102–105: no `status = 'active'` | Reversed payments may still count in KPI |
| **Payments tab ignores `status`** | `CustomerModel::getPayments()` L85–88 | Same |
| **Invoice sync uses active payments** | `SchemaCompat::activePaymentFilter()` | Invoice balance may disagree with visible payment list |
| **Stale `current_balance`** | Cache only rebuilt on ledger events | Mismatch vs `sumCustomerLedgerNet()` if rebuild skipped |
| **Advance double effect** | Invoice posts advance as ledger credit (`InvoiceModel::postLedger`) AND `advance_received` on invoice | Correct by design, but invisible in trip-revenue KPI |
| **Opening balance** | `CustomerModel::createCustomer()` posts opening to ledger | Adds to outstanding, not in trip revenue |

### Double-count formula (hypothesis for ANIL)

If ledger contains:

```
Debits  = Trip billing (₹12,600) + Invoice billing (₹12,600) = ₹25,200
Credits = Payments (₹10,900)
Net     = ₹14,300 = Profile Outstanding ✓
```

**Confirm with:**

```bash
php tools/customer-outstanding-audit.php --customer="ANIL PANCHESHWAR" --verbose
```

Look for flag `BOTH_TRIP_AND_INVOICE_LEDGER_DEBITS` and/or `MATCHES_DOUBLE_TRIP_BILLING_HYPOTHESIS`.

---

## Phase 6 — All Customer Balance Paths

| Location | Function | Source Table | Formula | Used By |
|----------|----------|--------------|---------|---------|
| `customers/show.php` | (view) | `customers` | `current_balance` column | Profile Outstanding badge + KPI |
| `customers/index.php` | (view) | `customers` | `current_balance` | Customer list |
| `customers/ledger.php` | (view) | `customers` | `current_balance` | Ledger header |
| `customers/statement.php` | (view) | `customers` | `current_balance` | Statement footer |
| `OutstandingService` | `customerOutstandingTotal()` | `customers` | `SUM(current_balance)` or single row | Dashboard, Operations, Reports, Accounting KPI |
| `OutstandingService` | `invoiceOutstandingTotal()` | `invoices` | `SUM(balance_amount) WHERE > 0.01` | Dashboard, Accounting, Reports |
| `OutstandingService` | `invoiceBalance()` | `invoices` | `balance_amount` column | Payment form, OrderModel |
| `OutstandingService` | `orderOutstanding()` | `invoices` / `orders` / `trips` | Invoice balance OR delivered − advance | Order billing UI |
| `LedgerService` | `sumCustomerLedgerNet()` | `customer_ledger` | `MAX(0, SUM(debit)−SUM(credit))` active rows | Source of truth for cache rebuild |
| `LedgerService` | `rebuildCustomerBalanceFromLedger()` | `customer_ledger` → `customers` | Writes `current_balance` | After payments, invoices, corrections |
| `LedgerService` | `customerBalance()` | `customers` | Reads `current_balance` | Convenience read |
| `PaymentService` | `syncInvoiceBalance()` | `customer_payments` + `invoices` | `balance = total − (advance + active payments)` | Invoice/order cache |
| `PaymentService` | `syncOrderBalance()` | `orders` / invoices | Advance or delegated to invoice | Order cache |
| `PaymentService` | `recalculateCustomerBalance()` | via LedgerService | Rebuild from ledger | After invoice sync |
| `OperationsService` | `customerProfile()` | `trips`, `customer_payments` | Revenue/profit/payments **separate from outstanding** | Profile KPIs |
| `OperationsService` | `dashboard()` | OutstandingService | Both totals | Operations dashboard |
| `AccountingService` | `periodSummary()` | OutstandingService | Both totals | Accounting dashboard |
| `AccountingService` | `outstandingInvoices()` | `invoices` | `balance_amount > 0.01` | Accounting outstanding report |
| `ReportController` | `customer()` | `customers` + `trips` | `current_balance` + trip sums | Customer report |
| `ReportController` | `outstanding()` | OutstandingService + raw SQL | Both totals | Outstanding report |
| `PaymentController` | create form | `customers` | `current_balance` | Payment customer dropdown |
| `ReconciliationService` | `auditInvoice()` | ledger + payments | Cross-check per invoice | Reconciliation screen |
| `SystemHealthService` | health check | OutstandingService | Compares invoice vs customer totals | Admin health |

**Multiple formulas exist.** There is no single user-facing formula tying Revenue − Payments to Outstanding.

---

## Phase 7 — Cross-Customer Forensic Test

**Requires production DB.** Run:

```bash
php tools/customer-outstanding-audit.php --cross-customer=20
# or all customers with activity:
php tools/customer-outstanding-audit.php --all
```

The tool flags customers where:

- `|trip_revenue − payments_visible − profile_outstanding| > 0.01`
- `profile_outstanding ≈ 2 × trip_revenue − payments` (double billing)
- `current_balance ≠ ledger_net` (stale cache)
- Both trip and invoice ledger debits present

**Local run:** Not executed — `config/config.php` not present in repository.

---

## Phase 8 — Correction / Reversal Audit

### Edit payment flow

`AccountingCorrectionService` → `PaymentService::syncFromCustomerLedgerCorrection()` / `syncFromCashBankCorrection()`:

- Updates `customer_payments.amount` via `updatePaymentAmount()`
- Sets `status = 'reversed'` via `setPaymentRecordStatus()` when ledger row reversed
- Syncs cash/bank receipt amount
- Calls `rebuildCustomerFinancialState()` → `syncInvoiceBalance()` + `rebuildCustomerBalanceFromLedger()`

### Reverse payment flow

`LedgerService::reverseCustomerEntries()`:

- Appends `reference_type = 'reversal'` mirror rows
- Active filter excludes reversal rows from balance
- Original row excluded if `status = 'reversed'` (migration 021)

### Gap: UI still shows reversed payments

Profile payments tab and Payments Received KPI query **`deleted_at IS NULL` only**, not `status = 'active'`. If reversal sets status but not `deleted_at`, **UI overstates payments** while ledger correctly excludes them — widening apparent discrepancy.

---

## Phase 9 — Source of Truth Decision

### Current architecture (as implemented)

| Concept | Intended source of truth | Cache |
|---------|-------------------------|-------|
| Customer outstanding | `customer_ledger` active net | `customers.current_balance` |
| Invoice outstanding | `customer_payments` (active) + advance | `invoices.balance_amount` |
| Order outstanding (pre-invoice) | Advances vs net/delivered | `orders.balance_amount` |

### Problem

Customer profile **displays trip revenue and raw payment sums** next to **ledger-based outstanding** without explanation. Users infer a formula that does not exist.

### Recommended single canonical path (for future fix — NOT implemented)

1. **Authoritative:** `LedgerService::sumCustomerLedgerNet($customerId)` for customer outstanding display
2. **Cache:** `customers.current_balance` — rebuild only, never trust without verification
3. **Profile KPIs:** Either relabel ("Trip Revenue" ≠ "Billed Amount") or add separate "Ledger Billed" / "Invoice Total" KPIs
4. **Payments Received on profile:** Use `SchemaCompat::activePaymentFilter()` consistently
5. **Health job:** Flag customers where `|current_balance − ledger_net| > 0.01` OR both trip+invoice debits exist

---

## Root Cause (audit conclusion)

### Layer 1 — UX / architectural (proven)

Outstanding on the customer profile is **`customers.current_balance`** (ledger-derived cache). Total Revenue and Payments Received are **independent trip/payment aggregates**. **No code path computes Outstanding as Revenue − Payments.**

This alone explains why users see a "discrepancy" even when data is internally consistent.

### Layer 2 — Data integrity (hypothesis — requires production audit tool)

For ANIL PANCHESHWAR, observed numbers satisfy:

```
Profile Outstanding (₹14,300) = 2 × Trip Revenue (₹12,600) − Payments (₹10,900)
```

This strongly suggests **duplicate revenue debits in `customer_ledger`** (trip + invoice billing for the same underlying delivery value), yielding:

```
Ledger debits  ≈ ₹25,200
Ledger credits ≈ ₹10,900
Net outstanding = ₹14,300
```

**Alternative contributors to confirm/ exclude via audit tool:**

- Non-zero opening balance
- Stale `current_balance` ≠ ledger net
- Reversed payments still visible in UI KPI
- GST/tax causing invoice total ≠ trip sum (less likely to produce exact 2× relationship)

---

## Affected Data

| Category | Status |
|----------|--------|
| ANIL PANCHESHWAR | Requires `--customer="ANIL PANCHESHWAR" --verbose` on production |
| Other customers | Run `--cross-customer=20` or `--all` |
| Production corruption | **Likely** if double ledger debits confirmed; **not proven** in this read-only code audit |

---

## Recommended Fix Plan (DO NOT IMPLEMENT YET)

1. **Run forensic tool on production** and attach output to this document
2. **Confirm** ledger `reference_type` breakdown for ANIL and flagged customers
3. If double billing confirmed: **AccountingRebuildService** per customer after deduplicating incorrect ledger rows (correction workflow — separate approved phase)
4. **UI fix:** Relabel KPIs; add tooltip "Outstanding = ledger balance, not trip revenue minus payments"
5. **Align payment queries:** Add `activePaymentFilter()` to profile KPI and payments tab
6. **Scheduled audit:** Run `customer-outstanding-audit.php` after migrations/corrections
7. **Optional:** Display `ledger_net` alongside cache with warning if mismatch

### Files/functions likely needing change (future phase)

| File | Function | Change |
|------|----------|--------|
| `app/Views/customers/show.php` | — | KPI labels / help text |
| `app/Helpers/OperationsService.php` | `customerProfile()` | Active payment filter; optional ledger metrics |
| `app/Models/CustomerModel.php` | `getPayments()` | Filter `status = 'active'` |
| `app/Helpers/LedgerService.php` | — | Detection helper for dual trip+invoice debits |
| `tools/customer-outstanding-audit.php` | — | Already created (read-only) |

### Database rows needing repair (if hypothesis confirmed)

- Duplicate `customer_ledger` rows: `reference_type IN ('trip','invoice')` for same economic event
- Possibly stale `customers.current_balance` after repair
- Possibly stale `invoices.balance_amount` if payments/ledger out of sync

---

## Production Safety Notes

- **This audit made no database writes**
- Run audit tool during low-traffic window (SELECT-heavy)
- Do **not** run `data-migration-audit.php --apply` or `rebuildCustomerFinancialState()` until forensic output is reviewed
- Export audit JSON before any repair:  
  `php tools/customer-outstanding-audit.php --all --json > outstanding-audit-backup.json`
- Billing policy setting affects interpretation — tool reports active policy

---

## Appendix — Quick Reference Commands

```bash
# Single customer deep dive
php tools/customer-outstanding-audit.php --customer="ANIL PANCHESHWAR" --verbose

# Cross-customer scan
php tools/customer-outstanding-audit.php --cross-customer=20

# Full JSON export
php tools/customer-outstanding-audit.php --all --json > audit.json

# Existing related tools (also read-only unless --apply)
php tools/data-migration-audit.php
php tools/p0-regression.php
```

---

## Audit Sign-off Checklist

- [x] Traced customer profile code path (controller → service → SQL)
- [x] Identified exact Outstanding source (`customers.current_balance`)
- [x] Documented Revenue / Payments / Profit sources (different queries)
- [x] Mapped all balance calculation paths in codebase
- [x] Documented correction/reversal chain
- [x] Created read-only audit tool
- [ ] Production DB verification for ANIL PANCHESHWAR — **pending server run**
- [ ] Cross-customer count of affected rows — **pending server run**
- [ ] Fix implementation — **explicitly out of scope**
