(() => {
    const iso = date => date.toISOString().slice(0, 10);
    const dateOf = value => new Date(value + 'T12:00:00Z');
    const emptyRow = () => ({invoice: 0, cost: 0, plannedInvoice: 0, plannedCost: 0});

    class FinanceChartRange {
        constructor(items, period = null) {
            this.items = items;
            this.period = period;
            this.mode = period ? 'project' : 'month';
            this.anchor = this.latest();
            this.selection = null;
        }
        latest() {
            return this.items.map(item => item.date).sort().at(-1) || iso(new Date());
        }
        bounds() {
            if (this.mode === 'project') {
                const dates = this.items.map(item => item.date).sort();
                let start = this.period?.start || dates[0] || this.period?.end || iso(new Date());
                let end = this.period?.end || dates.at(-1) || start;
                if (end < start) {
                    if (this.period?.start) end = start;
                    else start = end;
                }
                return [start, end];
            }
            const start = dateOf(this.anchor), end = dateOf(this.anchor);
            if (this.mode === 'year') {
                start.setUTCMonth(0, 1);
                end.setUTCMonth(11, 31);
            } else if (this.mode === 'month') {
                start.setUTCDate(1);
                end.setUTCMonth(end.getUTCMonth() + 1, 0);
            } else if (this.mode === 'week') {
                start.setUTCDate(start.getUTCDate() - (start.getUTCDay() + 6) % 7);
                end.setTime(start.getTime());
                end.setUTCDate(end.getUTCDate() + 6);
            }
            return [iso(start), iso(end)];
        }
        setMode(mode) {
            if (!['project', 'day', 'week', 'month', 'year'].includes(mode)) return;
            this.mode = mode;
            this.selection = null;
        }
        move(direction) {
            if (this.mode === 'project') return;
            const date = dateOf(this.bounds()[0]);
            if (this.mode === 'year') date.setUTCFullYear(date.getUTCFullYear() + direction);
            else if (this.mode === 'month') date.setUTCMonth(date.getUTCMonth() + direction);
            else date.setUTCDate(date.getUTCDate() + direction * (this.mode === 'week' ? 7 : 1));
            this.anchor = iso(date);
            this.selection = null;
        }
        reset() {
            this.anchor = this.latest();
            if (this.period) this.mode = 'project';
            this.selection = null;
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
            const monthly = this.mode === 'year';
            const key = value => monthly ? value.slice(0, 7) : value;
            const grouped = new Map();
            for (const cursor = dateOf(first); iso(cursor) <= last;) {
                grouped.set(key(iso(cursor)), emptyRow());
                if (monthly) cursor.setUTCMonth(cursor.getUTCMonth() + 1);
                else cursor.setUTCDate(cursor.getUTCDate() + 1);
            }
            this.items.forEach(item => {
                const row = grouped.get(key(item.date));
                if (!row || !['invoice', 'cost'].includes(item.type)) return;
                const field = item.status === 'planned' ? (item.type === 'invoice' ? 'plannedInvoice' : 'plannedCost') : item.type;
                row[field] += Number(item.amount);
            });
            const allRows = [...grouped];
            if (!this.selection) this.selection = [allRows.findIndex(([value]) => value === key(start)), allRows.findIndex(([value]) => value === key(end))];
            const offset = Math.max(0, Math.min(this.selection[0], allRows.length - 1));
            const endIndex = Math.max(offset, Math.min(this.selection[1], allRows.length - 1));
            this.selection = [offset, endIndex];
            return {allRows, offset, rows: allRows.slice(offset, endIndex + 1)};
        }
        label(key) {
            return dateOf(key.length === 7 ? key + '-01' : key).toLocaleDateString('pl-PL', this.mode === 'year' ? {month: 'short', year: 'numeric', timeZone: 'UTC'} : {day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC'});
        }
    }
    window.FinanceChartRange = FinanceChartRange;
})();

window.createFinanceCashflow = function(projectFinanceItems, projectContractValue) {
const canvas = document.getElementById('project-cashflow-chart');
const period = canvas?.dataset?.financeStart !== undefined
    ? {start: canvas.dataset.financeStart, end: canvas.dataset.financeEnd} : null;
const model = new window.FinanceChartRange(projectFinanceItems, period);
const cashflowState = {cumulative:true};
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
    const {allRows, rows, offset} = model.data();
    let invoiceTotal = 0, costTotal = 0, plannedInvoiceTotal = 0, plannedCostTotal = 0;
    if (cashflowState.cumulative) {
        allRows.slice(0, offset).forEach(([, row]) => {invoiceTotal += row.invoice; costTotal += row.cost; plannedInvoiceTotal += row.plannedInvoice; plannedCostTotal += row.plannedCost;});
    }
    const invoice = [], cost = [], plannedInvoice = [], plannedCost = [], result = [], forecast = [], contract = [];
    rows.forEach(([, row]) => {
        if (cashflowState.cumulative) {invoiceTotal += row.invoice; costTotal += row.cost; plannedInvoiceTotal += row.plannedInvoice; plannedCostTotal += row.plannedCost;} else {invoiceTotal = row.invoice; costTotal = row.cost; plannedInvoiceTotal = row.plannedInvoice; plannedCostTotal = row.plannedCost;}
        invoice.push(invoiceTotal); cost.push(costTotal); plannedInvoice.push(plannedInvoiceTotal); plannedCost.push(plannedCostTotal); result.push(invoiceTotal - costTotal); forecast.push(invoiceTotal + plannedInvoiceTotal - costTotal - plannedCostTotal); contract.push(projectContractValue);
    });
    const context = document.getElementById('project-cashflow-chart');
    const range = document.getElementById('cashflow-range');
    if (!context || !range) return;
    projectCashflowChart?.destroy();
    projectCashflowChart = new Chart(context, {
        data: {labels: rows.map(([key]) => model.label(key)), datasets: [
            {type:'bar', label:'Faktury', stack:'income', data:invoice, backgroundColor:'rgba(22,163,74,.72)', borderColor:'#15803d', borderWidth:1,maxBarThickness:36},
            {type:'bar', label:'Koszty', stack:'costs', data:cost, backgroundColor:'rgba(220,38,38,.66)', borderColor:'#b91c1c', borderWidth:1,maxBarThickness:36},
            {type:'bar', label:'Planowane faktury', stack:'income', data:plannedInvoice, backgroundColor:'rgba(124,58,237,.35)', borderColor:'#7c3aed', borderWidth:1,maxBarThickness:36},
            {type:'bar', label:'Planowane koszty', stack:'costs', data:plannedCost, backgroundColor:'rgba(245,158,11,.35)', borderColor:'#d97706', borderWidth:1,maxBarThickness:36},
            {type:'line', label:'Zysk / strata', stack:'result', data:result, borderColor:'#2563eb', backgroundColor:'#2563eb', borderWidth:3, pointRadius:4, tension:.25},
            {type:'line', label:'Prognozowany wynik', stack:'forecast', data:forecast, borderColor:'#7c3aed', backgroundColor:'#7c3aed', borderDash:[7,5], borderWidth:2, pointRadius:2, tension:.25},
            {type:'line', label:'Wartość kontraktu', stack:'contract', data:contract, borderColor:'#64748b', borderDash:[3,5], borderWidth:1, pointRadius:0},
        ]},
        options: {responsive:true, maintainAspectRatio:false, interaction:{mode:'index',intersect:false}, plugins:{tooltip:{callbacks:{label:context => context.dataset.label + ': ' + Number(context.raw).toLocaleString('pl-PL',{minimumFractionDigits:2,maximumFractionDigits:2}) + ' zł'}}}, scales:{y:{stacked:true,beginAtZero:true,ticks:{callback:value => Number(value).toLocaleString('pl-PL') + ' zł'}},x:{stacked:true,grid:{display:false}}}},
    });
    renderCashflowOverview(allRows, rows.length);
    syncControls(allRows, offset, rows.length);
    range.textContent = rows.length ? model.label(rows[0][0]) + ' – ' + model.label(rows.at(-1)[0]) : 'Brak danych';
}
function renderCashflowOverview(allRows, pageSize) {
    const canvas = document.getElementById('project-cashflow-overview');
    if (!canvas) return;
    let balance = 0;
    const values = allRows.map(([, row]) => balance += row.invoice + row.plannedInvoice - row.cost - row.plannedCost);
    projectCashflowOverview?.destroy();
    projectCashflowOverview = new Chart(canvas, {
        type:'line',
        data:{labels:allRows.map(([key])=>model.label(key)),datasets:[{data:values,borderColor:'#64748b',backgroundColor:'rgba(100,116,139,.12)',fill:true,pointRadius:0,borderWidth:1.5,tension:.2}]},
        options:{responsive:true,maintainAspectRatio:false,onClick:(_,points)=>{if(points[0]){const start=Math.max(0,Math.min(points[0].index-Math.floor(pageSize/2),allRows.length-pageSize));model.selection=[start,start+pageSize-1];renderProjectCashflow();}},plugins:{legend:{display:false},tooltip:{enabled:false}},scales:{x:{display:false},y:{display:false}}}
    });
}
function initProjectCashflow() { if (!projectCashflowChart) renderProjectCashflow(); }

function syncControls(allRows, offset, size) {
    document.querySelectorAll('.cashflow-mode').forEach(button => button.classList.toggle('active', button.dataset.mode === model.mode));
    ['cashflow-prev', 'cashflow-next'].forEach(id => {
        const button = document.getElementById(id);
        if (button) button.hidden = model.mode === 'project';
    });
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
document.querySelectorAll('.cashflow-mode').forEach(button => button.addEventListener('click', () => {
    model.setMode(button.dataset.mode);
    document.querySelectorAll('.cashflow-mode').forEach(item => item.classList.toggle('active', item === button));
    renderProjectCashflow();
}));
document.getElementById('cashflow-prev')?.addEventListener('click', () => {model.move(-1);renderProjectCashflow();});
document.getElementById('cashflow-next')?.addEventListener('click', () => {model.move(1);renderProjectCashflow();});
document.getElementById('cashflow-reset')?.addEventListener('click', () => {model.reset();renderProjectCashflow();});
document.getElementById('cashflow-cumulative')?.addEventListener('click', event => {cashflowState.cumulative = !cashflowState.cumulative;event.currentTarget.classList.toggle('active',cashflowState.cumulative);event.currentTarget.textContent = cashflowState.cumulative ? 'Narastająco' : 'W okresie';renderProjectCashflow();});
['start','end'].forEach(edge => document.getElementById('cashflow-' + edge)?.addEventListener('input', event => {
    model.select(edge, event.currentTarget.value, model.data().allRows.length);
    renderProjectCashflow();
}));
return {render:renderProjectCashflow, init:initProjectCashflow};
};
