import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const code = readFileSync(new URL('../../public/js/task-participant-picker.js', import.meta.url), 'utf8');
function fixture() {
    const window = {};
    vm.runInNewContext(code, {window});
    const inputs = ['1', '2', '3'].map(value => ({value, checked: false, disabled: false, dataset: {participantAvailable: value === '3' ? '0' : '1'}}));
    const picker = {hidden: true, disabled: true, querySelectorAll: () => inputs};
    const note = {hidden: true};
    const root = {querySelector: selector => selector === '[data-task-participant-picker]' ? picker : note};
    return {api: window.TaskParticipantPicker, root, picker, note, inputs};
}

test('opening edit selects saved participants and permits replacing or clearing the selection', () => {
    const {api, root, picker, inputs} = fixture();
    api.fill(root, [2], true);
    assert.equal(picker.hidden, false);
    assert.equal(picker.disabled, false);
    assert.deepEqual(Array.from(api.selection(root)), [2]);
    inputs[1].checked = false;
    inputs[0].checked = true;
    assert.deepEqual(Array.from(api.selection(root)), [1]);
    inputs[0].checked = false;
    assert.deepEqual(Array.from(api.selection(root)), []);
});

test('readonly participant lists display saved people without submitting a replacement', () => {
    const {api, root, picker, note, inputs} = fixture();
    api.fill(root, [1], false);
    assert.equal(picker.disabled, true);
    assert.equal(inputs[0].checked, true);
    assert.equal(note.hidden, false);
    assert.equal(api.selection(root), null);
});

test('reopening and creating reset earlier people and cannot assign unavailable users', () => {
    const {api, root, inputs} = fixture();
    api.fill(root, [3], true);
    assert.equal(inputs[2].checked, true);
    assert.equal(inputs[2].disabled, false);
    assert.deepEqual(Array.from(api.selection(root)), [3]);
    api.fill(root, [], true);
    assert.equal(inputs[2].checked, false);
    assert.equal(inputs[2].disabled, true);
    assert.deepEqual(Array.from(api.selection(root)), []);
    api.fill(root, [2], true);
    assert.deepEqual(Array.from(api.selection(root)), [2]);
});
