import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';

const code = readFileSync(new URL('../../public/js/document-tree.js', import.meta.url), 'utf8');
function fixture(maxMb = 100) {
    const listeners = {};
    const input = {files: [], value: 'selected', addEventListener: (event, callback) => {listeners[event] = callback;}};
    const status = {textContent: '', classList: {remove() {}, add() {}}};
    const button = {addEventListener() {}};
    let submissions = 0;
    const form = {
        dataset: {documentUploadMaxMb: String(maxMb)}, addEventListener() {},
        querySelector: selector => selector.includes('-input') ? input : selector.includes('-pick') ? button : status,
        requestSubmit: () => {submissions++;},
    };
    vm.runInNewContext(code, {window: {}, document: {querySelectorAll: selector => selector === '[data-document-upload]' ? [form] : []}});
    return {input, status, change: listeners.change, submissions: () => submissions};
}
test('workspace picker accepts exactly 100 MB and rejects files exceeding it', () => {
    const ui = fixture();
    ui.input.files = [{size: 100 * 1024 * 1024}];
    ui.change();
    assert.equal(ui.submissions(), 1);
    ui.input.files = [{size: 100 * 1024 * 1024 + 1}];
    ui.change();
    assert.equal(ui.submissions(), 1);
    assert.match(ui.status.textContent, /100 MB/);
    assert.equal(ui.input.value, '');
});
test('picker preserves batch count and individual limits of other upload forms', () => {
    const ui = fixture();
    ui.input.files = Array.from({length: 21}, () => ({size: 1}));
    ui.change();
    assert.equal(ui.submissions(), 0);
    const contract = fixture(20);
    contract.input.files = [{size: 21 * 1024 * 1024}];
    contract.change();
    assert.equal(contract.submissions(), 0);
    assert.match(contract.status.textContent, /20 MB/);
});
