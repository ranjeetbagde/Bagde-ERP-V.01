# P0-2 Unified Payment Correction Report

**Project:** Bagde ERP v1.1 RC  
**Date:** 2026-07-29  

---

## 1. Problem

Reversing a customer payment via Accounting Corrections on **one book only** (e.g. customer ledger) did not automatically reverse linked:

- `customer_payments`
- `order_payments` (via payment status + balance rebuild)
- `cash_book` / `bank_book`

Result: Customer balance correct, but Cash Book / Dashboard could remain wrong.

---

## 2. Solution

**Unified payment transaction correction** — one user action reverses/edits ALL linked records atomically.

### New methods

| Service | Method | Purpose |
|---------|--------|---------|
| `PaymentService` | `resolvePaymentIdFromLedgerEntry()` | Find payment from any ledger row |
| `PaymentService` | `resolvePaymentTransaction()` | Load all linked rows |
| `PaymentService` | `isPaymentReversed()` | Idempotency check |
| `PaymentService` | `syncPaymentTransactionAmounts()` | Unified edit sync |
| `AccountingCorrectionService` | `reversePaymentTransaction()` | Unified atomic reversal |
| `AccountingCorrectionService` | `editPaymentTransaction()` | Unified atomic edit |
| `AccountingCorrectionService` | `completePartialPaymentReversal()` | Repair historical partial reversals |

---

## 3. Unified Reversal Flow

```
Admin reverses ANY linked ledger row (customer / cash / bank)
    ↓
resolvePaymentIdFromLedgerEntry()
    ↓
reversePaymentTransaction(paymentId)  [BEGIN TRANSACTION]
    ├─ Reverse active customer_ledger rows (mirror + status=reversed)
    ├─ Reverse cash_book OR bank_book (based on payment_mode)
    ├─ customer_payments.status = reversed
    ├─ accounting_corrections audit (system/paymentId)
    ├─ rebuildCustomerFinancialState
    ├─ rebuildCashBookBalances
    └─ rebuildBankBookBalances
    ↓
COMMIT
```

**Idempotent:** Second reverse → `Payment already reversed.`

**Cash vs Bank:** Cash payments reverse cash only. Bank/UPI/cheque reverse bank only.

---

## 4. Unified Edit Flow

```
Admin edits ledger amount on any linked row
    ↓
editPaymentTransaction(paymentId)
    ├─ syncPaymentTransactionAmounts (payment, order_payment, ledger, cash/bank)
    ├─ rebuildBalancesForPayment
    └─ rebuild cash + bank running balances
```

---

## 5. Payment Linkage Matrix

| Record | Link | Reference |
|--------|------|-----------|
| `customer_payments.id` | Primary | — |
| `order_payments.customer_payment_id` | FK | payment ID |
| `customer_ledger` | `reference_type=payment`, `reference_id=payment_id` | Optional (billOnInvoice advance) |
| `cash_book` | `reference_type=customer_payment`, `reference_id=payment_id` | Cash mode |
| `bank_book` | `reference_type=customer_payment`, `reference_id=payment_id` | Non-cash mode |

---

## 6. Files Changed

| File | Change |
|------|--------|
| `app/Helpers/PaymentService.php` | Transaction resolve, sync, rebuild helpers |
| `app/Helpers/AccountingCorrectionService.php` | Unified reverse/edit, partial completion |
| `app/Helpers/AccountingRebuildService.php` | Rebuild cash+bank for payment corrections |
| `app/Helpers/PaymentCorrectionIntegrityService.php` | **NEW** — integrity audit |
| `app/Helpers/SystemHealthService.php` | Payment linkage health check |
| `tools/payment-correction-integrity-audit.php` | **NEW** — read-only audit |
| `tools/payment-correction-repair.php` | **NEW** — dry-run/apply repair |
| `tools/p0-unified-payment-correction-regression.php` | **NEW** — static regression |

**No database migration required.**

---

## 7. Production Deployment

1. Deploy code changes
2. Run integrity audit:
   ```bash
   php tools/payment-correction-integrity-audit.php
   ```
3. Review output; dry-run repair:
   ```bash
   php tools/payment-correction-repair.php --dry-run
   ```
4. Apply only after review:
   ```bash
   php tools/payment-correction-repair.php --apply --confirm=YES
   ```
5. Verify dashboard Advance Received and Cash balance

**No production data modified automatically by deployment.**

---

## 8. Regression

```bash
php tools/p0-unified-payment-correction-regression.php
php tools/p0-deep-accounting-workflow-regression.php
php tools/p0-customer-accounting-regression.php
php tools/p1-architecture-stabilization-regression.php
php tools/p2-cleanup-regression.php
```

---

## 9. Business Requirement Met

For ONE ₹4,000 cash advance:

**After unified reversal:**
- Customer Payment = REVERSED
- Customer Ledger = REVERSED (if exists)
- Cash Book = REVERSED
- Dashboard Advance contribution = ₹0
- Order/Customer balances rebuilt from authoritative sources

No situation where customer ledger is reversed but cash book remains active.
