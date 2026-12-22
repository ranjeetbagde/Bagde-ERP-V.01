# P0 — Accounting Correction Balance Integrity

## Root Cause Report

### Primary bug: reversal double-counting in customer ledger

When a payment ledger entry was **reversed** via Accounting Correction:

1. Original payment row was marked `status = reversed` (correctly **excluded** from balance sum)
2. A **reversal mirror row** was inserted with `reference_type = reversal` and debit = original credit (correctly undoing the payment)
3. Balance rebuild **included** the reversal row → net debit counted **twice**

**Example:** Invoice ₹2,000 + payment reversed  
- Active rows: invoice debit ₹2,000 + reversal debit ₹2,000  
- **Wrong balance:** ₹4,000 (or inconsistent outstanding ₹2,001)  
- **Correct balance:** ₹2,000 outstanding (invoice only)

### Secondary bug: ledger vs customer_payments desync

Accounting Correction edited `customer_ledger` directly (e.g. credit ₹2,000 → ₹1) but **`customer_payments.amount` was not updated**.

- `syncInvoiceBalance()` summed payments table → still ₹2,000 received  
- Ledger rebuild → ₹1,999 net  
- **Dashboard, invoice, and customer profile showed different numbers**

### Tertiary bug: incremental partial rebuild

`recalculateAfterCorrection()` only rebuilt customer cache and called `syncInvoiceBalance` for linked IDs — it did **not** sync payment records from ledger corrections, and cash/bank rebuild ignored reversed/reversal rows.

---

## Business Logic Changes

### New rule: full rebuild, never delta

After every correction (edit / reverse / delete):

1. **Sync linked business records** (ledger ↔ payment ↔ cash/bank)
2. **Rebuild customer financial state** from source tables:
   - Invoice `amount_received` = SUM(**active** invoice payments) + advance
   - Invoice `balance_amount` = total − received
   - Customer `current_balance` = SUM(active ledger debit − credit), excluding reversal mirror rows
   - Orders synced from invoice or advance totals
3. **Rebuild cash/bank running balances** (active rows only, no reversal mirrors)

### Payment edit via correction

When customer ledger payment entry is edited:
- `customer_payments.amount` updated to match ledger credit
- Linked cash/bank receipt updated
- Full customer rebuild runs

### Payment reverse via correction

When customer ledger payment entry is reversed:
- `customer_payments.status = reversed` (excluded from invoice sums)
- Reversal mirror row excluded from ledger sum
- Full customer rebuild runs

---

## Files Modified

| File | Change |
|------|--------|
| `app/Helpers/AccountingRebuildService.php` | **New** — orchestrates full rebuild after corrections |
| `app/Helpers/LedgerService.php` | `customerLedgerActiveFilter()`, `cashBankActiveFilter()` — exclude reversal rows |
| `app/Helpers/PaymentService.php` | `rebuildCustomerFinancialState()`, ledger/cash sync helpers |
| `app/Helpers/AccountingCorrectionService.php` | Delegate to rebuild service; fix cash/bank rebuild filters |
| `app/Helpers/SchemaCompat.php` | `activePaymentFilter()`, `hasPaymentStatusColumn()` |
| `database/migrations/021_accounting_payment_status.sql` | **New** — `customer_payments.status` |
| `database/schema.sql` | Document `status` column |
| `tools/p0-correction-regression.php` | **New** — regression checks |

**Not modified:** Correction logging (`accounting_corrections`) — audit trail unchanged.

---

## Database Changes

Migration **021_accounting_payment_status.sql**:

```sql
ALTER TABLE customer_payments
  ADD COLUMN status ENUM('active','reversed','corrected') NOT NULL DEFAULT 'active';
```

Run via Migration Manager or:

```bash
php -r "require 'config/config.php'; /* migration runner */"
```

---

## Regression Results

Run on production server:

```bash
php tools/p0-correction-regression.php
```

| Scenario | Expected | Fix |
|----------|----------|-----|
| S1: Pay ₹2,000 on ₹2,000 invoice | Outstanding ₹0 | ✓ unchanged |
| S2: Edit payment ₹2,000 → ₹1 | Received ₹1, outstanding ₹1,999 | ✓ payment synced + rebuild |
| S3: Edit back ₹1 → ₹2,000 | Outstanding ₹0 | ✓ via correction edit + sync |
| S4: Reverse payment | Received ₹0, outstanding ₹2,000 | ✓ reversal rows excluded |
| S5–S6: Partial payments | Correct running balance | ✓ SUM active payments |
| S7–S8: Cross-page consistency | Dashboard = profile = reports | ✓ full rebuild |

---

## Production UAT Checklist

1. [ ] Run migration **021** on production
2. [ ] Create invoice ₹2,000, receive ₹2,000 → verify outstanding ₹0 everywhere
3. [ ] Accounting → Corrections → edit payment ledger credit to ₹1  
   - Invoice received ₹1, outstanding ₹1,999  
   - Customer profile outstanding ₹1,999  
   - Dashboard matches
4. [ ] Edit same entry back to ₹2,000 → outstanding ₹0 restored
5. [ ] Reverse payment entry → outstanding ₹2,000, payment status reversed
6. [ ] Correction Report still logs all actions (unchanged)
7. [ ] Run `php tools/p0-correction-regression.php` → all PASS
8. [ ] Run `php tools/p0-regression.php` → all PASS

---

## Architecture

```
Correction (edit/reverse/delete)
        ↓
AccountingRebuildService
        ↓
┌───────────────────────────────────────┐
│ Sync: ledger ↔ customer_payments      │
│       ↔ cash_book / bank_book         │
└───────────────────────────────────────┘
        ↓
PaymentService::rebuildCustomerFinancialState()
        ↓
  syncInvoiceBalance()  ← SUM(active payments)
  syncOrderBalance()
  rebuildCustomerBalanceFromLedger()  ← SUM(active ledger, no reversals)
        ↓
  Cash/Bank balance rebuild
```

**Sources of truth:**
- **Customer balance** → `customer_ledger` (active rows, no reversal mirrors)
- **Invoice received** → `customer_payments` (status = active only)
