// Workflow 04 Invitation Card workspace: gallery + direct on-card editing.
// Geometry, document rules and drawing live in ./card; this file is the interface.
import { contains, normalizeAngle, panPhoto, resizeBox, snap } from './card/layout.js';
import {
    canRemove, clampQr, clone, drawOrder, duplicate, guestValues, History, isGuest, keepReachable, MAX_ELEMENTS, MAX_TEXT,
    newPhoto, newShape, newText, qrMin, reorder, same, sampleTexts, switchDesign,
} from './card/document.js';
import { Painter } from './card/painter.js';
import { isPdf, prepareImage, preparePdf } from './card/files.js';

const boot = JSON.parse(document.getElementById('ce-boot').textContent);
const S = boot.strings;
const $ = (name) => document.querySelector(`[data-ce-${name}]`);
const templates = Object.fromEntries(boot.library.templates.map((item) => [item.id, item]));
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const [stage, card, canvas, box, tools, sheet, parts] = ['stage', 'card', 'canvas', 'box', 'tools', 'sheet', 'parts'].map($);
const ctx = canvas.getContext('2d');
const backupKey = `pe-card-draft-${boot.event.id}`;
const canEdit = boot.canEdit;

let doc = null;
let history = null;
let selected = null; // element id, 'bg' or null
let sheetName = null;
let preview = false;
let overflow = new Set();
let view = { z: 1, x: 0, y: 0 };
let zoomedFor = null; // text the view moved closer to by itself, undone when it is closed
let fit = { scale: 1, left: 0, top: 0 };
let version = boot.state.version;
let baseVersion = boot.state.draft?.base_version ?? version;
let revision = boot.state.draft?.revision ?? null;
let saved = boot.state.saved?.document ?? null;

const painter = new Painter({ fonts: boot.library.fonts, srcUrl, onReady: () => render() });

function srcUrl(design, src) {
    if (src.t === 'up') return boot.urls.photoUrl.replace('0'.repeat(32), src.id);
    return `${boot.library.asset_base}/${design.template}/${src.f ?? 'background.jpg'}?v=${boot.library.version}`;
}

const find = (id = selected) => doc?.els.find((el) => el.id === id) ?? null;
const nameOf = (el) => S.roles[el.type === 'text' ? el.role : el.type] ?? S.roles.custom;

function h(tag, props = {}, ...children) {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(props)) {
        if (key === 'style') node.style.cssText = value;
        else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
        else if (key in node && !key.startsWith('aria') && key !== 'list') node[key] = value;
        else node.setAttribute(key, value);
    }
    node.append(...children.filter((child) => child !== null && child !== undefined));
    return node;
}

const ICONS = {
    edit: 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4', font: 'M5 19 11 5h1l6 14M7.5 14h8', color: 'M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.500 6-11 6-11Z',
    size: 'M3 18 7.500 7h1L13 18M4.500 14.500h7M15 18l3-7h.5l3 7M16 16h5', align: 'M4 6h16M7 10h10M4 14h16M7 18h10', more: 'M5 12h.01M12 12h.01M19 12h.01',
    remove: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3', replace: 'M4 9a8 8 0 0 1 14-3l2 2M20 4v4h-4M20 15a8 8 0 0 1-14 3l-2-2M4 20v-4h4',
    crop: 'M7 2v15h15M2 7h15v15', shape: 'M4 4h9v9H4zM15.500 21a5.500 5.500 0 1 0 0-11 5.500 5.500 0 0 0 0 11Z', rotate: 'M20 12a8 8 0 1 1-2.500-5.800M20 3v5h-5',
    design: 'M4 4h7v9H4zM13 4h7v5h-7zM13 11h7v9h-7zM4 15h7v5H4z', text: 'M5 7V5h14v2M12 5v14M9 19h6', photo: 'M3 5h18v14H3zM8 11a1.500 1.500 0 1 0 0-3 1.500 1.500 0 0 0 0 3ZM21 16l-5-5-8 8',
    background: 'M3 5h18v14H3zM3 15l6-6 5 5 3-3 4 4', undo: 'M8 5 4 9l4 4M4 9h10a6 6 0 0 1 0 12h-3', duplicate: 'M8 8h12v12H8zM16 8V4H4v12h4',
    forward: 'M12 19V5M6 11l6-6 6 6', backward: 'M12 5v14M6 13l6 6 6-6', upload: 'M12 15V4M7.500 8.500 12 4l4.500 4.500M4 15v5h16v-5',
};

