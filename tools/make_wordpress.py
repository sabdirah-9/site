#!/usr/bin/env python3
"""Package the static site as the WordPress plugin dist/attaqwa-site.zip.

The static site (src/ -> new-site/) stays the single source. This script:
  1. rebuilds new-site/*.html (tools/build.py);
  2. splits each page's <main> into its top-level sections -> data/pages.json
     (the plugin turns each section into an Elementor container + HTML widget);
  3. takes the header and footer from the layout -> parts/header.html, parts/footer.html;
  4. rewrites links: about.html -> {{home}}/about/, assets/... -> {{assets}}/...
     (the plugin fills in the site's own addresses);
  5. puts the two forms' places as slots the plugin fills with Elementor forms:
     <div data-attaqwa-slot="contact-form"></div>, <div data-attaqwa-slot="signup-form"></div>;
  6. copies the plugin code (wordpress-preview/plugin/attaqwa-site/), site.css, site.js,
     the bundled prayer times and only the images the pages use; stamps a build id;
  7. writes dist/attaqwa-site/ and dist/attaqwa-site.zip.

Run:  python3 tools/make_wordpress.py
"""
import hashlib
import html as htmllib
import json
import os
import re
import shutil
import sys
import zipfile
from html.parser import HTMLParser

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
SITE = os.path.join(ROOT, "new-site")
PLUGIN_SRC = os.path.join(ROOT, "wordpress-preview", "plugin", "attaqwa-site")
DIST = os.path.join(ROOT, "dist")
OUT = os.path.join(DIST, "attaqwa-site")

# key (file name), WordPress page title, real address after the switch, in menu order
PAGES = [
    ("index", "Home", "home"),
    ("prayer-times", "Prayer Times", "prayer-times"),
    ("about", "About", "about"),
    ("programs", "Programs", "programs"),
    ("expansion", "Expansion", "expansion"),
    ("contact", "Contact", "contact"),
    ("donate", "Donate", "donate"),
]
KEYS = [p[0] for p in PAGES]
# always shipped: link preview image, icons, logo for search engines, print sheet images
ALWAYS_IMAGES = ["og-image.jpg", "favicon.png", "apple-touch-icon.png", "logo-dark.png", "logo-light.png", "qr-donate.svg"]
VOID = {"area", "base", "br", "col", "embed", "hr", "img", "input", "link", "meta", "source", "track", "wbr"}


def fail(msg):
    sys.exit("make_wordpress: " + msg)


class TopLevel(HTMLParser):
    """Start/end offsets of the top-level elements of an HTML fragment."""

    def __init__(self, text):
        super().__init__(convert_charrefs=False)
        self.text, self.depth, self.start, self.blocks = text, 0, None, []
        self.lines = [0] + [i + 1 for i, c in enumerate(text) if c == "\n"]

    def pos(self):
        line, col = self.getpos()
        return self.lines[line - 1] + col

    def handle_starttag(self, tag, attrs):
        if tag in VOID:
            if self.depth == 0:
                o = self.pos()
                self.blocks.append((o, o + len(self.get_starttag_text())))
            return
        if self.depth == 0:
            self.start = self.pos()
        self.depth += 1

    def handle_startendtag(self, tag, attrs):
        if self.depth == 0:
            o = self.pos()
            self.blocks.append((o, o + len(self.get_starttag_text())))

    def handle_endtag(self, tag):
        if tag in VOID:
            return
        self.depth -= 1
        if self.depth < 0:
            fail("unbalanced </%s> at offset %d" % (tag, self.pos()))
        if self.depth == 0:
            o = self.pos()
            self.blocks.append((self.start, self.text.index(">", o) + 1))


