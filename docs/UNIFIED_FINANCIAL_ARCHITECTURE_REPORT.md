# Unified Financial Architecture Report

**Product:** Bagde ERP v1.1 RC  
**Date:** 2026-08-19  
**Scope:** Code-level audit and production-safe synchronization of financial modules.

---

## 1. Existing architecture

Financial writes already clustered around a few gateways:

| Concern | Canonical class |
|---------|-----------------|
| Customer payments / advances | `PaymentService` |
| Customer outstanding | `OutstandingService` |
| Ledger append + trip posting | `LedgerService` |
| Cash/bank closing | `BalanceService` |
| Customer payment reverse/edit | `AccountingCorrectionService` |
| Post-correction rebuild | `AccountingRebuildService` |
| Trip labour | `TripLabourService` |
| Payment status SQL | `SchemaCompat::activePaymentFilter` |

Customer payment correction (P0) was already unified. Diesel, expense, driver, weekly labour, and stock were **not**: cash/bank reverse left the source document active.

---

## 2. Problems found (verified in code)

| ID | Problem | Evidence |
|----|---------|----------|
| A | Diesel purchases posted cash/bank but did not update trip P&L | `DieselController::store` vs `TripModel::calculateAmounts` |
| A | Trip diesel + purchase diesel could double-count on vehicle costing | `FleetService::vehicleCosting` added both |
| B | `expenses.trip_id` never updated `trips.total_expense` / `net_profit` | `ExpenseController::store`; expense form had no trip field |
| B | Company net profit subtracted **all** expenses **and** used trip net_profit | `AccountingService::periodSummary` |
| C | Driver payment reverse only reversed cash/bank | ACS `reverseSingleLedgerEntry` |
| D | Weekly labour reverse did not unset `trip_labours.paid_at` | `TripLabourService` had `markRowsPaid` only |
| E | Diesel/expense/stock reverse left source rows active | No cascade |
| F | Customer unified reverse preserved (must not regress) | `reversePaymentTransaction` |
| G | Payment list / invoice payment fetch ignored `status=reversed` | `PaymentController::index`, `SchemaCompat::fetchInvoicePayments` |
| J | `addCashEntry` duplicate lookup could match reversed rows | no status filter |
| K | `trips.labour_cost` already derived; diesel/expense were not | `TripLabourService` vs form diesel |
| L | Trip cancel did not unlink diesel/expense | `TripModel::cancelTrip` |
| N/O | Customer Repair vs Payment Integrity are **different tools**; Repair 500 was eager scan + missing `advance_received` (fixed earlier) | `CustomerAccountingRepairController` |

---

## 3. Root causes

1. Trip P&L was form-cached (`diesel_amount`, `other_expense`) with no rebuild from linked documents.  
2. ACS treated only **customer_payments** as a multi-table transaction.  
3. Weekly labour settlement (`022`) had a pay path and no unpay path.  
4. Company profit mixed trip-included costs with the full `expenses` table.

---

## 4. Source-of-truth matrix

| Metric | Authoritative source | Cache |
|--------|----------------------|--------|
| Customer outstanding | `customer_ledger` (active + reversal mirrors) | `customers.current_balance` |
| Invoice received | Active `customer_payments` | `invoices.amount_received` |
| Invoice outstanding | Invoice total − active received | `invoices.balance_amount` |
| Customer payment | `customer_payments` | — |
| Cash/bank balance | Active `cash_book` / `bank_book` | row `balance` rebuilt |
| Trip labour | `trip_labours.amount` | `trips.labour_cost` |
| Labour settlement | `trip_labours.labour_payment_id` | — |
| Trip diesel | If linked `diesel_purchases` exist → SUM(purchases); else manual `trips.diesel_amount` | `trips.diesel_amount` |
| Trip-linked expense | `expenses` where `trip_id` set | included in `trips.total_expense` via `linked_expense` (does **not** overwrite `other_expense`) |
| Company overhead expense | `expenses` with `trip_id` NULL | subtracted from company P&L |
| Driver balance | `driver_ledger` (incl. reversal mirrors) | `drivers.current_balance` |
| Labour balance | `labour_ledger` | `labours.current_balance` |

**Diesel rule (no double-count):** Linked purchases **replace** manual trip diesel in P&L. Vehicle costing uses trip diesel cache + **unlinked** purchases (`trip_id` IS NULL) only.

**Expense rule (no double-count):** Trip-linked expenses enter trip `total_expense`. Company `net_profit` subtracts only unlinked expenses.

---

## 5. Transaction lifecycle

CREATE → source row → `LedgerService` cash/bank (and party ledger if applicable) → derived caches (`TripProfitService`, `PaymentService::rebuildCustomerFinancialState`) → dashboard/reports via SchemaCompat / OutstandingService / BalanceService.

---

## 6–8. Correction / reversal / cash-bank lifecycle

