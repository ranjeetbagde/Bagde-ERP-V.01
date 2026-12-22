import requests
import re

s = requests.Session()
r = s.get('https://erp.bagdeenterprises.in/login')
csrf_match = re.search(r'name=["\']_csrf_token["\']\s+value=["\']([^"\']+)["\']', r.text)
csrf = csrf_match.group(1) if csrf_match else ''

p = s.post(
    'https://erp.bagdeenterprises.in/index.php?url=login',
    data={'_csrf_token': csrf, 'email': 'admin@bagdeerp.com', 'password': 'admin123'},
    allow_redirects=True,
    timeout=15
)
print("Final URL:", p.url)
print("Page length:", len(p.text))
alerts = re.findall(r'<div[^>]*class=["\'][^"\']*alert[^"\']*["\'][^>]*>(.*?)</div>', p.text, re.DOTALL)
print("Alerts found:", [re.sub(r'<[^>]+>', '', a).strip() for a in alerts])
