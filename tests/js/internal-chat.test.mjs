import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const context = {window: {}, document: {getElementById: () => null}};
vm.runInNewContext(readFileSync('public/js/internal-chat.js', 'utf8'), context);
const rules = context.window.InternalChatRules;
test('polling merges history without duplicates and updates read receipts', () => {
    const merged = rules.merge([{id: 1, body: 'old'}, {id: 2, read_at: null}], [{id: 2, read_at: '15.12.2026 12:00'}, {id: 3}]);
    assert.deepEqual(Array.from(merged, m => m.id), [1, 2, 3]);
    assert.match(rules.receipt(merged[1]), /✓✓ Odczytano/);
    assert.equal(rules.receipt({read_at: null}), '✓ Wysłano');
});
test('closed background unfocused and scrolled history never acknowledges unseen messages', () => {
    const messages = [{id: 3, own: false, read_at: null}, {id: 4, own: true}, {id: 5, own: false, read_at: 'read'}];
    const state = {open: true, focused: true, visible: true, bottom: true};
    assert.equal(rules.readId(messages, state), 3);
    for (const key of Object.keys(state)) assert.equal(rules.readId(messages, {...state, [key]: false}), 0);
    assert.equal(rules.readId([{id: 9, own: true}], state), 0);
});
