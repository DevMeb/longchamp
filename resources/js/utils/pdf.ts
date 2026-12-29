// Affichage d'un PDF dans l'application (PDF.js, chargé seulement ici). Version « legacy » : téléphones moins récents.
import type { PDFDocumentLoadingTask } from 'pdfjs-dist/legacy/build/pdf.mjs';

/** Netteté : assez de points pour lire en grand, sans dépasser la mémoire d'un téléphone. */
const LARGEUR_EN_POINTS = 1600;

/** @returns les pages dessinées, dans l'ordre. Lève une erreur si le PDF est illisible. */
export async function dessinerPdf(contenu: ArrayBuffer): Promise<HTMLCanvasElement[]> {
    const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs');
    if (import.meta.env.DEV) {
        // Vite sert les scripts d'une autre origine : le navigateur y refuse un Worker
        await import('pdfjs-dist/legacy/build/pdf.worker.mjs');
    } else if (pdfjs.GlobalWorkerOptions.workerPort === null) {
        const { default: Travailleur } = await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker');
        pdfjs.GlobalWorkerOptions.workerPort = new Travailleur();
    }

    const chargement: PDFDocumentLoadingTask = pdfjs.getDocument({ data: contenu });
    try {
        const pdf = await chargement.promise;
        const pages: HTMLCanvasElement[] = [];
        for (let numero = 1; numero <= pdf.numPages; numero++) {
            const page = await pdf.getPage(numero);
            const vue = page.getViewport({ scale: LARGEUR_EN_POINTS / page.getViewport({ scale: 1 }).width });
            const toile = document.createElement('canvas');
            toile.width = Math.floor(vue.width);
            toile.height = Math.floor(vue.height);
            await page.render({ canvas: toile, viewport: vue }).promise;
            pages.push(toile);
        }

        return pages;
    } finally {
        await chargement.destroy();
    }
}
