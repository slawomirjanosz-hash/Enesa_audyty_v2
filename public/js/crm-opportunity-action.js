(() => {
    const form = document.getElementById('opportunity-action-form');
    if (!form) return;
    const editor = document.getElementById('opportunity-action-editor');
    const open = document.querySelector('[data-lead-action-open]');
    const cancel = form.querySelector('[data-lead-action-cancel]');
    const submit = form.querySelector('[type=submit]');
    const error = form.querySelector('[data-lead-action-error]');
    const status = document.getElementById('opportunity-action-status');
    let generation = 0, pending = false;
    const reset = () => {
        ++generation;
        pending = false;
        submit.disabled = false;
        open.disabled = false;
        form.reset();
        form.elements.action_assigned_to.value = form.dataset.currentUser;
        form.elements.action_due_date.value = form.dataset.today;
        error.hidden = true;
        status.textContent = '';
        editor.hidden = true;
    };
    document.addEventListener('crm:opportunity-opened', reset);
    open.addEventListener('click', () => {
        reset();
        editor.hidden = false;
        form.elements.action_description.focus({preventScroll:true});
        editor.scrollIntoView({block:'nearest'});
    });
    cancel.addEventListener('click', () => { editor.hidden = true; error.hidden = true; });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending) return;
        const id = document.getElementById('edit-opp-id').value;
        if (!id) return;
        const current = ++generation;
        const data = new FormData(form);
        pending = true;
        submit.disabled = true;
        open.disabled = true;
        error.hidden = true;
        status.textContent = 'Zapisywanie działania…';
        try {
            const response = await fetch(form.dataset.actionTemplate.replace('__opportunity__',id), {
                method:'POST', body:data, credentials:'same-origin', headers:{Accept:'application/json'},
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Nie udało się dodać działania. Sprawdź sesję i spróbuj ponownie.');
            document.dispatchEvent(new CustomEvent('crm:action-created',{detail:{id,activity:result.activity}}));
            if (current === generation) {
                editor.hidden = true;
                status.textContent = 'Działanie zapisane.';
            }
        } catch (failure) {
            if (current === generation) {
                error.textContent = failure.message;
                error.hidden = false;
                status.textContent = '';
            }
        } finally {
            if (current === generation) {
                pending = false;
                submit.disabled = false;
                open.disabled = false;
            }
        }
    });
    reset();
})();
