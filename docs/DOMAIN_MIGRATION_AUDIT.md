# Domain Migration Audit — Pre-Change

**Project:** Bagde ERP v1.1 Stable Candidate  
**Date:** August 8, 2026  
**Old ERP URL:** `https://bagdeenterprises.in` (and subfolder `/erp` on same host)  
**New ERP URL:** `https://erp.bagdeenterprises.in`  
**Company website (unchanged):** `https://bagdeenterprises.in`

---

## Executive Summary

Bagde ERP uses a **single canonical URL** via `APP_URL` in `config/config.php`. All routes, assets, AJAX, redirects, and print URLs are built dynamically through `app_url()`, `base_url()`, and `route_url()` — **not hardcoded to the old domain in application code**.

Migration is primarily a **deployment/configuration change**:

1. Update production `config.php`: `APP_URL` → `https://erp.bagdeenterprises.in`
2. Clear `APP_BASE_PATH` (subdomain root, not `/erp` subfolder)
3. Point cPanel subdomain document root to ERP `index.php`
4. Verify HTTPS and session cookies on new host

No business logic changes required.

---

## Full Domain Search Results

### Hardcoded `bagdeenterprises.in` in codebase

| File | Line | Classification | Action |
|------|------|----------------|--------|
| `config/config.sample.php` | 17–18, 26–27 | Sample config + comments | Update ERP example to subdomain |
| `install/install.php` | 234–235, 379 | Installer template + help text | Update examples |
| `app/Helpers/Branding.php` | 60, 65 | `DEVELOPER_WEBSITE` fallback | **Keep** — company website |
| `tools/reports-runtime-verify.php` | 6, 15 | Dev tool default URL | Update to ERP subdomain |
| `tools/runtime-invoice-trace.py` | 127 | Dev tool default | Update |
| `tools/simulate-invoice-runtime.py` | 14 | Dev tool default | Update |
| `tools/debug-login.py` | 6, 14, 24 | Dev tool | Update |
| `tools/follow-invoice-redirects.py` | 45 | Dev tool | Update |
| `tools/peek-prod-meta.py` | 2 | Dev tool | Update |
| `tools/deploy-audit.py` | 72 | Subfolder check | Update |
| `docs/REPORTS_RUNTIME_VERIFICATION_REPORT.md` | multiple | Historical doc | Classify as documentation |

### NOT found in application runtime code

- No hardcoded ERP URLs in controllers, models, services, or views
- No hardcoded ERP URLs in `public/assets/js/app.js` (uses `meta[name="base-url"]`)
- No hardcoded ERP URLs in print layouts (uses `app_url()` / `asset_url()` / `upload_url()`)
- No `bagdeenterprises.in` in database schema or seed SQL

---

## URL Configuration Architecture

| Constant | Purpose | Migration value |
|----------|---------|-----------------|
| `APP_URL` | **Canonical ERP URL** | `https://erp.bagdeenterprises.in` |
| `APP_BASE_PATH` | Subfolder path (empty at subdomain root) | `''` |
| `USE_PRETTY_URLS` | mod_rewrite pretty routes | `true` (if .htaccess works) |
| `DEVELOPER_WEBSITE` | Company website in About/print footer | `https://bagdeenterprises.in` (**unchanged**) |
| `DEVELOPER_EMAIL` | Support email | `support@bagdeenterprises.in` (**unchanged**) |

### URL helper chain

```
APP_URL (config.php)
    ↓
app_url() → scheme + host + base path
    ↓
base_url() / url() / route_url()
    ↓
Views, redirects, forms, AJAX meta tags
```

---

## Redirect Audit

| Location | Mechanism | Domain-safe? |
|----------|-----------|--------------|
| `Controller::redirect()` | Uses `url()` unless absolute http(s) | ✅ Yes |
| `Auth::resolveRedirectTarget()` | Blocks cross-host redirects | ✅ Yes — compares to `parse_url(app_url(), PHP_URL_HOST)` |
| `Auth::requireLogin()` | Redirect to login via `loginUrlWithRedirect()` | ✅ Uses app_url |
| `Auth::requireGuest()` | Post-login redirect | ✅ Host-validated |
| `redirect_to()` helper | Uses `url()` | ✅ Yes |

**Risk:** If production `config.php` still has old `APP_URL`, all redirects go to old domain. Fix: update `APP_URL` only.

---

## Session / Cookie Audit

| Setting | Current | Subdomain migration |
|---------|---------|---------------------|
| Cookie domain | **Not set** (host-only) | ✅ Correct — session scoped to `erp.bagdeenterprises.in` |
| Cookie path | `app_cookie_path()` from APP_URL path | `/` at subdomain root |
| Secure | `HTTPS` server var | ⚠️ May fail behind proxy — needs `X-Forwarded-Proto` |
| HttpOnly | true | ✅ |
| SameSite | Strict | ✅ |
| Remember cookie | `app_cookie_path()`, no domain | ✅ Host-only |

**No `Domain=.bagdeenterprises.in`** — good, avoids cross-subdomain session leakage.

---

## CSRF Audit

- Token generated in layout: `CSRF::generate()` in `meta[name="csrf-token"]`
- Validated on POST via `validateCsrf()` in controllers
- **Not tied to domain** — session-based, works on any host once session cookie is valid

