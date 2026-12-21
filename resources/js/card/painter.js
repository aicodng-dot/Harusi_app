// Draws a Workflow 04 design document on a canvas with the rules of CardRenderer.php,
// so what the customer edits is what guests receive.
import { coverView, layoutText, lineX, photoView, sampleQrDark } from './layout.js';
import { drawOrder, fillGuest, isGuest } from './document.js';

const FADE_STOPS = 8;

export class Painter {
    /** @param onReady called whenever a font or picture that a design needs has arrived */
    constructor({ fonts, srcUrl, onReady }) {
        this.fonts = Object.fromEntries(fonts.map((font) => [font.key, font]));
        this.srcUrl = srcUrl;
        this.onReady = onReady;
        this.images = new Map();
        this.faces = new Map();
        this.widths = new Map();
        this.layers = new Map();
        this.ruler = document.createElement('canvas').getContext('2d');
    }

    face(el) {
        const font = this.fonts[el.font] ?? this.fonts.playfair;
        return font.files[el.weight] ?? font.files.regular;
    }

    loadFace(face) {
        if (!this.faces.has(face.file)) {
            const entry = { ready: false };
            entry.promise = new FontFace(`ce-${face.file}`, `url("${face.url}")`).load().then((loaded) => {
                document.fonts.add(loaded);
                entry.ready = true;
                this.widths.clear();
                this.onReady?.();
            }).catch(() => { entry.failed = true; });
            this.faces.set(face.file, entry);
        }
        return this.faces.get(face.file);
    }

    loadImage(url) {
        if (!this.images.has(url)) {
            const img = new Image();
            const entry = { img, ready: false };
            entry.promise = new Promise((resolve) => {
                img.onload = () => { entry.ready = true; resolve(); this.onReady?.(); };
                img.onerror = () => { entry.failed = true; resolve(); };
            });
            img.decoding = 'async';
            img.src = url;
            this.images.set(url, entry);
        }
        return this.images.get(url);
    }

    /** Resolves once everything the document shows has loaded (or failed to). */
    async ready(doc) {
        const waits = [this.loadImage(this.srcUrl(doc, doc.bg.src)).promise];
        for (const el of doc.els) {
            if (el.type === 'text') waits.push(this.loadFace(this.face(el)).promise);
            if (el.type === 'photo' && el.src) waits.push(this.loadImage(this.srcUrl(doc, el.src)).promise);
        }
        await Promise.all(waits);
    }

    /** Is any picture of this document missing? */
    failed(doc) {
        const sources = [doc.bg.src, ...doc.els.filter((el) => el.type === 'photo' && el.src).map((el) => el.src)];
        return sources.some((src) => this.images.get(this.srcUrl(doc, src))?.failed);
    }

    advance(file, text) {
        const key = `${file}|${text}`;
        let width = this.widths.get(key);
        if (width === undefined) {
            this.ruler.font = `100px "ce-${file}"`;
            width = this.ruler.measureText(text).width / 100;
            if (this.widths.size > 8000) this.widths.clear();
            this.widths.set(key, width);
        }
        return width;
    }

    layout(el, text = el.text) {
        const face = this.face(el);
        this.loadFace(face);
        const width = (line, size) => {
            if (line === '') return 0;
            if (!el.ls) return this.advance(face.file, line) * size;
            const chars = [...line];
            return chars.reduce((sum, char) => sum + this.advance(face.file, char), 0) * size + el.ls * size * (chars.length - 1);
        };
        return layoutText(el, face, width, text);
    }

    /** @returns Set of ids whose text does not fit its box */
    paint(ctx, doc, scale, values) {
        const overflow = new Set();
        ctx.setTransform(scale, 0, 0, scale, 0, 0);
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.fillStyle = '#f4f1ea';
        ctx.fillRect(0, 0, doc.w, doc.h);
        const background = this.loadImage(this.srcUrl(doc, doc.bg.src));
        if (background.ready) {
            const { naturalWidth: iw, naturalHeight: ih } = background.img;
            const v = coverView(iw, ih, doc.w, doc.h);
            ctx.drawImage(background.img, v.sx, v.sy, v.sw, v.sh, 0, 0, doc.w, doc.h);
        }
        if (doc.bg.tint && doc.bg.tintA > 0) {
            ctx.globalAlpha = doc.bg.tintA;
            ctx.fillStyle = doc.bg.tint;
            ctx.fillRect(0, 0, doc.w, doc.h);
            ctx.globalAlpha = 1;
        }
        for (const el of drawOrder(doc)) {
            ctx.save();
            if (el.rot) {
                ctx.translate(el.x + el.w / 2, el.y + el.h / 2);
                ctx.rotate((el.rot * Math.PI) / 180);
                ctx.translate(-el.x - el.w / 2, -el.y - el.h / 2);
            }
            if (el.type === 'text') {
                if (this.text(ctx, el, isGuest(el) ? fillGuest(el.text, values) : el.text)) overflow.add(el.id);
            } else if (el.type === 'photo') {
                this.photo(ctx, doc, el, scale);
            } else if (el.type === 'shape') {
                this.shape(ctx, el);
            } else {
                this.sampleQr(ctx, el);
            }
            ctx.restore();
        }
        return overflow;
    }

