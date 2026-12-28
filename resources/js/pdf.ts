// Draws a PDF on the page itself, one canvas a page, to the width there is.
import * as pdfjs from 'pdfjs-dist/legacy/build/pdf.mjs';
import PdfWorker from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker';

pdfjs.GlobalWorkerOptions.workerPort = new PdfWorker();

async function draw(box: HTMLElement) {
    const file = await pdfjs.getDocument({ url: box.dataset.pdf! }).promise;

    for (let number = 1; number <= Math.min(file.numPages, 40); number++) {
        const page = await file.getPage(number);
        const sharp = Math.min(window.devicePixelRatio || 1, 2);
        const viewport = page.getViewport({ scale: (box.clientWidth / page.getViewport({ scale: 1 }).width) * sharp });
        const canvas = document.createElement('canvas');
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        box.append(canvas);
        await page.render({ canvas, viewport }).promise;
    }
}

// A file that cannot be drawn leaves the links above it, which still work.
document.querySelectorAll<HTMLElement>('[data-pdf]').forEach((box) => void draw(box).catch((error) => console.warn(error)));
