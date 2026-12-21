// Workflow 04 design document operations: the JavaScript mirror of CardDocument.php.
// Pure functions only (no DOM); the server validates every document again.

export const GUEST_ROLES = { guest_name: '{guest}', pass: '{pass}', entries: '{entries}', code: '{code}' };
const UNMAPPED = ['label', 'custom'];
export const MAX_ELEMENTS = 60;
export const MAX_TEXT = 500;
const MAX_PARKED = 20;

export const clone = (value) => JSON.parse(JSON.stringify(value));
export const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
export const isGuest = (el) => el.type === 'text' && el.role in GUEST_ROLES;
/** Parts every guest's card needs: the QR code can never be removed. */
export const canRemove = (el) => el.type !== 'qr';

const phpRound = (v) => Math.round(v);
export const qrMin = (w, h) => Math.min(phpRound(Math.min(w, h) * 0.9), Math.max(130, phpRound(Math.min(w, h) * 0.1)));

/** Square, readable, upright and fully on the card. */
export function clampQr(el, w, h) {
    const side = Math.min(w, h, Math.max(qrMin(w, h), Math.min(el.w, el.h, w, h)));
    return { ...el, w: side, h: side, rot: 0, x: Math.max(0, Math.min(w - side, el.x)), y: Math.max(0, Math.min(h - side, el.y)) };
}

/** Keeps at least a grabbable part of every other element on the card. */
export function keepReachable(el, w, h) {
    const mx = Math.min(el.w / 2, w * 0.06);
    const my = Math.min(el.h / 2, h * 0.06);
    return { ...el, x: Math.max(mx - el.w, Math.min(w - mx, el.x)), y: Math.max(my - el.h, Math.min(h - my, el.y)) };
}

export function guestValues(lang, guest = null) {
    return {
        '{guest}': guest?.name ?? (lang === 'en' ? 'Guest Name' : 'Jina la Mgeni'),
        '{pass}': guest?.pass ?? 'Single',
        '{entries}': String(guest?.entries ?? '1'),
        '{code}': guest?.code ?? 'DEMO',
    };
}

export const fillGuest = (text, values) => text.replace(/\{(guest|pass|entries|code)\}/g, (token) => values[token]);

/**
 * Moves a design onto another template: the new layout and size, with edited wording and
 * uploaded photos carried over by role. What has no place is parked, never dropped.
 */
export function switchDesign(doc, template) {
    const next = clone(template);
    const parked = [...(doc.parked ?? [])];
    const edited = {};
    const photos = [];
    for (const el of doc.els) {
        if (el.type === 'text') {
            if (el.role in GUEST_ROLES) continue;
            if (UNMAPPED.includes(el.role)) {
                if (el.role === 'custom' || el.edited) parked.push({ role: el.role, text: el.text });
            } else if (el.edited) {
                (edited[el.role] ??= []).push(el.text);
            }
        } else if (el.type === 'photo' && el.src?.t === 'up') {
            photos.push(el.src);
        }
    }
    for (const el of next.els) {
        if (el.type === 'text' && edited[el.role]?.length) {
            Object.assign(el, { text: edited[el.role].shift(), edited: true, sample: false });
        } else if (el.type === 'photo' && photos.length) {
            Object.assign(el, { src: photos.shift(), zoom: 1, fx: 0.5, fy: 0.5 });
        }
    }
    for (const [role, texts] of Object.entries(edited)) texts.forEach((text) => parked.push({ role, text }));
    photos.forEach((src) => parked.push({ role: 'photo', src }));
    next.parked = parked.slice(-MAX_PARKED);
    return next;
}

export function uniqueId(doc, prefix) {
    const ids = new Set(doc.els.map((el) => el.id));
    let n = 1;
    while (ids.has(`${prefix}_${n}`)) n += 1;
    return `${prefix}_${n}`;
}

export function newText(doc, text, color = '#222222') {
    const short = Math.min(doc.w, doc.h);
    const size = Math.round(short * 0.05);
    const w = Math.round(doc.w * 0.6);
    const h = Math.round(size * 1.6);
    return {
        id: uniqueId(doc, 'text'), type: 'text', x: (doc.w - w) / 2, y: (doc.h - h) / 2, w, h, rot: 0, role: 'custom', text,
        font: 'playfair', weight: 'regular', size, color, align: 'center', lh: 1.2, ls: 0, upper: false, min: Math.max(6, Math.round(size * 0.6)),
        sample: false, edited: true, bg: null, bgA: 0,
    };
}

