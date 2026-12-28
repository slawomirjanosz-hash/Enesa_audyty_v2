(() => {
    if (window.documentMoveReady) return;
    window.documentMoveReady = true;
    let source = null, busy = false;
    const folders = [...document.querySelectorAll('[data-document-drop-workspace]')];
    const clearTargets = () => folders.forEach(folder => folder.classList.remove('document-drop-target'));
    const accepts = folder => source && !busy
        && folder.dataset.documentDropWorkspace === source.dataset.documentMoveWorkspace
        && folder.dataset.documentDropFolder !== source.dataset.documentMoveFolder;

    document.querySelectorAll('[data-document-move-url]').forEach(row => {
        row.addEventListener('dragstart', event => {
            if (busy || event.target.closest('button,input,select,textarea')) {event.preventDefault();return;}
            source = row;
            row.classList.add('document-dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', row.dataset.documentMoveName);
        });
        row.addEventListener('dragend', () => {
            row.classList.remove('document-dragging');
            source = null;
            clearTargets();
        });
    });
    folders.forEach(folder => {
        folder.addEventListener('dragover', event => {
            if (event.target.closest('[data-document-drop-workspace]') !== folder || !accepts(folder)) return;
            event.preventDefault();
            event.stopPropagation();
            event.dataTransfer.dropEffect = 'move';
            clearTargets();
            folder.classList.add('document-drop-target');
        });
        folder.addEventListener('dragleave', event => {
            if (!folder.contains(event.relatedTarget)) folder.classList.remove('document-drop-target');
        });
        folder.addEventListener('drop', async event => {
            if (event.target.closest('[data-document-drop-workspace]') !== folder || !accepts(folder)) return;
            event.preventDefault();
            event.stopPropagation();
            const row = source;
            const tree = folder.closest('[data-document-tree]');
            const status = tree?.querySelector('[data-document-move-status]');
            const message = value => {if (status) status.textContent = value; else window.alert(value);};
            busy = true;
            clearTargets();
            message('Przenoszenie pliku…');
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.content;
                if (!token) throw new Error('Odśwież stronę i spróbuj ponownie.');
                const response = await fetch(row.dataset.documentMoveUrl, {
                    method: 'PATCH', credentials: 'same-origin',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                    body: JSON.stringify({[row.dataset.documentMoveField]: folder.dataset.documentDropFolder || null}),
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(response.status === 419 ? 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.' : data.message || 'Nie udało się przenieść pliku. Sprawdź uprawnienia i spróbuj ponownie.');
                if (!data.redirect) throw new Error('Nie udało się odświeżyć katalogu. Odśwież stronę.');
                for (let node = folder; node; node = node.parentElement?.closest('[data-document-folder]')) node.open = true;
                folder.dispatchEvent(new Event('toggle', {bubbles: true}));
                window.location.assign(data.redirect);
            } catch (error) {
                message(error.message || 'Nie udało się przenieść pliku. Spróbuj ponownie.');
            } finally {
                busy = false;
                source = null;
                row.classList.remove('document-dragging');
                clearTargets();
            }
        });
    });
})();
