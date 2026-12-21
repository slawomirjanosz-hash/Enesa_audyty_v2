(() => {
    if (window.documentUploadBusyReady) return;
    window.documentUploadBusyReady = true;
    const overlay = document.createElement('div'); overlay.className = 'upload-busy-overlay'; overlay.hidden = true;
    overlay.setAttribute('role','status'); overlay.setAttribute('aria-live','polite');
    const box = document.createElement('div'); box.className = 'upload-busy-box';
    const spinner = document.createElement('span'); spinner.className = 'upload-busy-spinner'; spinner.setAttribute('aria-hidden','true');
    const text = document.createElement('strong'), detail = document.createElement('span');
    text.textContent = 'Przesyłanie plików…'; box.append(spinner,text,detail); overlay.append(box); document.body.append(overlay);
    const popover = typeof overlay.showPopover === 'function';
    if (popover) overlay.setAttribute('popover','manual');
    let busyForm = null, restore = null;
    const reset = () => {
        if (popover && overlay.matches(':popover-open')) overlay.hidePopover();
        overlay.hidden = true; busyForm?.removeAttribute('aria-busy'); busyForm = null;
        restore?.(); restore = null;
        document.querySelectorAll('[data-document-upload]').forEach(form => {
            form.removeAttribute('aria-busy');
            const button = form.querySelector('[data-document-upload-pick]'); if (button) button.disabled = false;
            const status = form.querySelector('[data-document-upload-status]'); if (status) status.textContent = '';
            form.dispatchEvent(new Event('document-upload-reset'));
        });
    };
    // Window receives the event after existing form/document validation and AJAX handlers.
    window.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('form[enctype="multipart/form-data"]') || !['','_self'].includes(form.target)) return;
        const files = [...form.querySelectorAll('input[type="file"]')].filter(input => !input.disabled).flatMap(input => [...input.files]);
        if (!files.length) return;
        if (busyForm) { event.preventDefault(); return; }
        event.preventDefault();
        busyForm = form; form.setAttribute('aria-busy','true');
        const count = files.length, bytes = files.reduce((sum,file)=>sum+file.size,0);
        const unit = count === 1 ? 'plik' : (count % 10 >= 2 && count % 10 <= 4 && (count % 100 < 12 || count % 100 > 14) ? 'pliki' : 'plików');
        const size = bytes >= 1048576 ? `${(bytes/1048576).toLocaleString('pl-PL',{maximumFractionDigits:1})} MB` : bytes >= 1024 ? `${Math.ceil(bytes/1024)} KB` : `${bytes} B`;
        detail.textContent = `${count} ${unit} · ${size}`;
        overlay.hidden = false;
        if (popover) {
            (form.closest('dialog[open]') || document.body).append(overlay);
            overlay.showPopover();
        }
        const submitter = event.submitter, attributes = [];
        for (const [source,destination] of [['formaction','action'],['formmethod','method'],['formenctype','enctype'],['formtarget','target']]) {
            if (!submitter?.hasAttribute(source)) continue;
            attributes.push([destination,form.getAttribute(destination)]);
            form.setAttribute(destination,submitter.getAttribute(source));
        }
        let value = null;
        if (submitter?.name && !submitter.disabled) {
            value = document.createElement('input'); value.type='hidden'; value.name=submitter.name; value.value=submitter.value; form.append(value);
        }
        restore = () => {
            value?.remove();
            attributes.forEach(([key,original])=>original===null?form.removeAttribute(key):form.setAttribute(key,original));
        };
        let sent = false;
        const send = () => {
            if (sent || busyForm !== form) return;
            sent = true;
            try { HTMLFormElement.prototype.submit.call(form); }
            catch (_) {
                reset();
                const error = document.createElement('p'); error.setAttribute('role','alert');
                error.textContent='Nie udało się rozpocząć przesyłania. Spróbuj ponownie.'; form.append(error);
            }
        };
        // Paint the indicator before native navigation can freeze the old document.
        requestAnimationFrame(()=>requestAnimationFrame(send));
        setTimeout(send,250); // Background tabs can suspend animation frames.
    });
    window.addEventListener('pageshow', reset);
    window.addEventListener('pagehide', () => { overlay.hidden = true; });
})();
