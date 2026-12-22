# Domain Migration — Final Audit

**Project:** Bagde ERP v1.1 Stable Candidate  
**Date:** August 8, 2026  
**Old ERP URL:** `https://bagdeenterprises.in` (and `/erp` subfolder)  
**New ERP URL:** `https://erp.bagdeenterprises.in`  
**Company website (unchanged):** `https://bagdeenterprises.in`

---

## Migration Summary

Bagde ERP is architected for **single-point URL configuration**. All ERP links derive from `APP_URL` in `config/config.php`. No business logic was modified.

| Area | Status |
|------|--------|
| Application code | ✅ Dynamic URLs — no ERP hardcoding |
| Configuration templates | ✅ Updated for erp subdomain |
| Session/cookies | ✅ Host-only; HTTPS proxy fix added |
| CSRF | ✅ Unchanged — session-based |
| AJAX/JS | ✅ Uses meta base-url |
| Print/PDF | ✅ Uses app_url/asset_url |
| Redirects | ✅ Host-validated |
| HTTPS | ✅ .htaccess redirect added |
| Company website branding | ✅ Unchanged (`bagdeenterprises.in`) |
| Live production test | ⏳ **Not verified** — requires deploy |

---

## Files Changed

| File | Change |
|------|--------|
| `config/config.sample.php` | ERP subdomain production example |
| `config/config.production.example.php` | **NEW** — production template |
| `app/Helpers/functions.php` | Added `request_is_https()` |
| `app/Core/Session.php` | Secure cookie via proxy-aware HTTPS |
| `app/Core/Auth.php` | Remember cookie secure flag |
| `.htaccess` | HTTPS redirect (Apache + LiteSpeed) |
| `install/install.php` | Installer help text |
| `tools/reports-runtime-verify.php` | Default URL → erp subdomain |
| `tools/runtime-invoice-trace.py` | Default URL |
| `tools/simulate-invoice-runtime.py` | Default URL |
| `tools/follow-invoice-redirects.py` | Default URL |
| `docs/DOMAIN_MIGRATION_AUDIT.md` | Pre-change audit |
| `docs/DOMAIN_MIGRATION_FINAL_AUDIT.md` | This document |
| `tools/domain-migration-regression.php` | **NEW** — static regression |

---

## Config Changes (Production Deploy)

Edit **`config/config.php`** on the server (not in git):

```php
define('APP_URL', 'https://erp.bagdeenterprises.in');
define('APP_BASE_PATH', '');
define('USE_PRETTY_URLS', true);

// KEEP unchanged — company website, not ERP:
define('DEVELOPER_WEBSITE', 'https://bagdeenterprises.in');
define('DEVELOPER_EMAIL', 'support@bagdeenterprises.in');
```

Template: `config/config.production.example.php`

---

## Hardcoded URL Findings (Post-Fix)

### Intentionally `bagdeenterprises.in` (company website)

| Location | Purpose |
|----------|---------|
| `DEVELOPER_WEBSITE` in config | About page, print developer footer |
| `Branding::developerWebsite()` fallback | Same |
| `support@bagdeenterprises.in` | Support email |

### ERP URL references

| Location | Status |
|----------|--------|
| Application runtime (controllers, views, JS) | **None** — all dynamic |
| `config.production.example.php` | `https://erp.bagdeenterprises.in` |
| Dev tools | Updated defaults |

### Documentation (historical)

| File | Action |
|------|--------|
| `docs/REPORTS_RUNTIME_VERIFICATION_REPORT.md` | Historical — no change |

---

## Redirect Audit

All redirects use `url()` → `app_url()` → `APP_URL`:

- Login/logout ✅
- Flash redirects ✅
- Post-login redirect ✅ — cross-host blocked in `Auth::resolveRedirectTarget()`
- Controller redirects ✅

**Production requirement:** `APP_URL` must be `https://erp.bagdeenterprises.in` before go-live.

---

## Session Audit

| Setting | Value |
|---------|-------|
| Cookie domain | Not set (host-only for `erp.bagdeenterprises.in`) |
| Cookie path | `/` |
| Secure | `request_is_https()` — supports cPanel/reverse proxy |
| HttpOnly | true |
| SameSite | Strict |

Users on old domain must **log in again** on new subdomain (expected — different host).

---

## CSRF Audit

Unchanged. Token in session + meta tag. Works on any host once session is established.

---

## AJAX Audit

`app.js` reads:
- `meta[name="base-url"]` → from `app_url()`
- `meta[name="route-entry"]` → from `app_url()/index.php`
- `meta[name="use-pretty-urls"]`

No hardcoded domains in JavaScript.

---

## Print/PDF Audit

