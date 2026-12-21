import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';

test('recipient search handles Polish names and multiple terms while preserving selected grants', () => {
    const people = [
        {textContent: 'Łukasz Żółć Dostęp do odczytu', hidden: false, checked: true},
        {textContent: 'Anna Nowak Standardowy dostęp', hidden: false, checked: false},
    ];
    let search;
    const input = {value: '', addEventListener: (event, listener) => {if (event === 'input') search = listener;}, closest: () => ({querySelectorAll: () => people})};
    const document = {querySelectorAll: selector => selector === '[data-document-share-search]' ? [input] : []};
    vm.runInNewContext(readFileSync('public/js/document-tree.js', 'utf8'), {window: {}, document});
    input.value = 'zolc luk'; search();
    assert.deepEqual(people.map(person => person.hidden), [false, true]);
    input.value = 'Nowak'; search();
    assert.deepEqual(people.map(person => person.hidden), [true, false]);
    assert.equal(people[0].checked, true);
    input.value = ''; search();
    assert.deepEqual(people.map(person => person.hidden), [false, false]);
});
