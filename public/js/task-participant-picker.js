(() => {
    window.TaskParticipantPicker = {
        fill(root, ids = [], editable = true) {
            const picker = root.querySelector('[data-task-participant-picker]');
            if (!picker) return;
            const selected = new Set(ids.map(String));
            picker.hidden = false;
            picker.disabled = !editable;
            picker.querySelectorAll('[name="participants[]"]').forEach(input => {
                input.checked = selected.has(input.value);
                input.disabled = input.dataset.participantAvailable === '0' && !input.checked;
            });
            const note = root.querySelector('[data-participant-readonly-note]');
            if (note) note.hidden = editable;
        },
        selection(root) {
            const picker = root.querySelector('[data-task-participant-picker]');
            if (!picker || picker.disabled || picker.hidden) return null;
            return [...picker.querySelectorAll('[name="participants[]"]')]
                .filter(input => input.checked && !input.disabled).map(input => Number(input.value));
        },
    };
})();
