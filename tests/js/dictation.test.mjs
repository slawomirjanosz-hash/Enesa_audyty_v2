import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';

const source = readFileSync(new URL('../../public/js/dictation.js', import.meta.url), 'utf8');
function setup({supported = true, secure = true} = {}) {
    let document, observer;
    const listeners = {}, windowListeners = {}, instances = [], timers = new Map();
    let timerId = 0;
    class Element {
        constructor(tag) {
            this.tagName = tag.toUpperCase(); this.children = []; this.attributes = {}; this.listeners = {};
            this.style = {}; this.hidden = false; this.isConnected = true; this.disabled = false; this.readOnly = false;
            this.value = ''; this.selectionStart = this.selectionEnd = 0; this.maxLength = -1;
            this.name = 'description'; this.id = ''; this.autocomplete = ''; this.inputMode = '';
            const classes = new Set(); this.classList = {add: x => classes.add(x), remove: x => classes.delete(x)};
        }
        setAttribute(name, value) {this.attributes[name] = value;}
        getAttribute(name) {return this.attributes[name] ?? null;}
        addEventListener(name, fn) {this.listeners[name] = fn;}
        append(...nodes) {for (const node of nodes) {node.parentElement = this; this.children.push(node);}}
        contains(node) {return this === node || this.children.some(c => c.contains(node));}
        matches(selector) {
            if (selector === ':disabled') return this.disabled;
            if (selector === ':popover-open') return false;
            if (selector === 'input,textarea') return ['INPUT', 'TEXTAREA'].includes(this.tagName);
            return ['INPUT','TEXTAREA'].includes(this.tagName) || this.editable;
        }
        closest(selector) {
            if (selector === '.ql-container') return this.quillContainer || null;
            if (selector === 'dialog[open]') return this.dialog || null;
            if (selector.startsWith('[inert]')) return this.blocked || this.hidden ? {} : null;
            return this;
        }
        getClientRects() {return this.isConnected && !this.hidden ? [{}] : [];}
        getBoundingClientRect() {return {left: parseFloat(this.style.left) || 10, top: parseFloat(this.style.top) || 20, right: 410, bottom: 120, height: 100};}
        get offsetWidth() {return 30;}
        get offsetHeight() {return 30;}
        setSelectionRange(start, end) {this.selectionStart = start; this.selectionEnd = end;}
        dispatchEvent(event) {event.target = this; this.inputEvents = (this.inputEvents || 0) + 1; listeners[event.type]?.(event);}
    }
    document = {readyState: 'complete', body: new Element('body'), hidden: false,
        createElement: tag => new Element(tag), addEventListener: (name, fn) => {listeners[name] = fn;}};
    const window = {isSecureContext: secure, innerWidth: 1000, innerHeight: 800, addEventListener: (name, fn) => {windowListeners[name] = fn;}};
    window.EnesaDictationTransport = {
        supported:()=>supported && secure,
        start(callbacks){
            const recording={callbacks,stopped:0,aborted:0,stop(){this.stopped++;callbacks.state('processing','Rozpoznawanie…');},cancel(){this.aborted++;}};
            instances.push(recording);
            callbacks.state('recording','Nagrywanie…');
            return recording;
        }
    };
    vm.runInNewContext(source, {window, document, getComputedStyle: () => ({visibility: 'visible'}),
        Event: class {constructor(type) {this.type = type;}},
        MutationObserver: class {constructor(fn) {observer = fn;} observe() {}},
        setTimeout: fn => {const id = ++timerId; timers.set(id, fn); return id;}, clearTimeout: id => timers.delete(id)});
    const dock = document.body.children[0], [button, status] = dock.children;
    const field = (value = '') => {const input = new Element('textarea'); input.value = value; input.setSelectionRange(value.length, value.length); return input;};
    const focus = input => listeners.focusin({target: input});
    const click = () => button.listeners.click({preventDefault() {}, stopPropagation() {}});
    const result = (recording, texts) => {
        const final=texts.filter(([text,ready])=>ready).map(([text])=>text).join(' ');
        if(final)recording.callbacks.text(final);
    };
    return {window, document, listeners, windowListeners, instances, dock, button, status, field, focus, click, result, mutate: () => observer(), timers};
}

test('dictation starts only on click and inserts final Polish speech once at the cursor with normal input events', () => {
    const ui = setup(), field = ui.field('Stary opis'); ui.focus(field);
    assert.equal(ui.instances.length, 0); ui.click();
    const speech = ui.instances[0];
    ui.result(speech, [['nowe dane', false]]); assert.equal(field.value, 'Stary opis');
    ui.result(speech, [['nowe dane', true]]); ui.result(speech, [['nowe dane', true]]);
    assert.equal(field.value, 'Stary opis nowe dane'); assert.equal(field.inputEvents, 1);
    ui.click();const next=ui.instances[1];ui.click();
    assert.equal(next.stopped,1);
    assert.equal(ui.button.attributes['aria-busy'],'true');
    ui.result(next, [['kolejny fragment', true]]);
    assert.equal(field.value, 'Stary opis nowe dane kolejny fragment');
    assert.equal(ui.button.attributes['aria-pressed'], 'false');
    assert.equal(ui.button.attributes['aria-busy'],'false');
});

