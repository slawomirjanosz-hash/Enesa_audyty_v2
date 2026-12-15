import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const worker = fs.readFileSync('public/pwa-sw.js', 'utf8');
const boot = (fetchImpl = async () => new Response('live')) => {
    const listeners = {}, stored = [], deleted = [];
    const context = {
        self: {location: {origin: 'https://company.test'}, addEventListener: (type, handler) => { listeners[type] = handler; }},
        caches: {
            open: async () => ({add: async request => { stored.push(request.url); }}),
            keys: async () => ['other-feature-cache', 'company-pwa-offline-v0', 'company-pwa-offline-v1'],
            delete: async key => { deleted.push(key); },
            match: async () => new Response('<h1>Brak połączenia</h1>'),
        },
        Request: class { constructor(url) { this.url = url; } },
        Response, URL, fetch: fetchImpl,
    };
    vm.runInNewContext(worker, context);
    return {listeners, stored, deleted};
};
test('PWA caches only its neutral offline page and cleans only its own old cache', async () => {
    const {listeners, stored, deleted} = boot();
    let pending;
    listeners.install({waitUntil: promise => { pending = promise; }});
    await pending;
    assert.deepEqual(stored, ['/offline.html']);
    listeners.activate({waitUntil: promise => { pending = promise; }});
    await pending;
    assert.deepEqual(deleted, ['company-pwa-offline-v0']);
});
test('PWA preserves server redirects and authorization errors without serving cached business pages', async () => {
    for (const status of [200, 302, 401, 403, 419, 500]) {
        const response = new Response('server', {status});
        const {listeners} = boot(async () => response);
        let pending;
        listeners.fetch({request: {url: 'https://company.test/projects', method: 'GET', mode: 'navigate'}, respondWith: promise => { pending = promise; }});
        assert.equal(await pending, response);
    }
    const {listeners} = boot(async () => { throw new Error('offline'); });
    let pending;
    listeners.fetch({request: {url: 'https://company.test/projects', method: 'GET', mode: 'navigate'}, respondWith: promise => { pending = promise; }});
    const offline = await pending;
    assert.equal(offline.status, 503);
    assert.match(await offline.text(), /Brak połączenia/);
});
test('PWA does not intercept writes, API calls, OAuth callbacks, PDF or other origins', () => {
    const {listeners} = boot();
    const cases = [
        ['https://company.test/tasks', 'POST', 'navigate'],
        ['https://company.test/tasks', 'GET', 'cors'],
        ['https://company.test/calendar/google/callback?code=secret', 'GET', 'navigate'],
        ['https://company.test/documents/1/download', 'GET', 'navigate'],
        ['https://company.test/offers/1/pdf', 'GET', 'navigate'],
        ['https://accounts.google.com/', 'GET', 'navigate'],
    ];
    for (const [url, method, mode] of cases) {
        listeners.fetch({request: {url, method, mode}, respondWith: () => assert.fail(`intercepted ${url}`)});
    }
});

test('installation is offered only on request and app mode preserves instructions and permanent links', async () => {
    const script = fs.readFileSync('public/js/pwa.js', 'utf8');
    const events = {}, clicks = {}, button = {hidden: true}, status = {}, instructions = {}, link = {}, banner = {};
    let installed = false, prompts = 0;
    vm.runInNewContext(script, {
        window: {isSecureContext: true, addEventListener: (type, cb) => { events[type] = cb; }, matchMedia: () => ({get matches() { return installed; }, addEventListener: () => {}})},
        navigator: {},
        document: {addEventListener: (type, cb) => { clicks[type] = cb; }, querySelectorAll: selector => {
            return {'[data-pwa-install]': [button], '[data-pwa-install-status]': [status], '[data-pwa-install-instructions]': [instructions], '.pwa-install-link': [link], '[data-pwa-banner]': [banner]}[selector] || [];
        }},
    });
    assert.equal(button.hidden, false, 'manual installation remains available without a browser prompt');
    assert.equal(banner.hidden, false, 'the phone notice must not depend on beforeinstallprompt');
    events.beforeinstallprompt({preventDefault() {}, prompt: async () => { prompts++; }, userChoice: Promise.resolve({outcome: 'accepted'})});
    assert.equal(prompts, 0, 'must not prompt on page load');
    assert.equal(button.hidden, false);
    await clicks.click({preventDefault() {}, target: {closest: selector => selector === '[data-pwa-install]' ? button : null}});
    assert.equal(prompts, 1);
    assert.equal(button.hidden, false);
    assert.match(status.textContent, /zatwierdzona/);
    installed = true;
    events.appinstalled();
    assert.equal(instructions.hidden, false);
    assert.equal(link.hidden, false);
    assert.match(status.textContent, /otwarta w trybie aplikacji/);
    assert.doesNotMatch(status.textContent, /zainstalowanej aplikacji/);
    assert.equal(banner.hidden, true);
});

test('manual installation explains missing prompts and a dismissed banner stays dismissed across visits', async () => {
    const script = fs.readFileSync('public/js/pwa.js', 'utf8');
    const storage = new Map();
    const open = ({blockedStorage = false, standalone = false, legacyMedia = false} = {}) => {
        const banner = {}, button = {}, status = {}, instructions = {focus() {}, scrollIntoView() { this.scrolled = true; }};
        let click;
        vm.runInNewContext(script, {
            navigator: {},
            window: {addEventListener() {}, matchMedia: () => legacyMedia ? {matches: standalone, addListener() {}} : {matches: standalone, addEventListener() {}}, localStorage: {
                getItem: key => { if (blockedStorage) throw new Error('blocked'); return storage.get(key); },
                setItem: (key, value) => { if (blockedStorage) throw new Error('blocked'); storage.set(key, value); },
            }},
            document: {addEventListener: (_, cb) => { click = cb; }, querySelectorAll: selector => ({'[data-pwa-banner]': [banner], '[data-pwa-install]': [button], '[data-pwa-install-status]': [status], '[data-pwa-install-instructions]': [instructions]}[selector] || [])},
        });
        return {banner, button, status, instructions, click: selector => click({preventDefault() {}, target: {closest: value => value === selector ? {} : null}})};
    };
    const first = open();
    assert.equal(first.banner.hidden, false);
    await first.click('[data-pwa-install]');
    assert.equal(first.instructions.scrolled, true);
    assert.match(first.status.textContent, /Androida lub iPhone/);
    await first.click('[data-pwa-dismiss]');
    assert.equal(first.banner.hidden, true);
    assert.equal(open().banner.hidden, true);
    storage.set('pwa-install-dismissed-until', '1');
    assert.equal(open().banner.hidden, false, 'expired dismissals must allow a reminder');
    assert.equal(open({blockedStorage: true}).banner.hidden, false);
    assert.equal(open({legacyMedia: true}).banner.hidden, false);
    const app = open({standalone: true});
    assert.equal(app.banner.hidden, true);
    assert.equal(app.button.hidden, false);
    assert.equal(app.instructions.hidden, false);
    assert.match(app.button.textContent, /instrukcję instalacji/);
});
