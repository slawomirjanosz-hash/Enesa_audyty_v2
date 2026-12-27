const {chromium} = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch({headless:true, executablePath:process.env.BROWSER_EXECUTABLE});
    try {
        const page = await browser.newPage();
        const script = fs.readFileSync('public/js/workspace-tabs.js', 'utf8');
        await page.route('http://localhost/**', route => {
            const url = new URL(route.request().url());
            const detail = url.pathname.includes('/open/');
            const content = detail
                ? `<a data-task-back href="${url.searchParams.get('return_to')}">Wróć</a>`
                : '<a id="task" href="/my-board/open/task/1"><i>Oko</i></a>';
            return route.fulfill({contentType:'text/html', body:`<nav data-workspace-tabs data-scope="test" data-title="Zadanie" data-section="tasks"><div data-workspace-tabs-items></div></nav>${content}<script>${script}</script>`});
        });
        for (const width of [1440,390]) {
            await page.setViewportSize({width,height:900});
            await page.goto('http://localhost/crm?tab=tasks&q=Rzeszow');
            // Filters changed in the running app must be captured at click time.
            await page.evaluate(() => history.replaceState(null, '', '/crm?tab=tasks&q=Rzeszow&status=in_progress#tasks'));
            const origin = page.url();
            await page.locator('#task i').click();
            assert.equal(new URL(page.url()).searchParams.get('return_to'), origin);
            await page.reload();
            // A workspace shortcut must retain the origin, too.
            const currentTab = page.locator('[aria-current="page"]');
            assert.equal(new URL(await currentTab.getAttribute('href'), page.url()).searchParams.get('return_to'), origin);
            await currentTab.click();
            assert.equal(new URL(page.url()).searchParams.get('return_to'), origin);
            await page.locator('[data-task-back]').click();
            assert.equal(page.url(), origin);
        }
        console.log('Task return navigation passed on desktop and mobile, including reload and workspace tabs.');
    } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
