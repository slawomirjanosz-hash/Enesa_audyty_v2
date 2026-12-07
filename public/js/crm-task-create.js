document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-crm-task-create]').forEach(form => {
        const company = form.elements.company_id;
        const lead = form.elements.crm_opportunity_id;
        const options = [...lead.options];
        const filter = () => {
            const selected = lead.value;
            lead.replaceChildren(...options.filter(option => !option.value || !company.value || option.dataset.companyId === company.value));
            lead.value = [...lead.options].some(option => option.value === selected) ? selected : '';
        };
        company.addEventListener('change', filter);
        form.addEventListener('reset', () => queueMicrotask(filter));
        lead.addEventListener('change', () => {
            if (lead.value) company.value = lead.selectedOptions[0].dataset.companyId || '';
            filter();
        });
        filter();
    });
});
