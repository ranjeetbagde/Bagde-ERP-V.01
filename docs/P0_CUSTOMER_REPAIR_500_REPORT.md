# P0 Customer Repair 500 — Forensic Report

**Date:** 2026-07-29  
**Production URL:** `https://erp.bagdeenterprises.in/index.php?url=accounting/customer-repair`  
**Symptom:** HTTP 500 — generic “Something went wrong” page on GET (not repair POST).

---

## Executive Summary

The `accounting/customer-repair` route is **current and intentional** — it serves **Customer Accounting Repair** (duplicate order+invoice debits, balance rebuild via `CustomerAccountingReconciliationService`). It is **not** the same as **Payment Integrity** (`accounting/payment-integrity`), which handles payment linkage sync via `PaymentCorrectionIntegrityService`.

**Root cause:** On every bare GET to `accounting/customer-repair` (no query string), the controller called `scanAllCustomers()`, which runs full `analyzeCustomer()` for every customer with financial activity. That path hit `detectPaymentInconsistencies()`, which referenced `$invoice['advance_received']` without selecting that column — causing undefined-index warnings/errors during analysis. On production with real data, this surfaced as HTTP 500 via the global exception handler (timeout, memory, or uncaught throwable during heavy scan).

**Fix:** (1) Do not auto-scan on initial page load — scan only when the user submits the Analyze form. (2) Include `advance_received` in the invoice SELECT. (3) Harden `scanAllCustomers()` against error responses. (4) Add admin server-side error logging on the controller. (5) Map permissions and clarify navigation label.

---

## Route Trace

```
GET index.php?url=accounting/customer-repair
  ↓
config/routes.php:188
  $router->get('accounting/customer-repair', 'CustomerAccountingRepairController@index', ['auth']);
  ↓
Middleware: auth (Auth::requireLogin)
  ↓
CustomerAccountingRepairController::index()
  requireRepairPermission()
    → Auth::requireRole(['admin'])
    → Auth::hasPermission('accounting.corrections.view')
  ↓
CustomerAccountingReconciliationService
  → analyzeCustomer($id)  [when customer_id > 0]
  → scanAllCustomers()    [when form submitted with empty customer_id]
  ↓
View: app/Views/accounting/customer-repair.php
```

**POST apply (separate, not the reported 500):**
```
POST index.php?url=accounting/customer-repair/apply
  → CustomerAccountingRepairController@apply
  → CSRF + YES confirmation
  → CustomerAccountingReconciliationService::applyRepair()
```

---

## Two Repair Systems (No Conflict — Different Scope)

| System | Route | Service | Purpose |
|--------|-------|---------|---------|
| **Customer Accounting Repair** | `accounting/customer-repair` | `CustomerAccountingReconciliationService` | Duplicate order+invoice ledger debits, customer balance cache rebuild |
| **Payment Integrity** | `accounting/payment-integrity` | `PaymentCorrectionIntegrityService` | Payment ↔ ledger ↔ cash/bank linkage after partial reversals |

Navigation exposes both under `accounting.corrections.view`:
- **Customer Repair** → `accounting/customer-repair`
- **Payment Integrity** → `accounting/payment-integrity`

No redirect from customer-repair → payment-integrity (different workflows).

---

## Exception / Failure Point

| Field | Value |
|-------|-------|
| **Class** | Likely `ErrorException` / `Throwable` during `scanAllCustomers()` → `detectPaymentInconsistencies()` |
| **Message** | Undefined array key `advance_received` (PHP 8+) and/or max execution time / memory during full customer scan |
| **File** | `app/Helpers/CustomerAccountingReconciliationService.php` |
| **Line** | ~265 (before fix) |
| **Trigger** | Bare GET to customer-repair invoked `scanAllCustomers()` for all customers; any customer with invoice-linked payments hit the bad SELECT |

**500 handler:** `index.php` `set_exception_handler` logs to `storage/logs/php-errors.log` and renders `errors/500` without stack trace in production.

---

## Fixes Applied

### 1. `CustomerAccountingReconciliationService.php`
- Added `advance_received` to invoice SELECT in `detectPaymentInconsistencies()`.
- Used `($invoice['advance_received'] ?? 0)` defensively.
- `scanAllCustomers()` skips analyses that return `error`.

### 2. `CustomerAccountingRepairController.php`
- Scan runs **only** when `customer_id` is present in `$_GET` (form submit), not on initial page load.
- Wrapped analysis in try/catch with `error_log()` before rethrow (admin logs, generic 500 UI preserved).

### 3. `config/permissions.php`
- Added `CustomerAccountingRepairController@index` → `accounting.corrections.view`
- Added `CustomerAccountingRepairController@apply` → `accounting.corrections.edit`

### 4. `app/Views/accounting/_nav.php`
- Renamed tab label from “Repair” to **“Customer Repair”** (distinct from Payment Integrity).

### 5. `app/Views/accounting/customer-repair.php`
- Added `report_route_hidden_input()` for cPanel routing on GET and POST forms.
- Clearer empty-state copy when no scan has been requested.

### 6. `tools/p0-customer-repair-route-regression.php`
- New static regression suite (24 checks).

---

## Regression Results

All suites passed locally (2026-07-29):

| Suite | Result |
|-------|--------|
| `p0-customer-repair-route-regression.php` | **24/24 PASS** |
| `p0-payment-integrity-ui-regression.php` | **23/23 PASS** |
| `p0-unified-payment-correction-regression.php` | **24/24 PASS** |
| `p0-deep-accounting-workflow-regression.php` | **23/23 PASS** |
| `p0-customer-accounting-regression.php` | **19/19 PASS** |
| `p1-architecture-stabilization-regression.php` | **23/23 PASS** |
| `p2-cleanup-regression.php` | **23/23 PASS** |

---

## Production Verification Checklist

1. **GET** `index.php?url=accounting/customer-repair`  
   **Expected:** Page loads (customer picker, no 500). No automatic full scan.

2. **GET** with Analyze → “Scan all affected”  
   **Expected:** Affected customers table or “Scan complete — no discrepancies”.

3. **GET** `index.php?url=accounting/payment-integrity`  
   **Expected:** Payment Integrity page loads.

4. **Payment Integrity audit → repair plan → confirm → POST repair**  
   **Expected:** Unchanged; POST-only, CSRF, YES confirmation.

5. **Customer Repair apply** (when plan exists)  
   **Expected:** POST to `accounting/customer-repair/apply` with CSRF + YES only.

---

## Files Changed

| File | Change |
|------|--------|
| `app/Helpers/CustomerAccountingReconciliationService.php` | Fix invoice SELECT; harden scan loop |
| `app/Controllers/CustomerAccountingRepairController.php` | Lazy scan; error logging |
| `config/permissions.php` | Permission mappings |
| `app/Views/accounting/_nav.php` | Nav label |
| `app/Views/accounting/customer-repair.php` | cPanel hidden inputs; UX copy |
| `tools/p0-customer-repair-route-regression.php` | **NEW** |
| `docs/P0_CUSTOMER_REPAIR_500_REPORT.md` | **NEW** |

---

## What Was NOT Changed

- No redirect of customer-repair to payment-integrity (separate tools).
- No duplicate repair engines.
- No CSRF/auth bypass.
- No GET-based repair.
- No accounting formula changes.
- No automatic production data repair.
