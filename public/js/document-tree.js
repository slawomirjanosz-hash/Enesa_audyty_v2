(() => {
    if (window.documentTreeReady) return;
    window.documentTreeReady = true;
    document.querySelectorAll('[data-document-share-search]').forEach(input => {
        const normalize = value => value.toLocaleLowerCase('pl').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ł/g, 'l');
        input.addEventListener('input', () => {
            const terms = normalize(input.value).trim().split(/\s+/).filter(Boolean);
            input.closest('dialog').querySelectorAll('[data-document-share-person]').forEach(person => {
                person.hidden = !terms.every(term => normalize(person.textContent).includes(term));
            });
        });
    });
    document.querySelectorAll('[data-document-create-open]').forEach(button => {
        const dialog = document.getElementById(button.dataset.documentCreateOpen);
        if (!dialog) return;
        button.addEventListener('click', () => dialog.showModal());
        dialog.querySelectorAll('[data-document-create-close]').forEach(close => close.addEventListener('click', () => dialog.close()));
        if (dialog.hasAttribute('data-document-create-reopen')) dialog.showModal();
    });
    document.querySelectorAll('[data-document-upload]').forEach(form => {
        const input = form.querySelector('[data-document-upload-input]');
        const button = form.querySelector('[data-document-upload-pick]');
        const status = form.querySelector('[data-document-upload-status]');
        const maxFileMb = Number(form.dataset.documentUploadMaxMb) || 100;
        let uploading = false;
        form.addEventListener('document-upload-reset', () => { uploading = false; });
        button.addEventListener('click', () => input.click());
        input.addEventListener('change', () => {
            if (!input.files.length || uploading) return;
            status.classList.remove('document-upload-error');
            if (input.files.length > 20 || [...input.files].some(file => file.size > maxFileMb * 1024 * 1024)) {
                status.textContent = `Wybierz do 20 plików, maksymalnie ${maxFileMb} MB na plik.`;
                status.classList.add('document-upload-error');
                input.value = '';
                return;
            }
            form.requestSubmit();
        });
        form.addEventListener('submit', event => {
            if (uploading || !input.files.length) { event.preventDefault(); return; }
            uploading = true;
            button.disabled = true;
            form.setAttribute('aria-busy', 'true');
            status.textContent = 'Wysyłanie plików…';
        });
    });
    document.querySelectorAll('[data-document-tree]').forEach(tree => {
        const key = 'document-tree:' + tree.dataset.documentTree;
        let saved = {};
        try { saved = JSON.parse(sessionStorage.getItem(key) || '{}') || {}; } catch (_) { /* Optional UI memory. */ }
        const nodes = () => [...tree.querySelectorAll('[data-document-folder],[data-document-sharing]')];
        const nodeKey = node => node.hasAttribute('data-document-folder') ? 'folder:' + node.dataset.documentFolder : 'sharing:' + node.dataset.documentSharing;
        nodes().forEach(node => {
            if (!node.hasAttribute('data-document-force-open') && typeof saved[nodeKey(node)] === 'boolean') node.open = saved[nodeKey(node)];
        });
        const remember = () => {
            nodes().forEach(node => { saved[nodeKey(node)] = node.open; });
            try { sessionStorage.setItem(key, JSON.stringify(saved)); } catch (_) { /* Storage is not required to open folders. */ }
        };
        tree.addEventListener('toggle', remember, true);
        tree.addEventListener('submit', remember);
        tree.querySelector('[data-document-tree-expand]')?.addEventListener('click', () => {
            tree.querySelectorAll('[data-document-folder]').forEach(node => { node.open = true; });
            remember();
        });
        tree.querySelector('[data-document-tree-collapse]')?.addEventListener('click', () => {
            nodes().forEach(node => { node.open = false; });
            remember();
        });
    });
})();