function icon(name) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    Object.entries({ class: 'ui-icon', viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': name === 'more' ? 3.5 : 1.8, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })
        .forEach(([key, value]) => svg.setAttribute(key, value));
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', ICONS[name]);
    svg.append(path);
    return svg;
}

// ----- Drawing -------------------------------------------------------------------------------

const coarse = window.matchMedia('(pointer: coarse)');

/** Touch screens: text too small to read on a wide card is brought closer while it is selected. */
function bringCloser() {
    const el = find();
    if (el?.type !== 'text' || !coarse.matches) {
        if (zoomedFor) view = { z: 1, x: 0, y: 0 };
        zoomedFor = null;
        return;
    }
    if (zoomedFor === null && view.z > 1) return; // The customer's own zoom stays.
    const { base } = measureStage();
    const z = Math.max(1, Math.min(5, 15 / (el.size * base), (stage.clientWidth - 56) / (el.w * base)));
    view = { z, x: -(el.x + el.w / 2 - doc.w / 2) * base * z, y: -(el.y + el.h / 2 - doc.h / 2) * base * z };
    zoomedFor = z > 1 ? el.id : null;
}

let frame = 0;
function render() {
    if (!frame) frame = requestAnimationFrame(paint);
}

function measureStage() {
    const pad = window.innerWidth < 600 ? 14 : 28;
    const [sw, sh] = [stage.clientWidth, stage.clientHeight];
    const base = Math.max(0.02, Math.min((sw - pad * 2) / doc.w, (sh - pad * 2) / doc.h));
    const scale = base * view.z;
    const [w, hh] = [doc.w * scale, doc.h * scale];
    const limit = (size, room) => Math.max(0, (size - room) / 2 + pad);
    if (view.z <= 1) view = { z: 1, x: 0, y: 0 };
    view.x = Math.max(-limit(w, sw), Math.min(limit(w, sw), view.x));
    view.y = Math.max(-limit(hh, sh), Math.min(limit(hh, sh), view.y));
    fit = { scale, left: (sw - w) / 2 + view.x, top: (sh - hh) / 2 + view.y };
    return { base };
}

function paint() {
    frame = 0;
    if (!doc || document.body.dataset.view !== 'editor') return;
    measureStage();
    const [w, hh] = [doc.w * fit.scale, doc.h * fit.scale];
    card.style.transform = `translate(${fit.left}px, ${fit.top}px)`;
    card.style.width = `${w}px`;
    card.style.height = `${hh}px`;
    // Sharp on dense screens without ever drawing more pixels than a phone can handle.
    const pixels = Math.min(Math.round(w * (window.devicePixelRatio || 1)), 2600, Math.round(2600 * (doc.w / doc.h)) || 2600);
    const rows = Math.round((pixels * doc.h) / doc.w);
    if (canvas.width !== pixels || canvas.height !== rows) {
        canvas.width = pixels;
        canvas.height = rows;
    }
    overflow = painter.paint(ctx, doc, pixels / doc.w, guestValues(doc.lang));
    drawBox();
}

const HANDLES = { nw: [-1, -1], ne: [1, -1], sw: [-1, 1], se: [1, 1], e: [1, 0], w: [-1, 0], n: [0, -1], s: [0, 1] };

function handlesFor(el, w, hh) {
    if (sheetName === 'crop') return [];
    const corners = Math.min(w, hh) < 34 ? ['se'] : ['nw', 'ne', 'sw', 'se'];
    const sides = el.type === 'qr' ? [] : [...(hh >= 22 || el.type === 'text' ? ['e', 'w'] : []), ...(el.type !== 'text' && w >= 70 && hh >= 70 ? ['n', 's'] : [])];
    return [...corners, ...sides, ...(el.type === 'qr' ? [] : ['rotate'])];
}

function drawBox() {
    const el = find();
    box.hidden = !el || preview;
    if (box.hidden) return;
    const s = fit.scale;
    const [w, hh] = [el.w * s, el.h * s];
    box.style.cssText = `left:${el.x * s - 2}px;top:${el.y * s - 2}px;width:${w + 4}px;height:${hh + 4}px;transform:rotate(${el.rot}deg)`;
    box.classList.toggle('is-crop', sheetName === 'crop');
    box.classList.toggle('is-overflow', overflow.has(el.id));
    const wanted = handlesFor(el, w, hh);
    if (box.dataset.handles !== wanted.join()) {
        box.dataset.handles = wanted.join();
        box.replaceChildren(...wanted.map((key) => h('span', { className: `ce-handle${key === 'rotate' ? ' is-rotate' : 'ew'.includes(key) ? ' is-side-x' : 'ns'.includes(key) ? ' is-side-y' : ''}`, 'data-h': key })));
    }
    // The rotation handle sits outside the element and flips up near the bottom edge of the screen.
    const below = fit.top + (el.y + el.h) * s + 48 < stage.clientHeight;
    for (const node of box.children) {
        const [hx, hy] = HANDLES[node.dataset.h] ?? [0, 0];
        node.style.left = `${50 + hx * 50}%`;
        node.style.top = node.dataset.h === 'rotate' ? (below ? 'calc(100% + 30px)' : '-30px') : `${50 + hy * 50}%`;
        if (node.dataset.h !== 'rotate') node.style.cursor = hx && hy ? (hx === hy ? 'nwse-resize' : 'nesw-resize') : hx ? 'ew-resize' : 'ns-resize';
    }
}

function showGuides(guides = []) {
    for (const axis of ['x', 'y']) {
        const guide = guides.find((item) => item.axis === axis);
        const node = document.querySelector(`[data-ce-guide="${axis}"]`);
        node.hidden = !guide;
        if (guide) node.style[axis === 'x' ? 'left' : 'top'] = `${guide.at * fit.scale}px`;
    }
}

// ----- Changing the document -------------------------------------------------------------------

/** Replaces one element (live); call commit() to make it an undoable, saved change. */
function patch(id, values) {
    doc = { ...doc, els: doc.els.map((el) => {
        if (el.id !== id) return el;
        const next = { ...el, ...values };
        return next.type === 'qr' ? clampQr(next, doc.w, doc.h) : keepReachable(next, doc.w, doc.h);
    }) };
    render();
}

function commit(key = null) {
    if (!history.push(doc, key)) return;
    afterChange();
}

function change(values, key = null) {
    patch(selected, values);
    commit(key);
}

function afterChange() {
    $('undo').disabled = !history.canUndo;
    $('redo').disabled = !history.canRedo;
    scheduleDraft();
    render();
}

function restore(next) {
    if (!next) return;
    doc = next;
    if (selected !== 'bg' && !find()) selected = null;
    if (sheetName === 'edit' || !selected) sheetName = null;
    listParts();
    refreshDock();
    afterChange();
}

function select(id, sheetToOpen = null) {
    if (!canEdit) return;
    history.settle();
    selected = id;
    sheetName = sheetToOpen;
    refreshDock();
    bringCloser();
    const el = find();
    if (el) parts.setAttribute('data-selected', S.editor.selected.replace(':name', nameOf(el)));
    render();
}

function addElement(el, sheetToOpen = null) {
    if (!el || doc.els.length >= MAX_ELEMENTS) return;
    doc = { ...doc, els: [...doc.els, el] };
    history.settle();
    commit();
    listParts();
    select(el.id, sheetToOpen);
}

function removeSelected() {
    const el = find();
    if (!el || !canRemove(el)) return;
    doc = { ...doc, els: doc.els.filter((item) => item.id !== el.id) };
    selected = null;
    sheetName = null;
    commit();
    listParts();
    refreshDock();
    bringCloser();
    toast(`${S.tools.remove}: ${nameOf(el)}`, S.editor.undo, () => restore(history.undo()));
}

/** Resizing text means its letters grow with the box, around the middle. */
function scaleText(el, size) {
    const k = size / el.size;
    const [w, hh] = [el.w * k, el.h * k];
    return { size, min: el.min * k, w, h: hh, x: el.x + (el.w - w) / 2, y: el.y + (el.h - hh) / 2 };
}

// ----- Tools -----------------------------------------------------------------------------------

function tool(name, label, action, { pressed, danger } = {}) {
    const props = { type: 'button', className: `ce-tool${danger ? ' is-danger' : ''}`, onclick: action };
    if (pressed !== undefined) props['aria-pressed'] = String(pressed);
    return h('button', props, icon(name), h('span', {}, label));
}

function toggleSheet(name) {
    sheetName = sheetName === name ? null : name;
    history.settle();
    refreshDock();
    render();
}

const sheetTool = (name, label, iconName = name) => tool(iconName, label, () => toggleSheet(name), { pressed: sheetName === name });

function toolsFor(el) {
    const T = S.tools;
    const remove = () => tool('remove', T.remove, removeSelected, { danger: true });
    if (selected === 'bg') {
        return [sheetTool('color', T.tint), tool('replace', T.replace_background, replaceBackground),
            doc.bg.src.t === 'up' && templates[doc.template] ? tool('undo', T.restore_background, () => { doc = { ...doc, bg: { src: { t: 'tpl' }, tint: null, tintA: 0 } }; commit(); refreshDock(); }) : null];
    }
    if (!el) {
        return [sheetTool('designs', S.editor.change_design, 'design'), tool('text', S.editor.add_text, () => addElement(newText(doc, S.editor.new_text), 'edit')),
            tool('photo', S.editor.add_photo, () => pickPhoto('add')), sheetTool('add-shape', S.editor.add_shape, 'shape'), tool('background', T.background, () => select('bg'))];
    }
    if (el.type === 'qr') return [sheetTool('size', T.size)];
    const common = [sheetTool('more', S.editor.more), remove()];
    if (el.type === 'text') {
        return [isGuest(el) ? null : sheetTool('edit', T.edit), sheetTool('font', T.font), sheetTool('color', T.color), sheetTool('size', T.size), sheetTool('align', T.align), ...common];
    }
    if (el.type === 'photo') {
        return [tool('replace', T.replace, () => pickPhoto('replace')), sheetTool('crop', T.crop), sheetTool('shape', T.shape), sheetTool('size', T.resize), sheetTool('rotate', T.rotate), ...common];
    }
    return [sheetTool('color', T.color), sheetTool('size', T.resize), sheetTool('rotate', T.rotate), ...common];
}

const choice = (label, pressed, action, extra = {}) => h('button', { type: 'button', className: 'ce-choice', 'aria-pressed': String(pressed), onclick: action, ...extra }, label);
const row = (...children) => h('div', { className: 'ce-row' }, ...children);
const reopen = () => { refreshDock(); render(); };

function slider(label, min, max, step, value, show, oninput) {
    const out = h('output', {}, show(value));
    return h('label', { className: 'ce-slider' }, h('span', {}, label),
        h('input', { type: 'range', min, max, step, value, oninput: (event) => { const v = Number(event.target.value); out.textContent = show(v); oninput(v); }, onchange: () => history.settle() }), out);
}

const percent = (value) => `${Math.round(value * 100)}%`;

function colorRow(current, apply, extra = null) {
    const used = doc.els.flatMap((el) => (el.type === 'text' ? [el.color] : el.type === 'shape' ? [el.fill] : [])).filter(Boolean);
    const colors = [...new Set([...used, '#1f2328', '#ffffff', '#092d25', '#c6a36a', '#7a1f3d', '#b4552d', '#1c3f94', '#8a6d3b'])].slice(0, 16);
    return row(extra, ...colors.map((color) => h('button', { type: 'button', className: 'ce-swatch', style: `background:${color}`, 'aria-label': color, 'aria-pressed': String(color === current), onclick: () => { apply(color); reopen(); } })),
        h('label', { className: 'ce-custom-color' }, h('input', { type: 'color', value: current ?? '#c6a36a', oninput: (event) => apply(event.target.value, 'color') }), S.tools.custom_color));
}

const SHEETS = {
    edit(el) {
        const area = h('textarea', { value: el.text, maxLength: MAX_TEXT, rows: Math.min(4, el.text.split('\n').length), 'aria-label': `${S.tools.edit}: ${nameOf(el)}`, placeholder: S.tools.type_here,
            oninput: () => { change({ text: area.value, edited: true, sample: false }, `type:${el.id}`); note.hidden = !painter.layout(find()).overflow; },
            onkeydown: (event) => { if (event.key === 'Escape') { event.stopPropagation(); toggleSheet('edit'); } } });
        const note = h('p', { hidden: !overflow.has(el.id) }, S.warnings.overflow);
        queueMicrotask(() => { area.focus({ preventScroll: true }); if (el.sample && !el.edited) area.select(); else area.setSelectionRange(area.value.length, area.value.length); });
        return [h('div', { className: 'ce-edit-row' }, area, h('button', { type: 'button', className: 'cx-button cx-button-primary', onclick: () => toggleSheet('edit') }, S.editor.done)), note];
    },
    font(el) {
        const kinds = ['serif', 'script', 'sans'].map((kind) => boot.library.fonts.filter((font) => font.kind === kind)).flat();
        return [row(...['regular', 'bold', 'italic'].filter((weight, i, all) => all.findIndex((w) => painter.fonts[el.font].files[w].file === painter.fonts[el.font].files[weight].file) === i)
            .map((weight) => choice(S.tools.weights[weight], el.weight === weight, () => { change({ weight }); reopen(); }))),
        row(...kinds.map((font) => {
            painter.loadFace(font.files.regular);
            return choice(font.label, el.font === font.key, () => { change({ font: font.key, weight: 'regular' }); reopen(); }, { className: 'ce-choice is-font', style: `font-family:"ce-${font.files.regular.file}"` });
        }))];
    },
    color(el) {
        if (selected === 'bg') {
            const tint = (color, key = null) => { doc = { ...doc, bg: { ...doc.bg, tint: color, tintA: color ? doc.bg.tintA || 0.2 : 0 } }; render(); commit(key); };
            return [colorRow(doc.bg.tint, tint, choice(S.tools.no_tint, !doc.bg.tint, () => { tint(null); reopen(); })),
                doc.bg.tint ? slider(S.tools.size, 0.05, 0.6, 0.01, doc.bg.tintA, percent, (tintA) => { doc = { ...doc, bg: { ...doc.bg, tintA } }; render(); commit('tint'); }) : null, h('p', {}, S.tools.tint_hint)];
        }
        const key = el.type === 'shape' ? 'fill' : 'color';
        return [colorRow(el[key], (color, merge) => change({ [key]: color }, merge ? `${merge}:${el.id}` : null))];
    },
    size(el) {
        if (el.type === 'text') {
            const max = Math.round(Math.max(el.size * 1.5, Math.min(doc.w, doc.h) * 0.25));
            return [slider(S.tools.size, 8, max, 1, Math.round(el.size), String, (size) => change(scaleText(find(), size), `size:${el.id}`))];
        }
        const start = clone(el);
        const min = el.type === 'qr' ? qrMin(doc.w, doc.h) : 12;
        const max = el.type === 'qr' ? Math.min(doc.w, doc.h) * 0.6 : Math.max(doc.w, doc.h) * 1.2;
        return [slider(S.tools.size, min, Math.max(max, start.w), 1, Math.round(start.w), (v) => percent(v / doc.w), (w) => {
            const hh = (start.h * w) / start.w;
            change({ w, h: hh, x: start.x + (start.w - w) / 2, y: start.y + (start.h - hh) / 2 }, `size:${el.id}`);
        }), el.type === 'qr' ? h('p', {}, S.guest.qr) : null];
    },
    align(el) {
        return [row(...['left', 'center', 'right'].map((align) => choice(S.tools[align], el.align === align, () => { change({ align }); reopen(); })))];
    },
    crop(el) {
        return [slider(S.tools.zoom, 1, 8, 0.01, el.zoom, percent, (zoom) => change({ zoom }, `zoom:${el.id}`)), h('p', {}, S.tools.crop_hint)];
    },
    shape(el) {
        return [row(...Object.entries(S.tools.shapes).map(([shape, label]) => choice(label, el.shape === shape, () => { change({ shape, radius: shape === 'rounded' ? 0.12 : 0 }); reopen(); })))];
    },
    rotate(el) {
        return [slider(S.tools.rotate, -180, 180, 1, Math.round(el.rot), (v) => `${v}°`, (rot) => change({ rot }, `rot:${el.id}`)), row(choice(S.tools.straighten, el.rot === 0, () => { change({ rot: 0 }); reopen(); }))];
    },
    more(el) {
        const original = templates[doc.template]?.document.els.find((item) => item.id === el.id);
        const copy = duplicate(doc, el.id);
        const move = (step) => () => { doc = { ...doc, els: reorder(doc, el.id, step) }; commit(); };
        return [row(
            copy ? choice(S.tools.duplicate, false, () => addElement(copy)) : null,
            isGuest(el) ? null : choice(S.tools.forward, false, move(1)), isGuest(el) ? null : choice(S.tools.backward, false, move(-1)),
            el.type === 'text' ? choice(S.tools.rotate, false, () => toggleSheet('rotate')) : null,
            original ? choice(S.tools.reset, false, () => { patch(el.id, clone(original)); commit(); reopen(); }) : null,
        ), isGuest(el) ? h('p', {}, S.guest[el.role]) : null];
    },
    designs() {
        const thumbs = boot.library.templates.map((item) => h('button', { type: 'button', className: 'ce-thumb', 'aria-label': item.name, 'aria-pressed': String(doc.template === item.id), onclick: () => applyDesign(item.id) },
            h('img', { src: item.thumb, alt: '', loading: 'lazy', width: item.width, height: item.height, style: `background:${item.color}` })));
        const parked = doc.parked.map((item, index) => choice(item.role === 'photo' ? S.roles.photo : item.text.slice(0, 40), false, () => addParked(index), { title: S.switch.parked_add }));
        queueMicrotask(() => sheet.querySelector('.ce-thumb[aria-pressed="true"]')?.scrollIntoView({ block: 'nearest', inline: 'center' }));
        return [row(...thumbs), row(choice(S.editor.all_designs, false, () => showGallery()), choice(S.gallery.upload, false, () => $('artwork-file').click())),
            parked.length ? h('p', {}, S.switch.parked) : null, parked.length ? row(...parked) : null];
    },
    'add-shape': () => [row(...Object.entries(S.tools.decor).map(([shape, label]) => choice(label, false, () => addElement(newShape(doc, shape), 'color'))))],
};

function refreshDock() {
    if (!doc) return;
    const el = find();
    tools.replaceChildren(...toolsFor(el).filter(Boolean));
    const build = sheetName ? SHEETS[sheetName] : null;
    const usable = build && (el || selected === 'bg' || ['designs', 'add-shape'].includes(sheetName));
    if (!usable) sheetName = null;
    sheet.hidden = !usable;
    sheet.replaceChildren(...(usable ? build(el).filter(Boolean) : []));
    if (!usable && !selected && canEdit) {
        sheet.hidden = false;
        sheet.replaceChildren(h('p', { style: 'text-align:center' }, S.editor.tap_hint));
    } else if (!usable && el && (el.type === 'qr' || isGuest(el))) {
        sheet.hidden = false;
        sheet.replaceChildren(h('p', { style: 'text-align:center' }, S.guest[el.type === 'qr' ? 'qr' : el.role]));
    }
}

function listParts() {
    if (!canEdit) return;
    parts.replaceChildren(...drawOrder(doc).map((el) => h('button', { type: 'button', 'data-part': el.id, onclick: () => { select(el.id, el.type === 'text' && !isGuest(el) ? 'edit' : null); if (el.type !== 'text') tools.querySelector('button')?.focus(); } },
        el.type === 'text' ? `${nameOf(el)}: ${el.text}` : nameOf(el))));
}

// ----- Touch, mouse and keyboard on the card ------------------------------------------------------

const pointers = new Map();
let gesture = null;

const toCard = (event) => {
    const rect = stage.getBoundingClientRect();
    return [(event.clientX - rect.left - fit.left) / fit.scale, (event.clientY - rect.top - fit.top) / fit.scale];
};

function hit(x, y) {
    const pad = 8 / fit.scale;
    const order = drawOrder(doc).reverse();
    const exact = order.filter((el) => contains(el, x, y));
    // A small text on top of a photo is found first; nearly missed small parts still count.
    return exact.find((el) => el.type !== 'photo') ?? order.find((el) => el.type !== 'photo' && contains(el, x, y, pad)) ?? exact[0] ?? null;
}

function startPinch() {
    const [a, b] = [...pointers.values()];
    const el = find();
    gesture = { type: 'pinch', moved: true, distance: Math.hypot(a.x - b.x, a.y - b.y) || 1, angle: Math.atan2(b.y - a.y, b.x - a.x), el: el ? clone(el) : null, view: { ...view }, mid: [(a.x + b.x) / 2, (a.y + b.y) / 2] };
}

stage.addEventListener('pointerdown', (event) => {
    if (!doc || preview || event.button > 0 || event.target.closest('.ce-parts')) return;
    event.preventDefault();
    if (sheetName !== 'edit' || !event.target.closest('.ce-box')) document.activeElement?.blur?.();
    stage.setPointerCapture(event.pointerId);
    pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
    if (pointers.size === 2) {
        startPinch();
        return;
    }
    const [x, y] = toCard(event);
    const handle = event.target.closest('[data-h]')?.dataset.h;
    const el = find();
    const target = canEdit ? hit(x, y) : null;
    const onSelected = el && contains(el, x, y, 10 / fit.scale);
    // On a touch screen only the selected part moves, so a stray swipe never shifts the design.
    const moving = onSelected ? el : event.pointerType === 'mouse' ? target : null;
    gesture = { type: handle ? (handle === 'rotate' ? 'rotate' : 'resize') : sheetName === 'crop' && onSelected ? 'crop' : moving ? 'move' : 'pan', handle, target, moved: false,
        from: [event.clientX, event.clientY], card: [x, y], el: handle ? clone(el) : moving ? clone(moving) : null, view: { ...view } };
});

stage.addEventListener('pointermove', (event) => {
    if (!pointers.has(event.pointerId) || !gesture) return;
    pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
    if (gesture.type === 'pinch') {
        pinch();
        return;
    }
    const [px, py] = [event.clientX - gesture.from[0], event.clientY - gesture.from[1]];
    if (!gesture.moved && Math.hypot(px, py) < (event.pointerType === 'mouse' ? 3 : 7)) return;
    const start = gesture.el;
    if (!gesture.moved && start && gesture.type === 'move' && selected !== start.id) select(start.id);
    gesture.moved = true;
    const [dx, dy] = [px / fit.scale, py / fit.scale];
    if (gesture.type === 'pan') {
        zoomedFor = null;
        view = { ...gesture.view, x: gesture.view.x + px, y: gesture.view.y + py };
        render();
    } else if (gesture.type === 'move') {
        const s = snap({ ...start, x: start.x + dx, y: start.y + dy }, doc.w, doc.h, 6 / fit.scale);
        patch(start.id, { x: s.x, y: s.y });
        showGuides(s.guides);
    } else if (gesture.type === 'crop') {
        const img = painter.loadImage(srcUrl(doc, start.src)).img;
        patch(start.id, panPhoto(start, img.naturalWidth, img.naturalHeight, dx, dy));
    } else if (gesture.type === 'rotate') {
        const [cx, cy] = [start.x + start.w / 2, start.y + start.h / 2];
        const [x, y] = toCard(event);
        const turn = ((Math.atan2(y - cy, x - cx) - Math.atan2(gesture.card[1] - cy, gesture.card[0] - cx)) * 180) / Math.PI;
        const rot = normalizeAngle(start.rot + turn);
        const right = Math.round(rot / 45) * 45;
        patch(start.id, { rot: Math.abs(rot - right) < 4 ? normalizeAngle(right) : Math.round(rot * 10) / 10 });
    } else if (gesture.type === 'resize') {
        const [hx, hy] = HANDLES[gesture.handle];
        const corner = hx !== 0 && hy !== 0;
        const next = resizeBox(start, hx, hy, dx, dy, { ratio: corner && start.type !== 'shape', minW: start.type === 'qr' ? qrMin(doc.w, doc.h) : 14, minH: start.type === 'qr' ? qrMin(doc.w, doc.h) : 8 });
        if (start.type === 'text' && corner) {
            const k = next.w / start.w;
            patch(start.id, { ...next, size: Math.max(6, start.size * k), min: Math.max(6, start.min * k) });
        } else {
            patch(start.id, next);
        }
    }
});

function pinch() {
    const [a, b] = [...pointers.values()];
    const k = Math.hypot(a.x - b.x, a.y - b.y) / gesture.distance;
    const { el } = gesture;
    if (el && sheetName === 'crop') {
        patch(el.id, { zoom: Math.max(1, Math.min(8, el.zoom * k)) });
    } else if (el) {
        const turn = ((Math.atan2(b.y - a.y, b.x - a.x) - gesture.angle) * 180) / Math.PI;
        const [w, hh] = [Math.max(12, el.w * k), Math.max(8, el.h * k)];
        const rot = Math.abs(turn) > 6 ? normalizeAngle(Math.round(el.rot + turn)) : el.rot;
        patch(el.id, { w, h: hh, x: el.x + (el.w - w) / 2, y: el.y + (el.h - hh) / 2, rot, ...(el.type === 'text' ? { size: Math.max(6, el.size * k), min: Math.max(6, el.min * k) } : {}) });
    } else {
        const mid = [(a.x + b.x) / 2, (a.y + b.y) / 2];
        zoomedFor = null;
        view = { z: Math.max(1, Math.min(6, gesture.view.z * k)), x: gesture.view.x * k + mid[0] - gesture.mid[0], y: gesture.view.y * k + mid[1] - gesture.mid[1] };
        render();
    }
}

function endPointer(event) {
    if (!pointers.delete(event.pointerId) || !gesture) return;
    const ended = gesture;
    gesture = pointers.size ? { type: 'done', moved: true } : null;
    showGuides();
    if (ended.type === 'done') return;
    if (event.type === 'pointercancel' && ended.el) {
        patch(ended.el.id, ended.el);
        return;
    }
    if (ended.moved) {
        history.settle();
        commit();
        if (['resize', 'rotate', 'pinch'].includes(ended.type) && sheetName && sheetName !== 'edit') refreshDock();
        return;
    }
    if (!canEdit) return;
    // Handles can lie over a neighbour (the groom just under a selected bride): a still tap there selects that part.
    if (ended.handle && (!ended.target || ended.target.id === selected)) return;
    const { target } = ended;
    if (target) select(target.id, target.type === 'text' && !isGuest(target) ? 'edit' : selected === target.id ? sheetName : null);
    else select(selected ? null : 'bg');
}
stage.addEventListener('pointerup', endPointer);
stage.addEventListener('pointercancel', endPointer);
stage.addEventListener('wheel', (event) => {
    if (!doc) return;
    event.preventDefault();
    const el = find();
    if (el && sheetName === 'crop') {
        change({ zoom: Math.max(1, Math.min(8, el.zoom * Math.exp(-event.deltaY / 400))) }, `zoom:${el.id}`);
    } else if (event.ctrlKey || event.metaKey) {
        view.z = Math.max(1, Math.min(6, view.z * Math.exp(-event.deltaY / 200)));
        render();
    } else if (view.z > 1) {
        view.x -= event.deltaX;
        view.y -= event.deltaY;
        render();
    }
}, { passive: false });

document.addEventListener('keydown', (event) => {
    if (!doc || document.body.dataset.view !== 'editor' || document.querySelector('dialog[open]')) return;
    const typing = event.target.closest?.('textarea, input');
    const command = event.ctrlKey || event.metaKey;
    if (command && !typing && event.key.toLowerCase() === 'z') {
        event.preventDefault();
        restore(event.shiftKey ? history.redo() : history.undo());
    } else if (command && !typing && event.key.toLowerCase() === 'y') {
        event.preventDefault();
        restore(history.redo());
    } else if (event.key === 'Escape') {
        if (preview) togglePreview();
        else select(null);
    } else if (!typing && selected && selected !== 'bg' && !preview) {
        const step = event.shiftKey ? 10 : 1;
        const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        if (moves[event.key] && !event.target.closest?.('.ce-dock')) {
            event.preventDefault();
            const el = find();
            change({ x: el.x + moves[event.key][0], y: el.y + moves[event.key][1] }, `nudge:${el.id}`);
        } else if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            removeSelected();
        }
    }
});

