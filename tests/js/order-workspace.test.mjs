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
