#!/usr/bin/env python3
"""Serve the mirrored site at http://localhost:8000 (or the port given).

If a /wp-content/ or /wp-includes/ file is missing locally (e.g. a script
chunk Elementor loads at runtime), it is fetched once from the live site,
saved into ./site, and served — so browsing fills any gaps in the mirror.
Pass --offline to disable that.
"""
import http.server
import os
import sys
from urllib.parse import urlsplit, unquote

import requests

ORIGIN = "https://masjidattaqwa.org"
ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "site"))
OFFLINE = "--offline" in sys.argv
args = [a for a in sys.argv[1:] if not a.startswith("--")]
PORT = int(args[0]) if args else 8000
# the live host rejects non-browser user agents (HTTP 406)
UA = ("Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 "
      "(KHTML, like Gecko) Chrome/131.0 Safari/537.36")


class Handler(http.server.SimpleHTTPRequestHandler):
    def __init__(self, *a, **kw):
        super().__init__(*a, directory=ROOT, **kw)

    def _fill(self):
        path = unquote(urlsplit(self.path).path)
        if OFFLINE or not path.startswith(("/wp-content/", "/wp-includes/")):
            return
        full = os.path.normpath(os.path.join(ROOT, path.lstrip("/")))
        if not full.startswith(ROOT) or os.path.exists(full):
            return
        try:
            r = requests.get(ORIGIN + path, timeout=30, headers={"User-Agent": UA})
        except requests.RequestException:
            return
        if r.status_code == 200:
            os.makedirs(os.path.dirname(full), exist_ok=True)
            with open(full, "wb") as f:
                f.write(r.content)
            sys.stderr.write("filled %s\n" % path)

    def do_GET(self):
        self._fill()
        super().do_GET()

    def do_HEAD(self):
        self._fill()
        super().do_HEAD()


if __name__ == "__main__":
    print("Serving %s at http://localhost:%d%s" % (ROOT, PORT, " (offline)" if OFFLINE else ""))
    http.server.ThreadingHTTPServer(("127.0.0.1", PORT), Handler).serve_forever()
