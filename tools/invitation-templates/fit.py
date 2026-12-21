"""Authoring helper: turns "this wording is printed roughly here" into an exact template element.

For each text the printed ink inside the given region is measured on the design, then the
font size (from the ink width, or from its height plus letter spacing when spread=True), the
line height and the box are solved so that the shared layout rules (CardText) put the same
wording exactly where the design has it. Colours are sampled from the printed letters.
"""
import functools
import json
import os
import re

import numpy as np
from PIL import ImageFont

from common import CARDS, ROOT, SPECS, hex_of, source, text_mask

FONT_DIR = os.path.join(ROOT, 'public', 'assets', 'invitation', 'fonts')
with open(os.path.join(FONT_DIR, 'metrics.json'), encoding='utf-8') as fh:
    METRICS = json.load(fh)
with open(os.path.join(ROOT, 'app', 'Services', 'Invitations', 'InvitationFonts.php'), encoding='utf-8') as fh:
    FONTS = {m[0]: {'regular': m[1], 'bold': m[2], 'italic': m[3]} for m in re.findall(
        r"'(\w+)' => \['label' => '[^']+', 'kind' => '\w+', 'regular' => '([^']+)', 'bold' => '([^']+)', 'italic' => '([^']+)'", fh.read())}
EM = 400


@functools.lru_cache(None)
def face(file):
    return ImageFont.truetype(os.path.join(FONT_DIR, file + '.ttf'), EM)


def line_metrics(text, file):
    """(advance, ink left, ink right, ink top, ink bottom) per em; y is relative to the baseline."""
    f = face(file)
    x0, y0, x1, y1 = f.getbbox(text, anchor='ls')
    return f.getlength(text) / EM, x0 / EM, x1 / EM, y0 / EM, y1 / EM


