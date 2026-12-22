# P0-3 Payment Repair 505 Error — Forensic Report

**Project:** Bagde ERP v1.1 RC  
**Date:** 2026-07-29  

---

## 1. Root Cause

The **Payment Integrity UI and repair endpoint were missing** from the application codebase. Production likely had a partial deploy or manual page referencing repair logic that did not exist or was incomplete, causing a **PHP fatal error (HTTP 500/505)** when the Repair button was clicked.

Likely failure modes identified during forensic analysis:

| # | Cause | Symptom |
|---|--------|---------|
| **RC-1** | No `PaymentIntegrityController` / no POST route | Fatal: class/method not found |
| **RC-2** | `PaymentCorrectionIntegrityService::applyRepair()` did not exist | Fatal: undefined method |
| **RC-3** | Repair POST missing `url=` hidden field on cPanel | Wrong route / 404 |
| **RC-4** | Missing `reason` field (< 10 chars) | `FinancialLockService::validateReason()` exception |
| **RC-5** | `payment_id` not passed (ledger ID confused with payment ID) | Invalid repair target |
| **RC-6** | Missing migration 021 `customer_payments.status` | Repair schema assertion failure |

---

## 2. Request Specification (Fixed)

| Field | Value |
|-------|-------|
| **Method** | `POST` |
| **URL** | `index.php?url=accounting/payment-integrity/repair` |
| **Auth** | Required (admin + `accounting.corrections.edit`) |
| **CSRF** | `CSRF::field()` token required |
| **Parameters** | `payment_id`, `reason` (≥10 chars), `confirm=YES` |
| **Hidden** | `report_route_hidden_input('accounting/payment-integrity/repair')` |

---

## 3. Controller Flow

```
PaymentIntegrityController::repair()
    ↓ validateCsrf()
    ↓ payment_id > 0
    ↓ confirm === 'YES'
    ↓ reason length ≥ 10
    ↓ FinancialLockService::assertUnlocked()
    ↓ PaymentCorrectionIntegrityService::applyRepair()
        ↓ buildRepairPlan() — validate repairable
        ↓ AccountingCorrectionService::completePartialPaymentReversal()
    ↓ ActivityLog
    ↓ flashRedirect success/error
```

---

## 4. Fix Applied

| File | Change |
|------|--------|
| `app/Controllers/PaymentIntegrityController.php` | **NEW** — index + repair with safe error handling |
| `app/Views/accounting/payment-integrity.php` | **NEW** — audit table + repair form |
| `app/Helpers/PaymentCorrectionIntegrityService.php` | Added `buildRepairPlan`, `applyRepair`, `assertRepairSchema` |
| `config/routes.php` | GET/POST routes |
| `config/permissions.php` | Controller permissions |
| `app/Views/accounting/_nav.php` | Payment Integrity tab |
| `tools/p0-payment-integrity-ui-regression.php` | **NEW** |

**No database migration required** (uses existing migration 013 + 021).

---

## 5. Error Handling

On failure:
- Full exception logged server-side via `error_log()`
- User sees: *"Payment repair failed. No financial data was changed..."*
- `completePartialPaymentReversal()` rolls back its own transaction on exception
- No silent success
- CSRF failure → normal flash error (not 505)

---

## 6. Production Deployment

1. Deploy all files listed above
2. Verify migration 021 applied (`customer_payments.status`)
3. Run audit:
   ```bash
   php tools/payment-correction-integrity-audit.php
   ```
4. Test via UI: Accounting → Payment Integrity → select payment → Apply Repair
5. Run regression:
   ```bash
   php tools/p0-payment-integrity-ui-regression.php
   ```

**No production data modified during this fix.**

---

## 7. Regression

```bash
php tools/p0-payment-integrity-ui-regression.php
```

Expected: all checks PASS.
