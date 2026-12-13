#!/usr/bin/env python3
"""Make fundraising social media posts (1080x1350 PNG) from the site's photos.

Each post is a small HTML page rendered with headless Chrome.
Output: social/NN-name.png  (+ social/captions.md is written by hand)

Edit the numbers below when the campaign moves, then run:
    python3 tools/make_social.py          (all posts)
    python3 tools/make_social.py 01 06    (only posts whose names start with 01 or 06)
"""
import os
import subprocess
import sys

RAISED = 600_000
NEXT_GOAL = 850_000
TOTAL = 1_250_000
SITE = "masjidattaqwa.org"

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
IMG = os.path.join(ROOT, "new-site", "assets", "img")
OUT = os.path.join(ROOT, "social")
WORK = os.path.join(OUT, "_html")
CHROME = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"

BLUE, DARK, GOLD, CREAM, INK = "#36599b", "#294475", "#c79b45", "#fbfaf7", "#18202b"


def img(name):
    return "file://" + os.path.join(IMG, name)


def money(n):
    return "${:,.0f}".format(n)


BASE_CSS = f"""
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Newsreader:ital,opsz,wght@0,6..72,500;1,6..72,400&family=Amiri&display=swap');
*{{box-sizing:border-box;margin:0;padding:0}}
html,body{{width:1080px;height:1350px;overflow:hidden}}
body{{font-family:Inter,sans-serif;color:#fff;background:{DARK};position:relative}}
.photo{{position:absolute;inset:0;background-size:cover;background-position:center}}
.shade{{position:absolute;inset:0}}
.logo{{position:absolute;top:56px;left:72px;height:120px}}
.content{{position:absolute;left:72px;right:72px;bottom:96px}}
.eyebrow{{font:600 26px/1 Inter;letter-spacing:.16em;text-transform:uppercase;color:{GOLD};margin-bottom:26px}}
h1{{font:500 92px/1.02 Newsreader,serif;letter-spacing:-.02em;margin-bottom:28px}}
h1 em{{font-style:italic;color:{GOLD}}}
p.lead{{font:400 34px/1.45 Inter;color:rgba(255,255,255,.88);max-width:900px}}
.foot{{position:absolute;left:72px;right:72px;bottom:56px;display:flex;justify-content:space-between;align-items:center;font:600 26px/1 Inter;color:rgba(255,255,255,.85)}}
.pill{{background:{GOLD};color:#1d1a12;border-radius:999px;padding:20px 34px;font:700 28px/1 Inter}}
.rule{{width:96px;height:4px;background:{GOLD};border-radius:4px;margin-bottom:30px}}
"""


def page(body, css=""):
    return f"<!DOCTYPE html><html><head><meta charset='utf-8'><style>{BASE_CSS}{css}</style></head><body>{body}</body></html>"


def foot(cta="Donate today"):
    return f"<div class='foot'><span>{SITE}</span><span class='pill'>{cta}</span></div>"


GRAD = "linear-gradient(180deg,rgba(20,34,62,.55) 0%,rgba(20,34,62,0) 22%,rgba(20,34,62,0) 38%,rgba(30,52,96,.82) 62%,rgba(30,52,96,.97) 100%)"


def photo_post(photo, pos, eyebrow, title, lead, cta="Donate today"):
    return page(f"""
<div class='photo' style="background-image:url('{img(photo)}');background-position:{pos}"></div>
<div class='shade' style="background:{GRAD}"></div>
<img class='logo' src='{img("logo-light.png")}'>
<div class='content' style='bottom:150px'><div class='eyebrow'>{eyebrow}</div><h1>{title}</h1><p class='lead'>{lead}</p></div>
{foot(cta)}""")


POSTS = []

# 1. Progress toward the next goal
pct = round(RAISED / NEXT_GOAL * 100)
POSTS.append(("01-progress", page(f"""
<div class='photo' style="background-image:url('{img("exterior-1600.webp")}');background-position:center 40%;height:820px;bottom:auto"></div>
<div class='shade' style="height:820px;bottom:auto;background:linear-gradient(180deg,rgba(20,34,62,.5),rgba(41,68,117,0) 40%,{DARK} 100%)"></div>
<img class='logo' src='{img("logo-light.png")}'>
<div class='content' style='bottom:170px'>
  <div class='eyebrow'>Building our masjid</div>
  <h1 style='font-size:84px'>{money(RAISED)} raised.<br><em>Help us reach {money(NEXT_GOAL)}.</em></h1>
  <div class='bar'><span style='width:{pct}%'></span></div>
  <div class='meta'><span>{pct}% of our next goal</span><span>{money(TOTAL)} total property amount</span></div>
</div>
{foot()}""", f"""
.bar{{height:26px;background:rgba(255,255,255,.16);border-radius:999px;overflow:hidden;margin:8px 0 18px}}
.bar span{{display:block;height:100%;background:{GOLD};border-radius:999px}}
.meta{{display:flex;justify-content:space-between;font:500 26px/1.3 Inter;color:rgba(255,255,255,.85)}}
""")))

