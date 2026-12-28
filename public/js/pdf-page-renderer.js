(() => {
    // Keep only pages near the viewport as canvases. Large PDFs must not allocate
    // a full-resolution bitmap for every page, especially on phones.
    window.mountPdfPages = async (pdf, container, current, tasks) => {
        const first = await pdf.getPage(1);
        const initial = first.getViewport({scale: 1});
        first.cleanup();
        if (!current()) return () => {};
        const entries = [];
        let stopped = false, pumping = false;
        const clear = entry => {
            entry.task?.cancel();
            if (entry.canvas) { entry.canvas.width = 0; entry.canvas.height = 0; entry.canvas.remove(); }
            entry.canvas = null;
            if (!entry.task) { entry.page?.cleanup(); entry.page = null; }
        };
        const pump = async () => {
            if (pumping || stopped) return;
            pumping = true;
            try {
                for (const entry of entries) {
                    if (stopped || !current()) break;
                    if (!entry.visible || entry.canvas || entry.failed) continue;
                    try {
                        entry.page = await pdf.getPage(entry.number);
                        if (!entry.visible || stopped || !current()) { clear(entry); continue; }
                        let viewport = entry.page.getViewport({scale: 1.5});
                        const ratio = Math.min(1, Math.sqrt(4000000 / (viewport.width * viewport.height)));
                        if (ratio < 1) viewport = entry.page.getViewport({scale: 1.5 * ratio});
                        entry.holder.style.aspectRatio = `${viewport.width} / ${viewport.height}`;
                        entry.canvas = document.createElement('canvas');
                        entry.canvas.width = Math.ceil(viewport.width);
                        entry.canvas.height = Math.ceil(viewport.height);
                        entry.canvas.setAttribute('aria-label', `Strona ${entry.number} z ${pdf.numPages}`);
                        entry.holder.append(entry.canvas);
                        entry.task = entry.page.render({canvasContext: entry.canvas.getContext('2d'), viewport});
                        tasks.add(entry.task);
                        await entry.task.promise;
                    } catch (error) {
                        if (error.name !== 'RenderingCancelledException' && !stopped && current()) {
                            entry.failed = true;
                            entry.holder.textContent = `Nie można wyświetlić strony ${entry.number}. Możesz pobrać PDF.`;
                        }
                    } finally {
                        tasks.delete(entry.task);
                        entry.task = null;
                        if (!entry.visible || stopped) clear(entry);
                    }
                }
            } finally {
                pumping = false;
                if (!stopped && current() && entries.some(e => e.visible && !e.canvas && !e.failed)) void pump();
            }
        };
        const observer = new IntersectionObserver(changes => {
            for (const change of changes) {
                const entry = entries[Number(change.target.dataset.pdfPage) - 1];
                entry.visible = change.isIntersecting;
                if (!entry.visible) clear(entry);
            }
            void pump();
        }, {root: container, rootMargin: '400px 0px'});
        const fragment = document.createDocumentFragment();
        for (let number = 1; number <= pdf.numPages; number++) {
            const holder = document.createElement('div');
            holder.className = 'pdf-preview-page';
            holder.dataset.pdfPage = String(number);
            holder.style.aspectRatio = `${initial.width} / ${initial.height}`;
            entries.push({holder, number, visible: false});
            fragment.append(holder);
        }
        container.replaceChildren(fragment);
        entries.forEach(entry => observer.observe(entry.holder));
        return () => {
            stopped = true;
            observer.disconnect();
            entries.forEach(clear);
        };
    };
})();