// ----- Messages ------------------------------------------------------------------------------------

let toastTimer = 0;
function toast(text, actionLabel = null, action = null) {
    const node = $('toast');
    clearTimeout(toastTimer);
    node.replaceChildren(h('span', {}, text), ...(actionLabel ? [h('button', { type: 'button', onclick: () => { node.hidden = true; action(); } }, actionLabel)] : []));
    node.hidden = false;
    toastTimer = setTimeout(() => { node.hidden = true; }, actionLabel ? 6000 : 3500);
}

const status = (text) => { $('status').textContent = text; };

/** One question at a time; resolves with the chosen value, or null when closed. */
function ask(title, body, actions, note = '') {
    const dialog = $('dialog');
    $('dialog-title').textContent = title;
    $('dialog-body').textContent = body;
    $('dialog-note').textContent = note;
    $('dialog-note').hidden = !note;
    return new Promise((resolve) => {
        let answer = null;
        $('dialog-actions').replaceChildren(...actions.map(([label, value], i) => h('button', { type: 'button', className: `cx-button ${i === 0 ? 'cx-button-primary' : 'cx-button-secondary'} cx-button-block`, onclick: () => { answer = value; dialog.close(); } }, label)));
        dialog.onclose = () => resolve(answer);
        dialog.showModal();
    });
}

