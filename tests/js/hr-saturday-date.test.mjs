import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../public/js/hr-saturday-date.js', import.meta.url), 'utf8');
function setup() {
    const nodes = {
        'leave-saturday-field': {hidden: true},
        'leave-saturday-date': {value: '', disabled: true, required: false},
        'leave-type': {value: 'annual'},
    };
    const window = {};
    vm.runInNewContext(source, {window, document: {getElementById: id => nodes[id]}});
    return {nodes, ...window.hrSaturdayDate};
}

test('suggests the most recent completed Saturday across weeks months and years', () => {
    const {lastSaturday} = setup();
    for (const [today, expected] of [
        [new Date(2026, 11, 30, 0, 1), '2026-12-26'],
        [new Date(2026, 11, 26, 23, 59), '2026-12-19'],
        [new Date(2026, 11, 27, 0, 1), '2026-12-26'],
        [new Date(2027, 0, 1, 12), '2026-12-26'],
        [new Date(2028, 2, 1, 12), '2028-02-26'],
    ]) assert.equal(lastSaturday(today), expected);
});

test('Saturday field is conditional, suggests once and preserves edited dates', () => {
    const {nodes, sync} = setup();
    const field = nodes['leave-saturday-field'], input = nodes['leave-saturday-date'];
    sync();
    assert.equal(field.hidden, true);
    assert.equal(input.disabled, true);
    assert.equal(input.required, false);
    nodes['leave-type'].value = 'saturday_day_off';
    sync();
    assert.equal(field.hidden, false);
    assert.equal(input.disabled, false);
    assert.equal(input.required, true);
    assert.match(input.value, /^\d{4}-\d{2}-\d{2}$/);
    assert.equal(new Date(`${input.value}T12:00:00`).getDay(), 6);
    input.value = '2026-10-31';
    sync();
    assert.equal(input.value, '2026-10-31');
    nodes['leave-type'].value = 'annual';
    sync();
    assert.equal(field.hidden, true);
    assert.equal(input.disabled, true);
    assert.equal(input.required, false);
    nodes['leave-type'].value = 'saturday_day_off';
    sync();
    assert.equal(input.value, '2026-10-31');
});
