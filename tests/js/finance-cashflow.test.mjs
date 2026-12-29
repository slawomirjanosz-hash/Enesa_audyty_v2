import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const code = readFileSync(new URL('../../public/js/finance-cashflow.js', import.meta.url), 'utf8');
function fixture(items, period = null) {
    const window = {};
    const elements = new Map();
    const element = id => {
        if (!elements.has(id)) {
            const value = {id, listeners: {}, addEventListener(event, callback) {this.listeners[event] = callback;}, setAttribute() {}};
            value.classList = {toggle(name, active) {value.active = active;}};
            elements.set(id, value);
        }
        return elements.get(id);
    };
    const buttons = ['project', 'day', 'week', 'month', 'year'].map(mode => Object.assign(element(mode), {dataset: {mode}}));
    if (period) element('project-cashflow-chart').dataset = {financeStart: period.start || '', financeEnd: period.end || ''};
    const charts = [];
    class Chart {
        constructor(canvas, config) {this.config = config; charts.push(this);}
        destroy() {}
    }
    vm.runInNewContext(code, {window, Chart, document: {getElementById: element, querySelectorAll: () => buttons}});
    return {window, model: new window.FinanceChartRange(items, period), element, charts, buttons, items};
}
const invoice = (date, amount = 100, status = 'issued') => ({date, amount, status, type: 'invoice'});

test('default range uses exact project boundaries across years including days without transactions', () => {
    const {model} = fixture([invoice('2026-12-27'), invoice('2027-03-10')], {start:'2026-11-23', end:'2027-03-16'});
    const {rows} = model.data();
    assert.equal(model.mode, 'project');
    assert.equal(rows[0][0], '2026-11-23');
    assert.equal(rows.at(-1)[0], '2027-03-16');
    assert.equal(rows.length, 114);
});

test('project reset restores full duration after calendar navigation and manual slider changes', () => {
    const f = fixture([invoice('2027-02-10')], {start:'2026-11-23', end:'2027-03-16'});
    const controller = f.window.createFinanceCashflow(f.items, 200);
    controller.render();
    assert.equal(f.charts.at(-2).config.data.labels.length, 114);
    assert.equal(f.element('cashflow-prev').hidden, true);
    const month = f.buttons.find(button => button.dataset.mode === 'month');
    month.listeners.click();
    assert.equal(f.charts.at(-2).config.data.labels.length, 28);
    assert.equal(f.element('cashflow-prev').hidden, false);
    f.element('cashflow-reset').listeners.click();
    assert.equal(f.charts.at(-2).config.data.labels.length, 114);
    assert.equal(f.element('project').active, true);
    const end = f.element('cashflow-end');
    end.value = Number(f.element('cashflow-start').value) + 10;
    end.listeners.input({currentTarget:end});
    assert.equal(f.charts.at(-2).config.data.labels.length, 11);
    f.element('cashflow-reset').listeners.click();
    assert.equal(f.charts.at(-2).config.data.labels.length, 114);
});

test('missing project dates fall back to financial dates and reversed partial ranges stay valid', () => {
    for (const [period, first, last] of [
        [{}, '2026-12-10', '2027-02-20'],
        [{start:'2026-11-01'}, '2026-11-01', '2027-02-20'],
        [{end:'2027-03-16'}, '2026-12-10', '2027-03-16'],
        [{end:'2026-10-01'}, '2026-10-01', '2026-10-01'],
    ]) {
        const {model} = fixture([invoice('2026-12-10'), invoice('2027-02-20')], period);
        const {rows} = model.data();
        assert.equal(rows[0][0], first);
        assert.equal(rows.at(-1)[0], last);
    }
});

test('project range excludes transactions after its end while preserving its opening cumulative balance', () => {
    const f = fixture([invoice('2026-10-01', 10), invoice('2026-11-25', 20), invoice('2027-04-01', 90)], {start:'2026-11-23', end:'2027-03-16'});
    f.window.createFinanceCashflow(f.items, 120).render();
    const invoiceData = f.charts.at(-2).config.data.datasets[0].data;
    assert.equal(invoiceData[0], 10);
    assert.equal(invoiceData.at(-1), 30);
});

test('one November transaction shows all days in month and all twelve months in year', () => {
    const {model} = fixture([invoice('2026-11-16')]);
    assert.equal(model.data().rows.length, 30);
    assert.equal(model.data().rows[0][0], '2026-11-01');
    model.setMode('year');
    const rows = model.data().rows;
    assert.equal(rows.length, 12);
    assert.equal(rows[0][0], '2026-01');
    assert.equal(rows[10][1].invoice, 100);
    assert.equal(rows[11][1].invoice, 0);
});

