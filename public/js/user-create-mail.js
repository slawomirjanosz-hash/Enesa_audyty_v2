(() => {
    const form = document.getElementById('create-user-form') || document.getElementById('userCreateForm');
    const dialog = document.getElementById('create-user-mail-dialog');
    if (!form || !dialog) return;
    const choice = document.getElementById('create-user-send-email');
    let confirmed = false, submitting = false;
    form.addEventListener('submit', event => {
        if (submitting) { event.preventDefault(); return; }
        if (confirmed) {
            submitting = true;
            form.querySelectorAll('[type="submit"]').forEach(button => button.disabled = true);
            return;
        }
        event.preventDefault();
        document.getElementById('create-user-mail-recipient').textContent = (document.getElementById('add_email') || document.getElementById('user-email')).value;
        if (!dialog.open) dialog.showModal();
    });
    dialog.querySelectorAll('[data-create-user-mail]').forEach(button => button.addEventListener('click', () => {
        if (submitting) return;
        choice.value = button.dataset.createUserMail;
        confirmed = true;
        dialog.close();
        form.requestSubmit();
        // If browser validation stopped submission, ask again on the next save.
        if (!submitting) confirmed = false;
    }));
    document.getElementById('create-user-mail-cancel').addEventListener('click', () => { confirmed = false; choice.value = '0'; dialog.close(); });
    dialog.addEventListener('cancel', () => { confirmed = false; choice.value = '0'; });
    dialog.addEventListener('close', () => form.querySelectorAll('[type="submit"]')[0]?.focus());
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        confirmed = submitting = false;
        choice.value = '0';
        form.querySelectorAll('[type="submit"]').forEach(button => button.disabled = false);
    });
})();
