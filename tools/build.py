#!/usr/bin/env python3
"""Build new-site/*.html from src/pages/*.html + src/_layout.html.

Page files start with a metadata comment:
    <!-- title: About Us | description: ... -->

Placeholders inside pages:
    {{img name | alt text | class | sizes | eager}}  -> responsive <img> (WebP 800/1600)
    {{icon name}}                                   -> inline SVG icon

Run:  python3 tools/build.py
"""
import os
import re
import struct

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
SRC = os.path.join(ROOT, "src")
OUT = os.path.join(ROOT, "new-site")
IMG = os.path.join(OUT, "assets", "img")

# Full web address of the live site. Link previews (iMessage, WhatsApp, Facebook)
# need absolute URLs. Change this to https://masjidattaqwa.org when the domain moves.
SITE_URL = "https://masjidbeta1.netlify.app"

NAV = [("index", "Home"), ("prayer-times", "Prayer Times"), ("about", "About"),
       ("programs", "Programs"), ("expansion", "Expansion"), ("contact", "Contact")]

ICONS = {  # Material Symbols–style paths, 24x24
    "clock": "M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zm.5-13H11v6l5.2 3.2.8-1.3-4.5-2.7z",
    "book": "M18 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2zM9 4h2v5l-1-.75L9 9zm9 16H6V4h1v9l3-2.25L13 13V4h5z",
    "people": "M16 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm-8 0a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5C15 14.17 10.33 13 8 13zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z",
    "heart": "M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54z",
    "phone": "M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1A17 17 0 0 1 3 4c0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02z",
    "mail": "M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5z",
    "pin": "M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5z",
    "card": "M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 14H4v-6h16zm0-10H4V6h16z",
    "send": "M2.01 21 23 12 2.01 3 2 10l15 2-15 2z",
    "doc": "M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zm-1 7V3.5L18.5 9zM8 13h8v2H8zm0 4h5v2H8z",
    "work": "M20 7h-4V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2H4a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2zm-6 0h-4V5h4z",
    "school": "M12 3 1 9l11 6 9-4.91V17h2V9zM5 13.18v4L12 21l7-3.82v-4L12 17z",
    "star": "M12 2l2.4 7.4H22l-6.2 4.5 2.4 7.4L12 16.8l-6.2 4.5 2.4-7.4L2 9.4h7.6z",
    "globe": "M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm6.93 6h-2.95a15.65 15.65 0 0 0-1.38-3.56A8.03 8.03 0 0 1 18.93 8zM12 4.04c.83 1.2 1.48 2.53 1.91 3.96h-3.82c.43-1.43 1.08-2.76 1.91-3.96zM4.26 14a8.2 8.2 0 0 1 0-4h3.38a16.5 16.5 0 0 0 0 4zm.82 2h2.95c.32 1.25.78 2.45 1.38 3.56A7.99 7.99 0 0 1 5.08 16zM8.03 8H5.08a7.99 7.99 0 0 1 4.33-3.56A15.65 15.65 0 0 0 8.03 8zM12 19.96c-.83-1.2-1.48-2.53-1.91-3.96h3.82c-.43 1.43-1.08 2.76-1.91 3.96zM14.34 14H9.66a14.7 14.7 0 0 1 0-4h4.68a14.7 14.7 0 0 1 0 4zm.25 5.56c.6-1.11 1.06-2.31 1.38-3.56h2.95a8.03 8.03 0 0 1-4.33 3.56zM16.36 14a16.5 16.5 0 0 0 0-4h3.38a8.2 8.2 0 0 1 0 4z",
    "home": "M12 3 2 12h3v8h6v-6h2v6h6v-8h3z",
    "check": "M9 16.17 4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z",
}


def webp_size(path):
    """Width/height of a WebP file without external libraries."""
    with open(path, "rb") as f:
        d = f.read(40)
    chunk = d[12:16]
    if chunk == b"VP8X":
        w = 1 + int.from_bytes(d[24:27], "little")
        h = 1 + int.from_bytes(d[27:30], "little")
    elif chunk == b"VP8 ":
        w, h = struct.unpack("<HH", d[26:30])
        w &= 0x3FFF; h &= 0x3FFF
    else:  # VP8L
        b = d[21:25]
        w = 1 + (((b[1] & 0x3F) << 8) | b[0])
        h = 1 + (((b[3] & 0xF) << 10) | (b[2] << 2) | ((b[1] & 0xC0) >> 6))
    return w, h


def img_tag(m):
    parts = [p.strip() for p in m.group(1).split("|")]
    name, alt = parts[0], parts[1] if len(parts) > 1 else ""
    cls = parts[2] if len(parts) > 2 else ""
    sizes = parts[3] if len(parts) > 3 and parts[3] else "(max-width: 860px) 100vw, 50vw"
    eager = len(parts) > 4 and parts[4] == "eager"
    w, h = webp_size(os.path.join(IMG, f"{name}-1600.webp"))
    attrs = [
        f'src="assets/img/{name}-1600.webp"',
        f'srcset="assets/img/{name}-800.webp 800w, assets/img/{name}-1600.webp 1600w"',
        f'sizes="{sizes}"', f'width="{w}"', f'height="{h}"', f'alt="{alt}"',
        'fetchpriority="high"' if eager else 'loading="lazy"', 'decoding="async"',
    ]
    if cls:
        attrs.append(f'class="{cls}"')
    return "<img " + " ".join(attrs) + ">"


def icon(m):
    return ('<svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="%s"/></svg>'
            % ICONS[m.group(1).strip()])


def main():
    layout = open(os.path.join(SRC, "_layout.html")).read()
    # add ?v=<content hash> to CSS/JS so browsers fetch the new file after every change
    import hashlib
    for rel in ("assets/css/site.css", "assets/js/site.js", "data/prayer-times.js"):
        with open(os.path.join(OUT, rel), "rb") as f:
            v = hashlib.md5(f.read()).hexdigest()[:8]
        layout = layout.replace('"%s"' % rel, '"%s?v=%s"' % (rel, v))
    pages = sorted(f for f in os.listdir(os.path.join(SRC, "pages")) if f.endswith(".html"))
    for fname in pages:
        slug = fname[:-5]
        raw = open(os.path.join(SRC, "pages", fname)).read()
        meta_m = re.match(r"\s*<!--(.*?)-->\s*", raw, re.S)
        meta = {}
        if meta_m:
            for part in meta_m.group(1).split("|"):
                k, _, v = part.partition(":")
                meta[k.strip()] = v.strip()
            raw = raw[meta_m.end():]
        body = re.sub(r"\{\{img (.*?)\}\}", img_tag, raw)
        body = re.sub(r"\{\{icon (.*?)\}\}", icon, body)
        nav = "\n".join(
            '        <li><a href="%s.html"%s>%s</a></li>'
            % (s, ' aria-current="page"' if s == slug else "", label)
            for s, label in NAV)
        title = meta.get("title", "Masjid At-Taqwa")
        if slug != "index":
            title += " — Masjid At-Taqwa"
        html = (layout.replace("{{title}}", title)
                .replace("{{description}}", meta.get("description", ""))
                .replace("{{site_url}}", SITE_URL)
                .replace("{{page_url}}", SITE_URL + ("/" if slug == "index" else "/" + fname))
                .replace("{{nav}}", nav)
                .replace("{{content}}", body.strip()))
        with open(os.path.join(OUT, fname), "w") as f:
            f.write(html)
        print("built", fname)


if __name__ == "__main__":
    main()