| Element | Source |
|---------|--------|
| Logo | `brand_logo_url()` → `asset_url()` / `upload_url()` |
| Print CSS | `asset_url('css/print-document.css')` |
| Company website on print | `setting('company_website')` or empty — admin sets in Settings |
| Developer footer | `Branding::developerWebsite()` → **bagdeenterprises.in** (correct) |

No print template hardcodes old ERP domain.

---

## Backup/Restore Audit

Backup downloads use controller routes via `url()` — follows APP_URL.  
Backup files stored in `storage/backups/` — blocked by `.htaccess`.  
No old-domain URLs in BackupController.

---

## Security Audit

| Check | Result |
|-------|--------|
| Open redirect | Protected — host must match APP_URL |
| Wildcard cookie domain | Not used |
| HTTPS cookies behind proxy | Fixed with `request_is_https()` |
| Mixed content | CDN assets are HTTPS |
| CORS wildcard | Not present |

---

## Database

No schema changes. No automatic SQL updates.

**Manual production check:**
```sql
SELECT setting_key, setting_value FROM settings
WHERE setting_value LIKE '%bagdeenterprises.in%';
```

| Key | Expected value |
|-----|----------------|
| `company_website` (if set) | `https://bagdeenterprises.in` (company site) |
| Any ERP URL in settings | Should NOT exist — use config.php |

---

## cPanel Deployment Checklist

1. [ ] Create subdomain `erp.bagdeenterprises.in`
2. [ ] Point document root to ERP `index.php` directory
3. [ ] Install SSL certificate on subdomain
4. [ ] Copy/update `config/config.php` with new APP_URL
5. [ ] Set `APP_BASE_PATH` to empty string
6. [ ] Verify `.htaccess` is active (AllowOverride)
7. [ ] Test `https://erp.bagdeenterprises.in/login`
8. [ ] Optional: 301 redirect `bagdeenterprises.in/erp/*` → `erp.bagdeenterprises.in/*`
9. [ ] Confirm `https://bagdeenterprises.in` still serves main website

---

## Regression Results

```
php tools/domain-migration-regression.php
```

Static checks verify architecture. **Live domain not tested in this environment.**

---

## Production UAT Checklist

Test on **https://erp.bagdeenterprises.in** after deploy:

### Auth
- [ ] Login
- [ ] Logout
- [ ] Session persistence across pages
- [ ] Permission checks

### Core modules
- [ ] Dashboard + KPIs + assets
- [ ] Customers CRUD + ledger
- [ ] Orders + delivery types
- [ ] Trips + labour payment
- [ ] Challan preview/generate/print/PDF
- [ ] Invoice generate/payment/print/PDF
- [ ] Accounting (ledger, cash, bank, corrections, reconciliation)
- [ ] Reports (daily through delivery workflow)
- [ ] Backup create/download/restore upload
- [ ] Settings migrations + system health

### Domain-specific
- [ ] All pages stay on `erp.bagdeenterprises.in` (no redirect to main site)
- [ ] AJAX search/filters work
- [ ] CSRF on POST forms
- [ ] Print documents load logo/CSS from erp subdomain
- [ ] HTTP redirects to HTTPS
- [ ] No redirect loop

### Quotation
- [ ] N/A — module not in codebase

---

## Remaining `bagdeenterprises.in` References (classified)

| Classification | Count | Examples |
|----------------|-------|----------|
| Company website (intentional) | 6+ | DEVELOPER_WEBSITE, Branding fallback |
| Documentation/history | 1 | REPORTS_RUNTIME_VERIFICATION_REPORT.md |
| Dev tools (updated) | 0 | Now default to erp subdomain |
| ERP runtime hardcoding | **0** | None |

---

## Success Criteria Status

| # | Criterion | Code ready | Production verified |
|---|-----------|------------|---------------------|
| 1 | ERP on erp.bagdeenterprises.in | ✅ Config template | ⏳ Deploy required |
| 2 | Main site unchanged | ✅ No main site code touched | ⏳ |
| 3 | No unwanted cross-redirect | ✅ | ⏳ |
| 4 | Login/session | ✅ Cookie fix | ⏳ |
| 5 | CSRF | ✅ | ⏳ |
| 6 | AJAX | ✅ | ⏳ |
| 7 | Reports filters | ✅ | ⏳ |
| 8 | Print/PDF | ✅ | ⏳ |
| 9 | Backup/restore | ✅ | ⏳ |
| 10 | Accounting unchanged | ✅ No logic changes | ⏳ |
| 11 | No old ERP links in code | ✅ | ⏳ |
| 12 | HTTPS | ✅ .htaccess | ⏳ |
| 13 | No redirect loop | ✅ Safe rule | ⏳ |
| 14 | No 404/500 introduced | ✅ | ⏳ |

**Production verification has NOT been performed** — deploy and run UAT checklist above.
