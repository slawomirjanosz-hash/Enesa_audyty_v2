// Export the actual board with TASK_ACTIONS_QA=1 and TaskActionPermissionsTest first.
const {chromium} = require('playwright');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch({headless:true, executablePath:process.env.BROWSER_EXECUTABLE});
    try {
        const page = await browser.newPage({viewport:{width:1440,height:1000}});
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (route.request().resourceType() === 'document') return route.fulfill({contentType:'text/html',body:fs.readFileSync('tmp/task-actions-render.html','utf8')});
            if (url.hostname !== 'localhost') return route.continue();
            const file = path.join(process.cwd(),'public',decodeURIComponent(url.pathname));
            if (!file.startsWith(path.join(process.cwd(),'public')+path.sep) || !fs.existsSync(file) || !fs.statSync(file).isFile()) return route.abort();
            const contentType = file.endsWith('.css') ? 'text/css' : file.endsWith('.js') ? 'application/javascript' : 'application/octet-stream';
            return route.fulfill({contentType,body:fs.readFileSync(file)});
        });
        await page.goto('http://localhost/my-board', {waitUntil:'domcontentloaded'});
        await page.evaluate(() => document.fonts.ready);
        const own = page.locator('[data-card]').filter({has:page.locator('h4', {hasText:'Własne zadanie z opisem'})});
        const received = page.locator('[data-card]').filter({has:page.locator('h4', {hasText:'Otrzymane zadanie'})});
        assert.equal(await own.locator('[data-board-delete]').count(),1);
        assert.equal(await received.locator('[data-board-delete]').count(),0);
        assert.equal(await received.locator('[data-board-archive]').count(),1);
        for (const width of [1440,390,320]) {
            await page.setViewportSize({width,height:1000});
            await page.screenshot({path:`tmp/task-actions-${width}.png`,fullPage:true});
            for (const card of [own,received]) {
                const metrics = await card.evaluate(element => {
                    const actions = element.querySelector('.board-card-actions');
                    const controls = [...actions.children].map(control => {
                        const box=control.getBoundingClientRect();
                        return {width:box.width,height:box.height,top:box.top,right:box.right,text:control.tagName==='SELECT'?'':control.textContent.trim(),type:control.matches('select')?'status':control.hasAttribute('data-task-chat')?'chat':control.tagName==='A'?'view':control.hasAttribute('data-board-archive')?'archive':'delete'};
                    });
                    const due=element.querySelector('.board-card-deadline');
                    const date=due.querySelector('time').getBoundingClientRect();
                    const overdue=due.querySelector('.board-overdue').getBoundingClientRect();
                    return {controls,right:element.getBoundingClientRect().right,dateY:date.top+date.height/2,overdueY:overdue.top+overdue.height/2};
                });
                assert.deepEqual(metrics.controls.map(control=>control.type),card===own?['status','chat','view','archive','delete']:['status','chat','view','archive']);
                assert.ok(metrics.controls.every(control=>Math.abs(control.top-metrics.controls[0].top)<1),`all controls share a row at ${width}px: ${JSON.stringify(metrics)}`);
                assert.ok(metrics.controls.every(control=>Math.abs(control.height-32)<1),'equal 32px heights');
                assert.ok(metrics.controls.slice(1).every(control=>Math.abs(control.width-32)<1 && control.text===''),'equal icon-only actions');
                assert.ok(metrics.controls.at(-1).right<=metrics.right,'actions fit the tile');
                assert.ok(Math.abs(metrics.dateY-metrics.overdueY)<2,'overdue label aligns with date');
            }
            await page.screenshot({path:`tmp/task-actions-${width}.png`,fullPage:true});
        }
        console.log('PASS: icon-only actions, order, creator deletion, recipient archive, single row and date alignment at 1440/390/320px.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
