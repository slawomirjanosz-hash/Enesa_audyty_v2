(() => {
const config=JSON.parse(document.getElementById('audit-finance-config').textContent);
const projectFinanceItems=config.items,projectContractValue=config.contract;
const financeCashflow = window.createFinanceCashflow(projectFinanceItems, projectContractValue);
function renderProjectCashflow() { financeCashflow.render(); }
function initProjectCashflow() { financeCashflow.init(); }
function syncFinanceEntryForm(form) {
    const isInvoice = form.querySelector('.finance-entry-type')?.value === 'invoice';
    form.querySelectorAll('[data-finance-supplier-field],[data-finance-cost-group]').forEach(field => {
        field.hidden = isInvoice;
        field.querySelectorAll('input,select').forEach(control => control.disabled = isInvoice);
    });
    form.querySelectorAll('[data-finance-invoice-note]').forEach(note => note.hidden = !isInvoice);
}
document.querySelectorAll('.finance-entry-form').forEach(form => {
    syncFinanceEntryForm(form);
    form.querySelector('.finance-entry-type')?.addEventListener('change', () => syncFinanceEntryForm(form));
});
const financeSearch = document.getElementById('finance-live-search');
const financeRows = [...document.querySelectorAll('#finance-register-table [data-finance-type]')];
let activeFinanceFilter = 'all';
function normalizeFinanceSearch(value) {
    return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
}
function applyFinanceFilters() {
    const query = normalizeFinanceSearch(financeSearch?.value);
    let visible = 0;
    let visibleAmount = 0;
    financeRows.forEach(row => {
        const matchesType = activeFinanceFilter === 'all' || row.dataset.financeType === activeFinanceFilter;
        const searchableText = normalizeFinanceSearch((row.dataset.financeSearch || '') + ' ' + (row.dataset.financeStatusSearch || ''));
        const matchesSearch = !query || searchableText.includes(query);
        row.classList.toggle('finance-row-hidden', !matchesType || !matchesSearch);
        if (matchesType && matchesSearch) {
            visible++;
            visibleAmount += Number(row.dataset.financeSortAmount || 0);
        }
    });
    const counter = document.getElementById('finance-search-count');
    const empty = document.getElementById('finance-search-empty');
    if (counter) {
        const amount = new Intl.NumberFormat('pl-PL', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(visibleAmount);
        counter.textContent = visible + ' z ' + financeRows.length + ' poz. · Suma: ' + amount + ' zł';
    }
    if (empty) empty.hidden = visible !== 0;
}
document.querySelectorAll('.register-tab').forEach(button => button.addEventListener('click', () => {
    activeFinanceFilter = button.dataset.financeFilter;
    document.querySelectorAll('.register-tab').forEach(item => item.classList.toggle('active', item === button));
    applyFinanceFilters();
}));
financeSearch?.addEventListener('input', applyFinanceFilters);
document.getElementById('finance-select-all')?.addEventListener('change', event => {
    financeRows.filter(row => ! row.classList.contains('finance-row-hidden')).forEach(row => {
        const checkbox = row.querySelector('.finance-entry-check');
        if (checkbox) checkbox.checked = event.currentTarget.checked;
    });
});

document.querySelectorAll('.project-async-status[data-kind="finance"]').forEach(select=>select.addEventListener('change',async()=>{
    select.disabled=true;
    try{
        const response=await fetch(select.dataset.url,{method:'PATCH',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify({status:select.value})});
        if(!response.ok)throw new Error('Nie udało się zapisać statusu.');
        location.reload();
    }catch(error){select.value=select.dataset.current;alert(error.message);select.disabled=false;}
}));
new MutationObserver(()=>{if(document.getElementById('aw-finances').classList.contains('active'))initProjectCashflow();}).observe(document.getElementById('aw-finances'),{attributes:true,attributeFilter:['class']});
if(document.getElementById('aw-finances').classList.contains('active'))initProjectCashflow();
})();
