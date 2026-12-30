(() => {
    function lastSaturday(today = new Date()) {
        const date = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 12);
        const daysBack = (date.getDay() + 1) % 7 || 7;
        date.setDate(date.getDate() - daysBack);
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    }

    function sync() {
        const field = document.getElementById('leave-saturday-field');
        const input = document.getElementById('leave-saturday-date');
        if (!field || !input) return;
        const active = document.getElementById('leave-type')?.value === 'saturday_day_off';
        field.hidden = !active;
        input.disabled = !active;
        input.required = active;
        if (active && !input.value) input.value = lastSaturday();
    }

    window.hrSaturdayDate = {sync, lastSaturday};
})();
