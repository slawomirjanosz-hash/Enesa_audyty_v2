import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';

const code = readFileSync(new URL('../../public/js/document-selection.js', import.meta.url), 'utf8');
function fixture(limit = 100) {
    const makeTree = values => {
        const events = {}, controls = {}, message = {textContent: ''};
        for (const key of ['count', 'download', 'clear', 'payload']) controls[key] = {disabled: false, textContent: '', events: {}, children: [], addEventListener(name, callback) {this.events[name] = callback;}, replaceChildren() {this.children = [];}, appendChild(input) {this.children.push(input);}};
        const tables = values.map(ids => {
            const table = {checks: [], querySelectorAll: () => table.checks};
            table.checks = ids.map(value => ({value, checked: false, disabled: false, visible: true, closest(selector) {return selector === 'table' ? table : {getClientRects: () => this.visible ? [{}] : []};}, matches: selector => selector === '[data-document-select]'}));
            table.all = {checked: false, disabled: false, indeterminate: false, closest: () => table, matches: selector => selector === '[data-document-select-all]'};
            return table;
        });
        const form = {dataset: {documentBulkLimit: String(limit)}, events: {}, addEventListener(name, callback) {this.events[name] = callback;}, querySelector: selector => controls[selector.match(/bulk-(.+)]/)[1]]};
        const tree = {dataset: {documentTree: values.flat().join('-')}, tables, events, form, message, controls, querySelector: selector => selector === '[data-document-bulk-form]' ? form : message, querySelectorAll: selector => selector === '[data-document-select-all]' ? tables.map(table => table.all) : tables.flatMap(table => table.checks), addEventListener(name, callback) {events[name] = callback;}};
        tree.change = (check, checked) => {check.checked = checked; events.change({target: check});};
        tree.submit = () => {const event = {prevented: false, preventDefault() {this.prevented = true;}}; form.events.submit(event); return event;};
        return tree;
    };
    const trees = [makeTree([['1', '2'], ['3']]), makeTree([['4']])];
    vm.runInNewContext(code, {window: {}, document: {querySelectorAll: () => trees, createElement: () => ({})}});
    return trees;
}

test('individual selection and select all are scoped to their document tree and table', () => {
    const [tree, other] = fixture();
    assert.equal(tree.controls.download.disabled, true);
    tree.change(tree.tables[0].checks[0], true);
    assert.equal(tree.controls.count.textContent, 'Zaznaczono: 1');
    assert.equal(tree.tables[0].all.indeterminate, true);
    tree.change(tree.tables[1].all, true);
    assert.equal(tree.controls.count.textContent, 'Zaznaczono: 2');
    assert.equal(other.controls.count.textContent, 'Zaznaczono: 0');
    assert.equal(tree.tables[0].checks[1].checked, false);
    tree.controls.clear.events.click();
    assert.equal(tree.controls.download.disabled, true);
    assert.ok(tree.tables.every(table => table.checks.every(check => !check.checked)));
});

test('select all skips filtered rows and ZIP submit contains only selected IDs after sorting or collapse', () => {
    const [tree] = fixture();
    tree.tables[0].checks[1].visible = false;
    tree.change(tree.tables[0].all, true);
    assert.equal(tree.tables[0].checks[1].checked, false);
    tree.change(tree.tables[1].checks[0], true);
    tree.tables[0].checks.reverse();
    tree.events.toggle();
    assert.equal(tree.controls.count.textContent, 'Zaznaczono: 2');
    assert.equal(tree.submit().prevented, false);
    assert.deepEqual(tree.controls.payload.children.map(input => [input.name, input.value]), [['document_ids[]', '1'], ['document_ids[]', '3']]);
    tree.submit();
    assert.equal(tree.controls.payload.children.length, 2);
    assert.match(tree.message.textContent, /ZIP/);
});

test('empty selection and count limit prevent submission without losing the selection', () => {
    const [tree] = fixture(1);
    assert.equal(tree.submit().prevented, true);
    tree.change(tree.tables[0].all, true);
    assert.equal(tree.controls.download.disabled, true);
    assert.equal(tree.submit().prevented, true);
    assert.match(tree.message.textContent, /do 1 plików/);
    tree.change(tree.tables[0].checks[0], false);
    assert.equal(tree.controls.download.disabled, false);
    assert.equal(tree.submit().prevented, false);
});