# 2. Main prayer hall complete
POSTS.append(("02-prayer-hall-complete", photo_post(
    "prayer-hall-1600.webp", "center 60%", "Alhamdulillah",
    "Our main prayer hall is <em>complete.</em>",
    "The masjid is ours and the blue prayer hall is open for the five daily prayers and Jumu’ah. Help us build what comes next.")))

# 3-5. What we are building now
POSTS.append(("03-sisters-area", photo_post(
    "names-wall-1600.webp", "center 30%", "Now building",
    "A sisters’ <em>prayer area</em>",
    "We are building out a dedicated prayer space for sisters. Your donation brings it closer.")))
POSTS.append(("04-parking-lot", photo_post(
    "exterior-1600.webp", "center 45%", "Now building",
    "A better <em>parking lot</em>",
    "We are improving the parking lot for worshippers and families. Every gift helps the work continue.")))
POSTS.append(("05-kids-youth", photo_post(
    "mihrab-1600.webp", "center 40%", "Now building",
    "A kids &amp; <em>youth area</em>",
    "A space for our children and young people to learn and grow, in sha’ Allah.")))

# 6. Hadith on building a masjid
POSTS.append(("06-hadith", page(f"""
<div class='photo' style="background-image:url('{img("halaqa-1600.webp")}');background-position:center 40%"></div>
<div class='shade' style="background:linear-gradient(180deg,rgba(30,52,96,.78),rgba(30,52,96,.92))"></div>
<img class='logo' src='{img("logo-light.png")}'>
<div class='content' style='top:300px;bottom:auto'>
  <div class='q'>&ldquo;</div>
  <h1 style='font-size:76px;line-height:1.15'>Whoever builds a masjid for Allah, Allah will build for him a house like it in <em>Paradise.</em></h1>
  <div class='rule'></div>
  <p class='lead' style='font-size:30px'>The Prophet <span class='hon'>&#xFDFA;</span><br>Sahih al-Bukhari 450 · Sahih Muslim 533</p>
</div>
{foot()}""", f"""
.q{{font:400 200px/.6 Newsreader,serif;color:{GOLD};margin-bottom:20px}}
.hon{{font-family:Amiri,serif;font-size:1.5em;line-height:0;vertical-align:-.12em}}
""")))

# 7. Qur'an 2:261
POSTS.append(("07-quran-2-261", page(f"""
<img class='logo' src='{img("logo-dark.png")}'>
<div class='frame'><div class='photo' style="background-image:url('{img("names-wall-1600.webp")}');background-position:center 40%"></div></div>
<div class='content' style='top:640px;bottom:auto;color:{INK}'>
  <h1 style='font-size:68px;line-height:1.2;font-style:italic;font-weight:400;color:{INK}'>&ldquo;The example of those who spend their wealth in the way of Allah is like a seed which grows <span style='color:{BLUE}'>seven ears.</span>&rdquo;</h1>
  <div class='rule'></div>
  <p class='lead' style='color:#55606f;font-size:30px'>Qur’an, Al-Baqarah 2:261</p>
</div>
<div class='foot' style='color:{BLUE}'><span>{SITE}</span><span class='pill' style='background:{BLUE};color:#fff'>Donate today</span></div>
""", f"""
body{{background:{CREAM}}}
.logo{{left:auto;right:72px;top:64px;height:150px}}
.frame{{position:absolute;left:72px;top:64px;width:700px;height:520px;border-radius:300px 300px 28px 28px;overflow:hidden;border:3px solid {GOLD};padding:10px;background:{CREAM}}}
.frame .photo{{position:absolute;inset:10px;border-radius:290px 290px 20px 20px}}
""")))

# 8. Sadaqah Jariyah
POSTS.append(("08-sadaqah-jariyah", page(f"""
<div class='photo' style="background-image:url('{img("prayer-hall-1600.webp")}');background-position:center 70%;opacity:.35"></div>
<div class='shade' style="background:linear-gradient(180deg,{DARK}ee,{BLUE}dd)"></div>
<img class='logo' src='{img("logo-light.png")}'>
<div class='content' style='top:440px;bottom:auto'>
  <div class='eyebrow'>Sadaqah Jariyah</div>
  <h1 style='font-size:110px'>A reward that <em>never stops.</em></h1>
  <p class='lead'>Every prayer offered, every verse recited, every lesson learned in this masjid becomes a reward that never stops.</p>
</div>
{foot("Multiply your rewards")}""")))

