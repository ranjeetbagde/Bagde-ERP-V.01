# payment_type Schema Compatibility Report

**Issue:** `SQLSTATE[42S22] Unknown column 'payment_type' in 'WHERE'`  
**Invoice preview stack:** `InvoiceController::create()` → `OrderModel::getInvoicePreview()` → `PaymentService::orderAdvanceTotal()`

---

## Invoice preview call chain

```
InvoiceController::create()
  └─ OrderModel::getInvoicePreview($orderId)
       ├─ getBillingSummary()          — no payment_type SQL
       └─ PaymentService::orderAdvanceTotal($orderId)  ← was failing
            └─ SchemaCompat::sumOrderAdvanceTotal()    ← fixed
```

---

## All PHP query migrations

| File | Method | Old query | New approach | Reason |
|------|--------|-----------|--------------|--------|
| `OperationsService.php` | `todayAdvanceReceived()` | `WHERE payment_type = 'advance'` | `SchemaCompat::sumPaymentsByTypeForDate('advance', $date)` | Dashboard KPI |
| `OperationsService.php` | `todayInvoicePayments()` | `WHERE payment_type = 'invoice'` | `SchemaCompat::sumPaymentsByTypeForDate('invoice', $date)` | Dashboard KPI |
| `PaymentService.php` | `orderAdvanceTotal()` | `WHERE payment_type = 'advance'` | `SchemaCompat::sumOrderAdvanceTotal()` | **Invoice preview advance** |
| `PaymentService.php` | `syncInvoiceBalance()` | `payment_type IN ('invoice','general')` | `SchemaCompat::sumInvoiceLinkedPayments()` | Invoice balance sync |
| `PaymentService.php` | `advancePayments()` | `WHERE cp.payment_type = 'advance'` | `SchemaCompat::fetchAdvancePayments()` | Reports |
| `PaymentService.php` | `invoicePayments()` | `WHERE cp.payment_type = 'invoice'` | `SchemaCompat::fetchInvoicePaymentRows()` | Reports |
| `InvoiceModel.php` | `getPayments()` | `WHERE payment_type IN (...)` | `SchemaCompat::fetchInvoicePayments()` | Invoice detail |
| `AccountingService.php` | `periodSummary()` | `WHERE payment_type = ?` (×2) | `SchemaCompat::sumPaymentsByTypeForRange()` | Accounting dashboard |
| `AccountingService.php` | `incomeEntries()` | `SELECT ... payment_type` | `SchemaCompat::fetchPaymentsForIncomeReport()` | Income report |
| `ReconciliationService.php` | `auditInvoice()` | `payment_type IN (...)` sum | `SchemaCompat::sumInvoiceLinkedPayments()` | Reconciliation |
| `ReconciliationService.php` | `findOrphanPayments()` | `WHERE payment_type != 'advance'` | `SchemaCompat::fetchOrphanPayments()` | Reconciliation |
| `PaymentController.php` | `index()` | `AND cp.payment_type = ?` + CASE sums | Guard with `hasPaymentTypeColumn()`; legacy uses `order_id`/`invoice_id` filters | Payments list |

---

## SchemaCompat behavior when column missing

| Helper | Legacy fallback | On missing column |
|--------|-----------------|-------------------|
| `sumPaymentsByTypeForDate/Range('advance')` | `order_id IS NOT NULL AND invoice_id IS NULL` | Returns sum, not 0 |
| `sumPaymentsByTypeForRange('invoice')` | `invoice_id IS NOT NULL` | Returns sum, not 0 |
| `sumOrderAdvanceTotal($orderId)` | `order_id = ? AND invoice_id IS NULL` | **Invoice preview works** |
| `sumInvoiceLinkedPayments($invoiceId)` | `invoice_id = ?` | Invoice sync works |
| `safeFetchAll(..., [['customer_payments','payment_type']])` | — | Returns `[]` |
| `safeFetchColumn` with required column | — | Returns default (0) |

---

## SQL upgrade (production)

Run once:

```
database/migrations/018_payment_type_hotfix.sql
```

Or full schema:

```
database/migrations/016_upgrade_legacy_database.sql
```

---

## Verification

```bash
php tools/payment-type-regression.php
```

Tests:

- [ ] Legacy DB: `getInvoicePreview()` completes without exception
- [ ] Legacy DB: Dashboard loads (OperationsService)
- [ ] Migrated DB: payment_type column + index present
- [ ] Migrated DB: `getInvoicePreview()` returns `total_amount`
- [ ] No `WHERE payment_type` in app code without `SchemaCompat` guard

---

## Deploy checklist

1. Deploy updated PHP (`SchemaCompat.php` + all callers above)
2. Import `018_payment_type_hotfix.sql` on production (restores typed queries + backfill)
3. Run `php tools/payment-type-regression.php`
4. Open **Invoices → Create** with `?order_id=` — preview must render

---

*Generated as part of payment_type schema compatibility pass.*
