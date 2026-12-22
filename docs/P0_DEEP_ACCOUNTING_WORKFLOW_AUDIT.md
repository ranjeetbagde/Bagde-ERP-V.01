# P0 Deep Accounting Workflow Audit

**Project:** Bagde ERP v1.1 RC  
**Production:** https://erp.bagdeenterprises.in  
**Audit date:** 2026-07-29  
**Mode:** Read-first forensic audit + minimal proven fix  

---

## Executive Summary

Production scenario: ₹4,000 advance on new order → dashboard showed ₹8,000 → admin reversed one duplicate via Accounting Correction → dashboard **still showed ₹8,000**.

**Root cause (proven):** Two independent issues:

| # | Issue | Evidence | Effect |
|---|-------|----------|--------|
| **RC-1** | Dashboard KPI queries did **not** filter `customer_payments.status = 'active'` | `SchemaCompat::sumPaymentsByTypeForRange()` only used `deleted_at IS NULL` | Reversed payments still counted → ₹8,000 after reversing one of two |
| **RC-2** | Duplicate advance rows possible (double-submit or dual UI path) | Two active UI entry points converge on same gateway; no order-level idempotency before fix | Two ₹4,000 `customer_payments` rows for one order |

**Not the cause:** JOIN multiplication in dashboard KPIs (queries are single-table SUM).  
**Not the cause:** Two different INSERT gateways (P1 unified all advances through `PaymentService::recordAdvanceInternal`).

---

## 1. Accounting Architecture

```
Customer Create → CustomerModel::create (opening balance ledger optional)
Order Create    → OrderModel::createOrder
                    ├─ orders INSERT
                    ├─ customer_ledger debit (if billOnOrder)
                    └─ PaymentService::recordAdvance (if advance > 0)
Payment Form    → PaymentController::store → PaymentService::recordAdvance | recordInvoicePayment
Invoice Create  → InvoiceModel::createFromOrder → postLedger (debit + advance adjustment)
Invoice Payment → InvoiceController → PaymentService::recordInvoicePayment
Correction      → AccountingCorrectionController → AccountingCorrectionService::reverseEntry
Rebuild         → AccountingRebuildService → PaymentService::rebuildCustomerFinancialState
Dashboard       → OperationsService::dashboard → SchemaCompat / BalanceService / OutstandingService
```

---

## 2. Advance Payment Flow

### Canonical gateway (sole INSERT path)

**File:** `app/Helpers/PaymentService.php` → `recordAdvanceInternal()`

| Step | Table | Action |
|------|-------|--------|
| 1 | `customer_payments` | INSERT `payment_type='advance'` |
| 2 | `customer_ledger` | INSERT credit (if `!BillingPolicy::billOnInvoice()`) |
| 3 | `cash_book` or `bank_book` | INSERT via `LedgerService::postPaymentReceipt()` |
| 4 | `order_payments` | INSERT link to order |
| 5 | `orders` | UPDATE via `syncOrderBalance()` |

### UI entry points

| UI Action | Route | Function | Duplicate Risk |
|-----------|-------|----------|----------------|
| New Order + advance | `POST orders/store` | `OrderModel::createOrder` → `recordAdvance` | Medium (double-submit) |
| Receive Payment (Advance) | `POST payments/store` | `PaymentController::store` → `recordAdvance` | Medium (same order twice) |

Both paths use the **same gateway** — not two different posting implementations.

### Advance posting matrix

| UI Action | Function A | Function B | Duplicate Risk |
|-----------|------------|------------|----------------|
| Order create with advance | `OrderModel::createOrder` | — | Low (single call) |
| Order create + payments form | `createOrder` → `recordAdvance` | `PaymentController::store` → `recordAdvance` | **High** (operational) |
| Double-click order submit | Two `createOrder` calls | — | Medium (two orders) |
| Double-click within 2 min same order | Two `recordAdvance` | — | **Blocked** (idempotency guard added) |

---

## 3. Database Row Trace (one ₹4,000 advance)

Expected rows for one successful advance (cash mode, `billOnInvoice` policy):