// ----- Drafts and saving -----------------------------------------------------------------------------

async function call(url, method, body, options = {}) {
    const form = body instanceof FormData;
    const response = await fetch(url, { method, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(form || !body ? {} : { 'Content-Type': 'application/json' }) }, body: form ? body : body ? JSON.stringify(body) : undefined, ...options });
    const json = await response.json().catch(() => ({}));
    return { ok: response.ok && json.success, code: response.status, message: json.message || S.error, data: json.data ?? {} };
}

let draftTimer = 0;
let pending = false;
let sending = null;

function backup() {
    try {
        if (pending) localStorage.setItem(backupKey, JSON.stringify({ doc, revision, baseVersion }));
        else localStorage.removeItem(backupKey);
    } catch { /* Private browsing or a full disk: the server draft still works. */ }
}

function scheduleDraft(delay = 1200) {
    if (!canEdit) return;
    pending = true;
    backup();
    clearTimeout(draftTimer);
    draftTimer = setTimeout(() => sendDraft(), delay);
}

async function sendDraft(force = false) {
    clearTimeout(draftTimer);
    if (!pending) return;
    if (sending) {
        await sending;
        if (pending) await sendDraft(force);
        return;
    }
    const sent = doc;
    status(S.draft.saving);
    sending = call(boot.urls.draft, 'PUT', { document: sent, base_version: baseVersion, revision, force }).catch(() => null);
    const result = await sending;
    sending = null;
    if (result?.ok) {
        revision = result.data.revision;
        pending = doc !== sent;
        backup();
        status(S.draft.saved);
        if (pending) scheduleDraft();
    } else if (result?.code === 409 && result.data.draft) {
        await resolveDraft(result.data.draft);
    } else if (!result || result.code >= 500) {
        status(S.draft.offline);
        draftTimer = setTimeout(() => sendDraft(), 15000);
    } else {
        status(result.message);
    }
}

