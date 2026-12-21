import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../public/js/order-survey.js', import.meta.url), 'utf8');

function page({status = 'draft', hidden = false, waiting = true, clipboardFails = false} = {}) {
    const callbacks = {}, timers = [], writes = [], added = [];
    let micClicks = 0, focused = false, reloaded = false, selected = false, count = 2;
    const button = key => ({addEventListener: (_, fn) => { callbacks[key] = fn; }});
    const field = {value: 'https://example.invalid/ankieta-zlecenia/TEST', focus() { focused = true; }, select() { selected = true; }};
    const note = {};
    const panel = {isConnected: true, dataset: {surveyPoll: '/zlecenia/1/zadania/2/ankiety/3/status'}};
    const list = {querySelectorAll: () => Array(count), insertAdjacentHTML: (_, html) => { added.push(html); count++; }};
    const elements = {'[data-survey-dictate]': button('dictate'), '.dictation-toggle': {click() { micClicks++; }}, '[data-survey-copy]': button('copy'), '[data-survey-link]': field, '[data-survey-copy-status]': note, '[data-survey-add]': button('add'), '[data-survey-questions]': list, '[data-survey-question-template]': {innerHTML: '<input name="questions[__INDEX__][label]">'}, '[data-survey-poll]': waiting ? panel : null};
    const document = {hidden, querySelector: key => elements[key] ?? null, getElementById: () => field};
    vm.runInNewContext(source, {document, navigator: {clipboard: {async writeText(text) { if (clipboardFails) throw Error('Denied'); writes.push(text); }}}, window: {setTimeout(fn) { timers.push(fn); }, location: {reload() { reloaded = true; }}}, fetch: async () => ({ok: true, status: 200, json: async () => ({status})})});
    return {callbacks, timers, writes, added, note, state: () => ({micClicks, focused, reloaded, selected})};
}

test('voice starts only after the staff member clicks dictation and reuses the shared microphone', () => {
    const p = page({waiting: false});
    assert.equal(p.state().micClicks, 0);
    p.callbacks.dictate();
    assert.equal(p.state().micClicks, 1);
    assert.equal(p.state().focused, true);
});

test('copying a link requires a click and falls back to selecting the field when clipboard is denied', async () => {
    const p = page({waiting: false});
    assert.equal(p.writes.length, 0);
    await p.callbacks.copy();
    assert.equal(p.writes.length, 1);
    assert.match(p.note.textContent, /Skopiowano/);
    const denied = page({waiting: false, clipboardFails: true});
    await denied.callbacks.copy();
    assert.equal(denied.state().selected, true);
});

test('question rows get separate field names and the builder stops at twenty rows', () => {
    const p = page({waiting: false});
    p.callbacks.add(); p.callbacks.add();
    assert.match(p.added[0], /questions\[2\]/);
    assert.match(p.added[1], /questions\[3\]/);
    for (let i = 0; i < 30; i++) p.callbacks.add();
    assert.equal(p.added.length, 18);
});

test('generation only reloads its waiting screen and never reloads an editable survey', async () => {
    const waiting = page();
    await waiting.timers.shift()();
    assert.equal(waiting.state().reloaded, true);
    const editor = page({waiting: false});
    assert.equal(editor.timers.length, 0);
    const pending = page({status: 'generating'});
    await pending.timers.shift()();
    assert.equal(pending.state().reloaded, false);
    assert.equal(pending.timers.length, 1);
});
