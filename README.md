# Masjid At-Taqwa website

| Folder | What it is |
|---|---|
| `new-site/` | **The redesigned site**: plain HTML, CSS and JS. Upload this folder to any web host. |
| `src/` | Page sources. Edit these, then run the build. |
| `tools/` | Build, prayer-times, photo and mirror scripts |
| `photos-original/` | The original photo screenshots, untouched |
| `site/` | Exact copy of the current WordPress site, kept for reference |
| `docs/design-guide.md` | Design research (Material 3 Expressive and web best practice) |

## Preview

```sh
cd new-site && python3 -m http.server 8000     # open http://localhost:8000
```

You can also open `new-site/index.html` directly in a browser.

## Common edits

| To change… | Edit |
|---|---|
| Page text | `src/pages/<page>.html`, then run `python3 tools/build.py` |
| Header, footer or menu | `src/_layout.html` (menu items are in `NAV` in `tools/build.py`), then build |
| Fundraising figures (raised, goal, deadline) | `CAMPAIGN` at the top of `new-site/assets/js/site.js`. Every page updates automatically. |
| Hadith of the day list | `HADITH` in `new-site/assets/js/site.js` |
| Colors, spacing, fonts | `new-site/assets/css/site.css` (the tokens at the top) |

## Prayer times

Times come from the masjid's own Masjidal / AthanPlus account (`masjid_id=xdy0XnAX`). The Masjidal API doesn't allow browser requests from other domains, so the script saves the times to a static file:

```sh
python3 tools/update_prayer_times.py     # writes new-site/data/prayer-times.{json,js}, 400 days ahead
```

Re-run it whenever the masjid changes its iqamah times. A weekly cron job or GitHub Action also works.

The Ramadan and Eid countdowns read their dates from the same data. Ramadan 1448 starts 8 Feb 2027 and Eid al-Fitr is on 9 Mar 2027.

## Photos

```sh
python3 tools/enhance_photos.py                 # fast: crop, denoise, 2× resample, sharpen
python3 tools/enhance_photos.py --models DIR    # AI upscaling with EDSR (slow on CPU)
```

The script needs `opencv-contrib-python-headless<5`, `numpy` and `pillow`. AI mode also needs `EDSR_x2.pb` from github.com/Saafke/EDSR_Tensorflow.

It outputs WebP files at 1600 and 800px, plus a JPEG for link previews.

## Old site mirror

`python3 tools/mirror.py` downloads the current live site again. `python3 tools/serve.py` serves it locally.

## Local WordPress preview

The [WordPress preview setup](wordpress-preview/README.md) runs the editable
redesign in a separate local Docker instance.