# 9. Every gift builds something
tiers = [("$50", "Support a student"), ("$250", "Sponsor prayer space"),
         ("$1,000", "Build infrastructure"), ("$5,000", "Founding contributor")]
cards = "".join(f"<div class='tier'><b>{a}</b><span>{t}</span></div>" for a, t in tiers)
POSTS.append(("09-every-gift", page(f"""
<div class='photo' style="background-image:url('{img("mihrab-detail-1600.webp")}');height:470px;bottom:auto;background-position:center 30%"></div>
<div class='shade' style="height:470px;bottom:auto;background:linear-gradient(180deg,rgba(20,34,62,.45),{BLUE} 100%)"></div>
<img class='logo' src='{img("logo-light.png")}'>
<div class='content' style='top:420px;bottom:auto'>
  <div class='eyebrow'>Choose your impact</div>
  <h1 style='font-size:84px'>Every gift <em>builds something.</em></h1>
  <div class='tiers'>{cards}</div>
</div>
{foot()}""", f"""
body{{background:{BLUE}}}
.tiers{{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:8px}}
.tier{{background:rgba(255,255,255,.1);border:1.5px solid rgba(255,255,255,.18);border-radius:28px;padding:30px 32px}}
.tier b{{display:block;font:700 64px/1.1 Inter;color:{GOLD};letter-spacing:-.02em}}
.tier span{{font:500 28px/1.3 Inter;color:rgba(255,255,255,.9)}}
""")))

# 10. Ways to give
ways = [("Online", f"Secure card giving at {SITE}"), ("Zelle", "Send directly from your bank app, no fees"),
        ("Check", "Payable to Masjid At-Taqwa"), ("Employer match", "Many companies match charitable donations")]
rows = "".join(f"<div class='way'><b>{a}</b><span>{t}</span></div>" for a, t in ways)
POSTS.append(("10-ways-to-give", page(f"""
<img class='logo' src='{img("logo-dark.png")}'>
<div class='content' style='top:250px;bottom:auto;color:{INK}'>
  <div class='eyebrow' style='color:{BLUE}'>Ways to give</div>
  <h1 style='color:{INK};font-size:88px'>Give the way that <em style='color:{BLUE}'>suits you.</em></h1>
  <div class='ways'>{rows}</div>
  <p class='lead' style='color:#55606f;font-size:28px;margin-top:30px'>All contributions are tax-deductible. Details at {SITE}.</p>
</div>
<div class='strip' style="background-image:url('{img("prayer-hall-1600.webp")}')"></div>
<div class='foot'><span>{SITE}</span><span class='pill'>Donate today</span></div>
""", f"""
body{{background:{CREAM}}}
.logo{{height:130px}}
.ways{{display:grid;gap:0;margin-top:10px;border-top:2px solid #d9d4c9}}
.way{{display:flex;gap:28px;align-items:baseline;padding:24px 0;border-bottom:2px solid #d9d4c9}}
.way b{{font:700 34px/1.2 Inter;color:{BLUE};width:280px;flex:none}}
.way span{{font:400 30px/1.3 Inter;color:{INK}}}
.strip{{position:absolute;left:0;right:0;bottom:0;height:160px;background-size:cover;background-position:center 75%}}
.strip::after{{content:'';position:absolute;inset:0;background:rgba(41,68,117,.82)}}
.foot{{z-index:2;bottom:52px}}
""")))


def main():
    os.makedirs(WORK, exist_ok=True)
    procs = []
    only = sys.argv[1:]
    posts = [(n, h) for n, h in POSTS if not only or any(n.startswith(o) for o in only)]
    for name, html in posts:
        path = os.path.join(WORK, name + ".html")
        with open(path, "w") as f:
            f.write(html)
        procs.append(subprocess.Popen([
            CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", "--allow-file-access-from-files",
            "--timeout=8000", "--force-device-scale-factor=1",
            "--user-data-dir=" + os.path.join(WORK, ".chrome-" + name),
            "--window-size=1080,1350", "--screenshot=" + os.path.join(OUT, name + ".png"),
            "file://" + path], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL))
    for p in procs:
        p.wait()
    print("made", len(posts), "posts in", OUT)


if __name__ == "__main__":
    main()
