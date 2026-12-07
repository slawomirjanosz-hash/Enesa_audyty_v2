import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

test('bulk task selection deduplicates tasks present in both tables and selects only visible rows', () => {
    const events = {};
    const makeBox = (id, hidden = false) => ({
        value: String(id), checked: false, disabled: false, dataset: {revision: '2'},
        closest(selector) { return selector === 'tr' ? {style: {display: hidden ? 'none' : ''}} : selector === '[data-task-select]' ? this : null; },
    });
    const first = makeBox(1), duplicate = makeBox(1), second = makeBox(2), hidden = makeBox(3, true);
    const boxes = [first, duplicate, second, hidden];
    const makeHeader = id => ({dataset: {taskSelectAll: id}, checked: false, closest(selector) { return selector === '[data-task-select-all]' ? this : null; }});
    const mine = makeHeader('mine'), team = makeHeader('team');
    const headers = [mine, team];
    const payload = {children: [], replaceChildren() { this.children = []; }, append(input) { this.children.push(input); }};
    const clear = {addEventListener(name, callback) { this.callback = callback; }};
    const count = {}, submit = {};
    const elements = {'[data-task-bulk-payload]': payload, '[data-task-bulk-clear]': clear, '[data-task-bulk-count]': count, '[data-task-bulk-submit]': submit};
    const form = {elements: {action: {value: 'archive'}}, querySelector: key => elements[key], addEventListener(name, callback) { this[name] = callback; }};
    const document = {
        addEventListener(name, callback) { events[name] = callback; },
        querySelector: () => form,
        querySelectorAll: selector => selector === '[data-task-select-all]' ? headers : boxes,
        getElementById: id => ({querySelectorAll: () => id === 'mine' ? [first] : [duplicate, second, hidden]}),
        createElement: () => ({}),
    };
    vm.runInNewContext(readFileSync('public/js/crm-task-bulk.js', 'utf8'), {document, requestAnimationFrame: callback => callback(), confirm: () => false, Set, Map});
    events.DOMContentLoaded();
    team.checked = true;
    events.change({target: team});
    assert.equal(first.checked, true);
    assert.equal(second.checked, true);
    assert.equal(hidden.checked, false);
    assert.equal(count.textContent, 'Zaznaczono 2');
    form.submit({preventDefault() { throw new Error('Unexpected cancellation'); }});
    assert.deepEqual(payload.children.filter(input => input.name === 'task_ids[]').map(input => input.value), ['1', '2']);
    form.elements.action.value = 'delete';
    let cancelled = false;
    form.submit({preventDefault() { cancelled = true; }});
    assert.equal(cancelled, true);
    clear.callback();
    assert.equal(submit.disabled, true);
});
