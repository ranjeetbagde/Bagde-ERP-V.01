# BUG-002 & BUG-003 — Labour Payment Receipt

## BUG-002: Receipt Design

### Problem
Labour payment receipt used plain HTML without Bagde ERP branding, A4 layout, or proper print styles.

### Solution
Replaced `labours/receipt.php` with `labours/print.php` using the standard print system:

- `layouts/print.php` — A4 layout, optional toolbar, no auto-print unless requested
- `PrintDocumentHelper::labourPaymentForPrint()` / `enrichLabourPayment()`
- `public/assets/css/print-document.css` — professional A4 styles
- Partials: `document-open`, `signatures`, `document-close`, `print-footer`

**Receipt includes:** company logo, name, address, phone, GSTIN, receipt number, labour details, trip breakdown, payment summary, signatures, Bagde ERP v1.1 footer.

**Toolbar (screen only, hidden when printing):**
- Back to Labour
- Back to Trip (when applicable)
- Reprint
- Download PDF
- Print

---

## BUG-003: Payment Save Flow

### Problem
Receipt page auto-printed on load, giving the impression payment depended on printing. Users closing the browser before printing thought payment was lost.

### Solution

**Save flow (unchanged logic, hardened):**
1. Validate input
2. Begin transaction
3. Insert `labour_payments` with `is_paid = 1`
4. Post labour ledger + cash/bank book entries
5. **Commit transaction**
6. Redirect to read-only receipt page

**Key changes:**
- Payment commits **before** redirect (explicit `redirect()` after `commitIfNeeded`)
- Receipt page is **read-only** — loads saved payment by ID (`is_paid = 1` only)
- **No auto-print** on receipt (`autoPrint = false`)
- Duplicate week payment redirects to existing receipt instead of creating duplicate
- New route: `GET labours/payment/{id}/pdf` for Save as PDF
- Labour profile shows recent payments with **Receipt** link (Scenario 4)

---

## Regression

```bash
php tools/bug-002-003-labour-receipt-regression.php
```

| Scenario | Expected |
|----------|----------|
| Save → close browser | Payment exists in DB + ledger |
| Save → Back | Payment exists; receipt reloadable by URL |
| Save → Print | Payment unchanged |
| Re-open receipt | Same payment no, same data |

---

## Files changed

- `app/Helpers/PrintDocumentHelper.php`
- `app/Controllers/LabourController.php`
- `app/Views/labours/print.php` (new)
- `app/Views/labours/show.php`
- `app/Views/layouts/print.php`
- `public/assets/css/print-document.css`
- `config/routes.php`
- `config/permissions.php`
- `app/Views/labours/receipt.php` (removed)
- `tools/bug-002-003-labour-receipt-regression.php` (new)
