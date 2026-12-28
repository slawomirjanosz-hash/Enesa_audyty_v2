import workerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

let library;
window.loadPdfLibrary = () => library ??= import('pdfjs-dist/build/pdf.mjs').then(pdf => {
    pdf.GlobalWorkerOptions.workerSrc = workerUrl;
    const root = new URL(/* @vite-ignore */ '../pdfjs/', import.meta.url);
    return {
        getDocument(options) {
            return pdf.getDocument({
                cMapUrl: new URL('cmaps/', root).href,
                cMapPacked: true,
                standardFontDataUrl: new URL('standard_fonts/', root).href,
                wasmUrl: new URL('wasm/', root).href,
                iccUrl: new URL('iccs/', root).href,
                ...options,
            });
        },
    };
});
