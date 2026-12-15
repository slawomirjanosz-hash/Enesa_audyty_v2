import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../public/js/offer-formulas.js', import.meta.url), 'utf8');
function setup() {
    const listeners = {};
    const context = vm.createContext({ Event, document: { addEventListener(type, handler) { listeners[type] = handler; }, getElementById() { return { value: '10' }; } } });
    vm.runInContext(source, context);
    return { context, api: context.OfferFormula, listeners };
}
function input(value) {
    return { value, selectionStart: 0, message: '', events: [], matches() { return true; },
        setCustomValidity(message) { this.message = message; },
        dispatchEvent(event) { this.events.push(event.type); }, reportValidity() { this.reported = true; } };
}
function priceRow(quantity, price) {
    return { querySelector(selector) {
        if (selector === '.ilosc-input' || selector === '.qty-input') return quantity;
        if (selector === '.cena-input' || selector === '.price-input') return price;
        return null;
    } };
}

test('committed formulas remain in tooltips and can be reopened by focus or click', () => {
    const { api, listeners } = setup();
    const quantity = input('=20/8');
    const row = priceRow(quantity, input('100'));
    quantity.dispatchEvent = event => listeners[event.type]?.({ target: quantity });
    listeners.input({ target: quantity });
    listeners.blur({ target: quantity });
    assert.equal(quantity.value, '2,5');
    assert.equal(quantity.title, '=20/8');
    assert.equal(api.collectRow(row).ilosc, '=20/8');
    listeners.focus({ target: quantity });
    assert.equal(quantity.value, '=20/8');
    quantity.value = '=20/4';
    listeners.input({ target: quantity });
    listeners.keydown({ target: quantity, key: 'Enter', preventDefault() {} });
    assert.equal(quantity.value, '5');
    assert.equal(quantity.title, '=20/4');
    listeners.click({ target: quantity });
    assert.equal(quantity.value, '=20/4');
    quantity.value = '7';
    listeners.input({ target: quantity });
    listeners.blur({ target: quantity });
    listeners.focus({ target: quantity });
    assert.equal(quantity.value, '7');
    assert.equal(Object.keys(api.collectRow(row)).length, 0);
    assert.equal(quantity.title, 'Wpisz kwotę lub formułę');
});

test('saved metadata restores both formulas and invalid or stale metadata is ignored', () => {
    const { api, listeners } = setup();
    const quantity = input('5'), price = input('25');
    const row = priceRow(quantity, price);
    api.mountRow(row, { formulas: { ilosc: '=2+3', cena_jedn: '=100/4' } });
    assert.equal(quantity.title, '=2+3');
    assert.equal(price.title, '=100/4');
    assert.equal(JSON.stringify(api.collectRow(row)), '{"ilosc":"=2+3","cena_jedn":"=100/4"}');
    listeners.click({ target: price });
    assert.equal(price.value, '=100/4');
    api.commit(price);
    api.mountRow(row, { formulas: { ilosc: '=9+9', cena_jedn: '=alert(1)' } });
    assert.equal(quantity.value, '5');
    assert.equal(price.value, '25');
    assert.equal(Object.keys(api.collectRow(row)).length, 0);
});

test('draft restoration reconciles saved formulas with raw inputs including incomplete expressions', () => {
    const { api } = setup();
    const quantity = input('5'), price = input('25');
    const row = priceRow(quantity, price);
    api.mountRow(row, { formulas: { ilosc: '=2+3', cena_jedn: '=100/4' } });
    quantity.value = '=6/';
    api.refresh({ querySelectorAll() { return [quantity, price]; } });
    assert.notEqual(quantity.message, '');
    assert.equal(api.collectRow(row).ilosc, '=6/');
    assert.equal(api.collectRow(row).cena_jedn, '=100/4');
    quantity.value = '=6/2';
    api.refresh({ querySelectorAll() { return [quantity, price]; } });
    assert.equal(quantity.message, '');
    api.commit(quantity);
    assert.equal(quantity.value, '3');
    assert.equal(quantity.title, '=6/2');
});

