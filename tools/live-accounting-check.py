import urllib.request
import urllib.parse
import http.cookiejar
import re
import ssl
import sys

if sys.stdout and hasattr(sys.stdout, 'reconfigure'):
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')

BASE_URL = "https://erp.bagdeenterprises.in"
LOGIN_EMAIL = "ranjeet@bagdeenterprises.in"
LOGIN_PASS = "Strong@77"

cj = http.cookiejar.CookieJar()
ctx = ssl.create_default_context()
opener = urllib.request.build_opener(
    urllib.request.HTTPCookieProcessor(cj),
    urllib.request.HTTPSHandler(context=ctx)
)
opener.addheaders = [
    ('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'),
]

def get_page(url):
    req = urllib.request.Request(url)
    try:
        with opener.open(req) as resp:
            body = resp.read().decode('utf-8', errors='replace')
            return resp.status, body, resp.geturl()
    except urllib.error.HTTPError as e:
        body = e.read().decode('utf-8', errors='replace')
        return e.code, body, e.geturl()
    except Exception as e:
        return None, str(e), url

def post_page(url, data_dict):
    data = urllib.parse.urlencode(data_dict).encode('utf-8')
    req = urllib.request.Request(url, data=data)
    try:
        with opener.open(req) as resp:
            body = resp.read().decode('utf-8', errors='replace')
            return resp.status, body, resp.geturl()
    except urllib.error.HTTPError as e:
        body = e.read().decode('utf-8', errors='replace')
        return e.code, body, e.geturl()
    except Exception as e:
        return None, str(e), url

def strip_tags(html):
    return re.sub(r'<[^>]+>', ' ', html).strip()

print("Logging in...")
st, body, _ = get_page(f"{BASE_URL}/index.php?url=login")
csrf = re.search(r'name=["\']_csrf_token["\']\s+value=["\']([^"\']+)["\']', body)
csrf_token = csrf.group(1) if csrf else ""
post_page(f"{BASE_URL}/index.php?url=login", {
    "_csrf_token": csrf_token,
    "email": LOGIN_EMAIL,
    "password": LOGIN_PASS
})

print("\n========================================================")
print("1. FINANCIAL INTEGRITY AUDIT (?run=1)")
print("========================================================")
st, body, _ = get_page(f"{BASE_URL}/index.php?url=accounting/financial-reconciliation&run=1")
# Check summary
summary_match = re.search(r'Total issues.*?Critical:.*?Warning:.*', body, re.IGNORECASE)
if summary_match:
    print(strip_tags(summary_match.group(0)))
else:
    # Look for alerts or badges
    m = re.findall(r'<div class="alert [^"]*">(.*?)</div>', body, re.DOTALL)
    for alert in m:
        t = strip_tags(alert)
        if "financial" in t.lower() or "issue" in t.lower() or "pass" in t.lower() or "audit" in t.lower():
            print("ALERT:", t)

# Extract category issue counts and table rows
rows = re.findall(r'<tr[^>]*>\s*<td[^>]*>(.*?)</td>\s*<td[^>]*>(.*?)</td>\s*<td[^>]*>(.*?)</td>\s*<td[^>]*>(.*?)</td>', body, re.DOTALL)
if rows:
    print(f"\nFound {len(rows)} table entries:")
    for r in rows[:15]:
        print("  -", " | ".join(strip_tags(c) for c in r))

print("\n========================================================")
print("2. RECONCILIATION SUMMARY (accounting/reconciliation)")
print("========================================================")
st, body, _ = get_page(f"{BASE_URL}/index.php?url=accounting/reconciliation")
# Check overall status
m = re.search(r'<strong>(OVERALL PASS|RECONCILIATION ISSUES DETECTED)</strong>(.*?)(?:</div>|\n)', body, re.DOTALL)
if m:
    print(m.group(1))
    print(strip_tags(m.group(2)))

# Stat cards
stats = re.findall(r'<div class="stat-info">\s*<h3>([^<]+)</h3>\s*<p>([^<]+)</p>', body)
for val, label in stats:
    print(f"  {label.strip()}: {val.strip()}")

