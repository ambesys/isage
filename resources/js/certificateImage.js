// Turns the member's certificate PDF into a picture, in their own browser. Loaded only when it is needed.
import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist';
import PdfWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?worker';

const WIDTH = 2000;

/** @returns {Promise<Blob>} PNG */
export async function certificateImage(url) {
    const response = await fetch(url, { credentials: 'same-origin' });
    if (!response.ok) throw new Error(`Certificate: ${response.status}`);
    const worker = new PdfWorker();
    GlobalWorkerOptions.workerPort = worker;
    try {
        // Letters are drawn as shapes: our security policy does not let scripts add fonts.
        const pdf = await getDocument({ data: await response.arrayBuffer(), disableFontFace: true, isEvalSupported: false }).promise;
        const page = await pdf.getPage(1);
        const viewport = page.getViewport({ scale: WIDTH / page.getViewport({ scale: 1 }).width });
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(viewport.width);
        canvas.height = Math.round(viewport.height);
        await page.render({ canvas, canvasContext: canvas.getContext('2d'), viewport }).promise;
        return await new Promise((resolve, reject) => { canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('No picture'))), 'image/png'); });
    } finally {
        worker.terminate();
        GlobalWorkerOptions.workerPort = null;
    }
}
