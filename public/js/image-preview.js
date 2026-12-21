(() => {
    const modal = document.getElementById('image-modal');
    if (!modal) return;
    const image = modal.querySelector('[data-image-display]'), status = modal.querySelector('[data-image-status]');
    const title = modal.querySelector('#image-modal-title'), counter = modal.querySelector('[data-image-counter]');
    const previous = modal.querySelector('[data-image-previous]'), next = modal.querySelector('[data-image-next]');
    const close = modal.querySelector('[data-image-close]'), download = modal.querySelector('[data-image-download]');
    const stage = modal.querySelector('[data-image-stage]');
    const mime = {jpeg:'image/jpeg',png:'image/png',gif:'image/gif',webp:'image/webp',bmp:'image/bmp',avif:'image/avif',ico:'image/x-icon',svg:'image/svg+xml',tiff:'image/jpeg',heic:'image/jpeg'};
    let gallery = [], index = 0, version = 0, controller = null, objectUrl = null, returnFocus = null, touch = null;
    const release = () => {
        controller?.abort(); controller = null;
        image.onload = image.onerror = null; image.hidden = true; image.removeAttribute('src');
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = null;
    };
    const message = (text, loading = false) => {
        status.textContent = text; status.hidden = !text; status.dataset.loading = String(loading);
        stage.setAttribute('aria-busy', String(loading));
    };
    const load = async position => {
        if (position < 0 || position >= gallery.length) return;
        index = position;
        const current = ++version, link = gallery[index];
        release();
        title.textContent = link.dataset.imageTitle || link.textContent.trim() || 'Zdjęcie';
        counter.textContent = `${index + 1} / ${gallery.length}`;
        previous.disabled = index === 0; next.disabled = index === gallery.length - 1;
        if ((document.activeElement === previous && previous.disabled) || (document.activeElement === next && next.disabled)) close.focus({preventScroll:true});
        download.href = link.href; download.setAttribute('download', '');
        image.alt = title.textContent;
        message('Ładowanie zdjęcia…', true);
        controller = new AbortController();
        try {
            const url = new URL(link.dataset.imageSource || link.href, location.href);
            if (url.origin !== location.origin) throw new Error('Nie można otworzyć zdjęcia z innej strony.');
            const response = await fetch(url.href, {credentials:'same-origin', signal:controller.signal});
            if (!response.ok) throw new Error(response.status === 403 ? 'Nie masz dostępu do tego zdjęcia.' : [401,419].includes(response.status) ? 'Sesja wygasła. Zaloguj się ponownie.' : response.status === 410 ? 'Link do tego katalogu wygasł.' : 'Nie udało się odczytać zdjęcia. Spróbuj ponownie lub wybierz następne.');
            if (response.redirected && /\/login(?:\/|$)/.test(new URL(response.url).pathname)) throw new Error('Sesja wygasła. Zaloguj się ponownie.');
            const blob = await response.blob();
            if (current !== version) return;
            if (blob.size > 25 * 1024 * 1024) throw new Error('To zdjęcie jest zbyt duże do podglądu.');
            const type = mime[link.dataset.imageFormat];
            if (!type) throw new Error('Ten format zdjęcia nie jest obsługiwany w podglądzie.');
            objectUrl = URL.createObjectURL(new Blob([blob], {type}));
            image.onload = () => {
                if (current !== version) return;
                image.hidden = false;
                message(['tiff','heic'].includes(link.dataset.imageFormat) ? 'Podgląd zdjęcia / pierwszej strony. Pobieranie zachowuje oryginalny plik.' : '');
            };
            image.onerror = () => { if (current === version) message('Nie można wyświetlić tego zdjęcia. Plik może być uszkodzony lub nieobsługiwany. Możesz przejść do następnego.'); };
            image.src = objectUrl;
        } catch (error) {
            if (current === version && error.name !== 'AbortError') message(error.message || 'Nie udało się otworzyć zdjęcia.');
        }
    };
    const dismiss = () => {
        ++version; release(); modal.style.display = 'none'; gallery = []; touch = null; message('');
        returnFocus?.focus?.({preventScroll:true});
    };
    close.addEventListener('click', dismiss);
    previous.addEventListener('click', () => load(index - 1));
    next.addEventListener('click', () => load(index + 1));
    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-image-preview]');
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.hasAttribute('download')) return;
        event.preventDefault();
        const root = link.closest('table,[data-image-gallery]') || document;
        gallery = [...root.querySelectorAll('a[data-image-preview]')].filter(item => item.getClientRects().length && !item.closest('[hidden],[aria-hidden="true"]'));
        const position = gallery.indexOf(link);
        if (position < 0) return;
        returnFocus = link; modal.style.display = 'flex'; close.focus({preventScroll:true}); load(position);
    });
    window.addEventListener('keydown', event => {
        if (modal.style.display === 'none') return;
        if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); dismiss(); return; }
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') { event.preventDefault(); load(index + (event.key === 'ArrowLeft' ? -1 : 1)); }
        if (event.key === 'Tab') {
            const controls = [download, close, previous, next].filter(item => !item.disabled && !item.hidden);
            const first = controls[0], last = controls.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    }, true);
    stage.addEventListener('pointerdown', event => { if (event.pointerType === 'touch') touch = {x:event.clientX, y:event.clientY}; });
    stage.addEventListener('pointercancel', () => { touch = null; });
    stage.addEventListener('pointerup', event => {
        if (!touch) return;
        const dx = event.clientX - touch.x, dy = event.clientY - touch.y; touch = null;
        if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) load(index + (dx < 0 ? 1 : -1));
    });
    window.addEventListener('pagehide', dismiss);
})();
