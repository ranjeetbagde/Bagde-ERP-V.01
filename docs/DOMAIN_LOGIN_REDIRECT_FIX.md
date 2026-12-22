# Domain Login Redirect Fix

**Date:** 2026-07-29  
**Severity:** Production (P0)  
**ERP URL:** `https://erp.bagdeenterprises.in`  
**Company website (unchanged):** `https://bagdeenterprises.in`

---

## Root cause

Production `config/config.php` still had **`APP_URL = https://bagdeenterprises.in`** (legacy apex domain) after the ERP was moved to the **`erp.`** subdomain.

`app_url()` in `app/Helpers/functions.php` always used the **host from `APP_URL`**, ignoring the request hostname. That poisoned every URL helper:

| Generated URL | Production value (before fix) |
|---------------|-------------------------------|
| `url('login')` | `https://bagdeenterprises.in/index.php?url=login` |
| `<meta name="base-url">` | `https://bagdeenterprises.in` |
| Post-login redirect | `https://bagdeenterprises.in/dashboard` |

### Live verification (before deploy)

```
GET https://erp.bagdeenterprises.in/login  → 200 (page loads on ERP host)
base-url meta: https://bagdeenterprises.in
form action:   https://bagdeenterprises.in/index.php?url=login
```

The login **page** was served on `erp.bagdeenterprises.in`, but the **form POST target** and all redirects pointed at the apex domain.

### Secondary issue

`Auth::resolveRedirectTarget()` returned **absolute URLs** for path-style `?redirect=` values (`return app_url() . $raw`), and `AuthController::login()` issued them via `header('Location: …')` without passing through `url()` again. That amplified the wrong host whenever `APP_URL` was stale.

---

## Exact source files

| File | Function | Lines (approx.) | Role |
|------|----------|-----------------|------|
| `app/Helpers/functions.php` | `app_url()` | 52–76 (old) | Used `APP_URL` host unconditionally |
| `app/Core/Auth.php` | `resolveRedirectTarget()` | 143–169 (old) | Returned `app_url() . $path` (absolute URL) |
| `app/Controllers/AuthController.php` | `login()` | 43–47 (old) | `header('Location: ' . $target)` for http URLs |
| `config/config.php` (production only) | `APP_URL` | — | Still `https://bagdeenterprises.in` |

`.htaccess` was **not** involved — no host-based rewrite to the apex domain.

---

## Fix applied

### 1. Centralized host resolution (`app/Helpers/functions.php`)

- Added `app_normalize_host()`, `app_trusted_hosts()`, `app_effective_host()`.
- Added `app_route_from_request_uri()` — converts `REQUEST_URI` / `?redirect=` to **relative routes only**.
- Updated `app_url()` to use `app_effective_host()`:
  - If `HTTP_HOST` is in `APP_TRUSTED_HOSTS` → use request host.
  - **Legacy migration:** if request is `erp.{domain}` and `APP_URL` host is `{domain}` → use request host (works even before production config is updated).

### 2. Auth redirect chain (`app/Core/Auth.php`)

- `resolveRedirectTarget()` → always returns a relative route via `app_route_from_request_uri()`.
- `loginUrlWithRedirect()` → stores path-only redirect (e.g. `dashboard`), not full `REQUEST_URI`.
- `requireGuest()` → always `header('Location: ' . url($target))`.

### 3. Login controller (`app/Controllers/AuthController.php`)

- Removed direct `header('Location: …')` for absolute URLs; always uses `$this->redirect($target)`.

### 4. Production config template (`config/config.production.example.php`)

```php
define('APP_URL', 'https://erp.bagdeenterprises.in');
define('APP_TRUSTED_HOSTS', 'erp.bagdeenterprises.in');
```

**Production action required:** update live `config/config.php` with the same values (especially `APP_URL` and `APP_TRUSTED_HOSTS`).

---

## Redirect chain

### Before fix

```
Browser: GET https://erp.bagdeenterprises.in/login
  → HTML form action: https://bagdeenterprises.in/index.php?url=login
Browser: POST https://bagdeenterprises.in/index.php?url=login  (wrong host)
  → 302 Location: https://bagdeenterprises.in/dashboard
```

### After fix (code deployed)

```
Browser: GET https://erp.bagdeenterprises.in/login
  → HTML form action: https://erp.bagdeenterprises.in/login
Browser: POST https://erp.bagdeenterprises.in/login
  → Auth::resolveRedirectTarget() → "dashboard"
  → Controller::redirect("dashboard")
  → 302 Location: https://erp.bagdeenterprises.in/dashboard
```

---

## Session cookies

No change required. Session cookies remain **host-only** (no `Domain=.bagdeenterprises.in`), which is correct for `erp.bagdeenterprises.in`.

---

## Regression

```bash
php tools/domain-login-regression.php
php tools/domain-login-regression.php --live   # after deploy
```

Simulated legacy config (`APP_URL` apex + `HTTP_HOST` erp) must pass before live probe.

---

## Remaining `bagdeenterprises.in` references (post-fix)

| Location | Classification | Action |
|----------|----------------|--------|
| `DEVELOPER_WEBSITE` in config samples | Company website | **Keep** |
| `Branding.php` fallback | Company website | **Keep** |
| `docs/*.md` historical notes | Documentation | **Keep** |
| `tools/debug-login.py`, `peek-prod-meta.py` | Dev tools (legacy apex) | Update separately if needed |
| Application runtime (controllers/views/JS) | — | **None** (URLs from `app_url()`) |

---

## Deployment checklist

1. Deploy code changes to `erp.bagdeenterprises.in`.
2. Update production `config/config.php`:
   - `APP_URL` → `https://erp.bagdeenterprises.in`
   - `APP_TRUSTED_HOSTS` → `erp.bagdeenterprises.in`
   - `APP_BASE_PATH` → `''`
3. Clear PHP opcache if enabled.
4. Run `php tools/domain-login-regression.php --live`.
5. Manual UAT: login, dashboard refresh, logout, internal navigation.