class Card:
    def __init__(self, number, name, category, lang='en', name_sw=None, order=None):
        self.n, self.img = number, source(number)
        self.H, self.W = self.img.shape[:2]
        self.spec = {'id': CARDS[number], 'name': name, 'name_sw': name_sw or name, 'category': category, 'lang': lang,
                     'order': order or number, 'elements': [], 'erase': []}
        self.ids = set()

    def _id(self, wanted):
        name, n = wanted, 2
        while name in self.ids:
            name, n = '%s_%d' % (wanted, n), n + 1
        self.ids.add(name)
        return name

    def ink(self, region, threshold=34.0, ink=''):
        x0, y0, x1, y1 = region
        m = text_mask(self.img, x0, y0, x1 - x0, y1 - y0, threshold=threshold, grow=0, ink=ink) > 0
        ys, xs = np.nonzero(m)
        assert len(xs) > 8, ('no ink', self.n, region)
        # Ignore isolated specks: rows/columns need a few pixels.
        cols, rows = np.nonzero(m.sum(0) > 0)[0], np.nonzero(m.sum(1) > 1)[0]
        px = self.img[ys, xs].astype(float)
        around = np.median(self.img[y0:y1, x0:x1].reshape(-1, 3).astype(float), axis=0)
        d = np.abs(px - around).sum(axis=1)
        strong = px[d >= np.percentile(d, 70)]
        return (cols[0], rows[0], cols[-1] + 1, rows[-1] + 1), hex_of(np.median(strong, axis=0))

    def text(self, role, pattern, font, region, sample=None, weight='regular', align='center', upper=False, spread=False, ls=None,
             span=None, color=None, demo=False, size=None, exact=False, rot=0, erase=None, threshold=34.0, id=None, lh=None, bg=None, bgA=0, opts=None, ink='', erase_box=None, box=None, pitch=None, k=1.0, dy=0):
        """region: rough [x0, y0, x1, y1] around the printed wording (exact=True: it is the ink box itself)."""
        printed = sample if sample is not None else pattern
        shown = printed.upper() if upper else printed
        file = FONTS[font][weight]
        lines = shown.split('\n')
        M = [line_metrics(t, file) for t in lines]
        if exact:
            (ix0, iy0, ix1, iy1), found = region, '#222222'
        else:
            (ix0, iy0, ix1, iy1), found = self.ink(region, threshold, ink)
        wide = max(range(len(lines)), key=lambda i: M[i][2] - M[i][1])
        chars = len(lines[wide]) - 1
        n = len(lines)
        if size is None and (spread or ls is not None):
            if n == 1:
                size = (iy1 - iy0) / (M[0][4] - M[0][3])
            else:
                raise SystemExit('give size for spread multi-line text')
        if size is None:
            size = (ix1 - ix0) / (M[wide][2] - M[wide][1])
        size = round(size * k, 1)
        if ls is None:
            ls = round(max(-0.05, ((ix1 - ix0) / size - (M[wide][2] - M[wide][1])) / max(1, chars)), 3) if spread else 0
        given = pitch
        pitch = given or size * (lh or 1.2)
        if n > 1 and lh is None and given is None:
            pitch = ((iy1 - iy0) - size * (M[-1][4] - M[0][3])) / (n - 1)
        lh = round(pitch / size, 3) if size else 1.2
        met = METRICS[file]
        # The middle of the printed ink is matched, so a similar typeface sits where the original did.
        base0 = (iy0 + iy1) / 2 - (size * (M[0][3] + M[-1][4]) + (n - 1) * pitch) / 2
        base0 += dy
        y = base0 - met['asc'] * size - (size * lh - (met['asc'] + met['desc']) * size) / 2
        h = n * size * lh
        adv = M[wide][0] * size + ls * size * chars
        left = ix0 - M[wide][1] * size
        if align == 'center':
            c = left + adv / 2
            half = max(adv * 0.55, adv / 2 + size * 0.5) if span is None else min(c - span[0], span[1] - c)
            x, w = c - max(half, adv / 2 + 1), 2 * max(half, adv / 2 + 1)
        elif align == 'left':
            x, w = left, (max(adv * 1.1, adv + size) if span is None else max(adv + 1, span[1] - left))
        else:
            w = max(adv * 1.1, adv + size) if span is None else max(adv + 1, left + adv - span[0])
            x = left + adv - w
        el = {'id': self._id(id or role), 'type': 'text', 'role': role, 'text': pattern}
        if sample is not None and sample != pattern and not (role in ('guest_name', 'pass', 'entries', 'code')):
            el['fallback'] = sample
        if upper:
            el['upper'] = True
        if demo:
            el['sample'] = True
        el.update({'box': [round(float(v), 1) for v in (x, y, w, h)], 'font': font, 'weight': weight, 'size': size, 'align': align,
                   'lh': lh, 'ls': ls, 'color': color or found, 'rot': rot})
        if bg:
            el.update({'bg': bg, 'bgA': bgA})
        pad = 1 if size < 22 else 3  # Small text often sits right beside icons and lines.
        if box:
            el['box'] = [box[0], box[1], box[2] - box[0], box[3] - box[1]]
        el['erase_box'] = [int(ix0) - pad, int(iy0) - pad, int(ix1 - ix0) + 2 * pad, int(iy1 - iy0) + 2 * pad]
        if erase_box:
            el['erase_box'] = erase_box
        if erase:
            el['erase'] = erase
        o = {'threshold': min(threshold, 26.0)} | ({'ink': ink} if ink else {}) | (opts or {})
        el['erase_opts'] = o
        self.spec['elements'].append(el)
        return el

    def added(self, role, pattern, font, box, size, color, weight='regular', align='center', upper=False, lh=1.2, ls=0, bg=None, bgA=0, id=None):
        """An element the printed design does not have (guest name, pass): nothing to erase."""
        el = {'id': self._id(id or role), 'type': 'text', 'role': role, 'text': pattern, 'box': box, 'font': font, 'weight': weight, 'size': size,
              'align': align, 'upper': upper, 'lh': lh, 'ls': ls, 'color': color, 'erase': 'none'}
        if bg:
            el.update({'bg': bg, 'bgA': bgA})
        self.spec['elements'].append(el)

    def photo(self, x0, y0, x1, y1, **extra):
        self.spec['elements'].append({'id': self._id('photo1'), 'type': 'photo', 'box': [x0, y0, x1 - x0, y1 - y0]} | extra)

    def shape(self, x0, y0, x1, y1, shape='circle', **extra):
        self.spec['elements'].append({'id': self._id('swatch1'), 'type': 'shape', 'shape': shape, 'box': [x0, y0, x1 - x0, y1 - y0], 'fill': 'auto'} | extra)

    def qr(self, x0, y0, side, **extra):
        self.spec['elements'].append({'id': 'qr', 'type': 'qr', 'box': [x0, y0, side, side]} | extra)

    def clear(self, x0, y0, x1, y1, mode='box', **extra):
        self.spec['erase'].append({'mode': mode, 'box': [x0, y0, x1 - x0, y1 - y0]} | extra)

    def save(self):
        with open(os.path.join(SPECS, '%02d.json' % self.n), 'w', encoding='utf-8', newline='\n') as fh:
            json.dump(self.spec, fh, ensure_ascii=False, indent=1)
        print('spec', self.n, self.spec['id'], len(self.spec['elements']), 'elements')
