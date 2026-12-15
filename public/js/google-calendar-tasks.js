(() => {
    const refresh = () => document.querySelectorAll('[data-google-calendar-assignment]').forEach(box => {
        const scope = box.closest('form') || box.closest('dialog,.project-modal') || document;
        const assignee = box.dataset.assigneeSelector ? document.querySelector(box.dataset.assigneeSelector) : scope.querySelector('[name="assigned_to"]');
        const meeting = scope.querySelector('[name="calendar_kind"]')?.value === 'meeting';
        const id = String(meeting ? box.dataset.self : (assignee?.value ?? box.dataset.self));
        const configured = box.dataset.configured === '1';
        const enabled = configured && JSON.parse(box.dataset.users).map(String).includes(id);
        const checkbox = box.querySelector('input');
        const context = scope.dataset.updateUrl || scope.getAttribute('action') || scope.querySelector('#gantt-task-id')?.value || '';
        if ((box.dataset.assignee !== undefined && box.dataset.assignee !== id) || (box.dataset.context !== undefined && box.dataset.context !== context)) checkbox.checked = false;
        box.dataset.assignee = id;
        box.dataset.context = context;
        box.dataset.available = enabled ? '1' : '0';
        checkbox.disabled = !enabled;
        if (!enabled) checkbox.checked = false;
        const help = box.querySelector('[data-google-calendar-assignment-help]');
        help.hidden = enabled;
        help.textContent = !configured ? 'Google Calendar nie jest jeszcze skonfigurowany w aplikacji.'
            : !id ? 'Wybierz osobę przypisaną do zadania.' : 'Przypisana osoba nie połączyła swojego Google Calendar.';
    });
    document.addEventListener('change', refresh);
    document.addEventListener('click', () => queueMicrotask(refresh));
    document.addEventListener('reset', () => setTimeout(refresh, 0));
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-google-calendar-toggle]');
        if (!button || button.disabled) return;
        event.preventDefault(); event.stopPropagation();
        const box = button.closest('[data-google-calendar-task]');
        const message = box.querySelector('[data-google-calendar-message]');
        button.disabled = true;
        message.textContent = '';
        try {
            const response = await fetch(box.dataset.url, {method:'POST', credentials:'same-origin', headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content}, body:JSON.stringify({source_type:box.dataset.sourceType,source_id:Number(box.dataset.sourceId),enabled:box.dataset.enabled !== '1'})});
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.message || 'Nie udało się zmienić synchronizacji. Odśwież stronę i spróbuj ponownie.');
            document.querySelectorAll('[data-google-calendar-task]').forEach(other => {
                if (other.dataset.sourceType !== box.dataset.sourceType || other.dataset.sourceId !== box.dataset.sourceId) return;
                other.dataset.enabled = result.enabled ? '1' : '0';
                other.querySelector('[data-google-calendar-caption]').textContent = result.enabled ? 'Synchronizacja włączona' : 'Synchronizuj';
                other.querySelector('[data-google-calendar-toggle]').setAttribute('aria-label', result.enabled ? 'Wyłącz synchronizację w Google Calendar' : 'Synchronizuj z Google Calendar');
            });
            message.setAttribute('role','status'); message.textContent = result.message;
        } catch (error) {
            message.setAttribute('role','alert'); message.textContent = error.message;
        } finally { button.disabled = false; }
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', refresh);
    else refresh();
})();
