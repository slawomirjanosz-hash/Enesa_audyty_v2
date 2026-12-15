(() => {
    const picker = document.getElementById('requirement-warehouse-picker');
    if (!picker) return;
    const search = document.getElementById('requirement-warehouse-search');
    const select = document.getElementById('requirement-warehouse-select');
    const use = document.getElementById('requirement-warehouse-use');
    const message = document.getElementById('requirement-warehouse-message');
    let items = [], timer, request;

    async function load() {
        request?.abort();
        const current = request = new AbortController();
        use.disabled = true;
        select.replaceChildren(new Option('Wybierz pozycję', ''));
        message.textContent = 'Wczytywanie…';
        try {
            const url = new URL(picker.dataset.catalogUrl, location.href);
            url.searchParams.set('q', search.value);
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: current.signal});
            if (!response.ok) throw new Error('Nie udało się pobrać bazy magazynowej.');
            const result = await response.json();
            if (request !== current) return;
            items = result;
            items.forEach(item => select.add(new Option(item.name + ' · ' + item.sku + (item.group_name ? ' · ' + item.group_name : ''), item.warehouse_item_id)));
            message.textContent = items.length ? 'Wybierz pozycję. Ilość i termin określasz dla tego projektu.' : 'Brak pasujących pozycji.';
        } catch (error) {
            if (error.name !== 'AbortError' && request === current) message.textContent = error.message;
        }
    }
    picker.addEventListener('toggle', () => {if (picker.open) load();});
    search.addEventListener('input', () => {clearTimeout(timer); timer = setTimeout(load, 250);});
    select.addEventListener('change', () => use.disabled = !select.value);
    use.addEventListener('click', () => {
        const item = items.find(row => String(row.warehouse_item_id) === select.value);
        if (!item) return;
        const fields = {type:'type',name:'name',group:'group_name',technology:'technology',description:'description',unit:'unit','unit-cost':'unit_cost','supplier-company':'supplier_company_id',supplier:'supplier','warehouse-id':'warehouse_item_id'};
        Object.entries(fields).forEach(([id, key]) => {
            const field = document.getElementById('requirement-' + id);
            if (field) field.value = item[key] ?? '';
        });
        const person = document.getElementById('requirement-responsible');
        if (item.responsible_id && !Array.from(person.options).some(option => option.value === String(item.responsible_id))) {
            person.add(new Option(item.responsible_name || 'Osoba odpowiedzialna', item.responsible_id));
        }
        person.value = item.responsible_id ?? '';
        document.getElementById('requirement-type').dispatchEvent(new Event('change', {bubbles:true}));
        document.getElementById('requirement-unit').dispatchEvent(new Event('input', {bubbles:true}));
        picker.open = false;
        document.getElementById('requirement-name').focus();
    });
})();
