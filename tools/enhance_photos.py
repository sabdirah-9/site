#!/usr/bin/env python3
"""Clean up the masjid photo screenshots in photos-original/ for the website.

Per photo: crop away letterbox bars / carousel arrows / bystanders, remove
JPEG-style noise, upscale with the EDSR super-resolution model, then apply a
light levels stretch and sharpen (colours are kept as shot). Writes WebP (1600w + 800w) and one JPEG
(for social-share previews) into new-site/assets/img/.

Needs: opencv-contrib-python-headless, numpy, pillow, and EDSR_x2.pb /
EDSR_x4.pb (github.com/Saafke/EDSR_Tensorflow) in the folder given by
--models.
"""
import argparse
import os

import cv2
import numpy as np
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(HERE, "..", "photos-original")
OUT = os.path.join(HERE, "..", "new-site", "assets", "img")

# name: (source file, crop box x0,y0,x1,y1 in source pixels, upscale factor)
# Boxes trim the black viewer bars, the < > carousel buttons, and (photo 5)
# a passer-by at the right edge.
PHOTOS = {
    "exterior":       ("6.png",  (281, 40, 1044, 720), 2),
    "prayer-hall":    ("7.png",  (291, 0, 1031, 922), 2),
    "mihrab":         ("8.png",  (227, 0, 989, 918), 2),
    "mihrab-detail":  ("2.png",  (0, 0, 1222, 896), 2),
    "names-wall":     ("9.png",  (285, 0, 1048, 900), 2),
    "names-wide":     ("5.png",  (112, 0, 1172, 928), 2),
    "sisters-area":   ("4.png",  (296, 0, 1058, 894), 2),
    "congregation":   ("10.png", (100, 0, 1238, 930), 2),
}


def trim_black(img, thresh=12):
    """Remove any remaining near-black bars on the edges."""
    g = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    cols = np.where(g.mean(axis=0) > thresh)[0]
    rows = np.where(g.mean(axis=1) > thresh)[0]
    if len(cols) and len(rows):
        img = img[rows[0]:rows[-1] + 1, cols[0]:cols[-1] + 1]
    return img


def grade(img):
    """Very light touch: stretch levels slightly; keep the original colours."""
    lo, hi = np.percentile(img, (0.1, 99.9))
    img = ((img.astype(np.float32) - lo) * (255.0 / max(hi - lo, 1))).clip(0, 255).astype(np.uint8)
    hsv = cv2.cvtColor(img, cv2.COLOR_BGR2HSV).astype(np.float32)
    hsv[..., 1] = (hsv[..., 1] * 1.03).clip(0, 255)
    return cv2.cvtColor(hsv.astype(np.uint8), cv2.COLOR_HSV2BGR)


def sharpen(img, amount=0.6, radius=1.4):
    blur = cv2.GaussianBlur(img, (0, 0), radius)
    return cv2.addWeighted(img, 1 + amount, blur, -amount, 0)


def save(img, name):
    rgb = Image.fromarray(cv2.cvtColor(img, cv2.COLOR_BGR2RGB))
    for w in (1600, 800):
        im = rgb.copy()
        if im.width > w:
            im = im.resize((w, round(im.height * w / im.width)), Image.LANCZOS)
        im.save(os.path.join(OUT, f"{name}-{w}.webp"), "WEBP", quality=80, method=6)
    im = rgb.copy()
    if im.width > 1200:
        im = im.resize((1200, round(im.height * 1200 / im.width)), Image.LANCZOS)
    im.save(os.path.join(OUT, f"{name}.jpg"), "JPEG", quality=82, optimize=True, progressive=True)


def process(name, models):
    src, box, factor = PHOTOS[name]
    img = cv2.imread(os.path.join(SRC, src))
    x0, y0, x1, y1 = box
    img = trim_black(img[y0:y1, x0:x1])
    h = 5 if name in ("prayer-hall", "congregation") else 3
    img = cv2.fastNlMeansDenoisingColored(img, None, h, h, 7, 21)
    if models:
        # EDSR AI upscale (slow on CPU: ~10-20 min per photo)
        m = cv2.dnn_superres.DnnSuperResImpl_create()
        m.readModel(os.path.join(models, "EDSR_x2.pb"))
        m.setModel("edsr", 2)
        img = m.upsample(img)
    else:
        # fast mode: high-quality resample only
        img = cv2.resize(img, None, fx=2, fy=2, interpolation=cv2.INTER_LANCZOS4)
    img = grade(img)
    img = sharpen(img, amount=0.35 if models else 0.5, radius=1.2)
    save(img, name)
    return name, img.shape[1], img.shape[0]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--models", help="folder with EDSR_x2.pb; omit for fast mode")
    ap.add_argument("--jobs", type=int, default=3)
    ap.add_argument("only", nargs="*")
    args = ap.parse_args()
    os.makedirs(OUT, exist_ok=True)
    names = [n for n in PHOTOS if not args.only or n in args.only]
    from concurrent.futures import ProcessPoolExecutor
    with ProcessPoolExecutor(max_workers=args.jobs) as ex:
        for name, w, h in ex.map(process, names, [args.models] * len(names)):
            print(name, w, "x", h, flush=True)


if __name__ == "__main__":
    main()
