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
opener.addheaders = [('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)')]

def get_page(url):
    req = urllib.request.Request(url)
    try:
        with opener.open(req) as resp:
            return resp.status, resp.read().decode('utf-8', errors='replace'), resp.geturl()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', errors='replace'), e.geturl()
    except Exception as e:
        return None, str(e), url

def post_page(url, data_dict):
    data = urllib.parse.urlencode(data_dict).encode('utf-8')
    req = urllib.request.Request(url, data=data)
    try:
        with opener.open(req) as resp:
            return resp.status, resp.read().decode('utf-8', errors='replace'), resp.geturl()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', errors='replace'), e.geturl()
    except Exception as e:
        return None, str(e), url

def strip_tags(html):
    return re.sub(r'<[^>]+>', ' ', html).strip()

print("Logging in...")
st, body, _ = get_page(f"{BASE_URL}/index.php?url=login")
csrf = re.search(r'name=["\']_csrf_token["\']\s+value=["\']([^"\']+)["\']', body)
csrf_token = csrf.group(1) if csrf else ""

action_match = re.search(r'<form[^>]+action=["\']([^"\']+)["\']', body)
action = action_match.group(1) if action_match else "/index.php?url=login"
if not action.startswith("http"):
    action = BASE_URL + ("" if action.startswith("/") else "/") + action

post_page(action, {
    "_csrf_token": csrf_token,
    "email": LOGIN_EMAIL,
    "password": LOGIN_PASS
})

pages = [
    ("accounting/income", "Income Statement"),
    ("accounting/expenses", "Expenses"),
    ("accounting/cash-book", "Cash Book"),
    ("accounting/bank-book", "Bank Book"),
    ("accounting/day-book", "Day Book"),
    ("accounting/outstanding", "Outstanding"),
    ("accounting/advances", "Customer Advances"),
    ("accounting/invoice-payments", "Invoice Payments"),
    ("accounting/corrections", "Corrections"),
    ("accounting/audit-log", "Audit Log"),
    ("reports/profit", "Profit Report"),
    ("reports/outstanding", "Reports Outstanding"),
]

print("\n--- Auditing Accounting Views & Balances ---")
for ep, title in pages:
    st, body, final_url = get_page(f"{BASE_URL}/index.php?url={ep}")
    print(f"\n[{title}] ({ep}) -> HTTP {st}")
    
    # Check for PHP errors / notices / warnings
    php_errors = re.findall(r'(Fatal error|Warning|Notice|Parse error|Exception|SQLSTATE\[[0-9A-Z]+\]):.*?(?:<br|\n)', body, re.IGNORECASE)
    if php_errors:
        print(f"   [!] PHP Errors: {php_errors}")
        
    # Check for alerts
    alerts = re.findall(r'<div class="alert [^"]*">(.*?)</div>', body, re.DOTALL)
    for a in alerts:
        clean_a = strip_tags(a)
        if clean_a:
            print(f"   Alert: {clean_a}")
            
    # Extract stat cards
    stats = re.findall(r'<div class="stat-info">\s*<h3>([^<]+)</h3>\s*<p>([^<]+)</p>', body)
    if stats:
        for val, lbl in stats:
            print(f"   KPI: {lbl.strip()} = {val.strip()}")

print("\n--- Check Completed ---")