---

## Assets Audit

| Asset type | Resolution | Domain-dependent? |
|------------|------------|---------------------|
| CSS/JS | `asset_url()` → `APP_URL/public/assets/...` | Yes — follows APP_URL |
| Logo | `brand_logo_url()` → `asset_url()` or `upload_url()` | Yes |
| Favicon | `asset('images/logo.png')` in layout | Yes |
| Print CSS | `asset_url('css/print-document.css')` | Yes |
| CDN (Bootstrap, fonts) | External URLs | N/A |

Layouts expose:
```html
<meta name="base-url" content="<?= app_url() ?>">
<meta name="asset-base" content="<?= asset_url('') ?>">
<meta name="route-entry" content="<?= app_url() ?>/index.php">
```

---

## AJAX / API Audit

`public/assets/js/app.js`:
- Reads `BASE_URL` from meta tag (not hardcoded)
- `routeUrl()` builds paths from BASE_URL + pretty URL flag
- All fetch calls use relative route URLs

**No hardcoded old domain in JavaScript.**

---

## Print / PDF Audit

| Document | URL source | Company website |
|----------|------------|-----------------|
| Invoice print | `app_url()`, `asset_url()`, `upload_url()` | `setting('company_website')` — admin configurable |
| Challan print | Same | Same |
| Payment receipt | Same | Same |
| Labour receipt | Same | Same |
| Print footer | `Branding::developerWebsite()` | **Intentionally** `bagdeenterprises.in` |

Print logo uses `brand_logo_url(true)` → resolves via APP_URL.

**QR placeholder** in bank-details partial is static text "QR" — no URL embedded.

---

## .htaccess Audit

Root `.htaccess`:
- `RewriteBase /` — correct for subdomain document root
- Front controller: `index.php?url=$1`
- Blocks direct access to app/config/storage
- Assets mapped: `/assets/` → `public/assets/`

**Missing:** HTTPS force redirect (to be added).

---

## Database Audit (read-only)

Settings table keys related to URLs:
- `company_website` — used in print header if set; should remain **company website** (`bagdeenterprises.in`), not ERP URL
- No `APP_URL` stored in database — lives only in `config.php`

**No blind SQL UPDATE required.**

Production check (manual):
```sql
SELECT setting_key, setting_value FROM settings
WHERE setting_value LIKE '%bagdeenterprises.in%';
```
Only update rows that incorrectly store old ERP path (e.g. if someone put `/erp` URL in company_website).

---

## Security Audit

| Check | Status |
|-------|--------|
| Open redirect | ✅ Auth validates redirect host against APP_URL host |
| Host header trust | ✅ app_url() prefers APP_URL over HTTP_HOST when configured |
| CSRF | ✅ Session-based |
| Cookie domain scope | ✅ Host-only (no wildcard) |
| CORS | No wildcard CORS found |
| Mixed content | External CDN only (HTTPS) |

---

## Quotation Module

**Not present in codebase** — no quotation routes, controllers, or views found. UAT quotation items are N/A until module exists.

---

## Migration Risk Assessment

| Risk | Level | Mitigation |
|------|-------|------------|
| Wrong APP_URL in config.php | **Critical** | Set `https://erp.bagdeenterprises.in` on deploy |
| Old /erp subfolder in APP_BASE_PATH | **High** | Set `APP_BASE_PATH` to empty string |
| Session lost after migration | Medium | Users re-login once; cookies are host-scoped |
| HTTPS cookie flag behind proxy | Medium | Add `request_is_https()` helper |
| Print assets 404 | Medium | Verify APP_URL + document root |
| Redirect loop | Low | Test HTTPS rule once |

---

## Required Production Actions (not in git)

1. Create cPanel subdomain `erp.bagdeenterprises.in` → point to ERP files
2. Edit production `config/config.php`:
   ```php
   define('APP_URL', 'https://erp.bagdeenterprises.in');
   define('APP_BASE_PATH', '');
   define('USE_PRETTY_URLS', true);
   ```
3. Keep `DEVELOPER_WEBSITE` as `https://bagdeenterprises.in`
4. Install SSL on erp subdomain
5. Optional: redirect old `bagdeenterprises.in/erp/*` → new subdomain (cPanel redirect rule)
6. Users must log in again on new subdomain (new session cookies)

---

## Files Requiring Code Updates (this migration)

| File | Change |
|------|--------|
| `config/config.sample.php` | ERP subdomain production example |
| `config/config.production.example.php` | **NEW** — production template |
| `install/install.php` | Help text examples |
| `app/Helpers/functions.php` | `request_is_https()` for proxy SSL |
| `app/Core/Session.php` | Use `request_is_https()` |
| `app/Core/Auth.php` | Use `request_is_https()` for remember cookie |
| `.htaccess` | HTTPS redirect |
| Dev tools | Default URL → erp subdomain |
| `tools/domain-migration-regression.php` | **NEW** |
| `docs/DOMAIN_MIGRATION_FINAL_AUDIT.md` | Post-change audit |

**NOT changing:** Business logic, routes, permissions, UI, accounting, DEVELOPER_WEBSITE.
