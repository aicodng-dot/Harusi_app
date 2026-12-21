"""Builds one built-in template from its authoring spec (specs/NN.json).

    python prep.py 3            # one card
    python prep.py all          # every card

Outputs, at the design's exact original pixel size:
  public/assets/invitation/templates/<id>/background.jpg   artwork with every editable
        element's printed text/photo/QR/swatch removed (so no sample text stays underneath)
  public/assets/invitation/templates/<id>/photoN.jpg        the sample photograph for each
        replaceable photo frame (taken after the text over it was removed)
  resources/invitation-templates/<id>.json                  the template definition

Erase modes per element ("erase"): text  - only the printed glyph pixels inside the box
                                   box   - the whole box, inpainted from its surroundings
                                   fill:#rrggbb - the whole box painted one colour
                                   none  - leave the artwork as it is
"""
import json
import os
import sys

import cv2
import numpy as np

from common import CARDS, OUT_ASSETS, OUT_DEFS, hex_of, load_spec, source, text_mask

TEXT_DEFAULTS = {
    'rot': 0, 'weight': 'regular', 'align': 'center', 'lh': 1.15, 'ls': 0, 'upper': False,
    'sample': False, 'bg': None, 'bgA': 0,
}
PHOTO_DEFAULTS = {'rot': 0, 'zoom': 1, 'fx': 0.5, 'fy': 0.5, 'shape': 'rect', 'radius': 0, 'fade': [0, 0, 0, 0], 'gray': False}
SHAPE_DEFAULTS = {'rot': 0, 'shape': 'circle', 'fill': None, 'stroke': None, 'strokeW': 0, 'radius': 0}
GUEST_ROLES = {'guest_name', 'pass', 'entries', 'code'}


def box_of(el):
    x, y, w, h = el['box']
    return int(round(x)), int(round(y)), int(round(w)), int(round(h))


