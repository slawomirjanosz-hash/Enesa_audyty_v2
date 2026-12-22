(() => {
    'use strict';
    document.querySelectorAll('[data-table-field]').forEach(editor => {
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
    if (document.querySelector('[data-document-pending]')) {
        window.setTimeout(() => {
            if (!document.hidden) window.location.reload();
        }, 8000);
    }
})();
