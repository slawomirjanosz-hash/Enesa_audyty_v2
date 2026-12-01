// Run with Playwright available and BROWSER_EXECUTABLE pointing to Chrome/Edge.
const {chromium} = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
(async () => {
    const browser = await chromium.launch({executablePath: process.env.BROWSER_EXECUTABLE, headless: true});
    try {
        const page = await browser.newPage({viewport: {width: 844, height: 390}, isMobile: true, hasTouch: true});
        const fields = Array.from({length: 14}, (_, i) => `<label>Pole ${i + 1}<input value="Dane zadania ${i + 1}"></label>`).join('');
        const body = `<style>body{margin:0;min-height:3500px}#marker{position:absolute;top:800px}#custom{position:fixed;inset:0;display:none;background:#0006;align-items:center;justify-content:center}#custom>div{background:white;width:100%;max-width:500px;padding:28px;border-radius:14px}#custom label{display:block;margin:14px 0}#custom input{display:block;width:100%;padding:10px}</style><div id="marker">Strona pod oknem</div><dialog class="board-dialog" id="native"><form>${fields}<footer><button type="button" onclick="this.closest('dialog').close()">Zamknij</button></footer></form></dialog><div data-task-modal id="custom"><div>${fields}<button type="button" onclick="document.getElementById('custom').style.display='none'">Zamknij</button></div></div>`;
        await page.route('http://localhost/**', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/board.css') return route.fulfill({contentType: 'text/css', body: fs.readFileSync('public/css/board.css', 'utf8')});
            if (url.pathname === '/scroll.css') return route.fulfill({contentType: 'text/css', body: fs.readFileSync('public/css/task-modal-scroll.css', 'utf8')});
            if (url.pathname === '/scroll.js') return route.fulfill({contentType: 'text/javascript', body: fs.readFileSync('public/js/task-modal-scroll.js', 'utf8')});
            const baseline = url.searchParams.has('baseline');
            return route.fulfill({contentType: 'text/html', body: `<meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/board.css">${baseline ? '' : '<link rel="stylesheet" href="/scroll.css">'}${body}${baseline ? '' : '<script src="/scroll.js"></script>'}`});
        });
        // Reproduce the old CRM layout: the task panel extends past the screen.
        await page.goto('http://localhost/?baseline');
        await page.evaluate(() => document.getElementById('custom').style.display = 'flex');
        assert.ok(await page.locator('#custom>div').evaluate(el => el.getBoundingClientRect().height > innerHeight));
        await page.goto('http://localhost/');
        const cdp = await page.context().newCDPSession(page);
        const swipe = async (x, y) => {
            await cdp.send('Input.dispatchTouchEvent', {type: 'touchStart', touchPoints: [{x, y}]});
            for (let i = 1; i <= 10; i++) {
                await cdp.send('Input.dispatchTouchEvent', {type: 'touchMove', touchPoints: [{x, y: y - i * 14}]});
                await page.waitForTimeout(15);
            }
            await cdp.send('Input.dispatchTouchEvent', {type: 'touchEnd', touchPoints: []});
            await page.waitForTimeout(200);
        };
        for (const id of ['native', 'custom']) {
            await page.evaluate(() => scrollTo(0, 650));
            const markerBefore = await page.locator('#marker').evaluate(el => el.getBoundingClientRect().top);
            await page.evaluate(id => {const el = document.getElementById(id); id === 'native' ? el.showModal() : el.style.display = 'flex';}, id);
            await page.waitForFunction(() => document.body.classList.contains('task-modal-scroll-locked'));
            const panel = page.locator(id === 'native' ? '#native' : '#custom>div');
            let rect = await panel.boundingBox();
            assert.ok(rect.y >= 0 && rect.y + rect.height <= 391, `${id} must fit landscape viewport`);
            await swipe(rect.x + rect.width - 15, rect.y + rect.height - 30);
            assert.ok(await panel.evaluate(el => el.scrollTop > 0), `${id} must scroll with a finger`);
            await panel.evaluate(el => el.scrollTop = el.scrollHeight);
            await swipe(rect.x + rect.width - 15, rect.y + rect.height - 30);
            await swipe(4, 300);
            assert.equal(await page.locator('#marker').evaluate(el => el.getBoundingClientRect().top), markerBefore, 'task boundary and backdrop must not move page');
            await page.setViewportSize({width: 390, height: 844});
            rect = await panel.boundingBox();
            assert.ok(rect.y >= 0 && rect.y + rect.height <= 845, 'dialog must fit after rotation');
            await panel.evaluate(el => el.scrollTop = el.scrollHeight);
            await panel.locator('button').click();
            await page.waitForFunction(() => !document.body.classList.contains('task-modal-scroll-locked'));
            assert.equal(await page.evaluate(() => scrollY), 650, 'close must restore previous page position');
            await page.setViewportSize({width: 844, height: 390});
        }
        // Closing one of two open task dialogs must keep the page locked.
        await page.evaluate(() => {document.getElementById('custom').style.display = 'flex';document.getElementById('native').showModal();});
        await page.waitForFunction(() => document.body.classList.contains('task-modal-scroll-locked'));
        await page.evaluate(() => document.getElementById('native').close());
        assert.equal(await page.locator('body').evaluate(el => el.classList.contains('task-modal-scroll-locked')), true);
        await page.evaluate(() => document.getElementById('custom').style.display = 'none');
        await page.waitForFunction(() => !document.body.classList.contains('task-modal-scroll-locked'));
        console.log('PASS: touch scroll, landscape/portrait, boundary/backdrop isolation, scroll restoration, multiple task dialogs');
    } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exitCode = 1;});
