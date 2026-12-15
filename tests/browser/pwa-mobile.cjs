// Run with Playwright available and BROWSER_EXECUTABLE pointing to Chrome/Edge.
const {chromium} = require('playwright');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const assert = require('node:assert/strict');

const fields = Array.from({length: 16}, (_, i) => `<label>Pole ${i}<input value="Dane ${i}"></label>`).join('');
const fixture = `<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">
<style>body{margin:0;min-height:3000px}#sidebar{position:fixed;top:0;width:260px;height:100vh;background:#203d60}#main{margin-left:260px}.project-modal{display:none;position:fixed;inset:0;align-items:center;justify-content:center}.project-modal.open{display:flex}.project-modal>div{background:white;width:600px;padding:24px}label{display:block;margin:14px 0}input{display:block}.stats-bar{display:grid;grid-template-columns:repeat(2,1fr)}.stat-card{padding:24px}.company-header{display:flex}.company-header-actions{display:flex;flex-shrink:0}.tabs-nav{display:flex}</style>
<link rel="stylesheet" href="/css/mobile-app.css"><link rel="stylesheet" href="/css/task-modal-scroll.css">
<style>#main{min-height:3000px}</style>
<aside id="sidebar">Menu</aside><main id="main"><div class="content-area">
<a href="/install" class="pwa-install-entry pwa-install-link" data-pwa-entry>Zainstaluj aplikację</a>
<div class="company-header"><div class="company-header-info">Firma demonstracyjna</div><div class="company-header-actions"><button>Edytuj klienta</button><button>Usuń firmę</button></div></div>
<div class="stats-bar"><div class="stat-card">Projekty</div><div class="stat-card">Audyty</div></div>
<table><thead><tr>${'<th>Kolumna</th>'.repeat(6)}</tr></thead><tbody><tr>${'<td>Dane</td>'.repeat(6)}</tr></tbody></table>
</div></main><div id="project-modal" class="project-modal"><div>${fields}<button id="close" onclick="document.getElementById('project-modal').classList.remove('open')">Zamknij</button></div></div>
<aside class="pwa-install-banner" data-pwa-banner hidden><span>Zainstaluj aplikację na telefonie</span><button type="button" data-pwa-dismiss aria-label="Zamknij informację o instalacji">×</button><a href="/install" data-pwa-install>Zainstaluj aplikację</a></aside>
<script src="/js/pwa.js" defer></script><script src="/js/mobile-app.js" defer></script><script src="/js/task-modal-scroll.js" defer></script>`;

