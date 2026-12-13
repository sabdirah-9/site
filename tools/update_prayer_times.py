#!/usr/bin/env python3
"""Download adhan + iqamah times from Masjidal into new-site/data/prayer-times.json.

The Masjidal API does not allow browser (CORS) requests from other sites, so
the website reads this static file instead. Re-run it whenever the masjid
changes iqamah times, or on a schedule (e.g. weekly cron / GitHub Action):

    python3 tools/update_prayer_times.py            # from the 1st of this month, 400 days
    python3 tools/update_prayer_times.py --days 60
"""
import argparse
import datetime as dt
import json
import os
import urllib.request

MASJID_ID = "xdy0XnAX"  # Masjid At-Taqwa on Masjidal / AthanPlus
API = "https://masjidal.com/api/v1/time/range?masjid_id={id}&from_date={a}&to_date={b}"
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "new-site", "data", "prayer-times.json")
UA = "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/131.0 Safari/537.36"
KEYS = ["fajr", "sunrise", "zuhr", "asr", "maghrib", "isha"]


def norm(t):
    """'6:24AM' / '12:00 PM' -> '06:24' / '12:00' (24h)."""
    t = (t or "").strip().upper().replace(" ", "")
    if not t:
        return None
    return dt.datetime.strptime(t, "%I:%M%p").strftime("%H:%M")


def fetch(a, b):
    req = urllib.request.Request(API.format(id=MASJID_ID, a=a, b=b), headers={"User-Agent": UA})
    with urllib.request.urlopen(req, timeout=60) as r:
        return json.load(r)["data"]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--days", type=int, default=400)
    days = ap.parse_args().days
    # from the 1st of this month, so the monthly timetable and the printed sheet are complete
    start = dt.date.today().replace(day=1)
    out = {}
    # fetch in 60-day chunks
    for off in range(0, days, 60):
        a = start + dt.timedelta(days=off)
        b = min(start + dt.timedelta(days=days - 1), a + dt.timedelta(days=59))
        data = fetch(a.isoformat(), b.isoformat())
        for s, q in zip(data["salah"], data["iqamah"]):
            d = dt.datetime.strptime(s["date"], "%A, %b %d, %Y").date().isoformat()
            day_num, year = [x.strip() for x in s["hijri_date"].split(",")]
            out[d] = {
                "hijri": {"day": int(day_num), "month": s["hijri_month"], "year": int(year)},
                "adhan": {k: norm(s.get(k)) for k in KEYS},
                "iqamah": {k: norm(q.get(k)) for k in KEYS if k != "sunrise"},
                "jumuah": [norm(q[k]) for k in ("jummah1", "jummah2", "jummah3") if q.get(k)],
            }
    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    payload = json.dumps({"updated": dt.datetime.now().isoformat(timespec="minutes"), "days": out}, separators=(",", ":"))
    with open(OUT, "w") as f:
        f.write(payload)
    # same data as a script, so pages work even when opened from disk (file://)
    with open(OUT[:-5] + ".js", "w") as f:
        f.write("window.PRAYER_DATA=" + payload + ";\n")
    ramadan = sorted(d for d, v in out.items() if v["hijri"]["month"] == "Ramadan")
    print(f"wrote {len(out)} days to {os.path.relpath(OUT)}")
    if ramadan:
        print(f"Ramadan in range: {ramadan[0]} .. {ramadan[-1]}")


if __name__ == "__main__":
    main()
