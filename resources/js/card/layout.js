// Workflow 04 card geometry: the JavaScript mirror of CardText.php and CardRenderer.php.
// Pure functions only (no DOM), so the same rules are unit-tested in tests/js.

/** Greedy word wrap; "\n" starts a new line and a single over-wide word stays whole. */
export function wrap(text, measure, maxWidth) {
    const lines = [];
    for (const paragraph of text.split('\n')) {
        const words = paragraph.trim().split(/ +/).filter(Boolean);
        if (!words.length) {
            lines.push('');
            continue;
        }
        let line = '';
        for (const word of words) {
            const candidate = line === '' ? word : `${line} ${word}`;
            if (line !== '' && measure(candidate) > maxWidth) {
                lines.push(line);
                line = word;
            } else {
                line = candidate;
            }
        }
        lines.push(line);
    }
    return lines;
}

export const displayText = (el, text = el.text) => (el.upper ? text.toUpperCase() : text);

/**
 * @param el        text element
 * @param metrics   {asc, desc} of the font file
 * @param width     (line, size) => advance width in card pixels, letter spacing included
 */
export function layoutText(el, metrics, width, text = el.text) {
    const shown = displayText(el, text);
    let size = el.size;
    const min = Math.min(size, el.min);
    let lines;
    let widths;
    let fits;
    for (;;) {
        const current = size;
        const measure = (line) => width(line, current);
        lines = wrap(shown, measure, el.w);
        widths = lines.map(measure);
        fits = lines.length * size * el.lh <= el.h + 0.5 && Math.max(0, ...widths) <= el.w + 0.5;
        if (fits || size <= min) break;
        size = Math.max(min, size - Math.max(0.5, size * 0.05));
    }
    const lineHeight = size * el.lh;
    const top = el.y + (el.h - lines.length * lineHeight) / 2;
    const baseline0 = top + (lineHeight - (metrics.asc + metrics.desc) * size) / 2 + metrics.asc * size;
    return { size, lines, widths, lineHeight, top, baseline0, overflow: !fits };
}

export function lineX(el, lineWidth) {
    if (el.align === 'left') return el.x;
    if (el.align === 'right') return el.x + el.w - lineWidth;
    return el.x + (el.w - lineWidth) / 2;
}

/** The part of the photo that shows inside its frame, in photo pixels. */
export function photoView(el, iw, ih) {
    const k = Math.max(el.w / iw, el.h / ih) * Math.max(1, el.zoom);
    const vw = el.w / k;
    const vh = el.h / k;
    return {
        k,
        vw,
        vh,
        sx: Math.max(0, Math.min(iw - vw, el.fx * iw - vw / 2)),
        sy: Math.max(0, Math.min(ih - vh, el.fy * ih - vh / 2)),
    };
}

/** Moves the photo inside its frame by a drag given in card pixels (frame rotation included). */
export function panPhoto(el, iw, ih, dx, dy) {
    const [lx, ly] = rotate(dx, dy, -el.rot);
    const { k, vw, vh, sx, sy } = photoView(el, iw, ih);
    const x = Math.max(0, Math.min(iw - vw, sx - lx / k));
    const y = Math.max(0, Math.min(ih - vh, sy - ly / k));
    return { fx: (x + vw / 2) / iw, fy: (y + vh / 2) / ih };
}

/** The whole uploaded background covers the card without being stretched. */
export function coverView(iw, ih, w, h) {
    const k = Math.max(w / iw, h / ih);
    return { sx: (iw - w / k) / 2, sy: (ih - h / k) / 2, sw: w / k, sh: h / k };
}

export function rotate(x, y, degrees) {
    const a = (degrees * Math.PI) / 180;
    return [x * Math.cos(a) - y * Math.sin(a), x * Math.sin(a) + y * Math.cos(a)];
}

export const normalizeAngle = (degrees) => {
    const a = ((((degrees + 180) % 360) + 360) % 360) - 180;
    return a === -180 ? 180 : a;
};

/** Is a card point inside an element (its rotation included)? */
export function contains(el, px, py, pad = 0) {
    const [lx, ly] = rotate(px - (el.x + el.w / 2), py - (el.y + el.h / 2), -el.rot);
    return Math.abs(lx) <= el.w / 2 + pad && Math.abs(ly) <= el.h / 2 + pad;
}

/**
 * Resizes from a handle (hx, hy are -1, 0 or 1) with the opposite side staying where it is.
 * `ratio` keeps the proportions (text, photos from a corner, and always the QR code).
 */
export function resizeBox(start, hx, hy, dx, dy, { minW = 12, minH = 12, ratio = false } = {}) {
    const [lx, ly] = rotate(dx, dy, -start.rot);
    let w = Math.max(minW, start.w + hx * lx);
    let h = Math.max(minH, start.h + hy * ly);
    if (ratio) {
        const k = Math.max(minW / start.w, minH / start.h, hx && hy ? (w / start.w + h / start.h) / 2 : hx ? w / start.w : h / start.h);
        w = start.w * k;
        h = start.h * k;
    }
    const [cx, cy] = rotate((hx * (w - start.w)) / 2, (hy * (h - start.h)) / 2, start.rot);
    return { x: start.x + start.w / 2 + cx - w / 2, y: start.y + start.h / 2 + cy - h / 2, w, h };
}

/** Snaps a moving box to the card centre/edges; returns the corrected position and the guides to show. */
export function snap(box, cardW, cardH, tolerance, others = []) {
    const guides = [];
    const axis = (start, size, card, key) => {
        const lines = [card / 2, 0, card, ...others.flatMap((o) => (key === 'x' ? [o.x + o.w / 2] : [o.y + o.h / 2]))];
        let best = null;
        for (const line of lines) {
            const edge = line === 0 || line === card;
            for (const at of edge ? [0, size] : [size / 2]) {
                const delta = line - (start + at);
                if (Math.abs(delta) <= tolerance && (best === null || Math.abs(delta) < Math.abs(best.delta))) best = { delta, line };
            }
        }
        if (best) guides.push({ axis: key, at: best.line });
        return best ? start + best.delta : start;
    };
    return { x: axis(box.x, box.w, cardW, 'x'), y: axis(box.y, box.h, cardH, 'y'), guides };
}

/** Sample QR modules shared with the GD renderer: never a scannable code. */
export function sampleQrDark(r, c) {
    const finder = (r < 8 && c < 8) || (r < 8 && c > 16) || (r > 16 && c < 8);
    return !finder && (r * 7 + c * 13 + r * c) % 5 < 2;
}
