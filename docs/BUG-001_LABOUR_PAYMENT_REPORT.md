# BUG-001 — Labour Payment on Completed Trips

## Problem

Operators who forgot to enter labour payment before completing a trip blocked accounting corrections because there was no dedicated post-completion labour path and no role-based access rules.

## Solution

### New services

| File | Purpose |
|------|---------|
| `app/Helpers/TripAccessService.php` | Role-based rules for trip edit and labour payment |
| `app/Helpers/TripLabourPaymentService.php` | Save/reverse labour with ledger recalculation and correction log |

### New routes

| Method | Route | Action |
|--------|-------|--------|
| GET | `trips/{id}/labour-payment` | Labour payment form |
| POST | `trips/{id}/labour-payment` | Save labour payment |
| POST | `trips/{id}/labour-payment/reverse` | Reverse labour (admin only) |

### Role behaviour

| Role | Before completion | After completion |
|------|-------------------|------------------|
| **Operator** | Add via trip create flow | View only — no edit, no labour form |
| **Manager** | Add/edit via trip or labour form | Add/edit via **Add/Edit Labour Payment** |
| **Admin** | Full access | Full access + correction log + reverse |

### UI changes

- **Trip show page**: **Add Labour Payment** or **Edit Labour Payment** button (admin/manager on completed trips)
- **Expenses tab**: Same action + view-only notice for operators on completed trips
- **Trip list**: Edit action hidden for operators on completed trips

### Correction log

Every labour change on a **completed** trip writes to `accounting_corrections`:

- `ledger_type`: `system`
- `ledger_id`: trip ID
- `old_data` / `new_data`: labour cost, assignments, old/new amounts
- Reason, user, timestamp (via existing `AccountingCorrectionService::logCorrection`)

Trip cost, order progress, profit, labour ledger, and dashboard KPIs recalculate via existing `TripModel::updateTrip` + `LedgerService`.

## Regression test

```bash
php tools/bug-001-labour-payment-regression.php
```

### Manual scenarios

1. **Operator forgets payment → trip completed → Admin adds labour**  
   Open completed trip → **Add Labour Payment** → assign labours → enter reason → Save → profit updates.

2. **Admin edits labour → correction log**  
   Edit existing labour on completed trip → check Accounting → Corrections report for trip entry.

3. **Operator on completed trip**  
   No Edit button, no labour form; expenses tab shows view-only message.

## Files changed

- `app/Helpers/TripAccessService.php` (new)
- `app/Helpers/TripLabourPaymentService.php` (new)
- `app/Controllers/TripController.php`
- `app/Views/trips/show.php`
- `app/Views/trips/index.php`
- `app/Views/trips/labour_payment.php` (new)
- `app/Helpers/AccountingCorrectionService.php`
- `config/routes.php`
- `config/permissions.php`
- `tools/bug-001-labour-payment-regression.php` (new)
