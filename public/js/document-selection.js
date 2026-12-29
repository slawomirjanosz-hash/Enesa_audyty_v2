(() => {
    if (window.documentSelectionReady) return;
    window.documentSelectionReady = true;
    document.querySelectorAll('[data-document-tree]').forEach(tree => {
        const form = tree.querySelector('[data-document-bulk-form]');
        if (!form) return;
        const checks = () => [...tree.querySelectorAll('[data-document-select]')];
        const selected = () => [...new Set(checks().filter(check => check.checked && !check.disabled).map(check => check.value))];
        const visible = table => [...table.querySelectorAll('[data-document-select]')].filter(check => !check.disabled && check.closest('tr').getClientRects().length > 0);
        const message = tree.querySelector('[data-document-bulk-message]');
        const limit = Number(form.dataset.documentBulkLimit);
        const key = 'document-selection:' + tree.dataset.documentTree;
        try {
            const saved = JSON.parse(sessionStorage.getItem(key) || '[]');
            if (Array.isArray(saved)) {
                const ids = new Set(saved.map(String));
                checks().forEach(check => {check.checked = ids.has(check.value);});
            }
        } catch (_) { /* Selection also works without browser storage. */ }
        const update = () => {
            const count = selected().length;
            form.querySelector('[data-document-bulk-count]').textContent = `Zaznaczono: ${count}`;
            form.querySelector('[data-document-bulk-download]').disabled = !count || count > limit;
            form.querySelector('[data-document-bulk-clear]').disabled = !count;
            tree.querySelectorAll('[data-document-select-all]').forEach(all => {
                const rows = visible(all.closest('table'));
                const count = rows.filter(check => check.checked).length;
                all.checked = rows.length > 0 && count === rows.length;
                all.indeterminate = count > 0 && count < rows.length;
                all.disabled = rows.length === 0;
            });
            message.textContent = count > limit ? `Jednorazowo wybierz do ${limit} plików.` : '';
            try {sessionStorage.setItem(key, JSON.stringify(selected()));} catch (_) { /* Optional sort/reload memory. */ }
        };
        tree.addEventListener('change', event => {
            const check = event.target;
            if (check.matches('[data-document-select-all]')) {
                const values = new Set(visible(check.closest('table')).map(row => row.value));
                checks().filter(row => values.has(row.value)).forEach(row => {row.checked = check.checked;});
            } else if (check.matches('[data-document-select]')) {
                checks().filter(row => row.value === check.value).forEach(row => {row.checked = check.checked;});
            } else return;
            update();
        });
        tree.addEventListener('toggle', update, true);
        form.querySelector('[data-document-bulk-clear]').addEventListener('click', () => {
            checks().forEach(check => {check.checked = false;});
            update();
        });
        form.addEventListener('submit', event => {
            const ids = selected();
            if (!ids.length || ids.length > limit) {event.preventDefault(); update(); return;}
            const payload = form.querySelector('[data-document-bulk-payload]');
            payload.replaceChildren();
            ids.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden'; input.name = 'document_ids[]'; input.value = id;
                payload.appendChild(input);
            });
            message.textContent = 'Przygotowywanie ZIP… Pobieranie rozpocznie się automatycznie.';
        });
        update();
    });
})();