test('arithmetic follows precedence and accepts Polish decimals, whitespace and parentheses', () => {
    const { api } = setup();
    for (const [formula, result] of [['=2+3*4', 14], ['=(2+3)*4', 20], ['=100/4-5', 20], ['=-2*-3', 6], ['=1 000,50 + 2.5', 1003], ['=1/3', 0.33], ['=1,005', 1.01], ['=0,1+0,2', 0.3], ['=0*50', 0], ['=-(3+2)', -5]]) {
        assert.equal(api.evaluate(formula), result, formula);
    }
});

test('invalid input, code, references, excessive input and division by zero are rejected', () => {
    const { api } = setup();
    for (const formula of ['=', '=2+', '=1/0', '=2/(3-3)', '=1,2,3', '=alert(1)', '=A1+2', '=2**3', '=1e3', '=(1+2', '=1)2', '=1;2', '=999999999999999999', '=' + '('.repeat(300)]) {
        assert.throws(() => api.evaluate(formula), undefined, formula);
        const field = input(formula);
        assert.equal(api.commit(field), false, formula);
        assert.equal(field.value, formula);
        assert.notEqual(field.message, '');
    }
});

test('blur and Enter replace formulas with numbers and trigger existing calculations', () => {
    const { listeners } = setup();
    const field = input('=20/8');
    listeners.blur({ target: field });
    assert.equal(field.value, '2,5');
    assert.deepEqual(field.events, ['input']);
    const enter = input('=2+3');
    let prevented = false;
    listeners.keydown({ target: enter, key: 'Enter', preventDefault() { prevented = true; } });
    assert.equal(enter.value, '5');
    assert.equal(prevented, true);
});

test('submission resolves formulas and blocks invalid restored drafts', () => {
    const { listeners } = setup();
    const good = input('=10*5');
    const bad = input('=10/0');
    let prevented = false, stopped = false;
    listeners.submit({ target: { id: 'offer-form', querySelectorAll() { return [good, bad]; } },
        preventDefault() { prevented = true; }, stopImmediatePropagation() { stopped = true; } });
    assert.equal(good.value, '50');
    assert.equal(prevented && stopped && bad.reported, true);
    bad.value = '10';
    listeners.input({ target: bad });
    assert.equal(bad.message, '');
});

for (const view of ['create', 'edit']) {
    test(`${view} retains formulas while typing and serializes numeric quantities and prices`, () => {
        const { context } = setup();
        const blade = fs.readFileSync(new URL(`../../resources/views/offers/${view}.blade.php`, import.meta.url), 'utf8');
        for (const name of ['parseValue', 'validateDecimal', 'allowDecimalInput']) {
            const fn = blade.match(new RegExp(`function ${name}\\([^]*?\\n}`));
            assert.ok(fn, name);
            vm.runInContext(fn[0], context);
        }
        const field = input('=12,5*2');
        context.validateDecimal(field);
        assert.equal(field.value, '=12,5*2');
        assert.equal(context.parseValue(field.value), 25);
        const collect = view === 'create' ? blade.match(/function collectRow\(tr\) {[^]*?\n}/)[0]
            : blade.match(/window\.collectRow = function\(tr\) {[^]*?\n};/)[0].replace('window.collectRow', 'globalThis.collectRow');
        vm.runInContext(collect, context);
        const row = context.collectRow({ querySelector(selector) {
            if (selector === '.ilosc-input' || selector === '.qty-input') return { value: '=2+3' };
            if (selector === '.cena-input' || selector === '.price-input') return { value: '=100/4' };
            return { value: selector === '.unit-select' ? 'szt' : 'Pozycja' };
        } });
        assert.equal(row.ilosc, 5);
        assert.equal(row.cena_jedn, 25);
        assert.equal(row.z_narzutem, 137.5);
        assert.equal(row.formulas.ilosc, '=2+3');
        assert.equal(row.formulas.cena_jedn, '=100/4');
        assert.ok(blade.includes('title="Wpisz kwotę lub formułę"'));
    });
}
