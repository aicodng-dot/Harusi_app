"""Writes public/assets/invitation/fonts/metrics.json: ascent/descent (em fractions, from
the hhea table) per font file. Web, Android and the GD renderer all place each text line's
baseline with the same formula, so these two numbers keep line positions identical."""
import glob
import json
import os

from fontTools.ttLib import TTFont

from common import ROOT

folder = os.path.join(ROOT, 'public', 'assets', 'invitation', 'fonts')
out = {}
for path in sorted(glob.glob(os.path.join(folder, '*.ttf'))):
    font = TTFont(path, lazy=True)
    upm = float(font['head'].unitsPerEm)
    out[os.path.splitext(os.path.basename(path))[0]] = {
        'asc': round(font['hhea'].ascent / upm, 4),
        'desc': round(-font['hhea'].descent / upm, 4),
    }
with open(os.path.join(folder, 'metrics.json'), 'w', encoding='utf-8') as fh:
    json.dump(out, fh, indent=1, sort_keys=True)
print(len(out), 'fonts')
