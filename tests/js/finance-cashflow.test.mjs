import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const code = readFileSync(new URL('../../public/js/finance-cashflow.js', import.meta.url), 'utf8');
function fixture(items, period = null) {
    const window = {}, elements = new Map(), charts = [];
    const element = id => {
        if (!elements.has(id)) elements.set(id, {id, dataset:{}, listeners:{}, classList:{toggle(){}}, addEventListener(event, callback){this.listeners[event]=callback;},setAttribute(){},querySelectorAll(){return [];}});
        return elements.get(id);
    };
    if (period) element('project-cashflow-chart').dataset = {financeStart:period.start||'',financeEnd:period.end||''};
    const buttons = Array.from({length:7}, (_, index) => {
        const button = element('series-'+index);
        button.dataset.cashflowSeries = String(index);
        button.querySelector = () => element('series-state-'+index);
        return button;
    });
    element('cashflow-legend').querySelectorAll = () => buttons;
    class Chart {constructor(canvas, config){this.config=config;charts.push(this);}destroy(){}}
    vm.runInNewContext(code,{window,Chart,document:{getElementById:element}});
    return {window,model:new window.FinanceChartRange(items,period),element,charts,items,buttons,
        click:index=>buttons[index].listeners.click(), main:()=>charts.at(-2).config,
    };
}
const invoice = (date, amount=100, status='issued') => ({date,amount,status,type:'invoice'});
const period = {start:'2026-11-23',end:'2026-12-02'};
const entries = () => [invoice('2026-11-20',100),invoice('2026-11-23',10),invoice('2026-11-24',20),invoice('2026-11-29',30),invoice('2026-11-30',40),invoice('2026-12-01',50,'planned'),{date:'2026-11-25',amount:15,type:'cost',status:'paid'},{date:'2026-12-02',amount:25,type:'cost',status:'planned'}];

test('default seven day resolution covers the exact full project with a partial last bucket', () => {
    const {model}=fixture([invoice('2026-12-27'),invoice('2027-03-10')],{start:'2026-11-23',end:'2027-03-16'});
    const {rows}=model.data(), groups=model.group(rows);
    assert.equal(rows[0][0],'2026-11-23');assert.equal(rows.at(-1)[0],'2027-03-16');
    assert.equal(rows.length,114);assert.equal(groups.length,17);
    assert.equal(groups[0][0],'2026-11-23');assert.equal(groups[0][2],'2026-11-29');
    assert.equal(groups.at(-1)[0],'2027-03-15');assert.equal(groups.at(-1)[2],'2027-03-16');
    assert.equal(groups.reduce((sum,[,row])=>sum+row.invoice,0),200);
});

test('custom resolutions preserve slider dates and all financial totals', () => {
    const f=fixture(entries(),period);f.window.createFinanceCashflow(f.items,300).render();
    const start=f.element('cashflow-start').value,end=f.element('cashflow-end').value,range=f.element('cashflow-range').textContent;
    for (const [resolution,expectedCount] of [[1,10],[3,4],[7,2],[14,1],[365,1]]) {
        const input=f.element('cashflow-resolution');input.value=String(resolution);input.listeners.input({currentTarget:input});
        const chart=f.charts.at(-2).config;
        assert.equal(chart.data.labels.length,expectedCount);
        assert.equal(chart.data.datasets[0].data.at(-1),200);
        assert.equal(chart.data.datasets[1].data.at(-1),15);
        assert.equal(chart.data.datasets[2].data.at(-1),50);
        assert.equal(chart.data.datasets[3].data.at(-1),25);
        assert.equal(chart.data.datasets[4].data.at(-1),185);
        assert.equal(chart.data.datasets[5].data.at(-1),210);
        assert.equal(chart.data.datasets[6].data.at(-1),300);
        assert.equal(f.element('cashflow-start').value,start);assert.equal(f.element('cashflow-end').value,end);
        assert.equal(f.element('cashflow-range').textContent,range);
    }
});

test('period mode sums each seven day bucket rather than adding daily cumulative values', () => {
    const f=fixture(entries(),period);f.window.createFinanceCashflow(f.items,300).render();
    let chart=f.charts.at(-2).config;
    assert.deepEqual(Array.from(chart.data.datasets[0].data),[160,200]);
    assert.equal(chart.data.datasets[0].stack,chart.data.datasets[2].stack);
    const toggle=f.element('cashflow-cumulative');toggle.listeners.click({currentTarget:toggle});chart=f.charts.at(-2).config;
    assert.deepEqual(Array.from(chart.data.datasets[0].data),[60,40]);
    assert.deepEqual(Array.from(chart.data.datasets[1].data),[15,0]);
    assert.deepEqual(Array.from(chart.data.datasets[2].data),[0,50]);
    assert.deepEqual(Array.from(chart.data.datasets[3].data),[0,25]);
});