(async () => {
    const server = http.createServer((request, response) => {
        const url = new URL(request.url, 'http://localhost');
        const file = path.join(process.cwd(), 'public', url.pathname);
        if (url.pathname !== '/' && fs.existsSync(file) && fs.statSync(file).isFile()) {
            response.setHeader('Content-Type', file.endsWith('.js') ? 'text/javascript' : file.endsWith('.css') ? 'text/css' : 'text/html; charset=utf-8');
            response.end(fs.readFileSync(file));
        } else {
            response.setHeader('Content-Type', 'text/html; charset=utf-8');
            response.end(fixture + (url.pathname === '/install' ? '<a href="#installation-guide" data-pwa-install>Zainstaluj aplikację</a><p data-pwa-install-status></p><section id="installation-guide" data-pwa-install-instructions tabindex="-1">Instrukcja dodania ikony na ekran telefonu</section>' : ''));
        }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const origin = `http://127.0.0.1:${server.address().port}`;
    const browser = await chromium.launch({executablePath: process.env.BROWSER_EXECUTABLE, headless: true});
    try {
        const context = await browser.newContext({viewport: {width: 390, height: 844}, isMobile: true, hasTouch: true});
        const page = await context.newPage();
        await page.goto(origin);
        await page.evaluate(async () => { await navigator.serviceWorker.ready; });
        await page.reload();
        // No manifest/prompt in this fixture: mobile users must still see an installation notice.
        assert.equal(await page.locator('[data-pwa-banner]').isVisible(), true);
        await page.locator('[data-pwa-install]').click();
        await page.waitForURL(origin + '/install');
        await page.locator('[data-pwa-dismiss]').click();
        await page.reload();
        assert.equal(await page.locator('[data-pwa-banner]').isVisible(), false);
        assert.equal(await page.locator('[data-pwa-entry]').isVisible(), true);
        await page.locator('[data-pwa-entry]').click();
        await page.waitForURL(origin + '/install');
        await page.goto(origin);
        assert.equal(await page.locator('table').evaluate(el => el.parentElement.classList.contains('app-table-scroll')), true);
        assert.equal(await page.locator('table').evaluate(el => el.parentElement.scrollWidth > el.parentElement.clientWidth), true);
        for (const viewport of [{width: 390, height: 844}, {width: 844, height: 390}]) {
            await page.setViewportSize(viewport);
            await page.evaluate(() => scrollTo(0, 500));
            await page.waitForFunction(() => scrollY === 500);
            await page.evaluate(() => document.getElementById('project-modal').classList.add('open'));
            await page.waitForFunction(() => document.body.classList.contains('task-modal-scroll-locked'));
            const panel = page.locator('#project-modal>div');
            const box = await panel.boundingBox();
            assert.ok(box.y >= 0 && box.y + box.height <= viewport.height + 1);
            await panel.evaluate(el => { el.scrollTop = el.scrollHeight; });
            assert.ok(await panel.evaluate(el => el.scrollTop > 0));
            await page.locator('#close').click();
            await page.waitForFunction(() => !document.body.classList.contains('task-modal-scroll-locked'));
            assert.equal(await page.evaluate(() => scrollY), 500);
        }
        // Model the reduced visible area while the software keyboard is open.
        await page.evaluate(() => {
            document.documentElement.style.setProperty('--app-viewport-height', '280px');
            document.getElementById('project-modal').classList.add('open');
        });
        const keyboardBox = await page.locator('#project-modal>div').boundingBox();
        assert.ok(keyboardBox.y >= 0 && keyboardBox.y + keyboardBox.height <= 281);
        await page.evaluate(() => document.getElementById('project-modal').classList.remove('open'));
        await context.setOffline(true);
        await page.goto(origin + '/dashboard');
        assert.match(await page.locator('h1').textContent(), /Brak połączenia/);
        await context.setOffline(false);
        await page.getByRole('button', {name: 'Spróbuj ponownie'}).click();
        await page.locator('#sidebar').waitFor({state: 'attached'});
        const cached = await page.evaluate(async () => {
            const urls = [];
            for (const key of await caches.keys()) urls.push(...(await (await caches.open(key)).keys()).map(request => new URL(request.url).pathname));
            return urls;
        });
        assert.deepEqual(cached, ['/offline.html']);
        await page.setViewportSize({width: 1440, height: 1000});
        assert.equal(await page.locator('#sidebar').evaluate(el => getComputedStyle(el).transform), 'none');
        // A legacy landing page may overflow the layout viewport: keep the notice inside the visible phone screen.
        await page.setViewportSize({width: 390, height: 844});
        await page.evaluate(() => localStorage.clear());
        await page.reload();
        await page.evaluate(() => { const wide = document.createElement('div'); wide.style.width = '700px'; document.body.append(wide); });
        await page.waitForFunction(() => Math.abs(parseFloat(document.documentElement.style.getPropertyValue('--app-viewport-width')) - visualViewport.width) < 1);
        const noticeBox = await page.locator('[data-pwa-banner]').boundingBox();
        const visible = await page.evaluate(() => ({left: visualViewport.offsetLeft, top: visualViewport.offsetTop, width: visualViewport.width, height: visualViewport.height}));
        assert.ok(noticeBox.x >= visible.left && noticeBox.x + noticeBox.width <= visible.left + visible.width + 1 && noticeBox.y + noticeBox.height <= visible.top + visible.height + 1);
        await page.locator('[data-pwa-install]').click();
        await page.waitForURL(origin + '/install');
        const noScripts = await browser.newContext({viewport: {width: 390, height: 844}, isMobile: true, javaScriptEnabled: false});
        const plain = await noScripts.newPage();
        await plain.goto(origin);
        await plain.locator('[data-pwa-entry]').click();
        await plain.waitForURL(origin + '/install');
        await noScripts.close();
        const appWindow = await browser.newContext({viewport: {width: 390, height: 844}, isMobile: true});
        await appWindow.addInitScript(() => {
            const original = window.matchMedia.bind(window);
            window.matchMedia = query => {
                const result = original(query);
                if (query === '(display-mode: standalone)') Object.defineProperty(result, 'matches', {value: true});
                return result;
            };
        });
        const appPage = await appWindow.newPage();
        await appPage.goto(origin);
        assert.equal(await appPage.locator('[data-pwa-entry]').isVisible(), true);
        assert.equal(await appPage.locator('[data-pwa-banner]').isVisible(), false);
        await appPage.locator('[data-pwa-entry]').click();
        await appPage.waitForURL(origin + '/install');
        assert.equal(await appPage.locator('a[href="#installation-guide"]').isVisible(), true);
        assert.equal(await appPage.locator('[data-pwa-install-instructions]').isVisible(), true);
        assert.match(await appPage.locator('[data-pwa-install-status]').textContent(), /otwarta w trybie aplikacji/);
        await appWindow.close();
        console.log('PASS phone/landscape dialogs, reduced keyboard viewport, independent table scroll, offline recovery, no cached business data and desktop navigation');
    } finally {
        await browser.close();
        await new Promise(resolve => server.close(resolve));
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
