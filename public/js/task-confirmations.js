document.addEventListener('change', async event => {
    const checkbox = event.target.closest('[data-task-confirm-toggle]');
    if (!checkbox) return;
    const previous = !checkbox.checked;
    checkbox.disabled = true;
    const container = checkbox.closest('[data-task-confirmations]');
    container.querySelector('[data-confirmation-error]')?.remove();
    try {
        const response = await fetch(checkbox.dataset.url, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({
                confirmation_user_id: Number(checkbox.dataset.person),
                status: checkbox.checked ? 'done' : 'in_progress',
                revision: Number(checkbox.dataset.revision),
            }),
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'Nie udało się zmienić potwierdzenia.');
        location.reload();
    } catch (error) {
        checkbox.checked = previous;
        checkbox.disabled = false;
        const message = document.createElement('span');
        message.dataset.confirmationError = '';
        message.setAttribute('role', 'alert');
        message.style.color = '#b91c1c';
        message.textContent = error.message;
        container.append(message);
    }
});
