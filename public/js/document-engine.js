(() => {
    'use strict';
    document.querySelectorAll('[data-table-field]').forEach(editor => {
        if (editor.dataset.documentEngineReady) return;
        editor.dataset.documentEngineReady = '1';
        const body = editor.querySelector('tbody');
        const prototype = body.querySelector('tr').cloneNode(true);
        let next = body.children.length;
        editor.addEventListener('click', event => {
            if (event.target.closest('[data-add-row]')) {
                const row = prototype.cloneNode(true);
                row.querySelectorAll('textarea').forEach(input => {
                    input.value = '';
                    input.name = input.name.replace(/\[\d+\](?=\[[^\]]+\]$)/, '[' + next + ']');
                });
                next++;
                body.appendChild(row);
            }
            if (event.target.closest('[data-remove-row]')) event.target.closest('tr').remove();
        });
    });
    const pending = document.querySelector('[data-document-pending]');
    if (pending && !pending.dataset.documentEngineReady) {
        pending.dataset.documentEngineReady = '1';
        let edited = false;
        document.querySelectorAll('.de-form').forEach(form => form.addEventListener('input', () => { edited = true; }));
        window.setTimeout(() => {
            if (!document.hidden && !edited) window.location.reload();
        }, 8000);
    }
})();
