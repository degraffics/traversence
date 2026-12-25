#!/usr/bin/env python3
"""check.mjs's pictures: keeps shots/ small, and compares it with what the page draws now.
    shots.py keep <drawn> <shots>      256 colours each, so the folder stays small
    shots.py compare <drawn> <shots>   one line for each shot that isn't the page's: its size, or more than 40 pixels off by over 48 of 255
A shot's own rounding to 256 colours stays under that; one changed word doesn't (check.mjs --self proves it)."""
import os, sys
from concurrent.futures import ProcessPoolExecutor
import numpy as np
from PIL import Image
Image.MAX_IMAGE_PIXELS = None


def keep(a):
    src, dst = a
    Image.open(src).convert('RGB').quantize(256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE).save(dst, optimize=True)


def compare(a):
    src, dst = a; n = os.path.basename(src)
    if not os.path.exists(dst): return n + ': no shot'
    x, y = (np.asarray(Image.open(f).convert('RGB'), dtype=np.int16) for f in (src, dst))
    if x.shape != y.shape: return '%s: the shot is %dx%d, the page draws %dx%d' % (n, y.shape[1], y.shape[0], x.shape[1], x.shape[0])
    off = int((np.abs(x - y).max(axis=2) > 48).sum())
    return "%s: the shot isn't what the page draws now (%d pixels off)" % (n, off) if off > 40 else ''


if __name__ == '__main__':
    what, src, dst = sys.argv[1:]; os.makedirs(dst, exist_ok=True)
    jobs = [(os.path.join(src, f), os.path.join(dst, f)) for f in sorted(os.listdir(src)) if f.endswith('.png')]
    with ProcessPoolExecutor() as p:
        for r in p.map({'keep': keep, 'compare': compare}[what], jobs):
            if r: print(r)
