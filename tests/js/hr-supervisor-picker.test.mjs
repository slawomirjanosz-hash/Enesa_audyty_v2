import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

function setup() {
    const choices = [1, 2, 3].map(id => ({
        value: String(id), checked: false, disabled: false, listeners: {}, row: {hidden: false},
        addEventListener(name, callback) { this.listeners[name] = callback; },
        closest() { return this.row; },
    }));
    const approver = {value: '', options: ['', '1', '2', '3'].map(value => ({value}))};
    const root = {dataset: {supervisorPicker: 'edit'}, querySelectorAll: () => choices, querySelector: () => approver};
    const window = {};
    vm.runInNewContext(fs.readFileSync('public/js/hr-supervisor-picker.js', 'utf8'), {window, document: {querySelectorAll: () => [root]}, Map, Number, String});
    return {window, choices, approver};
}

test('approver choices are limited to selected supervisors and clearing a choice resets an invalid approver', () => {
    const {window, choices, approver} = setup();
    window.hrSupervisorPicker.set('edit', [1, 2], 2, 3);
    assert.equal(approver.value, '2');
    assert.equal(approver.required, true);
    assert.equal(approver.options[3].disabled, true);
    choices[1].checked = false;
    choices[1].listeners.change();
    assert.equal(approver.value, '');
    assert.equal(approver.options[2].hidden, true);
});

test('reopening a different employee resets old checkboxes and prevents self assignment', () => {
    const {window, choices, approver} = setup();
    window.hrSupervisorPicker.set('edit', [1, 2], 2, 3);
    window.hrSupervisorPicker.set('edit', [3], 3, 1);
    assert.deepEqual(choices.map(c => c.checked), [false, false, true]);
    assert.equal(choices[0].disabled, true);
    assert.equal(choices[0].row.hidden, true);
    assert.equal(approver.value, '3');
    window.hrSupervisorPicker.set('edit', [], null, 1);
    assert.equal(approver.required, false);
    assert.equal(approver.value, '');
});