async function resolveDraft(theirs) {
    const answer = await ask(S.conflict.title, S.conflict_draft, [[S.conflict.load, 'load'], [S.conflict.keep, 'keep']]);
    if (answer === 'load' && theirs.document) {
        revision = theirs.revision;
        baseVersion = theirs.base_version;
        pending = false;
        backup();
        openDocument(theirs.document);
    } else {
        pending = true;
        await sendDraft(true);
    }
}

window.addEventListener('online', () => sendDraft());
document.addEventListener('visibilitychange', () => { if (document.hidden) sendDraft(); });

async function saveInvitation(expected = version, confirmed = false) {
    const button = $('save');
    if (button.getAttribute('aria-busy') === 'true' || !doc) return;
    if (sheetName === 'edit') toggleSheet('edit');
    const samples = sampleTexts(doc);
    if (samples.length && !confirmed) {
        const answer = await ask(S.editor.save, S.warnings.sample_text, [[S.warnings.review, 'review'], [S.warnings.save_anyway, 'save']], [...new Set(samples.map((el) => el.text.replace(/\s+/g, ' ')))].slice(0, 5).join(' · '));
        if (answer !== 'save') {
            if (answer === 'review') select(samples[0].id, 'edit');
            return;
        }
    }
    clearTimeout(draftTimer);
    button.setAttribute('aria-busy', 'true');
    $('save-label').textContent = S.editor.saving;
    if (sending) await sending;
    const sent = doc;
    const result = await call(boot.urls.save, 'POST', { document: sent, version: expected }).catch(() => null);
    button.removeAttribute('aria-busy');
    $('save-label').textContent = S.editor.save;
    if (result?.ok) {
        version = result.data.version;
        baseVersion = version;
        revision = null;
        saved = sent;
        pending = doc !== sent;
        backup();
        status('');
        await finished(result.data);
    } else if (result?.code === 409) {
        const theirs = result.data.saved;
        const answer = await ask(S.conflict.title, S.conflict_saved, theirs ? [[S.conflict.load, 'load'], [S.conflict.keep, 'keep']] : [[S.conflict.keep, 'keep']]);
        if (answer === 'load') {
            version = theirs.version;
            baseVersion = version;
            openDocument(theirs.document);
            scheduleDraft(0);
        } else if (answer === 'keep') {
            const latest = theirs?.version ?? (await call(boot.urls.state, 'GET')).data.state?.version;
            await saveInvitation(latest, true);
        }
    } else {
        toast(result ? result.message : S.draft.offline);
        scheduleDraft(5000);
    }
}