test('sliders keep one day accuracy independently of the resolution and reset restores defaults', () => {
    const f=fixture(entries(),period);f.window.createFinanceCashflow(f.items,300).render();
    const initialStart=f.element('cashflow-start').value,initialEnd=f.element('cashflow-end').value;
    const resolution=f.element('cashflow-resolution');resolution.value='14';resolution.listeners.input({currentTarget:resolution});
    const end=f.element('cashflow-end');end.value=Number(initialStart)+3;end.listeners.input({currentTarget:end});
    let chart=f.charts.at(-2).config;
    assert.equal(chart.data.labels.length,1);assert.equal(chart.data.datasets[0].data.at(-1),130);
    const start=f.element('cashflow-start');start.value=Number(initialStart)+1;start.listeners.input({currentTarget:start});
    chart=f.charts.at(-2).config;assert.equal(chart.data.datasets[0].data.at(-1),130);
    f.element('cashflow-reset').listeners.click();
    assert.equal(f.element('cashflow-resolution').value,7);
    assert.equal(f.element('cashflow-start').value,initialStart);assert.equal(f.element('cashflow-end').value,initialEnd);
    assert.equal(f.charts.at(-2).config.data.labels.length,2);
});

test('overview navigation preserves selected day count instead of using bucket count', () => {
    const f=fixture(entries(),period);f.window.createFinanceCashflow(f.items,300).render();
    f.charts.at(-1).config.options.onClick(null,[{index:60}]);
    assert.equal(Number(f.element('cashflow-end').value)-Number(f.element('cashflow-start').value),9);
    assert.equal(f.charts.at(-2).config.data.labels.length,2);
});

test('invalid resolutions do not change the chart and are restored on leaving the input', () => {
    const f=fixture(entries(),period);f.window.createFinanceCashflow(f.items,300).render();
    const count=f.charts.length,input=f.element('cashflow-resolution');
    for(const invalid of ['',0,-1,'1.5','NaN','Infinity',Number.MAX_SAFE_INTEGER+1]){
        input.value=invalid;input.listeners.input({currentTarget:input});assert.equal(f.charts.length,count);
        input.listeners.change({currentTarget:input});assert.equal(input.value,7);
    }
});

test('daily data spans leap day and financial fallback dates and excludes transactions after project end', () => {
    const f=fixture([invoice('2024-02-20',10),invoice('2024-02-29',20),invoice('2024-03-05',90)],{start:'2024-02-28',end:'2024-03-01'});
    const {rows}=f.model.data();assert.equal(rows.length,3);assert.equal(rows[1][0],'2024-02-29');
    f.window.createFinanceCashflow(f.items,120).render();assert.equal(f.charts.at(-2).config.data.datasets[0].data.at(-1),30);
    for(const [bounds,first,last] of [[{},'2026-12-10','2027-02-20'],[{start:'2026-11-01'},'2026-11-01','2027-02-20'],[{end:'2027-03-16'},'2026-12-10','2027-03-16']]){
        const {model}=fixture([invoice('2026-12-10'),invoice('2027-02-20')],bounds);const data=model.data();
        assert.equal(data.rows[0][0],first);assert.equal(data.rows.at(-1)[0],last);
    }
});

test('backdated entries update the opening balance without shifting the project range or resolution', () => {
    const items=[invoice('2026-11-23')],{model}=fixture(items,period);model.setResolution(3);model.data();
    items.push(invoice('2025-12-10',200));const data=model.data();
    assert.equal(data.rows[0][0],period.start);assert.equal(data.rows.at(-1)[0],period.end);assert.equal(model.resolution,3);
    assert.equal(data.allRows.slice(0,data.offset).reduce((sum,[,row])=>sum+row.invoice,0),200);
});

test('empty financial data and pages without chart elements are safe and both modules share the renderer', () => {
    const f=fixture([]);f.window.createFinanceCashflow([],0).render();assert.equal(f.element('project-cashflow-content').hidden,true);
    const window={};vm.runInNewContext(code,{window,document:{getElementById:()=>null},Chart:class{constructor(){throw new Error('Missing canvas');}}});
    assert.doesNotThrow(()=>window.createFinanceCashflow([invoice('2026-11-16')],100).render());
    for(const path of ['resources/views/projects/show.blade.php','public/js/audit-finance.js']){
        assert.match(readFileSync(new URL('../../'+path,import.meta.url),'utf8'),/window.createFinanceCashflow\(projectFinanceItems, projectContractValue\)/);
    }
});