def smooth_fill(img, mask):
    """Fills large areas with a smooth continuation of their surroundings (no streaks or
    smears): coarse-to-fine averaging, then relaxation, at reduced size."""
    H, W = img.shape[:2]
    out = img.copy()
    n, labels, stats, _ = cv2.connectedComponentsWithStats(cv2.dilate(mask, np.ones((9, 9), np.uint8)))
    rng = np.random.default_rng(7)
    for i in range(1, n):
        x, y, w, h, _ = stats[i]
        pad = 14
        x0, y0, x1, y1 = max(0, x - pad), max(0, y - pad), min(W, x + w + pad), min(H, y + h + pad)
        crop = img[y0:y1, x0:x1].astype(np.float32)
        hole = mask[y0:y1, x0:x1] > 0
        f = max(1, int(round(max(crop.shape[:2]) / 110)))
        sw, sh = max(4, crop.shape[1] // f), max(4, crop.shape[0] // f)
        known = cv2.resize((~hole).astype(np.float32), (sw, sh), interpolation=cv2.INTER_AREA)
        total = cv2.resize(crop * (~hole)[..., None], (sw, sh), interpolation=cv2.INTER_AREA)
        solid = known > 0.98
        base = np.where(solid[..., None], total / np.maximum(known, 1e-4)[..., None], 0)
        levels = [(base, solid.astype(np.float32))]
        while min(levels[-1][1].shape) > 2:
            c, k = levels[-1]
            size = (max(1, c.shape[1] // 2), max(1, c.shape[0] // 2))
            kk = cv2.resize(k, size, interpolation=cv2.INTER_AREA)
            cc = cv2.resize(c * k[..., None], size, interpolation=cv2.INTER_AREA) / np.maximum(kk, 1e-4)[..., None]
            levels.append((cc * (kk > 0)[..., None], (kk > 0).astype(np.float32)))
        guess = levels[-1][0]
        for c, k in reversed(levels[:-1]):
            guess = np.where(k[..., None] > 0, c, cv2.resize(guess, (c.shape[1], c.shape[0]), interpolation=cv2.INTER_LINEAR))
        u = guess.astype(np.float32)
        for _ in range(900):
            p = cv2.copyMakeBorder(u, 1, 1, 1, 1, cv2.BORDER_REPLICATE)
            u = np.where(solid[..., None], base, (p[:-2, 1:-1] + p[2:, 1:-1] + p[1:-1, :-2] + p[1:-1, 2:]) / 4)
        full = cv2.resize(u.astype(np.float32), (crop.shape[1], crop.shape[0]), interpolation=cv2.INTER_CUBIC)
        full += rng.normal(0, 1.4, full.shape[:2])[..., None]
        soft = cv2.GaussianBlur(cv2.dilate(hole.astype(np.uint8), np.ones((5, 5), np.uint8)).astype(np.float32), (0, 0), 1.5)
        soft = np.maximum(soft, hole.astype(np.float32))[..., None]
        out[y0:y1, x0:x1] = np.clip(crop * (1 - soft) + full * soft, 0, 255).astype(np.uint8)
    return out


def erase(img, items):
    """items: list of (mode, x, y, w, h, options). Everything is cleared in one pass, so no
    erased area is ever filled with the colours of another one."""
    H, W = img.shape[:2]
    fine = np.zeros((H, W), np.uint8)
    coarse = np.zeros((H, W), np.uint8)
    fills = []
    for mode, x, y, w, h, extra in items:
        if mode == 'text':
            fine |= text_mask(img, x, y, w, h, threshold=extra.get('threshold', 34.0), grow=extra.get('grow', 2), ink=extra.get('ink', ''))
        elif mode == 'box':
            pad = extra.get('pad', 3)
            m = coarse if w * h > 900 else fine
            if extra.get('shape') == 'arch':
                r = w // 2
                cv2.ellipse(m, (x + r, y + r), (r + pad, r + pad), 0, 180, 360, 255, -1)
                m[y + r:min(H, y + h + pad), max(0, x - pad):min(W, x + w + pad)] = 255
            else:
                m[max(0, y - pad):min(H, y + h + pad), max(0, x - pad):min(W, x + w + pad)] = 255
        elif mode.startswith('fill:'):
            fills.append((mode[5:], x, y, w, h, extra.get('shape')))
    out = img.copy()
    if coarse.any():
        both = coarse | cv2.bitwise_and(fine, cv2.dilate(coarse, np.ones((61, 61), np.uint8)))
        filled = smooth_fill(out, both)
        out[coarse > 0] = filled[coarse > 0]
        rim = (cv2.dilate(coarse, np.ones((7, 7), np.uint8)) > 0) & (fine == 0)
        out[rim] = filled[rim]
        fine[coarse > 0] = 0
    if fine.any():
        out = cv2.inpaint(out, fine, 5, cv2.INPAINT_TELEA)
    for color, x, y, w, h, shape in fills:
        area = img[max(0, y):y + h, max(0, x):x + w]
        if color == 'auto':
            c = np.median(area.reshape(-1, 3), axis=0)
        else:
            c = color.lstrip('#')
            c = (int(c[4:6], 16), int(c[2:4], 16), int(c[0:2], 16))
        if shape == 'arch':
            m = np.zeros((H, W), np.uint8)
            cv2.ellipse(m, (x + w // 2, y + w // 2), (w // 2, w // 2), 0, 180, 360, 255, -1)
            m[y + w // 2:y + h, x:x + w] = 255
            out[m > 0] = c
        else:
            out[max(0, y):y + h, max(0, x):x + w] = c
    return out


def build(card):
    spec = load_spec(card)
    tid = CARDS[card]
    assert spec['id'] == tid, (card, spec['id'], tid)
    img = source(card)
    H, W = img.shape[:2]
    out_dir = os.path.join(OUT_ASSETS, tid)
    os.makedirs(out_dir, exist_ok=True)
    os.makedirs(OUT_DEFS, exist_ok=True)

    # Stage 1: printed text, swatches, QR codes and any extra areas (not photos).
    stage1 = []
    for el in spec['elements']:
        if el['type'] == 'photo':
            continue
        x, y, w, h = box_of(el)
        default = 'text' if el['type'] == 'text' else 'box'
        mode = el.get('erase', default)
        if 'erase_box' in el:
            x, y, w, h = [int(round(v)) for v in el['erase_box']]
        stage1.append((mode, x, y, w, h, el.get('erase_opts', {})))
    for extra in spec.get('erase', []):
        x, y, w, h = [int(round(v)) for v in extra['box']]
        stage1.append((extra.get('mode', 'box'), x, y, w, h, extra))
    cleaned = erase(img, stage1)

    # Stage 2: sample photographs are cut from the text-free artwork, then their frames are cleared.
    elements = []
    photo_n = 0
    stage2 = []
    for el in spec['elements']:
        el = dict(el)
        x, y, w, h = box_of(el)
        if el['type'] == 'photo':
            photo_n += 1
            name = 'photo%d.jpg' % photo_n
            crop = cleaned[max(0, y):min(H, y + h), max(0, x):min(W, x + w)]
            cv2.imwrite(os.path.join(out_dir, name), crop, [cv2.IMWRITE_JPEG_QUALITY, 90])
            el['src'] = {'t': 'tpl', 'f': name}
            mode, opts = el.get('erase', 'box'), el.get('erase_opts', {'pad': 1})
            if mode == 'box':
                # Where the photo fades out, the artwork behind it stays as printed.
                l, t, r, b = [int(round(v)) for v in (lambda f: (f[0] * w, f[1] * h, f[2] * w, f[3] * h))(el.get('fade', [0, 0, 0, 0]))]
                x, y, w, h = x + l, y + t, w - l - r, h - t - b
            stage2.append((mode, x, y, w, h, opts))
        elements.append(el)
    background = erase(cleaned, stage2) if stage2 else cleaned
    cv2.imwrite(os.path.join(out_dir, 'background.jpg'), background, [cv2.IMWRITE_JPEG_QUALITY, 90])

    # Definition: complete elements with defaults; prep-only keys removed.
    final = []
    for el in elements:
        x, y, w, h = el['box']
        base = {'id': el['id'], 'type': el['type'], 'x': x, 'y': y, 'w': w, 'h': h}
        if el['type'] == 'text':
            item = dict(TEXT_DEFAULTS)
            item.update({k: v for k, v in el.items() if k not in ('box', 'erase', 'erase_box', 'erase_opts', 'note')})
            item.setdefault('min', round(item['size'] * 0.6, 1))
            if item.get('color') == 'auto':
                bx, by, bw, bh = box_of(el)
                m = cv2.erode(text_mask(img, bx, by, bw, bh, grow=0), np.ones((2, 2), np.uint8))
                ys, xs = np.nonzero(m)
                item['color'] = hex_of(np.median(img[ys, xs], axis=0)) if len(xs) > 10 else '#222222'
            if item['role'] in GUEST_ROLES:
                item['sample'] = False
        elif el['type'] == 'photo':
            item = dict(PHOTO_DEFAULTS)
            item.update({k: v for k, v in el.items() if k not in ('box', 'erase', 'erase_box', 'erase_opts', 'note')})
        elif el['type'] == 'shape':
            item = dict(SHAPE_DEFAULTS)
            item.update({k: v for k, v in el.items() if k not in ('box', 'erase', 'erase_box', 'erase_opts', 'note')})
            if item.get('fill') == 'auto':
                bx, by, bw, bh = box_of(el)
                inner = img[by + bh // 4:by + bh - bh // 4, bx + bw // 4:bx + bw - bw // 4].reshape(-1, 3)
                item['fill'] = hex_of(np.median(inner, axis=0))
        else:
            item = {'rot': 0}
        item.update(base)
        final.append(item)
    assert sum(1 for e in final if e['type'] == 'qr') == 1, 'exactly one QR element'
    ids = [e['id'] for e in final]
    assert len(ids) == len(set(ids)), 'duplicate ids'
    color = np.median(background.reshape(-1, 3), axis=0)
    definition = {
        'id': tid,
        'card': card,
        'order': spec.get('order', card),
        'name': {'en': spec['name'], 'sw': spec.get('name_sw', spec['name'])},
        'category': spec['category'],
        'lang': spec.get('lang', 'sw'),
        'width': W,
        'height': H,
        'color': '#%02x%02x%02x' % (int(color[2]), int(color[1]), int(color[0])),
        'source': os.path.basename('Sample_Card_%d.%s' % (card, 'png' if card == 30 else 'jpeg')),
        'elements': final,
    }
    with open(os.path.join(OUT_DEFS, tid + '.json'), 'w', encoding='utf-8') as fh:
        json.dump(definition, fh, ensure_ascii=False, indent=1)
    print('built', card, tid, W, H, len(final), 'elements')


if __name__ == '__main__':
    targets = sorted(CARDS) if sys.argv[1] == 'all' else [int(a) for a in sys.argv[1:]]
    for card in targets:
        build(card)