def split_top_level(fragment, where):
    p = TopLevel(fragment)
    p.feed(fragment)
    p.close()
    if p.depth != 0:
        fail("%s: unclosed element in <main>" % where)
    # everything between blocks must be whitespace or comments (comments are dropped)
    last = 0
    for a, b in p.blocks + [(len(fragment), len(fragment))]:
        gap = re.sub(r"<!--.*?-->", "", fragment[last:a], flags=re.S)
        if gap.strip():
            fail("%s: text outside any element in <main>: %r" % (where, gap.strip()[:80]))
        last = b
    return [fragment[a:b] for a, b in p.blocks]


def label_for(block):
    """Name shown for the section in Elementor's Navigator: its first heading."""
    for pattern in (r"<h[12][^>]*>(.*?)</h[12]>", r"<h3[^>]*>(.*?)</h3>", r'class="eyebrow"[^>]*>(.*?)<'):
        m = re.search(pattern, block, re.S)
        text = " ".join(htmllib.unescape(re.sub(r"<[^>]+>", " ", m.group(1))).split()) if m else ""
        if text:
            return text[:60]
    if "data-print-sheet" in block:
        return "Printable timetable"
    m = re.search(r'class="([^"]+)"', block)
    return m.group(1) if m else "Section"


def fix_links(text, where):
    keys = "|".join(re.escape(k) for k in KEYS)

    def page(m):
        key, frag = m.group(1), m.group(2) or ""
        return 'href="%s%s"' % ("{{home}}/" if key == "index" else "{{home}}/%s/" % key, frag)

    text = re.sub(r'href="(%s)\.html(#[^"]*)?"' % keys, page, text)
    text = re.sub(r'((?:src|href|poster)=")assets/', r"\1{{assets}}/", text)
    text = re.sub(r'srcset="([^"]*)"',
                  lambda m: 'srcset="%s"' % re.sub(r"(^|,\s*)assets/", r"\1{{assets}}/", m.group(1)), text)
    # nothing relative may be left: WordPress addresses differ from the static files
    for attr, url in re.findall(r'\b(href|src|srcset|action|poster)="([^"]*)"', text):
        if not re.match(r"(\{\{home\}\}|\{\{assets\}\}|https?://|#|mailto:|tel:|data:)", url):
            fail("%s: relative %s=%r left after rewriting" % (where, attr, url))
    return text


def read(path):
    with open(path, encoding="utf-8") as f:
        return f.read()


def layout_parts(page_html, where):
    head = re.search(r'(<div class="announce".*?</header>)', page_html, re.S)
    foot = re.search(r'(<footer class="footer">.*?)\s*<script src="data/prayer-times', page_html, re.S)
    if not head or not foot:
        fail("%s: header or footer not found" % where)
    header = head.group(1).replace(' aria-current="page"', "")
    footer = re.sub(r"\s*<!--.*?-->", "", foot.group(1), flags=re.S)
    footer, n = re.subn(r'<form class="signup-form" data-signup-preview>.*?</form>',
                        '<div data-attaqwa-slot="signup-form"></div>', footer, flags=re.S)
    if n != 1:
        fail("%s: footer sign-up form not found" % where)
    return fix_links(header, where + " header"), fix_links(footer, where + " footer")


