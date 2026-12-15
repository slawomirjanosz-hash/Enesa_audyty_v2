(function (root) {
    'use strict';
    const selector = '.ilosc-input, .cena-input, .qty-input, .price-input';
    const savedFormulas = new WeakMap();
    const committing = new WeakSet();
    const hint = 'Wpisz kwotę lub formułę';
    const isFormula = value => String(value ?? '').trimStart().startsWith('=');
    const isField = input => !!input?.matches?.(selector);

    function evaluate(value) {
        const source = String(value).trim().slice(1).replace(/\s/g, '').replace(/,/g, '.');
        if (!isFormula(value) || !source || source.length > 256) throw new Error('Nieprawidłowa formuła.');
        let position = 0;
        function primary() {
            if (source[position] === '+' || source[position] === '-') {
                return (source[position++] === '-' ? -1 : 1) * primary();
            }
            if (source[position] === '(') {
                position++;
                const result = sum();
                if (source[position++] !== ')') throw new Error('Nieprawidłowa formuła.');
                return result;
            }
            const match = /^(?:\d+(?:\.\d*)?|\.\d+)/.exec(source.slice(position));
            if (!match) throw new Error('Nieprawidłowa formuła.');
            position += match[0].length;
            return Number(match[0]);
        }
        function product() {
            let result = primary();
            while (source[position] === '*' || source[position] === '/') {
                const operator = source[position++];
                const right = primary();
                if (operator === '/' && right === 0) throw new Error('Nie można dzielić przez zero.');
                result = operator === '*' ? result * right : result / right;
            }
            return result;
        }
        function sum() {
            let result = product();
            while (source[position] === '+' || source[position] === '-') {
                const operator = source[position++];
                const right = product();
                result = operator === '+' ? result + right : result - right;
            }
            return result;
        }
        const result = sum();
        if (position !== source.length || !Number.isFinite(result) || !Number.isSafeInteger(Math.round(result * 100))) {
            throw new Error('Nieprawidłowa formuła lub zbyt duży wynik.');
        }
        return Math.round((result + Number.EPSILON * Math.abs(result)) * 100) / 100;
    }

    function validate(input) {
        input.setCustomValidity('');
        if (!isFormula(input.value)) return true;
        try { evaluate(input.value); return true; }
        catch (error) { input.setCustomValidity(error.message); return false; }
    }
    function commit(input) {
        if (isFormula(input.value)) remember(input, input.value.trim());
        if (!validate(input)) return false;
        if (isFormula(input.value)) {
            input.value = String(evaluate(input.value)).replace('.', ',');
            committing.add(input);
            try { input.dispatchEvent(new Event('input', { bubbles: true })); }
            finally { committing.delete(input); }
        }
        return true;
    }
    function remember(input, formula) {
        if (formula) savedFormulas.set(input, formula);
        else savedFormulas.delete(input);
        input.title = formula || hint;
    }
    function formulaFor(input) {
        if (!input) return '';
        if (isFormula(input.value)) return input.value.trim();
        const formula = savedFormulas.get(input);
        try {
            return formula && evaluate(formula) === Number(String(input.value).replace(/\s/g, '').replace(',', '.')) ? formula : '';
        } catch { return ''; }
    }
    const fields = row => [
        ['ilosc', row.querySelector('.ilosc-input') || row.querySelector('.qty-input')],
        ['cena_jedn', row.querySelector('.cena-input') || row.querySelector('.price-input')],
    ];
    function collectRow(row) {
        return Object.fromEntries(fields(row).map(([key, input]) => [key, formulaFor(input)]).filter(([, formula]) => formula));
    }
    function mountRow(row, data) {
        fields(row).forEach(([key, input]) => {
            if (!input) return;
            const formula = data?.formulas?.[key];
            let valid = false;
            try { valid = typeof formula === 'string' && evaluate(formula) === Number(String(input.value).replace(',', '.')); }
            catch { /* Older rows or stale formula metadata keep their numeric value. */ }
            remember(input, valid ? formula.trim() : '');
        });
    }
    function refresh(container) {
        container?.querySelectorAll(selector).forEach(input => {
            remember(input, formulaFor(input));
            validate(input);
        });
    }
    function reveal(input) {
        const formula = formulaFor(input);
        remember(input, formula);
        if (formula && !isFormula(input.value)) input.value = formula;
        validate(input);
    }
    function number(value) {
        try { return evaluate(value); } catch { return 0; }
    }
    function allowKey(event) {
        if (event.ctrlKey || event.metaKey || event.key.length !== 1 || /^[0-9.,\-]$/.test(event.key)
            || (event.key === '=' && event.target.selectionStart === 0)
            || (isFormula(event.target.value) && /^[+*/()\s]$/.test(event.key))) return true;
        event.preventDefault();
        return false;
    }
    root.OfferFormula = { isField, isFormula, evaluate, validate, commit, number, allowKey, collectRow, mountRow, refresh };
    if (!root.document) return;
    document.addEventListener('input', event => {
        if (!isField(event.target)) return;
        if (!committing.has(event.target)) remember(event.target, isFormula(event.target.value) ? event.target.value.trim() : '');
        validate(event.target);
    });
    document.addEventListener('focus', event => { if (isField(event.target)) reveal(event.target); }, true);
    document.addEventListener('click', event => { if (isField(event.target)) reveal(event.target); });
    document.addEventListener('pointerover', event => {
        if (isField(event.target)) remember(event.target, formulaFor(event.target));
    });
    document.addEventListener('blur', event => { if (isField(event.target)) commit(event.target); }, true);
    document.addEventListener('keydown', event => {
        if (isField(event.target) && event.key === 'Enter' && isFormula(event.target.value)) {
            event.preventDefault();
            if (!commit(event.target)) event.target.reportValidity();
        }
    }, true);
    document.addEventListener('submit', event => {
        if (event.target.id !== 'offer-form') return;
        for (const input of event.target.querySelectorAll(selector)) {
            if (!commit(input)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                input.reportValidity();
                return;
            }
        }
    }, true);
})(globalThis);
