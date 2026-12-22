import urllib.request, urllib.parse, http.cookiejar, re, ssl, sys

if sys.stdout and hasattr(sys.stdout, 'reconfigure'):
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')

BASE_URL = "https://erp.bagdeenterprises.in"
cj = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
opener.addheaders = [('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)')]

def get_page(url):
    req = urllib.request.Request(url)
    with opener.open(req) as resp:
        return resp.status, resp.read().decode('utf-8', errors='replace'), resp.geturl()

def post_page(url, data_dict):
    data = urllib.parse.urlencode(data_dict).encode('utf-8')
    req = urllib.request.Request(url, data=data)
    with opener.open(req) as resp:
        return resp.status, resp.read().decode('utf-8', errors='replace'), resp.geturl()

st, body, _ = get_page(f"{BASE_URL}/index.php?url=login")
csrf = re.search(r'name=["\']_csrf_token["\']\s+value=["\']([^"\']+)["\']', body).group(1)
action = re.search(r'<form[^>]+action=["\']([^"\']+)["\']', body).group(1)
if not action.startswith("http"):
    action = BASE_URL + ("" if action.startswith("/") else "/") + action

post_page(action, {
    "_csrf_token": csrf,
    "email": "ranjeet@bagdeenterprises.in",
    "password": "Strong@77"
})

for period_url, desc in [
    ("accounting/outstanding", "Default Period (This Month)"),
    ("accounting/outstanding&period=financial_year", "Financial Year"),
    ("accounting/outstanding&period=custom&from=2026-01-01&to=2026-12-31", "Custom All 2026")
]:
    st, body, u = get_page(f"{BASE_URL}/index.php?url={period_url}")
    print(f"\n=== {desc} ({u}) ===")
    stat = re.search(r'<div class="stat-info">\s*<h3>([^<]+)</h3>\s*<p>Total Outstanding</p>', body)
    print("  Card Total:", stat.group(1).strip() if stat else "N/A")
    table_match = re.search(r'<table class="table mb-0">(.*?)</table>', body, re.DOTALL)
    if table_match:
        t_rows = re.findall(r'<tr[^>]*>(.*?)</tr>', table_match.group(1), re.DOTALL)
        for tr in t_rows[1:]: # skip header
            cols = [re.sub(r'<[^>]+>', ' ', c).strip() for c in re.findall(r'<td[^>]*>(.*?)</td>', tr, re.DOTALL)]
            if cols:
                print("    *", " | ".join(cols))