    text(ctx, el, text) {
        if (text.trim() === '') return false;
        const face = this.face(el);
        const layout = this.layout(el, text);
        if (!this.loadFace(face).ready) return false;
        if (el.bg && el.bgA > 0) {
            ctx.globalAlpha = el.bgA;
            ctx.fillStyle = el.bg;
            ctx.beginPath();
            ctx.roundRect(el.x, el.y, el.w, el.h, Math.min(el.w, el.h) * 0.2);
            ctx.fill();
            ctx.globalAlpha = 1;
        }
        ctx.font = `${layout.size}px "ce-${face.file}"`;
        ctx.fillStyle = el.color;
        ctx.textBaseline = 'alphabetic';
        ctx.textAlign = 'left';
        layout.lines.forEach((line, i) => {
            let x = lineX(el, layout.widths[i]);
            const y = layout.baseline0 + i * layout.lineHeight;
            if (!el.ls) {
                ctx.fillText(line, x, y);
                return;
            }
            for (const char of line) {
                if (char !== ' ') ctx.fillText(char, x, y);
                x += this.advance(face.file, char) * layout.size + el.ls * layout.size;
            }
        });
        return layout.overflow;
    }

    photo(ctx, doc, el, scale) {
        if (!el.src) return;
        const url = this.srcUrl(doc, el.src);
        const entry = this.loadImage(url);
        if (!entry.ready) {
            ctx.fillStyle = '#e9e4da';
            ctx.fillRect(el.x, el.y, el.w, el.h);
            return;
        }
        const pw = Math.max(1, Math.round(el.w * scale));
        const ph = Math.max(1, Math.round(el.h * scale));
        const key = JSON.stringify([url, pw, ph, el.zoom, el.fx, el.fy, el.shape, el.radius, el.fade, el.gray]);
        let layer = this.layers.get(el.id);
        if (layer?.key !== key) {
            layer = { key, canvas: this.photoLayer(el, entry.img, pw, ph) };
            this.layers.set(el.id, layer);
        }
        ctx.drawImage(layer.canvas, el.x, el.y, el.w, el.h);
    }

    photoLayer(el, img, w, h) {
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const c = canvas.getContext('2d');
        c.imageSmoothingQuality = 'high';
        const v = photoView(el, img.naturalWidth, img.naturalHeight);
        c.drawImage(img, v.sx, v.sy, v.vw, v.vh, 0, 0, w, h);
        if (el.gray) {
            c.globalCompositeOperation = 'saturation';
            c.fillStyle = '#808080';
            c.fillRect(0, 0, w, h);
        }
        c.globalCompositeOperation = 'destination-in';
        if (el.shape !== 'rect') {
            c.fillStyle = '#000';
            c.beginPath();
            shapePath(c, el, w, h);
            c.fill();
        }
        const [left, top, right, bottom] = el.fade;
        [[left, 0, 0, left * w, 0], [right, w, 0, w - right * w, 0], [top, 0, 0, 0, top * h], [bottom, 0, h, 0, h - bottom * h]].forEach(([amount, x0, y0, x1, y1]) => {
            if (amount <= 0) return;
            const gradient = c.createLinearGradient(x0, y0, x1, y1);
            for (let i = 0; i <= FADE_STOPS; i += 1) {
                const t = i / FADE_STOPS;
                gradient.addColorStop(t, `rgba(0,0,0,${t * t * (3 - 2 * t)})`);
            }
            c.fillStyle = gradient;
            c.fillRect(0, 0, w, h);
        });
        return canvas;
    }

    shape(ctx, el) {
        const inset = el.stroke && el.strokeW > 0 ? el.strokeW : 0;
        const path = (pad) => {
            ctx.beginPath();
            const [w, h] = [Math.max(0, el.w - 2 * pad), Math.max(0, el.h - 2 * pad)];
            if (el.shape === 'circle') ctx.ellipse(el.x + el.w / 2, el.y + el.h / 2, w / 2, h / 2, 0, 0, Math.PI * 2);
            else ctx.roundRect(el.x + pad, el.y + pad, w, h, Math.max(0, el.radius * Math.min(el.w, el.h) - pad));
        };
        if (inset) {
            path(0);
            ctx.fillStyle = el.stroke;
            ctx.fill();
        }
        if (el.fill) {
            path(inset);
            ctx.fillStyle = el.fill;
            ctx.fill();
        }
    }

    sampleQr(ctx, el) {
        ctx.fillStyle = '#fff';
        ctx.fillRect(el.x, el.y, el.w, el.w);
        const m = el.w / 33;
        const box = (c, r, n, color) => {
            ctx.fillStyle = color;
            ctx.fillRect(el.x + (4 + c) * m, el.y + (4 + r) * m, n * m, n * m);
        };
        for (let r = 0; r < 25; r += 1) {
            for (let c = 0; c < 25; c += 1) if (sampleQrDark(r, c)) box(c, r, 1.02, '#111');
        }
        [[0, 0], [18, 0], [0, 18]].forEach(([c, r]) => {
            box(c, r, 7, '#111');
            box(c + 1, r + 1, 5, '#fff');
            box(c + 2, r + 2, 3, '#111');
        });
    }
}

function shapePath(c, el, w, h) {
    if (el.shape === 'circle') c.arc(w / 2, h / 2, Math.min(w, h) / 2, 0, Math.PI * 2);
    else if (el.shape === 'oval') c.ellipse(w / 2, h / 2, w / 2, h / 2, 0, 0, Math.PI * 2);
    else if (el.shape === 'rounded') c.roundRect(0, 0, w, h, el.radius * Math.min(w, h));
    else {
        c.arc(w / 2, w / 2, w / 2, Math.PI, 0);
        c.lineTo(w, Math.max(h, w / 2));
        c.lineTo(0, Math.max(h, w / 2));
        c.closePath();
    }
}
