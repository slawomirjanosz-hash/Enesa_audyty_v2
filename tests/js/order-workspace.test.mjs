import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../public/js/order-workspace.js', import.meta.url), 'utf8');

function workspace(fetchResult, hidden = false, analysis = false) {
    const timers = [];
    const calls = [];
    const ready = {className: 'case-draft-panel'};
    const panel = {dataset: analysis ? {analysisPoll: '/zlecenia/1/wiadomosci/2/analiza/status'} : {draftPoll: '/zlecenia/1/zadania/2/projekt-ai'}, isConnected: true, replaceWith(node) { this.replacement = node; }};
    const document = {hidden, querySelectorAll(selector) { return selector === (analysis ? '[data-analysis-poll]' : '[data-draft-poll]') ? [panel] : []; }, createElement() { return {content: {querySelector() { return ready; }}}; }};
    vm.runInNewContext(source, {document, window: {setTimeout(callback) { timers.push(callback); }, location: {reload() { throw new Error('Must preserve edited forms'); }}}, fetch: async (url, options) => { calls.push({url, options}); return fetchResult(); }});
    return {panel, timers, calls, ready};
}

test('a completed AI draft replaces its own panel without reloading or touching response forms', async () => {
    const state = workspace(() => ({ok: true, json: async () => ({status: 'ready', html: '<div class="case-draft-panel">Gotowe</div>'})}));
    await state.timers.shift()();
    assert.equal(state.panel.replacement, state.ready);
    assert.equal(state.calls[0].options.credentials, 'same-origin');
    assert.equal(state.timers.length, 0);
});

test('temporary polling failures are retried and hidden tabs avoid unnecessary requests', async () => {
    const state = workspace(() => { throw new Error('Offline'); });
    await state.timers.shift()();
    assert.equal(state.timers.length, 1);
    assert.equal(state.panel.replacement, undefined);
    const hidden = workspace(() => { throw new Error('Should not fetch'); }, true);
    await hidden.timers.shift()();
    assert.equal(hidden.calls.length, 0);
    assert.equal(hidden.timers.length, 1);
});

test('case analysis waits for pending results then replaces only its panel without reloading edits', async () => {
    let status = 'pending';
    const state = workspace(() => ({ok: true, json: async () => ({status, html: '<div class="case-analysis-panel">Plan i mail</div>'})}), false, true);
    await state.timers.shift()();
    assert.equal(state.panel.replacement, undefined);
    assert.equal(state.timers.length, 1);
    status = 'done';
    await state.timers.shift()();
    assert.equal(state.panel.replacement, state.ready);
    assert.match(state.calls[0].url, /analiza\/status$/);
    assert.equal(state.timers.length, 0);
});


function mailboxWorkspace(response, hidden = false) {
    const timers = [], calls = [], inserted = [];
    const reply = {value: 'Niezapisany szkic odpowiedzi'};
    const existing = new Set(['message-1']);
    const items = ['message-3', 'message-2', 'message-1'].map(id => ({id, querySelectorAll: () => []}));
    const count = {}, note = {};
    const list = {querySelector: () => null, prepend(item) { inserted.unshift(item.id); existing.add(item.id); }};
    const section = {isConnected: true, dataset: {messagePoll: '/zlecenia/7/wiadomosci/nowe', lastMessageId: '1'}, querySelector(selector) {
        if (selector === '.case-message-list') return list;
        if (selector === '.case-count') return count;
        if (selector === '[data-mail-sync-status]') return note;
        return selector.startsWith('#') && existing.has(selector.slice(1)) ? {} : null;
    }};
    const document = {hidden, querySelectorAll: selector => selector === '[data-message-poll]' ? [section] : [], createElement: () => ({content: {querySelectorAll: () => items}})};
    vm.runInNewContext(source, {document, encodeURIComponent, window: {setTimeout(callback) { timers.push(callback); }, location: {reload() { throw Error('Must preserve reply'); }}}, fetch: async (url, options) => { calls.push({url, options}); return response(); }});
    return {timers, calls, inserted, reply, section, count, note};
}

test('automatic incoming mail is prepended once while existing reply forms remain untouched', async () => {
    const state = mailboxWorkspace(() => ({ok: true, status: 200, json: async () => ({html: 'server-rendered messages', last_id: 3, total: 3})}));
    await state.timers.shift()();
    assert.deepEqual(state.inserted, ['message-3', 'message-2']);
    assert.equal(state.reply.value, 'Niezapisany szkic odpowiedzi');
    assert.equal(state.section.dataset.lastMessageId, '3');
    assert.equal(state.count.textContent, '3');
    assert.match(state.calls[0].url, /after=1$/);
    await state.timers.shift()();
    assert.equal(state.inserted.length, 2);
    assert.match(state.calls[1].url, /after=3$/);
});

test('mail polling pauses in hidden tabs stops after revoked access and retries temporary failures', async () => {
    const hidden = mailboxWorkspace(() => { throw Error('Should not fetch'); }, true);
    await hidden.timers.shift()();
    assert.equal(hidden.calls.length, 0);
    const denied = mailboxWorkspace(() => ({ok: false, status: 403}));
    await denied.timers.shift()();
    assert.equal(denied.timers.length, 0);
    const offline = mailboxWorkspace(() => { throw Error('Offline'); });
    await offline.timers.shift()();
    assert.equal(offline.timers.length, 1);
    assert.equal(offline.reply.value, 'Niezapisany szkic odpowiedzi');
});

function caseWorkspace(edited = false) {
    const timers = [], listeners = {}, note = {};
    const result = {dataset: {revision: 'new'}};
    const panel = {isConnected: true, dataset: {casePoll: '/assistant', revision: 'old'}, addEventListener(name, fn) {listeners[name] = fn;}, querySelector() {return note;}, replaceWith(node) {this.replacement = node;}};
    const document = {hidden: false, querySelectorAll: selector => selector === '[data-case-poll]' ? [panel] : [], createElement: () => ({content: {querySelector: () => result}})};
    vm.runInNewContext(source, {document, window: {setTimeout(fn) {timers.push(fn);}}, fetch: async () => ({ok: true, json: async () => ({status: 'done', html: 'new assistant result'})})});
    if (edited) listeners.input();
    return {panel, result, note, timers};
}

test('compact assistant updates one panel when analysis finishes without adding task cards', async () => {
    const state = caseWorkspace();
    await state.timers.shift()();
    assert.equal(state.panel.replacement, state.result);
    assert.equal(state.timers.length, 0);
});

test('compact assistant never overwrites a clarification email being edited', async () => {
    const state = caseWorkspace(true);
    await state.timers.shift()();
    assert.equal(state.panel.replacement, undefined);
    assert.match(state.note.textContent, /Zachowano wpisywaną wiadomość/);
});
