(() => {
    const modal = document.getElementById('pdf-modal');
    if (!modal) return;
    const container = modal.querySelector('#pdf-canvas-container');
    const download = modal.querySelector('#pdf-modal-download');
    const title = modal.querySelector('#pdf-modal-title');
    let version = 0, controller = null, loading = null, blobUrl = null, returnFocus = null;
    const renderTasks = new Set();
    const release = () => {
        controller?.abort();
        renderTasks.forEach(task => task.cancel());
        renderTasks.clear();
        loading?.destroy().catch(() => {});
        loading = null;
        if (blobUrl) URL.revokeObjectURL(blobUrl);
        blobUrl = null;
        download.hidden = true;
        download.removeAttribute('href');
    };
    const message = (text, error = false) => {
        const box = document.createElement('p');
        box.className = 'pdf-preview-status' + (error ? ' pdf-preview-error' : '');
        box.textContent = text;
        box.setAttribute('role', error ? 'alert' : 'status');
        container.replaceChildren(box);
    };
    const filename = (disposition, fallback) => {
        const encoded = disposition?.match(/filename\*=UTF-8''([^;]+)/i);
        const plain = disposition?.match(/filename=(?:"([^"]+)"|([^;]+))/i);
        let name = plain?.[1] || plain?.[2]?.trim() || fallback || 'dokument.pdf';
        if (encoded) { try { name = decodeURIComponent(encoded[1]); } catch (_) {} }
        return name.replace(/[\\/\r\n]/g, '_');
    };
    window.openPdfModal = async (source, label = 'Podgląd PDF', options = {}) => {
        const current = ++version;
        release();
        returnFocus = modal.contains(document.activeElement) ? returnFocus : document.activeElement;
        title.textContent = label;
        modal.style.display = 'flex';
        modal.querySelector('[data-pdf-close]').focus({preventScroll: true});
        container.scrollTop = 0;
        message('Ładowanie PDF…');
        controller = new AbortController();
        try {
            let blob, name;
            if (source instanceof Blob) {
                blob = source;
                name = options.filename || 'dokument.pdf';
            } else {
                const url = new URL(source, location.href);
                if (url.origin !== location.origin) throw new Error('Ten plik należy otworzyć na stronie jego dostawcy.');
                const response = await fetch(url, {...options, credentials: 'same-origin', signal: controller.signal});
                if (!response.ok) throw new Error([401, 419].includes(response.status) ? 'Sesja wygasła. Zaloguj się ponownie.' : response.status === 403 ? 'Nie masz dostępu do tego dokumentu.' : 'Nie udało się pobrać dokumentu. Spróbuj ponownie.');
                blob = await response.blob();
                name = filename(response.headers.get('Content-Disposition'), options.filename);
            }
            const buffer = await blob.arrayBuffer();
            if (current !== version) return;
            const header = new TextDecoder().decode(buffer.slice(0, 1024));
            if (!header.includes('%PDF-')) throw new Error('Serwer nie zwrócił pliku PDF. Sprawdź, czy sesja jest nadal aktywna.');
            blobUrl = URL.createObjectURL(new Blob([buffer], {type: 'application/pdf'}));
            download.href = blobUrl;
            download.download = name;
            download.hidden = false;
            if (!window.pdfjsLib) throw new Error('Nie można uruchomić podglądu. Możesz pobrać PDF przyciskiem u góry.');
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js';
            loading = pdfjsLib.getDocument({data: buffer, isEvalSupported: false});
            const pdf = await loading.promise;
            if (current !== version) return;
            container.replaceChildren();
            for (let i = 1; i <= pdf.numPages; i++) {
                const page = await pdf.getPage(i);
                if (current !== version) return;
                const viewport = page.getViewport({scale: 1.5});
                const canvas = document.createElement('canvas');
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                canvas.setAttribute('aria-label', `Strona ${i} z ${pdf.numPages}`);
                container.append(canvas);
                const task = page.render({canvasContext: canvas.getContext('2d'), viewport});
                renderTasks.add(task);
                try { await task.promise; } finally { renderTasks.delete(task); }
            }
        } catch (error) {
            if (current === version && error.name !== 'AbortError') message(error.message || 'Nie udało się otworzyć podglądu.', true);
        }
    };
    window.closePdfModal = () => {
        ++version;
        release();
        modal.style.display = 'none';
        container.replaceChildren();
        returnFocus?.focus?.({preventScroll: true});
    };
    modal.querySelector('[data-pdf-close]').addEventListener('click', window.closePdfModal);
    document.addEventListener('keydown', event => {
        if (modal.style.display === 'none') return;
        if (event.key === 'Escape') window.closePdfModal();
        if (event.key === 'Tab') {
            const first = download.hidden ? modal.querySelector('[data-pdf-close]') : download;
            const last = modal.querySelector('[data-pdf-close]');
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-pdf-preview]');
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.hasAttribute('download')) return;
        event.preventDefault();
        window.openPdfModal(link.href, link.dataset.pdfTitle || link.textContent.trim() || 'Podgląd PDF');
    });
    document.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const form = event.target, button = event.submitter;
        if (!form.matches('[data-pdf-preview]') && !button?.matches('[data-pdf-preview]')) return;
        event.preventDefault();
        const url = new URL(button?.getAttribute('formaction') || form.action, location.href);
        const data = new FormData(form);
        if (button?.name) data.append(button.name, button.value);
        const method = (button?.getAttribute('formmethod') || form.method || 'get').toUpperCase();
        if (method === 'GET') for (const [key, value] of data) url.searchParams.append(key, value);
        window.openPdfModal(url.href, button?.dataset.pdfTitle || form.dataset.pdfTitle || 'Podgląd PDF', method === 'GET' ? {} : {method, body: data});
    });
    const automatic = document.querySelector('a[data-pdf-auto-open]');
    if (automatic) window.openPdfModal(automatic.href, automatic.dataset.pdfTitle || automatic.textContent.trim());
})();
