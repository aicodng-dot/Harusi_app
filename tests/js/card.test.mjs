import test from 'node:test';
import assert from 'node:assert/strict';
import { contains, coverView, layoutText, normalizeAngle, panPhoto, photoView, resizeBox, sampleQrDark, snap, wrap } from '../../resources/js/card/layout.js';
import { clampQr, drawOrder, duplicate, History, newText, qrMin, reorder, switchDesign } from '../../resources/js/card/document.js';

const near = (a, b, e = 1e-6) => assert.ok(Math.abs(a - b) <= e, `${a} is not near ${b}`);
// Every character is half the font size wide, which makes expected sizes easy to work out.
const width = (line, size) => line.length * size * 0.5;
const text = (extra = {}) => ({ id: 't', type: 'text', role: 'names', text: 'Amina', x: 0, y: 0, w: 100, h: 40, rot: 0, size: 20, min: 10, lh: 1, ls: 0, align: 'center', ...extra });
const qr = (extra = {}) => ({ id: 'qr', type: 'qr', x: 700, y: 700, w: 200, h: 200, rot: 0, ...extra });
const doc = (els, extra = {}) => ({ schema: 2, template: 'a', w: 1000, h: 1000, lang: 'sw', bg: {}, els, parked: [], ...extra });

test('wraps at words, keeps manual line breaks and never cuts a long word', () => {
    const measure = (s) => s.length;
    assert.deepEqual(wrap('Amina na  Juma', measure, 8), ['Amina na', 'Juma']);
    assert.deepEqual(wrap('a\n\nb', measure, 8), ['a', '', 'b']);
    assert.deepEqual(wrap('Mwanaisha ni', measure, 4), ['Mwanaisha', 'ni']);
});

test('long text shrinks to fit, stops at its smallest size and is then flagged', () => {
    assert.equal(layoutText(text(), { asc: 0.9, desc: 0.2 }, width).size, 20);
    const shrunk = layoutText(text({ text: 'Mwanaisha-Abdallah', w: 120, h: 20 }), { asc: 0.9, desc: 0.2 }, width);
    assert.ok(shrunk.size < 20 && shrunk.size >= 10 && !shrunk.overflow);
    const tooLong = layoutText(text({ text: 'x'.repeat(60) }), { asc: 0.9, desc: 0.2 }, width);
    assert.equal(tooLong.size, 10);
    assert.equal(tooLong.overflow, true);
});

test('text is centred vertically on the baseline the server uses', () => {
    const l = layoutText(text(), { asc: 0.8, desc: 0.2 }, width);
    near(l.top, 10);
    near(l.baseline0, 10 + 0.8 * 20);
});

test('a photo keeps its proportions and can never leave its frame empty', () => {
    const el = { x: 0, y: 0, w: 100, h: 100, rot: 0, zoom: 1, fx: 0.5, fy: 0.5 };
    const v = photoView(el, 400, 200);
    near(v.vw / v.vh, 1);
    near(v.sx, 100);
    const moved = panPhoto(el, 400, 200, 10000, 0);
    near(photoView({ ...el, ...moved }, 400, 200).sx, 0);
    const c = coverView(400, 200, 100, 100);
    near(c.sw, 200);
    near(c.sx, 100);
});

test('resizing keeps the opposite corner still, also when the element is rotated', () => {
    const corner = (b, rot) => {
        const a = (rot * Math.PI) / 180;
        const [lx, ly] = [-b.w / 2, -b.h / 2];
        return [b.x + b.w / 2 + lx * Math.cos(a) - ly * Math.sin(a), b.y + b.h / 2 + lx * Math.sin(a) + ly * Math.cos(a)];
    };
    for (const rot of [0, 30, 90]) {
        const start = { x: 100, y: 100, w: 80, h: 40, rot };
        const end = resizeBox(start, 1, 1, 25, 10);
        const [a, b] = [corner(start, rot), corner(end, rot)];
        near(a[0], b[0], 1e-6);
        near(a[1], b[1], 1e-6);
    }
    const kept = resizeBox({ x: 0, y: 0, w: 80, h: 40, rot: 0 }, 1, 1, 80, 0, { ratio: true });
    near(kept.w / kept.h, 2);
    assert.ok(contains({ x: 0, y: 0, w: 100, h: 10, rot: 90 }, 50, 50));
    assert.ok(!contains({ x: 0, y: 0, w: 100, h: 10, rot: 90 }, 95, 5));
    assert.equal(normalizeAngle(270), -90);
});