def main():
    sys.path.insert(0, os.path.join(ROOT, "tools"))
    import build  # noqa: E402  (tools/build.py)
    build.main()

    pages, parts = [], None
    for order, (key, title, slug) in enumerate(PAGES):
        where = key + ".html"
        h = read(os.path.join(SITE, where))
        doc_title = htmllib.unescape(re.search(r"<title>(.*?)</title>", h, re.S).group(1).strip())
        desc_m = re.search(r'<meta name="description" content="([^"]*)"', h)
        description = htmllib.unescape(desc_m.group(1)) if desc_m else ""
        main_m = re.search(r'<main id="main">(.*)</main>', h, re.S)
        if not main_m:
            fail(where + ": no <main>")
        body = main_m.group(1)
        if key == "contact":
            body, n = re.subn(r'<form class="form"[^>]*>.*?</form>', '<div data-attaqwa-slot="contact-form"></div>', body, flags=re.S)
            if n != 1:
                fail("contact.html: contact form not found")
        sections = [{"label": label_for(b), "html": fix_links(b, where)} for b in split_top_level(body, where)]
        if not sections:
            fail(where + ": no sections")
        pages.append({
            "key": key, "title": title, "slug": slug, "draft_slug": "new-" + slug, "order": order,
            "doc_title": doc_title, "description": description, "sections": sections,
        })
        these = layout_parts(h, where)
        if parts is None:
            parts = these
        elif these != parts:
            fail(where + ": header/footer differ from index.html (aria-current aside)")

    data = {"pages": pages}
    data["version"] = hashlib.md5(json.dumps(data, sort_keys=True).encode()).hexdigest()[:12]

    # ---- assemble the plugin folder ----
    if os.path.isdir(OUT):
        shutil.rmtree(OUT)
    shutil.copytree(PLUGIN_SRC, OUT, ignore=shutil.ignore_patterns(".DS_Store", "*.orig", "*.bak"))
    for rel in ("assets/css/site.css", "assets/js/site.js", "data/prayer-times.js"):
        os.makedirs(os.path.dirname(os.path.join(OUT, rel)), exist_ok=True)
        shutil.copy2(os.path.join(SITE, rel), os.path.join(OUT, rel))
    os.makedirs(os.path.join(OUT, "parts"), exist_ok=True)
    with open(os.path.join(OUT, "parts", "header.html"), "w", encoding="utf-8") as f:
        f.write(parts[0] + "\n")
    with open(os.path.join(OUT, "parts", "footer.html"), "w", encoding="utf-8") as f:
        f.write(parts[1] + "\n")
    with open(os.path.join(OUT, "data", "pages.json"), "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, indent=1)

    # only the images something refers to
    used = set(ALWAYS_IMAGES)
    texts = [parts[0], parts[1], read(os.path.join(SITE, "assets/js/site.js"))]
    texts += [s["html"] for p in pages for s in p["sections"]]
    for t in texts:
        used.update(re.findall(r"img/([A-Za-z0-9._-]+\.(?:webp|jpe?g|png|svg|gif))", t))
    os.makedirs(os.path.join(OUT, "assets", "img"), exist_ok=True)
    for name in sorted(used):
        src = os.path.join(SITE, "assets", "img", name)
        if not os.path.isfile(src):
            fail("image not found: " + name)
        shutil.copy2(src, os.path.join(OUT, "assets", "img", name))

    # build id: a hash of everything shipped, used as the version of site.css/site.js
    digest = hashlib.md5()
    for dirpath, _, files in sorted(os.walk(OUT)):
        for name in sorted(files):
            with open(os.path.join(dirpath, name), "rb") as f:
                digest.update(name.encode() + f.read())
    build_id = digest.hexdigest()[:10]
    main_php = os.path.join(OUT, "attaqwa-site.php")
    src = read(main_php)
    stamped = src.replace("define('ATTAQWA_BUILD', 'dev');", "define('ATTAQWA_BUILD', '%s');" % build_id)
    if stamped == src:
        fail("could not stamp the build id in attaqwa-site.php")
    with open(main_php, "w", encoding="utf-8") as f:
        f.write(stamped)

    zip_path = os.path.join(DIST, "attaqwa-site.zip")
    if os.path.exists(zip_path):
        os.remove(zip_path)
    with zipfile.ZipFile(zip_path, "w", zipfile.ZIP_DEFLATED) as z:
        for dirpath, _, files in sorted(os.walk(OUT)):
            for name in sorted(files):
                full = os.path.join(dirpath, name)
                z.write(full, os.path.relpath(full, DIST))

    size = os.path.getsize(zip_path)
    print("pages: " + ", ".join("%s (%d sections)" % (p["key"], len(p["sections"])) for p in pages))
    print("images: %d   build: %s   pages.json version: %s" % (len(used), build_id, data["version"]))
    print("wrote %s (%.1f MB)" % (os.path.relpath(zip_path, ROOT), size / 1048576))


if __name__ == "__main__":
    main()
