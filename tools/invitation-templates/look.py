"""Authoring aid: crop of a sanitized card with a coordinate grid and detected text lines.

usage: look.py CARD OUT.png [x0 y0 x1 y1] [--max 1100]
Prints one line per detected text line: index, x, y, w, h, ink colour.
"""
import sys

import cv2
import numpy as np

from common import source, hex_of, text_mask

card = int(sys.argv[1])
out = sys.argv[2]
img = source(card)
H, W = img.shape[:2]
x0, y0, x1, y1 = (0, 0, W, H) if len(sys.argv) < 7 else [int(v) for v in sys.argv[3:7]]
maxside = 1100
if '--max' in sys.argv:
    maxside = int(sys.argv[sys.argv.index('--max') + 1])

gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
grad = cv2.morphologyEx(gray, cv2.MORPH_GRADIENT, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (3, 3)))
_, bw = cv2.threshold(grad, 48, 255, cv2.THRESH_BINARY)
kw = max(9, W // 70)
joined = cv2.morphologyEx(bw, cv2.MORPH_CLOSE, cv2.getStructuringElement(cv2.MORPH_RECT, (kw, 3)))
n, labels, stats, _ = cv2.connectedComponentsWithStats(joined)
boxes = []
for i in range(1, n):
    x, y, w, h, area = stats[i]
    if h < 7 or w < 10 or h > H / 5 or w > W * 0.95:
        continue
    if x + w < x0 or x > x1 or y + h < y0 or y > y1:
        continue
    fill = area / float(w * h)
    if fill < 0.18:
        continue
    boxes.append((y, x, w, h))
boxes.sort()

crop = img[y0:y1, x0:x1].copy()
scale = min(3.0, maxside / float(max(x1 - x0, y1 - y0)))
view = cv2.resize(crop, (int((x1 - x0) * scale), int((y1 - y0) * scale)), interpolation=cv2.INTER_AREA)
step = 10 if max(x1 - x0, y1 - y0) <= 260 else (25 if max(x1 - x0, y1 - y0) <= 600 else (50 if max(x1 - x0, y1 - y0) <= 1400 else 100))
for gx in range((x0 // step + 1) * step, x1, step):
    X = int((gx - x0) * scale)
    cv2.line(view, (X, 0), (X, view.shape[0]), (255, 0, 255) if gx % (step * 2) == 0 else (200, 120, 255), 1)
    if gx % (step * 2) == 0:
        cv2.putText(view, str(gx), (X + 2, 12), cv2.FONT_HERSHEY_SIMPLEX, 0.38, (255, 0, 255), 1)
for gy in range((y0 // step + 1) * step, y1, step):
    Y = int((gy - y0) * scale)
    cv2.line(view, (0, Y), (view.shape[1], Y), (255, 0, 255) if gy % (step * 2) == 0 else (200, 120, 255), 1)
    if gy % (step * 2) == 0:
        cv2.putText(view, str(gy), (2, Y - 2), cv2.FONT_HERSHEY_SIMPLEX, 0.38, (255, 0, 255), 1)
for idx, (y, x, w, h) in enumerate(boxes):
    m = text_mask(img, x, y, w, h, grow=0)
    ys, xs = np.nonzero(m[y:y + h, x:x + w])
    ink = hex_of(np.median(img[y:y + h, x:x + w][ys, xs], axis=0)) if len(xs) > 20 else '?'
    print('%3d  x=%4d y=%4d w=%4d h=%3d  ink=%s' % (idx, x, y, w, h, ink))
    p0 = (int((x - x0) * scale), int((y - y0) * scale))
    p1 = (int((x + w - x0) * scale), int((y + h - y0) * scale))
    cv2.rectangle(view, p0, p1, (0, 160, 0), 1)
    cv2.putText(view, str(idx), (p1[0] + 2, p0[1] + 9), cv2.FONT_HERSHEY_SIMPLEX, 0.36, (0, 120, 0), 1)
cv2.imwrite(out, view)
