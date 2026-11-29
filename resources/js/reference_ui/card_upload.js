// "Use my own design": the customer picks a finished card file in ANY common format. The browser
// turns it into a JPEG (PDF first page via pdf.js, loaded only when needed), the existing photo
// endpoint stores it, the live preview shows it with a sample guest name + QR, and one tap saves
// it as the event's card. The server re-validates the image and the design document.

const configEl = document.getElementById('up-config');
const root = document.querySelector('[data-up]');

if (configEl && root) {
    const cfg = JSON.parse(configEl.textContent);
    const $ = (sel) => root.querySelector(sel);
    const status = $('[data-up-status]');
    const result = $('[data-up-result]');
    const preview = $('[data-up-preview]');
    const useButton = $('[data-up-use]');
    const MAX_SIDE = 2400;
    const MIN_SIDE = 600;
    let artworkId = cfg.current;
    let mode = cfg.mode || 'below';
    let previewUrl = null;
    let busy = false;

    const say = (text, bad = false) => {
        status.hidden = !text;
        status.textContent = text || '';
        status.classList.toggle('is-bad', bad);
    };
    const headers = (json = true) => ({ ...(json ? { 'Content-Type': 'application/json' } : {}), 'X-CSRF-TOKEN': cfg.csrf, Accept: 'application/json' });

    // ----- Any file -> canvas -> JPEG ------------------------------------------------------
    const isPdf = (file) => file.type === 'application/pdf' || /\.pdf$/i.test(file.name);

    async function pdfCanvas(file) {
        const pdfjs = await import('pdfjs-dist');
        const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
        pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
        const pdf = await pdfjs.getDocument({ data: await file.arrayBuffer(), isEvalSupported: false }).promise;
        const page = await pdf.getPage(1);
        const base = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: Math.min(4, MAX_SIDE / Math.max(base.width, base.height)) });
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(viewport.width);
        canvas.height = Math.round(viewport.height);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        await page.render({ canvasContext: ctx, viewport }).promise;
        return canvas;
    }

    function loadImage(file) {
        return new Promise((resolve, reject) => {
            const url = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
            img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('decode')); };
            img.src = url;
        });
    }

    async function imageCanvas(file) {
        const img = await loadImage(file);
        const nw = img.naturalWidth || 1200;
        const nh = img.naturalHeight || 1600;
        // Any size in: large files are scaled down, tiny ones up, to a sharp card-sized image.
        let scale = Math.min(1, MAX_SIDE / Math.max(nw, nh));
        if (Math.min(nw, nh) * scale < MIN_SIDE) scale = Math.min(MAX_SIDE / Math.max(nw, nh), MIN_SIDE / Math.min(nw, nh));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(nw * scale));
        canvas.height = Math.max(1, Math.round(nh * scale));
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    const toJpeg = (canvas) => new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('encode'))), 'image/jpeg', 0.92));

    // ----- Server calls ---------------------------------------------------------------------
    async function upload(blob) {
        const body = new FormData();
        body.append('photo', blob, 'card-design.jpg');
        const response = await fetch(cfg.routes.photo, { method: 'POST', headers: headers(false), body });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.ok) throw new Error(data.message || cfg.messages.failed);
        return data.id;
    }

    async function showPreview() {
        if (!artworkId) return;
        say(cfg.messages.previewing);
        const response = await fetch(cfg.routes.preview, {
            method: 'POST',
            headers: { ...headers(), Accept: 'image/png' },
            body: JSON.stringify({ document: { artwork: { id: artworkId, mode } }, size: 'large' }),
        });
        if (!response.ok) throw new Error(cfg.messages.failed);
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = URL.createObjectURL(await response.blob());
        preview.src = previewUrl;
        result.hidden = false;
        say('');
        result.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    async function save(id) {
        const response = await fetch(cfg.routes.save, {
            method: 'POST',
            headers: headers(),
            body: JSON.stringify({ document: { artwork: { id, mode } }, version: cfg.version }),
        });
        const data = await response.json().catch(() => ({}));
        if (response.status === 409) throw new Error(cfg.messages.conflict);
        if (!response.ok || !data.ok) throw new Error(data.message || cfg.messages.failed);
        cfg.version = data.version;
    }

    // ----- UI --------------------------------------------------------------------------------
    $('[data-up-file]').addEventListener('change', async (event) => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file || busy) return;
        busy = true;
        useButton.disabled = true;
        try {
            say(cfg.messages.reading);
            let canvas;
            try {
                canvas = isPdf(file) ? await pdfCanvas(file) : await imageCanvas(file);
            } catch {
                throw new Error(cfg.messages.unsupported);
            }
            say(cfg.messages.uploading);
            artworkId = await upload(await toJpeg(canvas));
            await showPreview();
        } catch (error) {
            say(error.message || cfg.messages.failed, true);
        } finally {
            busy = false;
            useButton.disabled = false;
        }
    });

    root.querySelectorAll('[data-up-mode]').forEach((radio) => radio.addEventListener('change', () => {
        mode = radio.value;
        showPreview().catch((error) => say(error.message, true));
    }));

    useButton.addEventListener('click', async () => {
        if (!artworkId || busy) return;
        busy = true;
        useButton.disabled = true;
        say(cfg.messages.saving);
        try {
            await save(artworkId);
            window.location.assign(cfg.routes.next);
        } catch (error) {
            say(error.message, true);
            busy = false;
            useButton.disabled = false;
        }
    });

    $('[data-up-remove]')?.addEventListener('click', async () => {
        if (busy) return;
        busy = true;
        try {
            await save(null);
            window.location.assign(cfg.routes.next);
        } catch (error) {
            say(error.message, true);
            busy = false;
        }
    });

    if (artworkId) showPreview().catch(() => say(''));
}