async function finished({ next, warnings }) {
    const answer = await ask(S.next.title, next.body || next.title, [[next.button, 'next'], [S.next.keep_editing, 'stay'], [S.next.back, 'back']], warnings.includes('qr_small') ? S.warnings.qr_small : '');
    if (answer === 'next') window.location.assign(next.url);
    else if (answer === 'back') window.location.assign(boot.urls.dashboard);
}

// ----- Designs, photos and own artwork -------------------------------------------------------------------

function show(name) {
    document.body.dataset.view = name;
    if (name === 'editor') render();
}

function showGallery() {
    show('gallery');
    window.scrollTo(0, 0);
}

/** Opens a document as a fresh editing session (undo starts here). */
function openDocument(next) {
    doc = clone(next);
    history = new History(doc);
    selected = null;
    sheetName = null;
    view = { z: 1, x: 0, y: 0 };
    $('undo').disabled = true;
    $('redo').disabled = true;
    listParts();
    refreshDock();
    show('editor');
}

/** Puts another design in place as one undoable change. */
function replaceDocument(next, message = null) {
    if (!doc) {
        openDocument(next);
        scheduleDraft();
        return;
    }
    const keep = sheetName === 'designs' ? 'designs' : null;
    doc = next;
    selected = null;
    sheetName = keep;
    view = { z: 1, x: 0, y: 0 };
    history.settle();
    commit();
    listParts();
    refreshDock();
    show('editor');
    if (message) toast(message, S.switch.undo, () => restore(history.undo()));
}

