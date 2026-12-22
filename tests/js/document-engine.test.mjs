import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

const source = fs.readFileSync(new URL('../../public/js/document-engine.js', import.meta.url), 'utf8');

function documentPreview() {
    const pending = {dataset: {}}, timers = [], listeners = {};
    let reloads = 0;
    const form = {addEventListener(name, callback) {listeners[name] = callback;}};
    const document = {hidden: false, querySelectorAll(selector) {return selector === '.de-form' ? [form] : [];}, querySelector() {return pending;}};
    const context = {document, window: {setTimeout(callback) {timers.push(callback);}, location: {reload() {reloads++;}}}};
    vm.runInNewContext(source, context);
    return {context, timers, listeners, document, reloads: () => reloads};
}

test('PDF readiness refresh never overwrites document content being edited', () => {
    const state = documentPreview();
    state.listeners.input();
    state.timers.shift()();
    assert.equal(state.reloads(), 0);
    const untouched = documentPreview();
    untouched.timers.shift()();
    assert.equal(untouched.reloads(), 1);
});

test('repeated script includes register only one refresh and hidden pages are left alone', () => {
    const state = documentPreview();
    vm.runInNewContext(source, state.context);
    assert.equal(state.timers.length, 1);
    state.document.hidden = true;
    state.timers.shift()();
    assert.equal(state.reloads(), 0);
});
