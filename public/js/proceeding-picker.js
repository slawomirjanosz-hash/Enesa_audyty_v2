(() => {
    'use strict';
    const mount = root => {
        const input = root.querySelector('input');
        const list = root.querySelector('[role="listbox"]');
        const status = root.querySelector('[role="status"]');
        let timer, controller, revision = 0, items = [], active = -1, committing = false;
        const resetList = () => {
            list.hidden = true;
            list.replaceChildren();
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            items = []; active = -1;
        };
        const close = () => {
            clearTimeout(timer); revision++; controller?.abort();
            resetList(); status.textContent = '';
        };
        const highlight = index => {
            active = index;
            [...list.children].forEach((option, i) => option.setAttribute('aria-selected', String(i === index)));
            if (index >= 0) {
                input.setAttribute('aria-activedescendant', list.children[index].id);
                list.children[index].scrollIntoView?.({block:'nearest'});
            }
        };
        const choose = index => {
            if (!items[index]) return;
            input.value = items[index].value;
            committing = true;
            input.dispatchEvent(new Event('input', {bubbles:true}));
            input.dispatchEvent(new Event('change', {bubbles:true}));
            committing = false;
            input.focus({preventScroll:true});
            close();
        };
        const render = data => {
            resetList();
            items = Array.isArray(data.suggestions) ? data.suggestions.filter(item => typeof item.value === 'string').slice(0, 20) : [];
            items.forEach((item, index) => {
                const option = document.createElement('button');
                option.type = 'button'; option.tabIndex = -1;
                option.className = 'proceeding-option'; option.id = list.id + '-' + index;
                option.dataset.optionIndex = String(index);
                option.setAttribute('role','option'); option.setAttribute('aria-selected','false');
                const title = document.createElement('span'); title.textContent = item.value; option.append(title);
                if (item.detail) { const detail = document.createElement('small'); detail.textContent = item.detail; option.append(detail); }
                list.append(option);
            });
            list.hidden = items.length === 0;
            input.setAttribute('aria-expanded', String(items.length > 0));
            status.textContent = items.length ? (data.total > items.length ? `Pierwsze ${items.length} z ${data.total} wyników. Dopisz nazwę lub miasto.` : `${items.length === 1 ? '1 podpowiedź' : items.length + ' podpowiedzi'}. Wybierz strzałkami i Enterem.`)
                : 'Brak podpowiedzi. Możesz wpisać własną nazwę.';
        };
        const schedule = delay => {
            if (committing) return;
            clearTimeout(timer); controller?.abort(); resetList();
            const current = ++revision;
            const query = input.value.trim().slice(0, 120);
            timer = setTimeout(async () => {
                if (document.activeElement !== input) return;
                controller = new AbortController(); status.textContent = 'Szukam…';
                try {
                    const url = new URL(root.dataset.optionsUrl, location.href);
                    url.searchParams.set('kind', root.dataset.kind); url.searchParams.set('q', query);
                    const response = await fetch(url.href, {headers:{Accept:'application/json'}, credentials:'same-origin', signal:controller.signal});
                    if (!response.ok) throw Error('Suggestions unavailable');
                    const data = await response.json();
                    if (current === revision && document.activeElement === input) render(data);
                } catch (error) {
                    if (current !== revision || error.name === 'AbortError' || document.activeElement !== input) return;
                    resetList(); status.textContent = 'Podpowiedzi są chwilowo niedostępne. Możesz wpisać nazwę ręcznie.';
                }
            }, delay);
        };
        input.addEventListener('focus', () => schedule(0));
        input.addEventListener('input', () => schedule(180));
        input.addEventListener('keydown', event => {
            if (event.key === 'Escape') { close(); return; }
            if (list.hidden || !items.length) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                highlight(event.key === 'ArrowDown' ? (active + 1) % items.length : (active < 0 ? items.length - 1 : (active - 1 + items.length) % items.length));
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault(); choose(active);
            } else if (event.key === 'Tab') close();
        });
        list.addEventListener('pointerdown', event => { if (event.target.closest('[data-option-index]')) event.preventDefault(); });
        list.addEventListener('click', event => {
            const option = event.target.closest('[data-option-index]');
            if (option && list.contains(option)) choose(Number(option.dataset.optionIndex));
        });
        root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) close(); });
        document.addEventListener('pointerdown', event => { if (!root.contains(event.target)) close(); });
    };
    document.querySelectorAll('[data-proceeding-picker]').forEach(mount);
})();
