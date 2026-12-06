#!/usr/bin/env python3
"""Mirror masjidattaqwa.org into ./site as a static, locally-servable copy.

Every page and every same-site asset (CSS, JS, images, fonts, plus anything
referenced from CSS via url()/@import) is downloaded. Google Fonts are
localised too. Absolute links to the live origin are rewritten to
root-relative paths, so serve ./site from its root (see serve.py).

Live third-party widgets (prayer times, donation CRM) stay pointed at their
real services on purpose.
"""
import hashlib
import os
import re
import sys
from urllib.parse import urljoin, urlsplit, unquote

import requests

ORIGIN = "https://masjidattaqwa.org"
HOST = "masjidattaqwa.org"
ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "site")
ROOT = os.path.abspath(ROOT)
PAGES = ["/", "/home/", "/about/", "/programs/", "/contact/", "/donate/"]
# external hosts whose assets we copy locally (under /_ext/<host>/...)
LOCALISE_HOSTS = {"fonts.googleapis.com", "fonts.gstatic.com"}

S = requests.Session()
S.headers["User-Agent"] = ("Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) "
                           "AppleWebKit/537.36 (KHTML, like Gecko) "
                           "Chrome/131.0 Safari/537.36")

done = {}      # absolute url -> local root-relative path (or None if failed)
failed = []

URL_RE = re.compile(
    r"""(?:https?:)?(?://|\\/\\/)(?:www\.)?(masjidattaqwa\.org|fonts\.googleapis\.com|fonts\.gstatic\.com)"""
    r"""((?:\\/|/)[^\s"'<>()\\]*(?:\\/[^\s"'<>()\\]*)*)?""")
CSS_URL_RE = re.compile(r"""url\(\s*(['"]?)([^'")]+)\1\s*\)""")
CSS_IMPORT_RE = re.compile(r"""@import\s+(['"])([^'"]+)\1""")


def local_path(url):
    """Map an absolute URL to a root-relative local path."""
    p = urlsplit(url)
    path = unquote(p.path) or "/"
    if p.hostname and p.hostname not in (HOST, "www." + HOST):
        prefix = "/_ext/" + p.hostname
    else:
        prefix = ""
    if path.endswith("/"):
        path += "index.html"
    # Query strings that change content (google fonts css) get folded in.
    if p.query and p.hostname == "fonts.googleapis.com":
        h = hashlib.md5(p.query.encode()).hexdigest()[:10]
        path = path.rstrip("/") + "-" + h + ".css"
    return prefix + path


def save(rel, data):
    full = os.path.join(ROOT, rel.lstrip("/"))
    os.makedirs(os.path.dirname(full), exist_ok=True)
    with open(full, "wb") as f:
        f.write(data)


def fetch(url):
    try:
        r = S.get(url, timeout=30)
        if r.status_code == 200:
            return r
        failed.append((url, r.status_code))
    except requests.RequestException as e:
        failed.append((url, str(e)))
    return None


def is_page(url):
    p = urlsplit(url)
    return p.hostname in (HOST, "www." + HOST) and (p.path or "/") in PAGES


def should_download(url):
    p = urlsplit(url)
    if p.hostname in LOCALISE_HOSTS:
        return True
    if p.hostname not in (HOST, "www." + HOST):
        return False
    path = p.path
    return path.startswith(("/wp-content/", "/wp-includes/")) and not path.endswith("/")


def rewrite_ref(url):
    """Return the string to put in place of an absolute URL in a document."""
    p = urlsplit(url)
    if p.hostname in LOCALISE_HOSTS:
        return local_path(url)
    path = p.path or "/"
    q = ("?" + p.query) if p.query else ""
    f = ("#" + p.fragment) if p.fragment else ""
    return path + q + f


def download(url):
    url = url.split("#")[0]
    if url in done:
        return done[url]
    done[url] = None
    r = fetch(url)
    if r is None:
        return None
    rel = local_path(url)
    data = r.content
    ctype = r.headers.get("content-type", "")
    if rel.endswith(".css") or "text/css" in ctype:
        data = process_css(r.text, url).encode("utf-8")
    elif rel.endswith(".js") or "javascript" in ctype:
        data = process_text(r.text).encode("utf-8")
    save(rel, data)
    done[url] = rel
    return rel


def process_css(css, base):
    def fix(u):
        u = u.strip()
        if u.startswith(("data:", "#")):
            return None
        absu = urljoin(base, u)
        if should_download(absu):
            download(absu)
            return rewrite_ref(absu)
        return None

    def sub_url(m):
        new = fix(m.group(2))
        return m.group(0) if new is None else "url(%s%s%s)" % (m.group(1), new, m.group(1))

    def sub_import(m):
        new = fix(m.group(2))
        return m.group(0) if new is None else "@import %s%s%s" % (m.group(1), new, m.group(1))

    css = CSS_IMPORT_RE.sub(sub_import, css)
    return CSS_URL_RE.sub(sub_url, css)


def process_text(text):
    """Find absolute origin/font URLs in HTML/JS, download assets, rewrite."""
    def sub(m):
        raw = m.group(0)
        escaped = "\\/" in raw
        url = raw.replace("\\/", "/")
        if url.startswith("//"):
            url = "https:" + url
        url = url.replace("&#038;", "&").replace("&amp;", "&")
        if should_download(url):
            download(url)
        new = rewrite_ref(url)
        if escaped:
            new = new.replace("/", "\\/")
        # keep HTML entity encoding for query separators
        if "&#038;" in raw:
            new = new.replace("&", "&#038;")
        elif "&amp;" in raw:
            new = new.replace("&", "&amp;")
        return new
    return URL_RE.sub(sub, text)


def srcsets(html):
    """Ensure every candidate in srcset attributes is downloaded."""
    for m in re.finditer(r'srcset="([^"]+)"', html):
        for part in m.group(1).split(","):
            u = part.strip().split(" ")[0]
            if u.startswith("http") and should_download(u):
                download(u)


def main():
    os.makedirs(ROOT, exist_ok=True)
    for page in PAGES:
        url = ORIGIN + page
        print("page", url, flush=True)
        r = fetch(url)
        if r is None:
            continue
        html = r.text
        srcsets(html)
        html = process_text(html)
        save(local_path(url), html.encode("utf-8"))
    # second pass: assets referenced as relative paths inside JS/HTML that the
    # regex could not see are filled in lazily by serve.py
    print("\nassets:", sum(1 for v in done.values() if v))
    if failed:
        print("failed:")
        for u, why in failed:
            print("  ", why, u)


if __name__ == "__main__":
    sys.exit(main())