# Failed system checks
failed_checks = re.findall(r'<span class="badge bg-danger">\s*FAIL\s*</span>\s*</td>\s*<td>(.*?)</td>\s*<td[^>]*>(.*?)</td>', body, re.DOTALL)
if failed_checks:
    print("\nFAILED SYSTEM / KPI CHECKS:")
    for label, detail in failed_checks:
        print(f"  [X] {strip_tags(label)}: {strip_tags(detail)}")
else:
    print("\nAll system & KPI checks: PASS")

# Failed invoices
failed_invoices = re.findall(r'<tr class="table-danger">(.*?)</tr>', body, re.DOTALL)
if failed_invoices:
    print(f"\nFAILED INVOICES: {len(failed_invoices)}")
    for fi in failed_invoices[:10]:
        cols = re.findall(r'<td[^>]*>(.*?)</td>', fi, re.DOTALL)
        if len(cols) >= 10:
            inv_no = strip_tags(cols[1])
            cust = strip_tags(cols[2])
            tot = strip_tags(cols[5])
            rec = strip_tags(cols[6])
            bal = strip_tags(cols[7])
            checks = strip_tags(cols[9])
            print(f"  Invoice {inv_no} ({cust}): Total={tot}, Rec={rec}, Bal={bal} -> Issues: {checks}")
else:
    print("No failed invoices!")

print("\n========================================================")
print("3. CUSTOMER ACCOUNTING REPAIR SCAN (?customer_id=)")
print("========================================================")
st, body, _ = get_page(f"{BASE_URL}/index.php?url=accounting/customer-repair&customer_id=")
if "Affected Customers" in body:
    aff_match = re.search(r'Affected Customers\s*\(([0-9]+)\)', body)
    count = aff_match.group(1) if aff_match else "?"
    print(f"Found {count} Affected Customers with Discrepancies:")
    # Extract affected table rows
    aff_rows = re.findall(r'<tr>\s*<td>(.*?)</td>\s*<td class="text-end">(.*?)</td>\s*<td class="text-end">(.*?)</td>\s*<td class="text-end[^"]*">(.*?)</td>\s*<td>(.*?)</td>', body, re.DOTALL)
    for r in aff_rows:
        cust = strip_tags(r[0])
        curr = strip_tags(r[1])
        exp = strip_tags(r[2])
        diff = strip_tags(r[3])
        issues = strip_tags(r[4])
        print(f"  - Customer: {cust:25} Current: {curr:>12} Expected: {exp:>12} Diff: {diff:>12} Issues: {issues}")
else:
    # Check info
    if "no discrepancies detected" in body:
        print("Scan complete — no customer discrepancies detected!")
    else:
        print("Customer repair scan result: No affected table found.")

print("\n========================================================")
print("4. PAYMENT INTEGRITY AUDIT (accounting/payment-integrity)")
print("========================================================")
st, body, _ = get_page(f"{BASE_URL}/index.php?url=accounting/payment-integrity")
# Look for issues table or messages
if "No payment integrity issues detected" in body:
    print("No payment integrity issues detected.")
else:
    p_issues = re.findall(r'<tr[^>]*>\s*<td>(.*?)</td>\s*<td>(.*?)</td>\s*<td>(.*?)</td>\s*<td>(.*?)</td>\s*<td>(.*?)</td>', body, re.DOTALL)
    if p_issues:
        print(f"Payment integrity issues found ({len(p_issues)} rows):")
        for r in p_issues[:10]:
            print("  -", " | ".join(strip_tags(c) for c in r))
    else:
        # Check alerts
        alerts = re.findall(r'<div class="alert [^"]*">(.*?)</div>', body, re.DOTALL)
        for a in alerts:
            print("  Alert:", strip_tags(a))

print("\n========================================================")
print("5. SYSTEM HEALTH (settings/health)")
print("========================================================")
st, body, _ = get_page(f"{BASE_URL}/index.php?url=settings/health")
health_items = re.findall(r'<div class="health-item[^"]*">(.*?)</div>', body, re.DOTALL)
if health_items:
    for h in health_items:
        print("  -", strip_tags(h))
else:
    # Look for status badges or alerts
    badges = re.findall(r'(Database|Schema|Migrations|Storage|Permissions).*?(PASS|OK|FAIL|WARNING|ERROR|Success)', body, re.IGNORECASE | re.DOTALL)
    for b in badges[:10]:
        print("  -", strip_tags(b[0]), ":", strip_tags(b[1]))

print("\n========================================================")
