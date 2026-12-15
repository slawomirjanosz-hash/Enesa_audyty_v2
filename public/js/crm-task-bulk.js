document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-task-bulk]');
    if (!form) return;
    const boxes = () => [...document.querySelectorAll('[data-task-select]:not(:disabled)')];
    const visible = box => box.closest('tr').style.display !== 'none';
    const selected = () => new Map(boxes().filter(box => box.checked).map(box => [box.value, box]));
    const refresh = () => {
        const count = selected().size;
        form.querySelector('[data-task-bulk-count]').textContent = 'Zaznaczono ' + count;
        form.querySelector('[data-task-bulk-submit]').disabled = !count;
        document.querySelectorAll('[data-task-select-all]').forEach(all => {
            const rows = [...document.getElementById(all.dataset.taskSelectAll).querySelectorAll('[data-task-select]:not(:disabled)')].filter(visible);
            all.checked = rows.length > 0 && rows.every(box => box.checked);
            all.indeterminate = rows.some(box => box.checked) && !all.checked;
        });
    };
    document.addEventListener('change', event => {
        const box = event.target.closest('[data-task-select]');
        const all = event.target.closest('[data-task-select-all]');
        if (box) boxes().filter(other => other.value === box.value).forEach(other => { other.checked = box.checked; });
        if (all) {
            const rows = [...document.getElementById(all.dataset.taskSelectAll).querySelectorAll('[data-task-select]:not(:disabled)')].filter(visible);
            const ids = new Set(rows.map(item => item.value));
            boxes().filter(item => ids.has(item.value)).forEach(item => { item.checked = all.checked; });
        }
        if (box || all) refresh();
    });
    document.addEventListener('input', () => requestAnimationFrame(refresh));
    form.querySelector('[data-task-bulk-clear]').addEventListener('click', () => {
        boxes().forEach(box => { box.checked = false; });
        refresh();
    });
    form.addEventListener('submit', event => {
        const items = selected();
        if (!items.size || (form.elements.action.value === 'delete' && !confirm('Trwale usunąć zaznaczone zadania (' + items.size + ')?'))) {
            event.preventDefault();
            return;
        }
        const payload = form.querySelector('[data-task-bulk-payload]');
        payload.replaceChildren();
        const hidden = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            payload.append(input);
        };
        items.forEach((box, id) => {
            hidden('task_ids[]', id);
            hidden('revisions[' + id + ']', box.dataset.revision);
        });
    });
    refresh();
});
