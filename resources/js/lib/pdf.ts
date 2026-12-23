import type { PDFDocumentProxy } from 'pdfjs-dist';

/** Opens a PDF. The reader is large, so it comes only when somebody opens a drawing. */
export async function openPdf(url: string): Promise<PDFDocumentProxy> {
    const [pdfjs, worker] = await Promise.all([import('pdfjs-dist'), import('pdfjs-dist/build/pdf.worker.min.mjs?url')]);
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;

    return pdfjs.getDocument({ url, withCredentials: true }).promise;
}

/** Draws a page as wide as asked, sharp enough to read small writing. */
export async function drawPage(pdf: PDFDocumentProxy, number: number, canvas: HTMLCanvasElement, width: number): Promise<void> {
    const page = await pdf.getPage(number);
    const size = page.getViewport({ scale: 1 });
    const viewport = page.getViewport({ scale: Math.min(width / size.width, 5000 / Math.max(size.width, size.height)) });
    canvas.width = Math.round(viewport.width);
    canvas.height = Math.round(viewport.height);
    await page.render({ canvas, viewport }).promise;
}