test('moving near the middle of the card snaps and shows a guide', () => {
    const s = snap({ x: 452, y: 10, w: 100, h: 50 }, 1000, 1000, 6);
    near(s.x, 450);
    assert.equal(s.y, 10);
    assert.deepEqual(s.guides, [{ axis: 'x', at: 500 }]);
});

test('the QR code stays square, readable, upright and on the card', () => {
    const c = clampQr(qr({ x: 990, y: -50, w: 20, h: 60, rot: 40 }), 1000, 1000);
    assert.equal(c.w, qrMin(1000, 1000));
    assert.equal(c.w, c.h);
    assert.equal(c.rot, 0);
    assert.ok(c.x + c.w <= 1000 && c.y === 0);
    assert.equal(sampleQrDark(0, 0), false);
});

test('nothing can be drawn over the QR code and it cannot be copied', () => {
    const d = doc([qr(), text({ role: 'guest_name', id: 'g', text: '{guest}' }), text()]);
    assert.deepEqual(drawOrder(d).map((el) => el.id), ['t', 'g', 'qr']);
    assert.equal(duplicate(d, 'qr'), null);
    assert.equal(duplicate(d, 'g'), null);
    assert.equal(duplicate(d, 't').role, 'custom');
    assert.deepEqual(reorder(d, 'qr', -1), d.els);
});

test('changing design keeps edited wording and own photos, and parks what has no place', () => {
    const up = (id) => ({ t: 'up', id: id.repeat(32) });
    const photo = (id, src) => ({ id, type: 'photo', x: 0, y: 0, w: 10, h: 10, rot: 0, src, zoom: 3, fx: 0.1, fy: 0.1 });
    const from = doc([
        text({ text: 'Zawadi & Enzi', edited: true }), text({ id: 'v', role: 'venue', text: 'Event venue', edited: false }),
        text({ id: 'q', role: 'quote', text: 'Karibuni', edited: true }), text({ id: 'c', role: 'custom', text: 'Extra', edited: true }),
        photo('p1', up('a')), photo('p2', up('b')), qr(),
    ]);
    const to = doc([text({ x: 5 }), text({ id: 'v', role: 'venue', text: 'New venue' }), photo('p', { t: 'tpl', f: 'photo1.jpg' }), qr({ x: 1 })], { template: 'b', w: 600, h: 900 });
    const before = JSON.stringify([from, to]);
    const next = switchDesign(from, to);
    assert.equal(JSON.stringify([from, to]), before);
    assert.deepEqual([next.template, next.w, next.h], ['b', 600, 900]);
    assert.equal(next.els[0].text, 'Zawadi & Enzi');
    assert.equal(next.els[0].x, 5);
    assert.equal(next.els[1].text, 'New venue');
    assert.deepEqual(next.els[2].src, up('a'));
    assert.deepEqual(next.parked, [{ role: 'custom', text: 'Extra' }, { role: 'quote', text: 'Karibuni' }, { role: 'photo', src: up('b') }]);
});

test('undo and redo: typing is one step and a new change clears redo', () => {
    const d = doc([text(), qr()]);
    const h = new History(d);
    const typed = (value) => doc([text({ text: value }), qr()]);
    h.push(typed('Z'), 'type:t');
    h.push(typed('Za'), 'type:t');
    h.settle();
    h.push(typed('Zaw'), 'type:t');
    assert.equal(h.undo().els[0].text, 'Za');
    assert.equal(h.undo().els[0].text, 'Amina');
    assert.equal(h.undo(), null);
    assert.equal(h.redo().els[0].text, 'Za');
    h.push(doc([newText(d, 'x'), qr()]));
    assert.equal(h.canRedo, false);
});
