import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

function fixture() {
    const listeners = {}, classes = new Set();
    let taskHit = false;
    const surface = {
        clientWidth: 700, clientHeight: 400, scrollLeft: 200, scrollTop: 150, isConnected: true,
        classList: {add: name => classes.add(name), remove: name => classes.delete(name)},
        getBoundingClientRect: () => ({left: 0, top: 0}),
        querySelectorAll: () => taskHit ? [{getBoundingClientRect: () => ({left: 50, top: 50, right: 200, bottom: 100})}] : [],
        contains: target => target === empty,
    };
    const empty = {closest: selector => selector.startsWith('#') ? surface : null};
    const document = {readyState: 'complete', documentElement: {}, querySelectorAll: () => [surface], addEventListener: (type, cb) => listeners[type] = cb};
    vm.runInNewContext(readFileSync(new URL('../../public/js/gantt-pan.js', import.meta.url), 'utf8'), {document, window: {addEventListener() {}}, MutationObserver: class {observe() {}}});
    function event(type, props = {}) {
        const event = {target: empty, button: 0, buttons: 1, clientX: 300, clientY: 200, preventDefault() {this.prevented = true;}, stopPropagation() {}, ...props};
        listeners[type](event);
        return event;
    }
    return {surface, classes, event, taskHit: () => taskHit = true};
}

test('empty chart pans both axes in either direction and suppresses accidental click', () => {
    const {surface, classes, event} = fixture();
    assert(classes.has('gantt-pan-surface'));
    event('mousedown');
    event('mousemove', {clientX: 250, clientY: 160});
    assert.equal(surface.scrollLeft, 250);
    assert.equal(surface.scrollTop, 190);
    assert(classes.has('gantt-panning'));
    event('mousemove', {clientX: 340, clientY: 230});
    assert.equal(surface.scrollLeft, 160);
    assert.equal(surface.scrollTop, 120);
    event('mouseup');
    assert(!classes.has('gantt-panning'));
    assert(event('click').prevented);
});

test('bars handles controls scrollbars and secondary mouse retain their interactions', () => {
    for (const props of [{button: 2}, {clientX: 705}, {clientY: 405}, {target: {closest: selector => selector.startsWith('#') ? surface : {}}}]) {
        var {surface, event} = fixture();
        event('mousedown', props);
        event('mousemove', {clientX: 100, clientY: 100});
        assert.equal(surface.scrollLeft, 200);
    }
    const f = fixture();
    f.taskHit();
    f.event('mousedown', {clientX: 100, clientY: 75});
    f.event('mousemove');
    assert.equal(f.surface.scrollLeft, 200);
});

test('small movement and released mouse do not pan', () => {
    const {surface, event} = fixture();
    event('mousedown');
    event('mousemove', {clientX: 302, clientY: 201});
    assert.equal(surface.scrollLeft, 200);
    event('mousemove', {buttons: 0, clientX: 100});
    assert.equal(surface.scrollLeft, 200);
});
