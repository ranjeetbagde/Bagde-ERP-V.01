# Reports Routing Audit

**Date:** 2026-07-29  
**Bug:** Clicking **Generate** on any report redirected to **Dashboard** instead of reloading the same report with filters.

---

## Root cause

On cPanel / `index.php?url=` routing, GET filter forms that did not preserve the router `url` parameter submitted to bare `index.php?date=…` (filter params only).

The router then resolved an **empty path**, matched the guest **login** route (`''`), and `Auth::requireGuest()` redirected authenticated users to **Dashboard**.

| Step | What happened |
|------|-----------------|
| 1 | User on `index.php?url=reports/daily` |
| 2 | Form submit without preserved route → `index.php?date=2026-01-15` |
| 3 | Router: no `url` param → empty path |
| 4 | Guest login route + authenticated session → redirect **Dashboard** |

---

## Fix summary

1. Every report filter form uses explicit `action="<?= url('reports/<route>') ?>"`
2. On non-pretty URLs (cPanel), hidden `<input type="hidden" name="url" value="reports/…">` as a safety net
3. Export / print links built from explicit filter variables (not raw `$_GET`)
4. Reports index cards for Expense, Profit, Outstanding, Reconciliation now point to `reports/*` routes
5. Controller dashboard redirect from Reports context returns to the active report route
6. Navbar search on Reports pages preserves date/filter query params

---

## Affected files & changes

| Report | Affected file | Old form action | New form action | Route tested |
|--------|---------------|-----------------|-----------------|--------------|
| Daily | `reports/daily.php`, `_template.php` | Implicit / missing `url` on cPanel | `url('reports/daily')` + hidden `url` | `reports/daily` |
| Weekly | `reports/weekly.php` | Same | `url('reports/weekly')` | `reports/weekly` |
| Monthly | `reports/monthly.php` | Same | `url('reports/monthly')` | `reports/monthly` |
| Yearly | `reports/yearly.php` | Same | `url('reports/yearly')` | `reports/yearly` |
| Profit | `reports/profit.php`, `index.php` card | Card linked to `accounting` | `url('reports/profit')` | `reports/profit` |
| Customer | `reports/customer.php` | Same | `url('reports/customer')` | `reports/customer` |
| Trip | `reports/trip.php` | Same | `url('reports/trip')` | `reports/trip` |
| Expense | `reports/expense.php`, `index.php` card | Card linked to `accounting/expenses` | `url('reports/expense')` | `reports/expense` |
| Outstanding | `reports/outstanding.php` | Same + spurious date fields | `url('reports/outstanding')`, no date filter | `reports/outstanding` |
| Orders | `reports/orders.php` | Same | `url('reports/orders')` | `reports/orders` |
| Labour / Driver / Vehicle / Diesel | respective views | Same | explicit `reports/*` routes | `reports/labour` etc. |
| Delivery workflow (5 reports) | `delivery_workflow.php` | Missing hidden `url` | `url('reports/<slug>')` + hidden `url` | `reports/company-delivery` etc. |
| Reconciliation | `index.php` card, `_filter-bar.php` | Card linked to `accounting/reconciliation` | `reports/reconciliation` when from Reports | `reports/reconciliation` |

---

## Filter parameter names (verified)

| Report | Parameters |
|--------|------------|
| Daily | `date` |
| Weekly | `week_start`, `week_end` |
| Monthly | `month` |
| Yearly | `year` |
| Customer, Trip, Expense, Profit, Orders, Labour, Driver, Vehicle, Diesel | `from`, `to` |
| Trip | + optional `customer_id` |
| Labour | + optional `status` |
| Delivery workflow | `from`, `to`, `period` |
| Outstanding | none (snapshot report) |

---

## Empty results

All template-based reports show **“No records found.”** via `empty_state` — no redirect.

---

## Verification

```bash
php tools/reports-filter-regression.php
```

Manual (cPanel):

1. Open **Reports → Daily Report**
2. Change date → **Generate**
3. URL must stay `index.php?url=reports/daily&date=…` (or pretty `/reports/daily?date=…`)
4. Page must remain Daily Report — **not Dashboard**

---

## Files changed

| File | Change |
|------|--------|
| `app/Views/reports/_template.php` | Explicit action, hidden `url`, export query builder |
| `app/Views/reports/*.php` | `$reportRoute` on every report view |
| `app/Views/reports/delivery_workflow.php` | Hidden `url`, Generate label, export query |
| `app/Views/reports/index.php` | Fixed card hrefs to `reports/*` |
| `app/Views/accounting/_filter-bar.php` | Hidden `url` for cPanel |
| `app/Helpers/functions.php` | `report_route_hidden_input()`, `report_filter_query()`, `reports_context_route()` |
| `app/Core/Controller.php` | Reports-aware dashboard redirect |
| `public/assets/js/app.js` | Search preserves report filters |
| `docs/REPORTS_ROUTING_AUDIT.md` | This document |

---

## Result

**Expected:** Generate reloads the same report with filtered data.  
**Actual after fix:** Route preserved; Dashboard no longer opens from report filter submits.
