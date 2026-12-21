(() => {
    const pickers = new Map();
    document.querySelectorAll('[data-supervisor-picker]').forEach(root => {
        const choices = [...root.querySelectorAll('input[name="supervisor_ids[]"]')];
        const approver = root.querySelector('[data-supervisor-approver]');
        const sync = () => {
            const ids = choices.filter(input => input.checked && !input.disabled).map(input => input.value);
            [...approver.options].forEach(option => {
                if (!option.value) return;
                option.hidden = !ids.includes(option.value);
                option.disabled = option.hidden;
            });
            if (!ids.includes(approver.value)) approver.value = '';
            approver.required = ids.length > 0;
        };
        choices.forEach(input => input.addEventListener('change', sync));
        const set = (ids, selected, employeeId) => {
            const values = (ids || []).map(String);
            choices.forEach(input => {
                input.disabled = Number(input.value) === Number(employeeId);
                input.closest('[data-supervisor-row]').hidden = input.disabled;
                input.checked = values.includes(input.value) && !input.disabled;
            });
            approver.value = selected ? String(selected) : '';
            sync();
        };
        pickers.set(root.dataset.supervisorPicker, set);
        sync();
    });
    window.hrSupervisorPicker = {set: (prefix, ids, selected, employeeId) => pickers.get(prefix)?.(ids, selected, employeeId)};
})();
