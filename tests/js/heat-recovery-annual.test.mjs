import {test} from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const html=readFileSync(new URL('../../resources/internal-applications/heat-recovery.html',import.meta.url),'utf8');
const physics=html.slice(html.indexOf('function coldSide('),html.indexOf('function actualInputs('));
const core=html.slice(html.indexOf('// Annual model core:'),html.indexOf('// End annual model core.'));
const ctx=vm.createContext({Date,Math,Number,Array,Object,JSON,Error});
vm.runInContext('const clamp=(v,a,b)=>Math.max(a,Math.min(b,v));'+physics+core,ctx);
const run=s=>vm.runInContext(s,ctx);
const base={gasFlow:5000,gasTemp:180,oxygen:6,co2:8,humidity:12,waterTemp:20,waterFlow:12,pressure:3,ua:8,mainDamper:0,inDamper:100,outDamper:100,airFlow:10000,airTemp:20,medium:'water',condensing:true};
ctx.base=base;
test('constant annual balance counts operating hours once and keeps dry wet sum',()=>{
 const r=run('annualQuick({...annualDefaults(),hours:4000,aux:0},base)'),p=run('calculate(base)');
 assert.ok(Math.abs(r.totals.potential-p.q*4)<1e-8);
 assert.ok(Math.abs(r.totals.dry+r.totals.wet-r.totals.potential)<1e-8);
 assert.ok(Math.abs(r.totals.hours-4000)<1e-8);
 assert.ok(Math.abs(r.totals.saved-r.totals.used/.85)<1e-8);
 assert.ok(Math.abs(r.totals.toe-r.totals.saved/11.63)<1e-8);
});
test('heat demand limitation recomputes outlet temperatures and keeps energy balance',()=>{
 const p=run('annualPoint(base,100)');assert.ok(p.potential.q>100);assert.ok(p.used.q<=100&&p.used.q>99);
 assert.ok(Math.abs(p.used.gasEnergy-p.used.coldEnergy)<.05);
 assert.ok(p.used.tw<p.potential.tw);assert.ok(p.used.tg>p.potential.tg);
 const zero=run('annualPoint(base,0)');assert.equal(zero.used.q,0);assert.equal(zero.used.condensate,0);
});
test('monthly duty and load have separate effects and warm season is stopped',()=>{
 const point=run('annualWeatherPoint(annualDefaults(),base,-10,0)');assert.equal(point.duty,1);assert.equal(point.input.gasFlow,4500);
 assert.equal(run('annualWeatherPoint(annualDefaults(),base,20,0)'),null);
 assert.equal(run('annualWeatherPoint(annualDefaults(),base,5,6)'),null);
 assert.equal(run('annualWeatherPoint({...annualDefaults(),season:false},base,20,0)').input.waterTemp,30);
 const air=run('annualWeatherPoint(annualDefaults(),{...base,medium:"air"},-15,0)');assert.equal(air.input.airTemp,-15);assert.equal(air.input.humidity,12);
});
test('auxiliary energy is counted only when heat is used and invalid points never create savings',()=>{
 const r=run('annualQuick({...annualDefaults(),hours:1000,aux:5,use:0},base)');assert.equal(r.totals.used,0);assert.equal(r.totals.aux,0);assert.equal(r.totals.toe,0);
 const invalid=run('annualQuick({...annualDefaults(),hours:1000},{...base,waterFlow:0.1,waterTemp:100,pressure:0})');assert.ok(invalid.totals.invalidHours>999);assert.equal(invalid.totals.potential,0);
});
test('complete weather calendar rejects gaps invalid values and supports leap years',()=>{
 const make=year=>({year,latitude:50,longitude:20,hours:Array.from({length:(Date.UTC(year+1,0,1)-Date.UTC(year,0,1))/3600000},(_,i)=>[Date.UTC(year,0,1)/1000-3600+i*3600,5,70])});
 ctx.weather=make(2024);assert.equal(run('validateAnnualWeather(weather).hours.length'),8784);
 ctx.weather.hours[24][0]++;assert.throws(()=>run('validateAnnualWeather(weather)'));
 ctx.weather=make(2025);ctx.weather.hours[100][1]=-999;assert.throws(()=>run('validateAnnualWeather(weather)'));
});
test('annual config rejects duplicate annual time multiplication and impossible calendar hours',()=>{
 assert.throws(()=>run('validateAnnualConfig({...annualDefaults(),year:2025,hours:8784})'));
 assert.throws(()=>run('validateAnnualConfig({...annualDefaults(),efficiency:0})'));
 assert.throws(()=>run('validateAnnualConfig({...annualDefaults(),months:[]})'));
});

test('opening an imported JSON preserves its historic valuation until explicit refresh',()=>{
 const start=html.indexOf('let autoPriceAttempt=false;function annualOpened()'),end=html.indexOf('annualSync();',start);
 const gate={window:{parent:{}},Date,renderAnnual(){},annualPricePinned:true,annualPrice:{checked_at:'2025-01-01T00:00:00Z'},calls:0};
 gate.loadAnnualPrice=()=>gate.calls++;
 vm.createContext(gate);vm.runInContext(html.slice(start,end),gate);
 vm.runInContext('annualOpened()',gate);assert.equal(gate.calls,0);
 gate.annualPricePinned=false;vm.runInContext('annualOpened()',gate);assert.equal(gate.calls,1);
 vm.runInContext('annualOpened()',gate);assert.equal(gate.calls,1);
});

test('a late quote request cannot overwrite a valuation imported while it was pending',async()=>{
 const start=html.indexOf('async function loadAnnualPrice()'),end=html.indexOf('async function runAnnual()',start),button={disabled:false};
 let resolve;
 const quote=new Promise(r=>resolve=r),ui={annualBusy:false,annualPricePinned:false,annualPrice:{price:1000},$:()=>button,validateAnnualPrice:p=>p,annualRequest:()=>quote,annualRenderPrice(){},renderAnnual(){},autoSaveRecovery(){}};
 vm.createContext(ui);vm.runInContext(html.slice(start,end),ui);
 const pending=vm.runInContext('loadAnnualPrice()',ui);ui.annualPricePinned=true;resolve({price:2422.48});await pending;
 assert.equal(ui.annualPrice.price,1000);assert.equal(button.disabled,false);
});