function applyDesign(id) {
    const template = templates[id];
    if (!template || !canEdit) return;
    if (doc?.template === id) {
        show('editor');
        return;
    }
    replaceDocument(doc ? switchDesign(doc, template.document) : clone(template.document), doc ? S.switch.done : null);
}

async function addParked(index) {
    const item = doc.parked[index];
    let el;
    if (item.role === 'photo') {
        const entry = painter.loadImage(srcUrl(doc, item.src));
        await entry.promise;
        if (!entry.ready) return;
        el = newPhoto(doc, item.src.id, entry.img.naturalWidth, entry.img.naturalHeight);
    } else {
        el = newText(doc, item.text);
    }
    doc = { ...doc, parked: doc.parked.filter((other) => other !== item) };
    addElement(el);
}

let photoPurpose = null;
function pickPhoto(purpose) {
    photoPurpose = { purpose, id: selected };
    $('photo-file').click();
}

function replaceBackground() {
    if (!templates[doc.template]) $('artwork-file').click();
    else pickPhoto('background');
}

const uploadError = (error) => toast(S.upload_errors[error.message] ?? error.message ?? S.error);

async function upload(url, field, blob) {
    const body = new FormData();
    body.append(field, blob, blob.name ?? 'invitation.jpg');
    const result = await call(url, 'POST', body).catch(() => null);
    if (!result) throw new Error(S.error);
    if (!result.ok) throw new Error(result.message);
    return result.data;
}

$('photo-file').addEventListener('change', async (event) => {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file || !photoPurpose) return;
    const { purpose, id } = photoPurpose;
    status(S.upload.working);
    try {
        const photo = await upload(boot.urls.photo, 'photo', await prepareImage(file, 2400));
        const src = { t: 'up', id: photo.id };
        await painter.loadImage(srcUrl(doc, src)).promise;
        if (purpose === 'add') {
            addElement(newPhoto(doc, photo.id, photo.width, photo.height), 'crop');
        } else if (purpose === 'background') {
            doc = { ...doc, bg: { ...doc.bg, src } };
            commit();
            refreshDock();
        } else if (find(id)) {
            patch(id, { src, zoom: 1, fx: 0.5, fy: 0.5 });
            commit();
            select(id, 'crop');
        }
    } catch (error) {
        uploadError(error);
    }
    status('');
});

