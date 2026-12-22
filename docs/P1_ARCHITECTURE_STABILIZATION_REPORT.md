# P1 Architecture Stabilization Report

**Project:** Bagde ERP v1.1 RC  
**Date:** July 29, 2026  
**Scope:** Business logic consolidation — no UI redesign

---

## 1. Architecture Changes

| Change | Description |
|--------|-------------|
| **TripLabourService** | New gateway — `trip_labours` is sole labour source; `trips.labour_cost` always derived |
| **OutstandingService** | New gateway — all outstanding KPIs and reports use one calculation |
| **PaymentService** | Sole advance payment gateway; wrapped in DB transactions |
| **FinancialLockService** | Extended with trip/invoice entity locks |
| **SystemHealthService** | Financial integrity checks with repair suggestions |

---

## 2. Files Modified

| File | Change |
|------|--------|
| `app/Helpers/TripLabourService.php` | **NEW** — labour sync, settlement, health checks |
| `app/Helpers/OutstandingService.php` | **NEW** — centralized outstanding |
| `app/Models/TripModel.php` | Labour sync, paid row preservation, financial lock on full edit |
| `app/Helpers/TripLabourPaymentService.php` | Removed manual labour_cost param; merge paid rows |
| `app/Models/OrderModel.php` | Advance via PaymentService only; outstanding via OutstandingService |
| `app/Helpers/PaymentService.php` | DB transactions; OutstandingService for balance check |
| `app/Helpers/FinancialLockService.php` | Trip/invoice lock assertions |
| `app/Helpers/AccountingService.php` | Delegate outstanding to OutstandingService |
| `app/Helpers/OperationsService.php` | Delegate outstanding to OutstandingService |
| `app/Controllers/ReportController.php` | Delegate outstanding to OutstandingService |
| `app/Controllers/LabourController.php` | Settlement tracking on weekly pay |
| `app/Controllers/TripController.php` | Labour save signature; completed trip lock |
| `app/Controllers/InvoiceController.php` | Block edit on paid/locked invoices |
| `app/Helpers/SystemHealthService.php` | Migration 021/022, labour mismatch, reconciliation |
| `app/Views/settings/health.php` | Financial integrity section |
| `database/migrations/022_trip_labour_settlement.sql` | **NEW** |
| `tools/p1-architecture-stabilization-regression.php` | **NEW** |

---

## 3. Database Changes

**Migration 022** — `trip_labours`:
- `labour_payment_id INT UNSIGNED NULL` — links row to weekly `labour_payments`
- `paid_at DATETIME NULL` — settlement timestamp

**Required migrations:** 021 (payment status), 022 (labour settlement)

---

## 4. Business Logic Changes

### FIX 1 — Labour source of truth
- `labour_cost = SUM(trip_labours.amount)` on every create/update
- Form POST `labour_cost` ignored for calculation

### FIX 2 — Settlement tracking
- Weekly payment marks unsettled `trip_labours` rows
- Future weekly payments exclude `labour_payment_id IS NOT NULL` rows
- Cannot reverse per-trip labour if weekly settled

### FIX 3 — Unified advance
- `OrderModel::recordOrderAdvance()` → thin wrapper to `PaymentService::recordAdvance()`
- Order create uses PaymentService directly

### FIX 4 — Centralized outstanding
- `OutstandingService::invoiceOutstandingTotal()`
- `OutstandingService::customerOutstandingTotal()`
- `OutstandingService::orderOutstanding()`

### FIX 5 — Financial lock
- Completed trips: full edit blocked (use Labour Payment / Accounting Correction)
- Paid invoices: edit blocked

### FIX 6 — Trip → accounting sync
- Every trip update: reverse → recalc labour → recalc expense/profit → reapply ledger → order progress

### FIX 9 — DB transactions
- `PaymentService::recordAdvance` and `recordInvoicePayment` wrapped in transactions

---

## 5. Workflow Diagrams

### Labour cost sync (create/update trip)
```
trip_labours rows saved
    ↓
TripLabourService::sumLabourCost()
    ↓
trips.labour_cost = SUM
    ↓
calculateAmounts → total_expense, net_profit
    ↓
LedgerService::applyTripFinancials
    ↓
OrderModel::recalculateProgress
```

### Weekly labour payment (with settlement)
```
computeLabourPayment (unsettled trip_labours only)
    ↓
INSERT labour_payments
    ↓
Labour ledger credit + cash/bank
    ↓
TripLabourService::markRowsPaid(trip_labours.id)
```

### Advance payment (unified)
```
Order create OR PaymentController
    ↓
PaymentService::recordAdvance (ONLY gateway)
    ↓
customer_payments + order_payments
    ↓
Ledger (if !billOnInvoice) + cash/bank
    ↓
syncOrderBalance → customer balance rebuild
```

---

## 6. Source of Truth Matrix (Updated)

| Entity | Source | Cache |
|--------|--------|-------|
| Trip labour cost | `SUM(trip_labours.amount)` | `trips.labour_cost` |
| Labour settlement | `trip_labours.labour_payment_id` | — |
| Invoice outstanding | `PaymentService::syncInvoiceBalance` | `invoices.balance_amount` |
| Customer outstanding | `customer_ledger` active rows | `customers.current_balance` |
| Advance payment | `PaymentService::recordAdvance` | `customer_payments` |
| Dashboard outstanding | `OutstandingService` | — |

---

## 7. Regression Tests

```bash
php tools/p1-architecture-stabilization-regression.php
php tools/p0-correction-regression.php
php tools/bug-001-labour-payment-regression.php
```

---

## 8. Production UAT Checklist

- [ ] Apply migrations 021 and 022 via Settings → Migrations
- [ ] Create trip with labour grid → verify `labour_cost` = sum of grid amounts
- [ ] Edit trip labour → profit and labour ledger match
- [ ] Weekly labour payment → verify trip_labours marked paid
- [ ] Second weekly payment same week → excluded amounts
- [ ] Create order with advance → verify cash book + order balance
- [ ] Compare Dashboard vs Reports vs Customer profile outstanding (must match)
- [ ] Attempt edit paid invoice → blocked
- [ ] Attempt full edit completed trip → blocked; labour payment path works
- [ ] System Health → no high/critical financial checks

---

## 9. Performance Impact

**Low.** Changes add:
- One SUM query on trip save (labour rows)
- Settlement UPDATE on weekly pay (batch by IDs)
- OutstandingService replaces identical SQL — no additional queries

---

## 10. Backward Compatibility

| Area | Compatibility |
|------|---------------|
| UI / routes | Unchanged |
| `OrderModel::recordOrderAdvance()` | Deprecated wrapper — still callable |
| Pre-022 databases | Settlement columns optional; `unpaidSqlCondition` returns `1=1` until migrated |
| Existing trip_labours | Unpaid until next weekly payment marks them |
| labour_cost mismatches | Health check flags; re-save trip recalculates |

**Action required:** Run migrations 021 + 022 on production before relying on settlement and payment status filters.
