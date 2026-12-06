#!/usr/bin/env python3
"""Make the website logo files from the masjid's logo artwork.

Input:  photos-original/logo-source.png  (green + gold logo on a white background)
Output (new-site/assets/img/):
  logo-dark.png   original colours on a transparent background (for light pages)
  logo-light.png  green lines turned cream, gold kept (for dark backgrounds)
  favicon.png     the minaret + dome mark on a white rounded tile (64px)
  apple-touch-icon.png  same mark, 180px, for phone home screens

Run:  python3 tools/make_logo.py
"""
import os

import numpy as np
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(HERE, "..", "photos-original", "logo-source.png")
OUT = os.path.join(HERE, "..", "new-site", "assets", "img")
CREAM = np.array([243, 239, 230], dtype=np.float32)


def white_to_alpha(rgb):
    """Undo compositing over white: returns (colour, alpha) with soft edges kept."""
    c = rgb.astype(np.float32)
    a = (255.0 - c).max(axis=2) / 255.0
    a = np.clip(a / 0.75, 0, 1)          # solid ink (incl. the lighter gold) -> fully opaque
    a[a < 0.06] = 0                       # clean up near-white noise
    safe = np.where(a > 0, a, 1)[..., None]
    f = np.clip((c - (1 - a[..., None]) * 255.0) / safe, 0, 255)
    return f, a


def to_image(f, a):
    return Image.fromarray(np.dstack([f, a * 255]).round().astype(np.uint8), "RGBA")


def crop_to_ink(img, pad):
    x0, y0, x1, y1 = img.getchannel("A").point(lambda v: 255 if v > 12 else 0).getbbox()
    return img.crop((max(0, x0 - pad), max(0, y0 - pad), min(img.width, x1 + pad), min(img.height, y1 + pad)))


def main():
    src = np.array(Image.open(SRC).convert("RGB"))
    f, a = white_to_alpha(src)

    full = crop_to_ink(to_image(f, a), 8)
    w = 640
    full = full.resize((w, round(full.height * w / full.width)), Image.LANCZOS)
    full.save(os.path.join(OUT, "logo-dark.png"), optimize=True)

    # dark-background version: anything that isn't gold becomes cream
    gold = (f[..., 0] - f[..., 2]) > 60
    f2 = np.where(gold[..., None], f, CREAM)
    light = crop_to_ink(to_image(f2, a), 8)
    light = light.resize((w, round(light.height * w / light.width)), Image.LANCZOS)
    light.save(os.path.join(OUT, "logo-light.png"), optimize=True)

    # icon: the minaret + dome mark (left/top part of the artwork)
    h, wd = a.shape
    mark = to_image(f, a).crop((int(wd * .25), 0, int(wd * .52), int(h * .53)))
    mark = crop_to_ink(mark, 0)
    for size, name in ((64, "favicon.png"), (180, "apple-touch-icon.png")):
        tile = Image.new("RGBA", (size, size), (255, 255, 255, 0))
        bg = Image.new("RGBA", (size, size), (255, 255, 255, 255))
        mask = Image.new("L", (size, size), 0)
        from PIL import ImageDraw
        ImageDraw.Draw(mask).rounded_rectangle((0, 0, size - 1, size - 1), radius=size // 5, fill=255)
        tile.paste(bg, (0, 0), mask)
        inner = int(size * .80)
        m = mark.copy()
        m.thumbnail((inner, inner), Image.LANCZOS)
        tile.alpha_composite(m, ((size - m.width) // 2, (size - m.height) // 2))
        tile.save(os.path.join(OUT, name), optimize=True)
    print("logo-dark", full.size, "| logo-light", light.size)


if __name__ == "__main__":
    main()