Admin Corrections remain the gateway:

1. Customer payment → `reversePaymentTransaction` / `editPaymentTransaction` (unchanged).  
2. Diesel, expense, stock, driver payment/advance, labour payment/advance → `reverseLinkedBusinessTransaction`:
   - reverse **all** active sibling cash **and** bank rows
   - reverse related driver/labour/stock ledger via `LedgerService::reverse*Entries`
   - soft-close source (`deleted_at`; labour `is_paid=0` + `unmarkRowsPaid`)
   - rebuild party + trip P&L + cash/bank running balances
   - write `accounting_corrections`
3. Second reverse throws `Transaction already reversed.`  
4. Domain expense delete now calls the same unified reverse.

---

## 9. Labour lifecycle

Accrual: `trip_labours` → labour ledger on trip save.  
Weekly pay: `labour_payments` + cash/bank + `markRowsPaid`.  
Reverse (ACS): cash/bank + labour ledger mirror + unpay `trip_labours` + `is_paid=0` + `deleted_at`. Same week can be paid again.

---

## 10. Driver lifecycle

Create: `driver_payments` / `driver_advances` + driver ledger + cash/bank.  
Reverse: unified cascade + `rebuildDriverBalanceFromLedger`.  
2-minute duplicate POST guard on driver payment.

---

## 11. Diesel lifecycle

Purchase → cash/bank `reference_type=diesel` → if `trip_id`, `TripProfitService::rebuild`.  
Reverse → source `deleted_at` + books reversed + trip P&L rebuilt.  
Trip cancel **unlinks** `trip_id` (fuel still purchased; cash not auto-reversed).

---

## 12. Expense lifecycle

Same as diesel for trip link. Unlinked expenses are company overhead only. Form now exposes `trip_id` and cPanel `url` hidden field.

---

## 13. Reconciliation architecture

`ReconciliationService::run()` now includes `operationalIntegrity()` (labour cost, diesel, expense, settlement orphans).  
CLI: `tools/full-financial-reconciliation.php` (read-only).  
Health: extra codes `diesel_trip_mismatch`, `expense_trip_mismatch`, `labour_settlement_mismatch`, `diesel_without_cash_bank`. Health never auto-repairs.

---

## 14. Database changes

**No new migration.** Reused `deleted_at`, `trip_labours.labour_payment_id` / `paid_at`, and existing ledger `status` columns.

---

## 15. New / extended services

| Class | Why |
|-------|-----|
| `TripProfitService` | One trip P&L rebuild; diesel/expense canonical overlay |
| `FinancialTransactionService` | Resolve/mark/sync non-customer cash-bank documents |

Not a second payment or outstanding engine.

---

## 16. Customer Repair vs Payment Integrity

| Route | Status | Purpose |
|-------|--------|---------|
| `accounting/customer-repair` | **Kept** (legacy+current) | Duplicate order+invoice debits, customer balance rebuild |
| `accounting/payment-integrity` | **Canonical for payment linkage** | Payment ↔ ledger ↔ cash/bank after partial reversal |

They are not duplicates. Repair page must load without 500 (no auto full-scan). Do not redirect Repair → Integrity.

---

## 17. Regression results

Run on deploy:

```
php tools/p3-unified-financial-architecture-regression.php
php tools/p0-customer-repair-route-regression.php
php tools/p0-payment-integrity-ui-regression.php
php tools/p0-unified-payment-correction-regression.php
php tools/p0-deep-accounting-workflow-regression.php
php tools/p0-customer-accounting-regression.php
php tools/p1-architecture-stabilization-regression.php
php tools/p2-cleanup-regression.php
```

(Filled after local run.)

---

## 18. Remaining known limitations

1. **Manual trip diesel with no purchase** is still allowed (operational estimate; no cash).  
2. **Historical** cash reversed via old ACS (books only) may still have active diesel/expense rows until an admin reverses again or runs a targeted correction.  
3. **Trip cancel after weekly labour pay** does not auto-unpay that week (cash settlement remains valid for work performed).  
4. **Labour/driver ledgers** have no `status` column; reverse uses append-only mirrors.  
5. **Day-book UI** may still list reversed originals plus mirrors unless those screens are later filtered (balances use `BalanceService` / active filter).  
6. **Stock purchase reverse** restores qty via stock ledger reverse; no separate stock UI reverse button.  
7. CLI repair rebuilds **caches only** — it does not invent reversal documents.

---

## Production deployment

1. Deploy PHP files listed in the final chat report (no SQL migration).  
2. Confirm `storage/logs` writable.  
3. UAT: customer-repair GET, payment-integrity GET, diesel with trip_id, expense with trip_id, ACS reverse of diesel/driver/labour.  
4. Dry-run: `php tools/full-financial-reconciliation.php`  
5. Optional cache rebuild: `php tools/full-financial-repair.php --dry-run` then `--apply --confirm=YES`