test('three clicks hide costs then exclude them from results and overview then restore them without changing records', () => {
    const f=fixture(entries(),period), original=JSON.stringify(f.items);
    f.element('finance-kpi-result').textContent='185,00 zł';
    f.window.createFinanceCashflow(f.items,300).render();
    assert.equal(f.main().data.datasets[4].data.at(-1),185);
    f.click(1);
    assert.equal(f.buttons[1].dataset.state,'hidden');
    assert.equal(f.main().data.datasets[1].hidden,true);
    assert.equal(f.main().data.datasets[1].data.at(-1),15);
    assert.equal(f.main().data.datasets[4].data.at(-1),185);
    assert.equal(f.main().data.datasets[5].data.at(-1),210);
    assert.equal(f.element('cashflow-simulation').hidden,true);
    f.click(1);
    assert.equal(f.buttons[1].dataset.state,'excluded');
    assert.ok(f.main().data.datasets[1].data.every(value=>value===null));
    assert.equal(f.main().data.datasets[4].data.at(-1),200);
    assert.equal(f.main().data.datasets[5].data.at(-1),225);
    assert.equal(f.charts.at(-1).config.data.datasets[0].data.at(-1),225);
    assert.equal(f.element('cashflow-simulation').hidden,false);
    assert.match(f.element('cashflow-simulation').textContent,/Symulacja.*Koszty/);
    assert.match(f.main().data.datasets[4].label,/symulacja/);
    f.click(1);
    assert.equal(f.buttons[1].dataset.state,'visible');
    assert.equal(f.main().data.datasets[1].hidden,false);
    assert.equal(f.main().data.datasets[4].data.at(-1),185);
    assert.equal(f.main().data.datasets[5].data.at(-1),210);
    assert.equal(f.element('cashflow-simulation').hidden,true);
    assert.equal(f.element('finance-kpi-result').textContent,'185,00 zł');
    assert.equal(JSON.stringify(f.items),original);
});

test('every financial input can be excluded independently and planned entries affect only the forecast', () => {
    for (const [index,result,forecast] of [[0,-15,10],[1,200,225],[2,185,160],[3,185,235]]) {
        const f=fixture(entries(),period);f.window.createFinanceCashflow(f.items,300).render();
        f.click(index);f.click(index);
        assert.equal(f.main().data.datasets[4].data.at(-1),result);
        assert.equal(f.main().data.datasets[5].data.at(-1),forecast);
    }
});

test('simulation survives date resolution mode and data changes while reset restores all defaults', () => {
    const f=fixture(entries(),period), chart=f.window.createFinanceCashflow(f.items,300);chart.render();
    const initialStart=f.element('cashflow-start').value;
    f.click(1);f.click(1);f.click(3);f.click(3);
    assert.equal(f.main().data.datasets[5].data.at(-1),250);
    const resolution=f.element('cashflow-resolution');resolution.value='3';resolution.listeners.input({currentTarget:resolution});
    assert.equal(f.buttons[1].dataset.state,'excluded');
    const toggle=f.element('cashflow-cumulative');toggle.listeners.click({currentTarget:toggle});
    assert.equal(f.main().data.datasets[5].data.at(-1),0);
    f.items.push(invoice('2026-12-02',10));chart.render();
    assert.equal(f.main().data.datasets[5].data.at(-1),10);
    const start=f.element('cashflow-start');start.value=Number(initialStart)+1;start.listeners.input({currentTarget:start});
    assert.equal(f.buttons[1].dataset.state,'excluded');
    f.element('cashflow-reset').listeners.click();
    assert.equal(f.element('cashflow-resolution').value,7);
    assert.equal(f.element('cashflow-start').value,initialStart);
    assert.equal(f.element('cashflow-cumulative').textContent,'Narastająco');
    assert.equal(f.element('cashflow-simulation').hidden,true);
    assert.ok(f.main().data.datasets.every(dataset=>dataset.hidden===false));
    assert.equal(f.main().data.datasets[4].data.at(-1),195);
    assert.equal(f.main().data.datasets[5].data.at(-1),220);
});

test('derived and reference lines cycle independently without contributing to other results', () => {
    const f=fixture(entries(),period);f.window.createFinanceCashflow(f.items,300).render();
    for(const index of [4,5,6]) {
        f.click(index);assert.equal(f.main().data.datasets[index].hidden,true);
        f.click(index);assert.ok(f.main().data.datasets[index].data.every(value=>value===null));
        if(index!==5) assert.equal(f.main().data.datasets[5].data.at(-1),210);
        f.click(index);assert.equal(f.main().data.datasets[index].hidden,false);
    }
    assert.equal(f.element('cashflow-simulation').hidden,true);
});