| Table | Rows | Key fields |
|-------|------|------------|
| `customer_payments` | 1 | `payment_type=advance`, `amount=4000`, `status=active` |
| `order_payments` | 1 | `order_id`, `customer_payment_id`, `amount=4000` |
| `customer_ledger` | 0–1 | Credit if `billOnOrder`; deferred if `billOnInvoice` |
| `cash_book` | 1 | `reference_type=customer_payment`, debit side receipt |
| `orders` | UPDATE | `amount_received`, `balance_amount` synced |

Duplicate scenario (₹8,000 dashboard):

| Table | Rows | Notes |
|-------|------|-------|
| `customer_payments` | **2** | Two payment_no values, same order/date/amount |
| `order_payments` | **2** | One per payment |
| `cash_book` | **2** | One per payment |
| After reverse one | 1 active + 1 reversed | Dashboard **was** still summing both |

---

## 4. Correction / Reversal Flow

```
Admin → Accounting Corrections → reverseEntry(type, id, reason)
  ├─ Insert reversal mirror (reference_type='reversal')
  ├─ Set original status='reversed'
  ├─ Log accounting_corrections
  └─ AccountingRebuildService::rebuildFromCorrectionEntry
       ├─ PaymentService::syncFromCustomerLedgerCorrection → customer_payments.status='reversed'
       ├─ PaymentService::rebuildCustomerFinancialState (invoice/order/customer balance)
       └─ Cash/bank rebuild ONLY if cash/bank ledger corrected
```

**Gap:** Reversing customer ledger payment does **not** auto-reverse linked cash/bank row. Admin must reverse all three books separately for full consistency.

**Dashboard gap (fixed):** KPI queries ignored `customer_payments.status` even after correction sync set `status='reversed'`.

---

## 5. Dashboard KPI Forensics

| KPI (UI) | Key | Source | Filters | Reversed excluded? |
|----------|-----|--------|---------|------------------|
| Advance Received (Today) | `today_advance_received` | `SchemaCompat::sumPaymentsByTypeForDate('advance')` | `deleted_at IS NULL`, `payment_type`, `payment_date` | **Yes (after fix)** |
| Invoice Payments (Today) | `today_invoice_payments` | `SchemaCompat::sumPaymentsByTypeForDate('invoice')` | Same | **Yes (after fix)** |
| Payments Received (AJAX) | `payments_received` | `SchemaCompat::sumActivePaymentsForDate()` | `deleted_at IS NULL`, `payment_date` | **Yes (after fix)** |
| Cash | `cash_balance` | `BalanceService::cashBalance()` | Latest row, `status NOT IN ('deleted','reversed')` | Yes |
| Bank | `bank_balance` | `BalanceService::bankBalance()` | Same | Yes |
| Customer Balance | `customer_balance` | `customers.current_balance` cache | Rebuilt from ledger active filter | Yes |
| Invoice Outstanding | `invoice_outstanding` | `invoices.balance_amount` | Uses `activePaymentFilter` in sync | Yes |

**Formula (Advance Received Today, after fix):**

```sql
SELECT COALESCE(SUM(amount), 0)
FROM customer_payments
WHERE deleted_at IS NULL
  AND payment_type = 'advance'
  AND payment_date = TODAY
  AND status = 'active'   -- via SchemaCompat::activePaymentFilter()
```

---

## 6. JOIN Multiplication Audit

Dashboard payment KPIs use **single-table SUM** — no JOIN multiplication risk.

Potential JOIN risk exists in list views (payments index with customer join) but not in aggregation KPIs.

---

## 7. Source of Truth Matrix

| Metric | Source of Truth | Cache | Derived | Risk |
|--------|-----------------|-------|---------|------|
| Advance Received (period) | `customer_payments` (active) | — | Dashboard SUM | Was counting reversed |
| Order advance total | `customer_payments` (active, order-linked) | — | `SchemaCompat::sumOrderAdvanceTotal` | Low |
| Customer Outstanding | `customer_ledger` net | `customers.current_balance` | Rebuild | Medium if ledger wrong |
| Invoice Outstanding | Invoice total − active payments − advance | `invoices.balance_amount` | `PaymentService::syncInvoiceBalance` | Medium |
| Cash Balance | `cash_book` running balance | — | Latest active row | Low |
| Bank Balance | `bank_book` running balance | — | Latest active row | Low |
| Trip Profit | `trips.net_profit` | — | Per trip | Independent |

