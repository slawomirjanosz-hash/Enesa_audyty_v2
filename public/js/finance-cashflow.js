(() => {
    const iso = date => date.toISOString().slice(0, 10);
    const dateOf = value => new Date(value + 'T12:00:00Z');
    const emptyRow = () => ({invoice: 0, cost: 0, plannedInvoice: 0, plannedCost: 0});

    class FinanceChartRange {
        constructor(items, period = null) {
            this.items = items;
            this.period = period;
            this.selection = null;
            this.resolution = 7;
        }
        bounds() {
            const dates = this.items.map(item => item.date).sort();
            let start = this.period?.start || dates[0] || this.period?.end || iso(new Date());
            let end = this.period?.end || dates.at(-1) || start;
            if (end < start) {
                if (this.period?.start) end = start;
                else start = end;
            }
            return [start, end];
        }
        reset() {
            this.selection = null;
            this.resolution = 7;
        }
        setResolution(value) {
            const days = Number(value);
            if (!Number.isSafeInteger(days) || days < 1) return false;
            this.resolution = days;
            return true;
        }
        select(edge, index, length) {
            const value = Math.max(0, Math.min(Number(index), length - 1));
            if (edge === 'start') this.selection = [value, Math.max(value, this.selection[1])];
            else this.selection = [Math.min(value, this.selection[0]), value];
        }
        data() {
            const [start, end] = this.bounds();
            const dates = this.items.map(item => item.date).concat(start, end).sort();
            const first = dates[0].slice(0, 4) + '-01-01';
            const last = dates.at(-1).slice(0, 4) + '-12-31';
            if (this.domainStart && this.domainStart !== first) this.selection = null;
            this.domainStart = first;
            const grouped = new Map();
            for (const cursor = dateOf(first); iso(cursor) <= last; cursor.setUTCDate(cursor.getUTCDate() + 1)) grouped.set(iso(cursor), emptyRow());
            this.items.forEach(item => {
                const row = grouped.get(item.date);
                if (!row || !['invoice', 'cost'].includes(item.type)) return;
                const field = item.status === 'planned' ? (item.type === 'invoice' ? 'plannedInvoice' : 'plannedCost') : item.type;
                row[field] += Number(item.amount);
            });
            const allRows = [...grouped];
            if (!this.selection) this.selection = [allRows.findIndex(([value]) => value === start), allRows.findIndex(([value]) => value === end)];
            const offset = Math.max(0, Math.min(this.selection[0], allRows.length - 1));
            const endIndex = Math.max(offset, Math.min(this.selection[1], allRows.length - 1));
            this.selection = [offset, endIndex];
            return {allRows, offset, rows: allRows.slice(offset, endIndex + 1)};
        }
        group(rows) {
            const buckets = [];
            for (let index = 0; index < rows.length; index += this.resolution) {
                const days = rows.slice(index, index + this.resolution);
                const total = emptyRow();
                days.forEach(([, row]) => Object.keys(total).forEach(field => {total[field] += row[field];}));
                buckets.push([days[0][0], total, days.at(-1)[0]]);
            }
            return buckets;
        }
        label(key) {
            return dateOf(key).toLocaleDateString('pl-PL', {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'});
        }
        bucketLabel([start, , end]) {
            return start === end ? this.label(start) : this.label(start) + ' – ' + this.label(end);
        }
    }
    window.FinanceChartRange = FinanceChartRange;
})();

window.createFinanceCashflow = function(projectFinanceItems, projectContractValue) {
const canvas = document.getElementById('project-cashflow-chart');
const period = canvas?.dataset?.financeStart !== undefined
    ? {start: canvas.dataset.financeStart, end: canvas.dataset.financeEnd} : null;
const model = new window.FinanceChartRange(projectFinanceItems, period);
const cashflowState = {cumulative:true, series:Array(7).fill(0)};
const seriesLabels = ['Faktury', 'Koszty', 'Planowane faktury', 'Planowane koszty', 'Zysk / strata', 'Prognozowany wynik', 'Wartość kontraktu'];
const legend = document.getElementById('cashflow-legend');
const legendButtons = [...(legend?.querySelectorAll('[data-cashflow-series]') || [])];
const included = (index, value) => cashflowState.series[index] === 2 ? 0 : value;
function syncLegend() {
    legendButtons.forEach(button => {
        const index = Number(button.dataset.cashflowSeries), state = cashflowState.series[index];
        const status = state === 0 ? 'Widoczny' : state === 1 ? 'Ukryty' : (index < 4 ? 'Pominięty w obliczeniach' : 'Wyłączony');
        const next = state === 0 ? 'Ukryj na wykresie' : state === 1 ? (index < 4 ? 'Pomiń w obliczeniach symulacji' : 'Wyłącz serię') : 'Przywróć';
        button.dataset.state = ['visible', 'hidden', 'excluded'][state];
        button.setAttribute('aria-pressed', state === 0 ? 'true' : 'false');
        button.setAttribute('aria-label', `${seriesLabels[index]}: ${status}. ${next}.`);
        button.title = next;
        const badge = button.querySelector('[data-cashflow-series-state]');
        if (badge) {badge.hidden = state === 0; badge.textContent = status;}
    });
    const excluded = seriesLabels.filter((_, index) => cashflowState.series[index] === 2);
    const notice = document.getElementById('cashflow-simulation');
    if (notice) {
        notice.hidden = excluded.length === 0;
        notice.textContent = excluded.length ? 'Symulacja — pominięto: ' + excluded.join(', ') + '. Rzeczywiste podsumowania i rejestr finansowy pozostają bez zmian.' : '';
    }
    canvas?.setAttribute('aria-label', excluded.length ? 'Wykres finansowy — symulacja. Pominięto: ' + excluded.join(', ') : 'Wykres finansowy');
}
legendButtons.forEach(button => button.addEventListener('click', () => {
    const index = Number(button.dataset.cashflowSeries);
    cashflowState.series[index] = (cashflowState.series[index] + 1) % 3;
    renderProjectCashflow();
}));
let projectCashflowChart=null,projectCashflowOverview=null;
function renderProjectCashflow() {
    if (typeof Chart === 'undefined') return;
    const emptyState = document.getElementById('project-cashflow-empty');
    const chartContent = document.getElementById('project-cashflow-content');
    if (!projectFinanceItems.length) {
        projectCashflowChart?.destroy(); projectCashflowChart = null;
        projectCashflowOverview?.destroy(); projectCashflowOverview = null;
        if (emptyState) emptyState.hidden = false;
        if (chartContent) chartContent.hidden = true;
        return;
    }
    if (emptyState) emptyState.hidden = true;
    if (chartContent) chartContent.hidden = false;
    const {allRows, rows:dailyRows, offset} = model.data();
    const rows = model.group(dailyRows);
    let invoiceTotal = 0, costTotal = 0, plannedInvoiceTotal = 0, plannedCostTotal = 0;
    if (cashflowState.cumulative) {
        allRows.slice(0, offset).forEach(([, row]) => {invoiceTotal += row.invoice; costTotal += row.cost; plannedInvoiceTotal += row.plannedInvoice; plannedCostTotal += row.plannedCost;});
    }
    const invoice = [], cost = [], plannedInvoice = [], plannedCost = [], result = [], forecast = [], contract = [];
    rows.forEach(([, row]) => {
        if (cashflowState.cumulative) {invoiceTotal += row.invoice; costTotal += row.cost; plannedInvoiceTotal += row.plannedInvoice; plannedCostTotal += row.plannedCost;} else {invoiceTotal = row.invoice; costTotal = row.cost; plannedInvoiceTotal = row.plannedInvoice; plannedCostTotal = row.plannedCost;}
        invoice.push(invoiceTotal); cost.push(costTotal); plannedInvoice.push(plannedInvoiceTotal); plannedCost.push(plannedCostTotal);
        result.push(included(0, invoiceTotal) - included(1, costTotal));
        forecast.push(included(0, invoiceTotal) + included(2, plannedInvoiceTotal) - included(1, costTotal) - included(3, plannedCostTotal));
        contract.push(projectContractValue);
    });
    const context = document.getElementById('project-cashflow-chart');
    const range = document.getElementById('cashflow-range');
    if (!context || !range) return;
    projectCashflowChart?.destroy();
    projectCashflowChart = new Chart(context, {
        data: {labels: rows.map(row => model.bucketLabel(row)), datasets: [
            {type:'bar', label:'Faktury', stack:'income', data:invoice, backgroundColor:'rgba(22,163,74,.72)', borderColor:'#15803d', borderWidth:1,maxBarThickness:36},
            {type:'bar', label:'Koszty', stack:'costs', data:cost, backgroundColor:'rgba(220,38,38,.66)', borderColor:'#b91c1c', borderWidth:1,maxBarThickness:36},
            {type:'bar', label:'Planowane faktury', stack:'income', data:plannedInvoice, backgroundColor:'rgba(124,58,237,.35)', borderColor:'#7c3aed', borderWidth:1,maxBarThickness:36},
            {type:'bar', label:'Planowane koszty', stack:'costs', data:plannedCost, backgroundColor:'rgba(245,158,11,.35)', borderColor:'#d97706', borderWidth:1,maxBarThickness:36},
            {type:'line', label:'Zysk / strata', stack:'result', data:result, borderColor:'#2563eb', backgroundColor:'#2563eb', borderWidth:3, pointRadius:4, tension:.25},
            {type:'line', label:'Prognozowany wynik', stack:'forecast', data:forecast, borderColor:'#7c3aed', backgroundColor:'#7c3aed', borderDash:[7,5], borderWidth:2, pointRadius:2, tension:.25},
            {type:'line', label:'Wartość kontraktu', stack:'contract', data:contract, borderColor:'#64748b', borderDash:[3,5], borderWidth:1, pointRadius:0},
        ].map((dataset, index) => ({...dataset, hidden:cashflowState.series[index] !== 0,
            data:cashflowState.series[index] === 2 ? dataset.data.map(() => null) : dataset.data,
            label:dataset.label + (cashflowState.series.some(state => state === 2) && [4,5].includes(index) ? ' (symulacja)' : ''),
        }))},
        options: {responsive:true, maintainAspectRatio:false, interaction:{mode:'index',intersect:false}, plugins:{legend:{display:false},tooltip:{callbacks:{label:context => context.dataset.label + ': ' + Number(context.raw).toLocaleString('pl-PL',{minimumFractionDigits:2,maximumFractionDigits:2}) + ' zł'}}}, scales:{y:{stacked:true,beginAtZero:true,ticks:{callback:value => Number(value).toLocaleString('pl-PL') + ' zł'}},x:{stacked:true,ticks:{maxTicksLimit:12},grid:{display:false}}}},
    });
    syncLegend();
    renderCashflowOverview(allRows, dailyRows.length);
    syncControls(allRows, offset, dailyRows.length);
    range.textContent = dailyRows.length ? model.label(dailyRows[0][0]) + ' – ' + model.label(dailyRows.at(-1)[0]) : 'Brak danych';
}
function renderCashflowOverview(allRows, pageSize) {
    const canvas = document.getElementById('project-cashflow-overview');
    if (!canvas) return;
    let balance = 0;
    const values = allRows.map(([, row]) => balance += included(0, row.invoice) + included(2, row.plannedInvoice) - included(1, row.cost) - included(3, row.plannedCost));
    projectCashflowOverview?.destroy();
    projectCashflowOverview = new Chart(canvas, {
        type:'line',
        data:{labels:allRows.map(([key])=>model.label(key)),datasets:[{data:values,borderColor:'#64748b',backgroundColor:'rgba(100,116,139,.12)',fill:true,pointRadius:0,borderWidth:1.5,tension:.2}]},
        options:{responsive:true,maintainAspectRatio:false,onClick:(_,points)=>{if(points[0]){const start=Math.max(0,Math.min(points[0].index-Math.floor(pageSize/2),allRows.length-pageSize));model.selection=[start,start+pageSize-1];renderProjectCashflow();}},plugins:{legend:{display:false},tooltip:{enabled:false}},scales:{x:{display:false},y:{display:false}}}
    });
}
function initProjectCashflow() { if (!projectCashflowChart) renderProjectCashflow(); }

function syncControls(allRows, offset, size) {
    const cumulative = document.getElementById('cashflow-cumulative');
    if (cumulative) {cumulative.classList.toggle('active', cashflowState.cumulative); cumulative.textContent = cashflowState.cumulative ? 'Narastająco' : 'W okresie';}
    const resolution = document.getElementById('cashflow-resolution');
    if (resolution) resolution.value = model.resolution;
    ['start','end'].forEach((edge, index) => {
        const input = document.getElementById('cashflow-' + edge);
        if (!input) return;
        input.max = allRows.length - 1;
        input.value = index ? offset + size - 1 : offset;
        const label = model.label(allRows[Number(input.value)][0]);
        input.setAttribute('aria-valuetext', label);
        document.getElementById('cashflow-' + edge + '-value').textContent = label;
    });
}
const resolutionInput = document.getElementById('cashflow-resolution');
resolutionInput?.addEventListener('input', event => {
    if (model.setResolution(event.currentTarget.value)) renderProjectCashflow();
});
resolutionInput?.addEventListener('change', event => {
    if (!model.setResolution(event.currentTarget.value)) event.currentTarget.value = model.resolution;
});
document.getElementById('cashflow-reset')?.addEventListener('click', () => {model.reset();cashflowState.series.fill(0);cashflowState.cumulative=true;renderProjectCashflow();});
document.getElementById('cashflow-cumulative')?.addEventListener('click', event => {cashflowState.cumulative = !cashflowState.cumulative;event.currentTarget.classList.toggle('active',cashflowState.cumulative);event.currentTarget.textContent = cashflowState.cumulative ? 'Narastająco' : 'W okresie';renderProjectCashflow();});
['start','end'].forEach(edge => document.getElementById('cashflow-' + edge)?.addEventListener('input', event => {
    model.select(edge, event.currentTarget.value, model.data().allRows.length);
    renderProjectCashflow();
}));
return {render:renderProjectCashflow, init:initProjectCashflow};
};