test('selection replacement preserves surrounding text and never interprets speech as markup', () => {
    const ui = setup(), field = ui.field('Pierwszy stary ostatni');
    field.setSelectionRange(9, 14); ui.focus(field); ui.click();
    ui.result(ui.instances[0], [['<script>nowy</script>', true]]);
    assert.equal(field.value, 'Pierwszy <script>nowy</script> ostatni');
});

test('length limits and external edits preserve data and terminate the recognition session', () => {
    const ui = setup(), field = ui.field('Opis'); field.maxLength = 6; ui.focus(field); ui.click();
    ui.result(ui.instances[0], [['za długi tekst', true]]);
    assert.equal(field.value, 'Opis'); assert.equal(ui.instances[0].aborted, 1);
    field.maxLength = -1; ui.click(); field.value = 'Ręczna poprawka';
    ui.result(ui.instances[1], [['spóźniona mowa', true]]);
    assert.equal(field.value, 'Ręczna poprawka');
});

test('changing fields discards late results and cannot start dictation in protected or numeric fields', () => {
    const ui = setup(), first = ui.field('A'), second = ui.field('B'); ui.focus(first); ui.click();
    const old = ui.instances[0]; ui.focus(second); ui.result(old, [['stary wynik', true]]);
    assert.equal(first.value, 'A'); assert.equal(second.value, 'B');
    for (const blocked of [field => {field.readOnly = true;}, field => {field.disabled = true;}, field => {field.blocked = true;}, field => {field.name = 'api_key';}, field => {field.autocomplete = 'one-time-code';}, field => {field.inputMode = 'numeric';}]) {
        const field = ui.field(); field.tagName = 'INPUT'; blocked(field); ui.focus(field);
        assert.equal(ui.dock.hidden, true);
    }
});

test('permission failure unsupported browsers and insecure origins give actionable feedback without altering data', () => {
    const ui = setup(), field = ui.field('Zapisane'); ui.focus(field); ui.click();
    ui.instances[0].callbacks.error('Zezwól tej stronie na dostęp do mikrofonu.');
    assert.match(ui.status.textContent, /Zezwól/); assert.equal(field.value, 'Zapisane');
    for (const options of [{supported: false}, {secure: false}]) {
        const fallback = setup(options); fallback.focus(fallback.field()); fallback.click();
        assert.equal(fallback.instances.length, 0); assert.match(fallback.status.textContent, /HTTPS/);
    }
});

test('manual editing reset submission hidden pages and removed or locked fields stop recording', () => {
    for (const stop of [ui => ui.listeners.input({target: ui.input}), ui => ui.listeners.reset(), ui => ui.listeners.submit(), ui => {ui.document.hidden = true; ui.listeners.visibilitychange();}, ui => {ui.input.isConnected = false; ui.mutate();}, ui => {ui.input.readOnly = true; ui.mutate();}, ui => ui.windowListeners.pagehide()]) {
        const ui = setup(); ui.input = ui.field('Zachowaj'); ui.focus(ui.input); ui.click();
        stop(ui); ui.result(ui.instances[0], [['nie dopisuj', true]]);
        assert.equal(ui.instances[0].aborted, 1); assert.equal(ui.input.value, 'Zachowaj');
    }
});

test('rich text uses the editor API as plain user input and retains its change listeners', () => {
    const ui = setup(), field = ui.field(); field.tagName = 'DIV'; field.editable = true; field.quillContainer = {};
    let value = 'Opis\n', source, selection;
    ui.window.Quill = {find: () => ({getText: () => value, getLength: () => value.length, getSelection: () => ({index: 4, length: 0}),
        insertText: (index, text, by) => {value = value.slice(0, index) + text + value.slice(index); source = by;},
        setSelection: (index, length) => {selection = [index, length];}})};
    ui.focus(field); ui.click(); ui.result(ui.instances[0], [['nowa treść', true]]);
    assert.equal(value, 'Opis nowa treść\n'); assert.equal(source, 'user'); assert.deepEqual(selection, [15, 0]);
});

test('saving the active form waits for transcription instead of silently discarding the recording',()=>{
    const ui=setup(),field=ui.field('Opis');ui.focus(field);ui.click();
    let prevented=false;
    ui.listeners.submit({target:{contains:node=>node===field},preventDefault(){prevented=true;},stopImmediatePropagation(){}});
    assert.equal(prevented,true);
    assert.equal(ui.instances[0].stopped,1);
    assert.match(ui.status.textContent,/Zaczekaj na tekst/);
    ui.result(ui.instances[0],[['gotowy dokument',true]]);
    assert.equal(field.value,'Opis gotowy dokument');
});