$('artwork-file').addEventListener('change', async (event) => {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file) return;
    toast(S.upload.working);
    try {
        let blob;
        let pages = 1;
        if (isPdf(file)) ({ blob, pages } = await preparePdf(file));
        else blob = await prepareImage(file, 4096);
        const artwork = await upload(boot.urls.artwork, 'artwork', blob);
        replaceDocument(doc ? switchDesign(doc, artwork.document) : artwork.document);
        toast(pages > 1 ? S.upload.pdf_pages.replace(':count', pages) : S.upload.flat);
    } catch (error) {
        uploadError(error);
    }
});

// ----- Page buttons ---------------------------------------------------------------------------------------

document.querySelectorAll('[data-ce-use]').forEach((button) => button.addEventListener('click', () => applyDesign(button.dataset.ceUse)));
document.querySelectorAll('[data-ce-view]').forEach((button) => button.addEventListener('click', () => {
    const template = templates[button.dataset.ceView];
    const image = $('viewer-image');
    image.src = template.preview;
    image.width = template.width;
    image.height = template.height;
    image.alt = template.name;
    $('viewer').dataset.design = template.id;
    $('viewer').showModal();
}));
$('viewer-close').addEventListener('click', () => $('viewer').close());
$('viewer').addEventListener('click', (event) => { if (event.target.classList.contains('ce-viewer-scroll')) $('viewer').close(); });
$('viewer-use')?.addEventListener('click', () => { $('viewer').close(); applyDesign($('viewer').dataset.design); });
$('upload')?.addEventListener('click', async () => {
    if (await ask(S.upload.title, S.upload.body, [[S.upload.choose, 'choose']], S.upload.flat) === 'choose') $('artwork-file').click();
});

document.querySelectorAll('[data-ce-filter]').forEach((chip) => chip.addEventListener('click', () => {
    const category = chip.dataset.ceFilter;
    document.querySelectorAll('[data-ce-filter]').forEach((other) => {
        other.classList.toggle('is-active', other === chip);
        other.setAttribute('aria-pressed', String(other === chip));
    });
    let count = 0;
    document.querySelectorAll('[data-ce-design]').forEach((item) => {
        item.hidden = category !== 'all' && item.dataset.category !== category;
        count += item.hidden ? 0 : 1;
    });
    $('count').textContent = S.gallery.count.replace(':count', count);
}));

$('gallery-back').addEventListener('click', (event) => {
    if (!doc) return;
    event.preventDefault();
    show('editor');
});
$('undo').addEventListener('click', () => restore(history.undo()));
$('redo').addEventListener('click', () => restore(history.redo()));
$('save').addEventListener('click', () => saveInvitation());
$('back').addEventListener('click', async (event) => {
    if (!pending) return;
    event.preventDefault();
    // Give the draft a moment; the copy on this device covers the case where it does not arrive.
    await Promise.race([sendDraft(), new Promise((resolve) => { setTimeout(resolve, 2000); })]);
    if (!document.querySelector('dialog[open]')) window.location.assign(boot.urls.dashboard);
});

function togglePreview() {
    preview = !preview;
    document.body.classList.toggle('is-preview', preview);
    $('preview').setAttribute('aria-pressed', String(preview));
    $('preview').textContent = preview ? S.editor.preview_close : S.editor.preview;
    if (preview) {
        selected = null;
        sheetName = null;
        refreshDock();
        bringCloser();
    }
    render();
}
$('preview').addEventListener('click', togglePreview);

// The editor follows the visible area, so the card stays in view while the keyboard is open.
const resize = () => {
    document.documentElement.style.setProperty('--ce-height', `${Math.round(window.visualViewport?.height ?? window.innerHeight)}px`);
    if (document.body.dataset.view === 'editor') window.scrollTo(0, 0);
    if (zoomedFor && doc) bringCloser();
    render();
};
window.visualViewport?.addEventListener('resize', resize);
window.addEventListener('resize', resize);
new ResizeObserver(() => render()).observe(stage);

// ----- Opening ---------------------------------------------------------------------------------------------

async function start() {
    resize();
    document.body.classList.toggle('is-readonly', !canEdit);
    const { draft } = boot.state;
    let local = null;
    try {
        local = canEdit ? JSON.parse(localStorage.getItem(backupKey)) : null;
    } catch { /* Unreadable copy: ignore it. */ }
    const current = draft?.document ?? saved;
    if (boot.view === 'gallery' && !local) {
        if (current) {
            openDocument(current);
            show('gallery');
        }
        return;
    }
    if (current) openDocument(current);
    if (draft && !local) toast(draft.stale ? S.draft.stale : S.draft.restored, S.draft.discard, discard);
    if (local?.doc && same(local.doc, current)) {
        backup(); // It did reach the server: the copy on this device is no longer needed.
    } else if (local?.doc) {
        // Changes that never reached the server (closed offline). Another device may have moved on.
        const unchanged = local.revision === revision && local.baseVersion === baseVersion;
        const answer = unchanged ? 'keep' : await ask(S.conflict.title, S.conflict_draft, [[S.conflict.load, 'load'], [S.conflict.keep, 'keep']]);
        if (answer === 'load') {
            localStorage.removeItem(backupKey);
        } else {
            openDocument(local.doc);
            scheduleDraft(0);
            toast(S.draft.restored);
        }
    }
    if (!doc) show('gallery');
}

async function discard() {
    const result = await call(boot.urls.draft, 'DELETE').catch(() => null);
    if (!result?.ok) {
        toast(S.error);
        return;
    }
    clearTimeout(draftTimer);
    pending = false;
    revision = null;
    baseVersion = version;
    backup();
    if (saved) {
        openDocument(saved);
    } else {
        doc = null;
        showGallery();
    }
}

start();

// Used by the visual checks in tools/invitation-templates (no effect on the page).
window.peCard = { document: () => clone(doc), ready: () => painter.ready(doc).then(() => new Promise((resolve) => { render(); requestAnimationFrame(() => requestAnimationFrame(resolve)); })), failed: () => painter.failed(doc),
    export: async () => {
        await painter.ready(doc);
        const full = document.createElement('canvas');
        full.width = doc.w;
        full.height = doc.h;
        painter.paint(full.getContext('2d'), doc, 1, guestValues(doc.lang));
        return full.toDataURL('image/png');
    } };
