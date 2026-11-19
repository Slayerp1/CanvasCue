import type { PDFDocumentProxy } from 'pdfjs-dist';

/** Loads PDF.js on demand (its own chunk) with the worker served from this app's build. */
export async function loadPdfjs() {
    const [pdfjs, worker] = await Promise.all([import('pdfjs-dist'), import('pdfjs-dist/build/pdf.worker.min.mjs?url')]);
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
    return pdfjs;
}

/** Opens an uploaded PDF. Eval and XFA forms stay off: PDFs are untrusted user content. */
export async function openPdf(source: string | ArrayBuffer): Promise<PDFDocumentProxy> {
    const pdfjs = await loadPdfjs();
    const options = { isEvalSupported: false, enableXfa: false };
    return pdfjs.getDocument(typeof source === 'string' ? { url: source, withCredentials: true, ...options } : { data: source, ...options }).promise;
}

/** Page 1 as a JPEG, at most `maxWidth` pixels wide, for dashboard thumbnails. */
export async function renderPdfThumbnail(source: string | ArrayBuffer | Promise<ArrayBuffer> | PDFDocumentProxy, maxWidth = 800): Promise<Blob> {
    const resolved = await source;
    const doc = typeof resolved === 'object' && 'numPages' in resolved ? resolved : await openPdf(resolved);
    const page = await doc.getPage(1);
    const base = page.getViewport({ scale: 1 });
    const viewport = page.getViewport({ scale: Math.min(2, maxWidth / base.width) });
    const canvas = document.createElement('canvas');
    canvas.width = Math.floor(viewport.width);
    canvas.height = Math.floor(viewport.height);
    const context = canvas.getContext('2d');
    if (!context) throw new Error('Canvas is not available.');
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    await page.render({ canvasContext: context, viewport }).promise;
    return new Promise((resolve, reject) =>
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('Could not encode thumbnail.'))), 'image/jpeg', 0.82),
    );
}