test('calendar navigation handles leap years, year boundaries, weeks and empty periods', () => {
    const {model} = fixture([invoice('2024-02-29')]);
    assert.equal(model.data().rows.length, 29);
    model.move(-1);
    assert.equal(model.data().rows.length, 31);
    model.move(-1);
    assert.equal(model.data().rows[0][0], '2023-12-01');
    model.reset();
    model.setMode('week');
    assert.equal(model.data().rows.length, 7);
    assert.equal(model.data().rows[0][0], '2024-02-26');
    model.setMode('day');
    assert.equal(model.data().rows.length, 1);
});

test('range handles narrow, expand and clamp crossings and reset restores month', () => {
    const {model} = fixture([invoice('2026-11-16')]);
    let data = model.data();
    model.select('end', data.offset + 9, data.allRows.length);
    assert.equal(model.data().rows.length, 10);
    model.select('start', data.offset + 15, data.allRows.length);
    assert.equal(model.data().rows.length, 1);
    model.select('end', data.offset + 20, data.allRows.length);
    assert.equal(model.data().rows.length, 6);
    model.reset();
    assert.equal(model.data().rows.length, 30);
});

test('render and controls preserve cumulative balances from earlier hidden months and separate planned values', () => {
    const f = fixture([invoice('2026-10-10', 100), invoice('2026-11-16', 50), invoice('2026-11-20', 20, 'planned'), {date:'2026-11-18',amount:30,type:'cost',status:'paid'}]);
    const controller = f.window.createFinanceCashflow(f.items, 200);
    controller.render();
    let chart = f.charts.at(-2).config;
    assert.equal(chart.data.labels.length, 30);
    assert.equal(chart.data.datasets[0].data[0], 100);
    assert.equal(chart.data.datasets[0].data.at(-1), 150);
    assert.equal(chart.data.datasets[5].data.at(-1), 140);
    assert.equal(chart.data.datasets[0].stack, chart.data.datasets[2].stack);
    const toggle = f.element('cashflow-cumulative');
    toggle.listeners.click({currentTarget:toggle});
    chart = f.charts.at(-2).config;
    assert.equal(chart.data.datasets[0].data[0], 0);
    assert.equal(chart.data.datasets[0].data[15], 50);
    const year = f.buttons.find(button => button.dataset.mode === 'year');
    year.listeners.click();
    chart = f.charts.at(-2).config;
    assert.equal(chart.data.labels.length, 12);
    assert.equal(chart.data.datasets[0].data[9], 100);
    assert.equal(chart.data.datasets[0].data[10], 50);
    const end = f.element('cashflow-end');
    end.value = 5;
    end.listeners.input({currentTarget:end});
    assert.equal(f.charts.at(-2).config.data.labels.length, 6);
    assert.equal(f.element('cashflow-start').max, 11);
});

test('empty financial data hides chart and both modules load the same controller', () => {
    const f = fixture([]);
    f.window.createFinanceCashflow([], 0).render();
    assert.equal(f.element('project-cashflow-content').hidden, true);
    for (const path of ['resources/views/projects/show.blade.php', 'public/js/audit-finance.js']) {
        assert.match(readFileSync(new URL('../../' + path, import.meta.url), 'utf8'), /window.createFinanceCashflow\(projectFinanceItems, projectContractValue\)/);
    }
});

test('adding a backdated entry keeps the selected calendar period and updates its opening balance', () => {
    const items = [invoice('2026-11-16')];
    const {model} = fixture(items);
    model.data();
    items.push(invoice('2025-12-10', 200));
    const data = model.data();
    assert.equal(data.rows[0][0], '2026-11-01');
    assert.equal(data.rows.length, 30);
    assert.equal(data.allRows.slice(0, data.offset).reduce((sum, [, row]) => sum + row.invoice, 0), 200);
});

test('background updates safely skip rendering when the chart elements are absent', () => {
    const window = {};
    const document = {getElementById: () => null, querySelectorAll: () => []};
    vm.runInNewContext(code, {window, document, Chart: class {constructor() {throw new Error('Chart must not be created without its canvas');}}});
    assert.doesNotThrow(() => window.createFinanceCashflow([invoice('2026-11-16')], 100).render());
});
