"""Shared helpers for preparing the 27 built-in invitation templates.

Source artwork: the sanitized copies of template-Sample-Cards/ that Workflow 01 publishes
under public/assets/workflow-01/<slug>.webp (same pixel size as each original; sample
names, phone numbers, photos and third-party branding already replaced). The original
files in template-Sample-Cards/ are never modified.
"""
import json
import os

import cv2
import numpy as np

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
SPECS = os.path.join(os.path.dirname(__file__), 'specs')
SOURCE_DIR = os.path.join(ROOT, 'public', 'assets', 'workflow-01')
ORIGINAL_DIR = os.path.join(ROOT, 'template-Sample-Cards')
OUT_ASSETS = os.path.join(ROOT, 'public', 'assets', 'invitation', 'templates')
OUT_DEFS = os.path.join(ROOT, 'resources', 'invitation-templates')

# Sample card number -> template id (the Workflow 01 slug of its sanitized copy).
CARDS = {
    1: 'silver-moments', 2: 'lily-script', 3: 'apricot-vows', 4: 'sapphire-lace', 5: 'golden-lilies',
    6: 'ivory-botanicals', 7: 'copper-leaves', 8: 'garden-portrait', 9: 'garnet-mandala', 10: 'pampas-roses',
    11: 'harbour-evening', 12: 'champagne-piano', 14: 'blue-porcelain', 15: 'white-orchids', 16: 'gilded-soiree',
    18: 'rose-sendoff', 19: 'copper-kitchen', 20: 'pearl-promise', 21: 'terracotta-pampas', 22: 'sage-arch',
    24: 'blush-gala', 25: 'peach-peonies', 26: 'amber-roses', 27: 'umber-bloom', 28: 'evening-gold',
    29: 'sage-heirloom', 30: 'pressed-petals',
}


def original_path(card: int) -> str:
    return os.path.join(ORIGINAL_DIR, 'Sample_Card_%d.%s' % (card, 'png' if card == 30 else 'jpeg'))


def source(card: int) -> np.ndarray:
    """BGR source image (sanitized copy) at the original pixel size."""
    img = cv2.imread(os.path.join(SOURCE_DIR, CARDS[card] + '.webp'), cv2.IMREAD_COLOR)
    orig = cv2.imread(original_path(card), cv2.IMREAD_COLOR)
    assert img is not None and orig is not None
    assert img.shape[:2] == orig.shape[:2], (card, img.shape, orig.shape)
    return img


def load_spec(card: int) -> dict:
    with open(os.path.join(SPECS, '%02d.json' % card), encoding='utf-8') as fh:
        return json.load(fh)


def hex_of(bgr) -> str:
    b, g, r = [int(round(v)) for v in bgr]
    return '#%02x%02x%02x' % (r, g, b)


def text_mask(img: np.ndarray, x: int, y: int, w: int, h: int, threshold: float = 34.0, grow: int = 2, ink: str = '') -> np.ndarray:
    """Pixels of printed text inside a box: colour distance from a median-filtered
    background estimate (works for dark-on-light and light-on-dark). ink='light' or 'dark'
    keeps only letters brighter/darker than their surroundings (text printed on photographs)."""
    H, W = img.shape[:2]
    pad = max(8, int(h * 0.9))
    x0, y0, x1, y1 = max(0, x - pad), max(0, y - pad), min(W, x + w + pad), min(H, y + h + pad)
    crop = img[y0:y1, x0:x1]
    k = int(max(9, min(161, h * 1.3)))
    k += 1 - k % 2
    # medianBlur needs uint8 and k <= 255 for colour images.
    bg = cv2.medianBlur(crop, k)
    dist = np.sqrt(((crop.astype(np.float32) - bg.astype(np.float32)) ** 2).sum(axis=2))
    hit = dist > threshold
    if ink:
        diff = crop.astype(np.float32).mean(axis=2) - bg.astype(np.float32).mean(axis=2)
        hit &= diff > 0 if ink == 'light' else diff < 0
    m = hit.astype(np.uint8) * 255
    full = np.zeros((H, W), np.uint8)
    full[y0:y1, x0:x1] = m
    box = np.zeros((H, W), np.uint8)
    box[max(0, y):min(H, y + h), max(0, x):min(W, x + w)] = 255
    full = cv2.bitwise_and(full, box)
    if grow > 0:
        full = cv2.dilate(full, cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (2 * grow + 1, 2 * grow + 1)))
    return full