export function newPhoto(doc, id, iw, ih) {
    const side = Math.min(doc.w, doc.h) * 0.4;
    const k = side / Math.max(iw, ih);
    const [w, h] = [Math.round(iw * k), Math.round(ih * k)];
    return {
        id: uniqueId(doc, 'photo_new'), type: 'photo', x: (doc.w - w) / 2, y: (doc.h - h) / 2, w, h, rot: 0, src: { t: 'up', id },
        zoom: 1, fx: 0.5, fy: 0.5, shape: 'rect', radius: 0, fade: [0, 0, 0, 0], gray: false,
    };
}

export function newShape(doc, shape, color = '#c6a36a') {
    const side = Math.round(Math.min(doc.w, doc.h) * 0.12);
    return {
        id: uniqueId(doc, 'shape'), type: 'shape', x: (doc.w - side) / 2, y: (doc.h - side) / 2, w: side, h: side, rot: 0,
        shape, fill: color, stroke: null, strokeW: 0, radius: 0,
    };
}

/** A copy beside the original. Guest parts and the QR code exist once per card. */
export function duplicate(doc, id) {
    const el = doc.els.find((item) => item.id === id);
    if (!el || el.type === 'qr' || isGuest(el) || doc.els.length >= MAX_ELEMENTS) return null;
    const gap = Math.round(Math.min(doc.w, doc.h) * 0.03);
    const copy = { ...clone(el), id: uniqueId(doc, el.type), x: el.x + gap, y: el.y + gap };
    if (copy.type === 'text') Object.assign(copy, { role: 'custom', edited: true, sample: false });
    return copy;
}

/** Drawing order: guest parts are drawn after everything else and the QR code last. */
export const drawOrder = (doc) => [
    ...doc.els.filter((el) => el.type !== 'qr' && !isGuest(el)),
    ...doc.els.filter(isGuest),
    ...doc.els.filter((el) => el.type === 'qr'),
];

/** Moves an element one visible step up (+1) or down (-1) among the parts it can pass. */
export function reorder(doc, id, step) {
    const els = [...doc.els];
    const from = els.findIndex((el) => el.id === id);
    if (from < 0 || els[from].type === 'qr' || isGuest(els[from])) return els;
    let to = from + step;
    while (els[to] && (els[to].type === 'qr' || isGuest(els[to]))) to += step;
    if (!els[to]) return els;
    const [el] = els.splice(from, 1);
    els.splice(to, 0, el);
    return els;
}

export const sampleTexts = (doc) => doc.els.filter((el) => el.type === 'text' && el.sample && !el.edited);

/** Undo/redo of whole documents; quick repeats of one action (typing, sliding) are one step. */
export class History {
    constructor(doc, limit = 60) {
        this.limit = limit;
        this.reset(doc);
    }

    reset(doc) {
        this.stack = [clone(doc)];
        this.at = 0;
        this.key = null;
    }

    push(doc, key = null) {
        if (same(doc, this.stack[this.at])) return false;
        if (key !== null && key === this.key && this.at > 0 && this.at === this.stack.length - 1) {
            this.stack[this.at] = clone(doc);
            return true;
        }
        this.stack = [...this.stack.slice(0, this.at + 1), clone(doc)].slice(-this.limit);
        this.at = this.stack.length - 1;
        this.key = key;
        return true;
    }

    /** Ends a run of merged changes, so the next one is its own step. */
    settle() {
        this.key = null;
    }

    get canUndo() {
        return this.at > 0;
    }

    get canRedo() {
        return this.at < this.stack.length - 1;
    }

    undo() {
        if (!this.canUndo) return null;
        this.key = null;
        this.at -= 1;
        return clone(this.stack[this.at]);
    }

    redo() {
        if (!this.canRedo) return null;
        this.key = null;
        this.at += 1;
        return clone(this.stack[this.at]);
    }
}
