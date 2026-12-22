#!/usr/bin/env python3
"""Temporary production login redirect probe (no credentials required for page/meta check)."""
import re
import sys

import requests

BASE = sys.argv[1] if len(sys.argv) > 1 else "https://erp.bagdeenterprises.in"


def main() -> None:
    s = requests.Session()
    r = s.get(f"{BASE}/login", timeout=30, allow_redirects=True)
    print("GET login final URL:", r.url)
    print("Status:", r.status_code)

    m = re.search(r'name="base-url"\s+content="([^"]+)"', r.text)
    print("base-url meta:", m.group(1) if m else "NONE")

    form = re.search(r'<form[^>]+action="([^"]+)"', r.text)
    print("form action:", form.group(1) if form else "NONE")

    csrf = re.search(r'name="_csrf_token"\s+value="([^"]+)"', r.text)
    if csrf and form:
        post = s.post(
            form.group(1),
            data={"_csrf_token": csrf.group(1), "email": "test@test.com", "password": "wrong"},
            allow_redirects=False,
            timeout=30,
        )
        print("POST wrong creds:", post.status_code, "Location:", post.headers.get("Location"))


if __name__ == "__main__":
    main()
