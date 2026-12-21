"""Side-by-side verification image for one template:
   original supplied design | sanitized source | clean background | implemented render.

usage: compare.py CARD RENDER_DIR OUT.png [--crop x0 y0 x1 y1] [--panels osbr] [--height 900]
"""
import os
import sys

import cv2
import numpy as np

from common import CARDS, OUT_ASSETS, original_path, source

card = int(sys.argv[1])
render_dir, out = sys.argv[2], sys.argv[3]
args = sys.argv[4:]
panels = args[args.index('--panels') + 1] if '--panels' in args else 'osbr'
height = int(args[args.index('--height') + 1]) if '--height' in args else 900
tid = CARDS[card]
images = {
    'o': ('Original supplied design', cv2.imread(original_path(card))),
    's': ('Sanitized source (W01)', source(card)),
    'b': ('Clean background', cv2.imread(os.path.join(OUT_ASSETS, tid, 'background.jpg'))),
    'r': ('Implemented template', cv2.imread(os.path.join(render_dir, tid + '.png'))),
}
H, W = images['s'][1].shape[:2]
x0, y0, x1, y1 = 0, 0, W, H
if '--crop' in args:
    i = args.index('--crop')
    x0, y0, x1, y1 = [int(v) for v in args[i + 1:i + 5]]
tiles = []
for key in panels:
    label, img = images[key]
    assert img.shape[:2] == (H, W), (key, img.shape, (H, W))
    crop = img[y0:y1, x0:x1]
    scale = height / float(y1 - y0)
    tile = cv2.resize(crop, (int((x1 - x0) * scale), height), interpolation=cv2.INTER_AREA if scale < 1 else cv2.INTER_CUBIC)
    bar = np.full((34, tile.shape[1], 3), 255, np.uint8)
    cv2.putText(bar, '%s  %dx%d' % (label, W, H), (6, 23), cv2.FONT_HERSHEY_SIMPLEX, 0.6, (40, 40, 40), 1, cv2.LINE_AA)
    tiles.append(np.vstack([bar, tile]))
    tiles.append(np.full((height + 34, 12, 3), 255, np.uint8))
cv2.imwrite(out, np.hstack(tiles[:-1]))
