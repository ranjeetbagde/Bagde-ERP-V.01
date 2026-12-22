import requests
import re
import sys
import json

BASE_URL = "https://erp.bagdeenterprises.in"
s = requests.Session()

def get_csrf(html):
    m = re.search(r'name=["\']_csrf_token["\']\s+value=["\']([^"\']+)["\']', html)
    if m:
        return m.group(1)
    m = re.search(r'meta\s+name=["\']csrf-token["\']\s+content=["\']([^"\']+)["\']', html)
    return m.group(1) if m else ""

print("--- 1. Testing Login Page & Authentication ---")
r = s.get(f"{BASE_URL}/index.php?url=login", timeout=15)
print(f"GET /login -> Status: {r.status_code}")
csrf = get_csrf(r.text)
print(f"CSRF Token: {csrf[:16]}...")

post = s.post(
    f"{BASE_URL}/index.php?url=login",
    data={"_csrf_token": csrf, "email": "admin@bagdeerp.com", "password": "admin123"},
    allow_redirects=False,
    timeout=15
)
print(f"POST /login -> Status: {post.status_code}, Location: {post.headers.get('Location')}")

r_dash = s.get(f"{BASE_URL}/index.php?url=dashboard", timeout=15)
print(f"GET /dashboard -> Status: {r_dash.status_code}, Logged in: {'Logout' in r_dash.text or 'admin' in r_dash.text.lower()}")

routes = [
    ("Dashboard", "dashboard"),
    ("Customers Index", "customers"),
    ("Customer Create Form", "customers/create"),
    ("Customer Ledger View", "customers/ledger/1"),
    ("Orders Index", "orders"),
    ("Order Create Form", "orders/create"),
    ("Trips Index", "trips"),
    ("Trip Create Form", "trips/create"),
    ("Invoices Index", "invoices"),
    ("Invoice Create Form", "invoices/create"),
    ("Invoice Preview", "invoices/create?order_id=1"),
    ("Payments Index", "payments"),
    ("Payment Create Form", "payments/create"),
    ("Diesel Index", "diesel"),
    ("Diesel Create Form", "diesel/create"),
    ("Drivers Index", "drivers"),
    ("Driver Create Form", "drivers/create"),
    ("Labour Index", "labour"),
    ("Labour Create Form", "labour/create"),
    ("Labour Payments Index", "labour-payments"),
    ("Expenses Index", "expenses"),
    ("Expense Create Form", "expenses/create"),
    ("Challans Index", "challans"),
    ("Challan Create Form", "challans/create"),
    ("Accounting Index", "accounting"),
    ("Cash Book", "accounting/cash-book"),
    ("Bank Book", "accounting/bank-book"),
    ("Day Book", "accounting/day-book"),
    ("Ledger View", "accounting/ledger"),
    ("Profit & Loss", "reports/profit"),
    ("Reports Index", "reports"),
    ("Daily Report", "reports/daily"),
    ("Weekly Report", "reports/weekly"),
    ("Monthly Report", "reports/monthly"),
    ("Yearly Report", "reports/yearly"),
    ("Customer Report", "reports/customer"),
    ("Driver Report", "reports/driver"),
    ("Labour Report", "reports/labour"),
    ("Diesel Report", "reports/diesel"),
    ("Vehicle Report", "reports/vehicle"),
    ("Outstanding Report", "reports/outstanding"),
    ("Trip Report", "reports/trip"),
    ("Reconciliation", "reports/reconciliation"),
    ("Settings Index", "settings"),
    ("Settings Backup", "settings/backup"),
    ("Settings Users", "settings/users"),
    ("Settings Roles", "settings/roles"),
    ("Settings Logs", "settings/logs"),
    ("Settings Health", "settings/health"),
]

print("\n--- 2. Route Accessibility & Response Audit ---")
failures = []
for name, route in routes:
    url = f"{BASE_URL}/index.php?url={route}"
    res = s.get(url, timeout=15)
    has_error = (
        res.status_code != 200 or
        "Fatal error" in res.text or
        "Uncaught " in res.text or
        "SQLSTATE" in res.text or
        "404 Not Found" in res.text or
        "500 Internal Server Error" in res.text
    )
    status_str = "FAIL" if has_error else "PASS"
    print(f"[{status_str}] {name} ({route}) -> HTTP {res.status_code} (Length: {len(res.text)})")
    if has_error:
        failures.append((name, route, res.status_code, res.text[:200]))

print(f"\nTotal tested: {len(routes)}, Failures: {len(failures)}")