---

## 8. Reconciliation Equations

**Order Advance:**
```
SUM(active customer_payments WHERE order_id=X AND payment_type=advance)
= orders.amount_received (after syncOrderBalance)
```

**Customer Balance:**
```
Opening + receivable debits − payment credits ± corrections (active ledger rows)
= customers.current_balance
```

**Cash:**
```
Opening + active receipts − active payments ± reversal mirrors
= latest cash_book.balance (active rows)
```

**After full reversal of ₹4,000 advance:**
- Net active payment contribution = **₹0**
- Dashboard Advance Received must = **₹0** for that transaction

---

## 9. INSERT Location Classification

| Table | Location | Classification |
|-------|----------|----------------|
| `customer_payments` | `PaymentService.php:117` (advance), `:214` (invoice) | **CANONICAL** |
| `order_payments` | `PaymentService.php:152` | **CANONICAL** |
| `customer_ledger` | `LedgerService::addCustomerEntry` | **CANONICAL** |
| `cash_book` | `LedgerService::addCashEntry` | **CANONICAL** |
| `bank_book` | `LedgerService::addBankEntry` | **CANONICAL** |

No legacy bypass INSERTs found in application code.

---

## 10. Root Cause of ₹8,000 Issue

**Timeline reconstruction:**

1. Two ₹4,000 advance payments created (double-submit or order create + payments form)
2. Dashboard summed both: ₹8,000 ✓ (correct for two active rows)
3. Admin reversed **one** via Accounting Correction
4. `customer_payments.status` set to `reversed` on one row
5. Dashboard KPI **still summed both** because query lacked `status = 'active'` filter
6. Result: **₹8,000 displayed when net active advance = ₹4,000**

---

## 11. Fix Applied (minimal, proven)

| File | Change |
|------|--------|
| `SchemaCompat.php` | `sumPaymentsByTypeForRange` uses `activePaymentFilter`; added `sumActivePaymentsForDate/Range` |
| `OperationsService.php` | `todayPaymentsReceived` uses active sum |
| `DashboardController.php` | AJAX stats uses active sum |
| `ReportController.php` | All `payments_received` sums use active filter |
| `PaymentController.php` | Payment list total uses active sum |
| `PaymentService.php` | `assertNoRecentDuplicateAdvance` (2-minute idempotency) |
| `ReconciliationService.php` | `findDuplicateOrderAdvances`, `findReversedPaymentsInflatingKpis` |
| `SystemHealthService.php` | Financial integrity checks for duplicate advances |

**Not changed:** LedgerService formulas, PaymentService accounting logic, correction workflow.

---

## 12. Production Repair Instructions

1. **Deploy code fix** (dashboard active filter + idempotency)
2. **Run read-only audit:**
   ```bash
   php tools/advance-accounting-forensic-audit.php --date=TODAY
   ```
3. **Review duplicate order advances** — reverse extras via Accounting Corrections (all three books: customer ledger, cash/bank)
4. **Verify dashboard** — Advance Received should match active payments only
5. **Do NOT hard-delete** financial rows

No database migration required if migration 021 (`customer_payments.status`) already applied.

---

## 13. Regression

```bash
php tools/p0-deep-accounting-workflow-regression.php
php tools/p0-customer-accounting-regression.php
php tools/p1-architecture-stabilization-regression.php
php tools/p2-cleanup-regression.php
```

---

## 14. Tools

| Tool | Purpose |
|------|---------|
| `tools/advance-accounting-forensic-audit.php` | Read-only end-to-end advance trace |
| `tools/p0-deep-accounting-workflow-regression.php` | Static regression (23 checks) |
| `tools/customer-accounting-repair.php` | Existing customer ledger repair (separate concern) |

---

## 15. Remaining Risks

1. **Partial correction** — reversing only customer ledger without cash/bank leaves books inconsistent
2. **Legacy invoice `advance_received`** — manual field bypasses `customer_payments`
3. **Operational duplicate** — user can still record advance via payments form after order create (different days/amounts allowed; same-day duplicate blocked within 2 min only)

---

*Audit complete. Fix targets proven synchronization gap between correction status and dashboard KPI consumers.*
