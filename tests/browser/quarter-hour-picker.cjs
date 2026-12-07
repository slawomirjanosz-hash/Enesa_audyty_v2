const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE});
 try {
  const page=await browser.newPage({viewport:{width:1000,height:900}}),errors=[];
  page.on('pageerror',error=>errors.push(error.message));
  await page.setContent(`<style>body{font-family:Arial;max-width:600px;margin:20px}label{display:block;margin:15px 0}</style>
   <form id="required"><label for="time">Godzina spotkania</label><input id="time" type="time" name="scheduled_time" required></form>
   <form id="legacy"><label>Obecność od<input id="old" type="time" name="started_at" value="08:07"></label></form>
   <form id="expiry"><label>Ważność linku<input id="until" type="datetime-local" name="expires_at" min="2026-12-07T08:07"></label></form>
   <form id="trip"><label>Delegacja<select id="trip-time" data-quarter-time required onchange="window.tripValue=this.value">${Array.from({length:96},(_,n)=>{const t=String(Math.floor(n/4)).padStart(2,'0')+':'+String(n%4*15).padStart(2,'0');return '<option>'+t+'</option>'}).join('')}</select></label></form>
   <label>Początek pracy<input type="time" id="readonly" name="attendance_start_time" value="08:00" readonly></label>`);
  await page.addStyleTag({content:fs.readFileSync('public/css/quarter-hour-picker.css','utf8')});
  await page.addScriptTag({content:fs.readFileSync('public/js/quarter-hour-picker.js','utf8')});
  const time=page.locator('[data-time-field=scheduled_time]'),legacy=page.locator('[data-time-field=started_at]'),expiry=page.locator('[data-time-field=expires_at]'),trip=page.locator('[data-time-field=trip-time]');
  assert.equal(await page.locator('#required').evaluate(f=>f.checkValidity()),false);
  await time.locator('[data-time-hour]').selectOption('08');
  assert.equal(await page.locator('#time').inputValue(),'08:00');
  assert.deepEqual(await time.locator('[data-time-minute] option').evaluateAll(options=>options.map(o=>o.value)),['00','15','30','45']);
  await time.locator('[data-time-minute]').selectOption('15');
  assert.equal(await page.locator('#required').evaluate(f=>new FormData(f).get('scheduled_time')),'08:15');
  assert.equal(await page.locator('#required').evaluate(f=>f.checkValidity()),true);
  assert.equal(await page.locator('#old').inputValue(),'08:07');
  assert.equal(await legacy.locator('[data-time-minute]').inputValue(),'07');
  assert.equal(await page.locator('#legacy').evaluate(f=>f.checkValidity()),true);
  await legacy.locator('[data-time-hour]').selectOption('09');
  assert.equal(await page.locator('#old').inputValue(),'09:00');
  await page.locator('#legacy').evaluate(f=>f.reset());await page.waitForTimeout(20);
  assert.equal(await page.locator('#old').inputValue(),'08:07');
  assert.equal(await legacy.locator('[data-time-minute]').inputValue(),'07');
  await page.locator('#time').evaluate(el=>el.value='13:45');
  assert.equal(await time.locator('[data-time-hour]').inputValue(),'13');
  assert.equal(await time.locator('[data-time-minute]').inputValue(),'45');
  await expiry.locator('[data-time-date]').fill('2026-12-07');
  await expiry.locator('[data-time-date]').dispatchEvent('change');
  assert.equal(await page.locator('#expiry').evaluate(f=>f.checkValidity()),false);
  await expiry.locator('[data-time-hour]').selectOption('08');
  assert.equal(await page.locator('#until').inputValue(),'2026-12-07T08:00');
  assert.equal(await page.locator('#expiry').evaluate(f=>f.checkValidity()),false);
  await expiry.locator('[data-time-minute]').selectOption('15');
  assert.equal(await page.locator('#expiry').evaluate(f=>f.checkValidity()),true);
  assert.equal(await page.locator('#expiry').evaluate(f=>new FormData(f).get('expires_at')),'2026-12-07T08:15');
  await page.locator('#trip-time').evaluate(el=>el.value='08:07');
  assert.equal(await trip.locator('[data-time-minute]').inputValue(),'07');
  await trip.locator('[data-time-hour]').selectOption('10');
  assert.equal(await page.evaluate(()=>window.tripValue),'10:00');
  await page.locator('#time').evaluate(el=>el.disabled=true);await page.waitForTimeout(20);
  assert.equal(await time.locator('[data-time-hour]').isDisabled(),true);
  assert.equal(await page.locator('[data-time-field=attendance_start_time] [data-time-hour]').isDisabled(),true);
  await page.locator('#time').evaluate(el=>el.disabled=false);await page.waitForTimeout(20);
  await page.evaluate(()=>{const input=document.createElement('input');input.type='time';input.name='dynamic_time';document.body.append(input)});
  await page.locator('[data-time-field=dynamic_time]').waitFor();
  await page.locator('[data-time-field=dynamic_time] [data-time-hour]').selectOption('00');
  assert.equal(await page.locator('[name=dynamic_time]').inputValue(),'00:00');
  await time.locator('[data-time-hour]').selectOption('');
  assert.equal(await page.locator('#time').inputValue(),'');
  await page.setViewportSize({width:390,height:844});
  assert.ok(await expiry.evaluate(el=>el.getBoundingClientRect().right<=innerWidth));
  assert.deepEqual(errors,[]);
  console.log('PASS quarters, default 00, midnight, required/optional validation, legacy preservation, reset, programmatic values, datetime min, HR selects/events, disabled/readonly and dynamic fields, mobile');
 } finally {await browser.close()}
})().catch(error=>{console.error(error);process.exitCode=1});
