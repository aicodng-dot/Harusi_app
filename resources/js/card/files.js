// Customer pictures and PDFs: opened in the browser and, only when needed, converted to JPEG.
// The server checks the real file contents again before storing anything.

const MAX_BYTES = 10 * 1024 * 1024;
const ACCEPTED = ['image/jpeg', 'image/png', 'image/webp'];

export const isPdf = (file) => file.type === 'application/pdf' || /\.pdf$/i.test(file.name);

function decode(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('type')); };
        img.src = url;
    });
}

function blankCanvas(w, h) {
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(w));
    canvas.height = Math.max(1, Math.round(h));
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.imageSmoothingQuality = 'high';
    return [canvas, ctx];
}

async function toJpeg(canvas) {
    for (const quality of [0.94, 0.85, 0.75]) {
        const blob = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/jpeg', quality); });
        if (blob && blob.size <= MAX_BYTES) return blob;
    }
    throw new Error('size');
}

/** An image ready to upload; proportions never change and small files are sent untouched. */
export async function prepareImage(file, maxSide) {
    const img = await decode(file);
    const [w, h] = [img.naturalWidth || 1200, img.naturalHeight || 1600];
    if (Math.min(w, h) < 300) throw new Error('dimensions');
    if (ACCEPTED.includes(file.type) && file.size <= MAX_BYTES && Math.max(w, h) <= maxSide) return file;
    const k = Math.min(1, maxSide / Math.max(w, h));
    const [canvas, ctx] = blankCanvas(w * k, h * k);
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    return toJpeg(canvas);
}

/** First page of a PDF at its own proportions. pdf.js is loaded only when a PDF is chosen. */
export async function preparePdf(file, side = 2400) {
    try {
        const pdfjs = await import('pdfjs-dist');
        const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
        pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
        const pdf = await pdfjs.getDocument({ data: await file.arrayBuffer(), isEvalSupported: false }).promise;
        const page = await pdf.getPage(1);
        const base = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: side / Math.max(base.width, base.height) });
        const [canvas, ctx] = blankCanvas(viewport.width, viewport.height);
        await page.render({ canvasContext: ctx, viewport }).promise;
        return { blob: await toJpeg(canvas), pages: pdf.numPages };
    } catch (error) {
        throw error.message === 'size' ? error : new Error('pdf');
    }
}
