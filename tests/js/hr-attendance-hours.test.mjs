import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const code = readFileSync(new URL('../../public/js/hr-attendance-hours.js', import.meta.url), 'utf8');
function setup(withModal = false) {
    const field = value => ({value, listeners: {}, addEventListener(name, callback) {this.listeners[name] = callback;}});
    const elements = {work_date: field('2026-12-18'), user_id: field('1'), started_at: field('07:00'), finished_at: field('15:00')};
    const form = {elements, dataset: {hoursUrl: '/hr/attendance/hours'}};
    const requests = [];
    let observer;
    const modal = withModal ? {classList: {contains: () => true}} : null;
    vm.runInNewContext(code, {
        document: {getElementById: id => id === 'attendance-form' ? form : modal},
        location: {href: 'https://example.test/hr'}, URL, AbortController,
        fetch: (url, options) => new Promise(resolve => requests.push({url, options, resolve})),
        MutationObserver: class {constructor(callback) {observer = callback;} observe() {}},
    });
    const answer = (request, start, finish) => request.resolve({ok: true, redirected: false, json: async () => ({started_at: start, finished_at: finish})});
    const flush = () => new Promise(resolve => setImmediate(resolve));
    return {elements, requests, answer, flush, open: () => observer()};
}

test('monthly sheet loads remembered hours when its date changes without a modal', async () => {
    const ui = setup();
    assert.equal(ui.requests.length, 0);
    ui.elements.work_date.listeners.change();
    ui.answer(ui.requests[0], '09:00', '17:00');
    await ui.flush();
    assert.equal(ui.elements.started_at.value, '09:00');
    assert.equal(ui.elements.finished_at.value, '17:00');
});

test('late suggestions never overwrite hours the employee has already typed', async () => {
    const ui = setup(true);
    ui.open();
    ui.elements.started_at.value = '10:00';
    ui.elements.started_at.listeners.input();
    ui.answer(ui.requests[0], '07:00', '15:00');
    await ui.flush();
    assert.equal(ui.elements.started_at.value, '10:00');
    assert.equal(ui.requests[0].options.signal.aborted, true);
});

test('switching employees clears previous hours and accepts only the current persons suggestion', async () => {
    const ui = setup(true);
    ui.open();
    ui.elements.user_id.value = '2';
    ui.elements.user_id.listeners.change();
    assert.equal(ui.elements.started_at.value, '');
    assert.equal(ui.requests[1].url.searchParams.get('user_id'), '2');
    ui.answer(ui.requests[1], '09:00', '17:00');
    ui.answer(ui.requests[0], '07:00', '15:00');
    await ui.flush();
    assert.equal(ui.elements.started_at.value, '09:00');
    assert.equal(ui.elements.finished_at.value, '17:00');
});
