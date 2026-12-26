import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../public/js/permission-access-mode.js', import.meta.url), 'utf8');

function setup(initial = false) {
    const make = () => {
        const listeners = {}, formListeners = {}, full = {checked:initial,value:'system.full_access'}, read = {checked:initial,value:'system.full_read_only'}, note = {};
        const root = {querySelector:selector=>selector.includes('system.full_access')?full:selector.includes('system.full_read_only')?read:note,
            addEventListener(name,fn){listeners[name]=fn;},closest:()=>({addEventListener(name,fn){formListeners[name]=fn;}})};
        return {root,full,read,note,listeners,formListeners};
    };
    const a=make(),b=make(),timers=[],window={setTimeout(fn){timers.push(fn);}};
    vm.runInNewContext(source,{window,document:{querySelectorAll:()=>[a.root,b.root]}});
    return {a,b,timers,window};
}

test('choosing either access mode clears only the opposite option in that same form',()=>{
    const {a,b}=setup();
    a.read.checked=true;
    a.full.checked=true;
    a.listeners.change({target:a.full});
    assert.equal(a.full.checked,true);
    assert.equal(a.read.checked,false);
    assert.equal(b.full.checked,false);
    a.read.checked=true;
    a.listeners.change({target:a.read});
    assert.equal(a.full.checked,false);
    assert.equal(a.read.checked,true);
    a.read.checked=false;
    a.listeners.change({target:a.read});
    assert.equal(a.full.checked,false);
    assert.equal(a.read.checked,false);
});

test('initial copying and resetting a legacy conflicting set retain read only access with a clear warning',()=>{
    const {a,window,timers}=setup(true);
    assert.equal(a.full.checked,false);
    assert.equal(a.read.checked,true);
    assert.equal(a.note.hidden,false);
    assert.match(a.note.textContent,/pozostawiono tylko odczyt/);
    a.full.checked=true;
    window.PermissionAccessMode.normalize(a.root);
    assert.equal(a.full.checked,false);
    a.formListeners.reset();
    a.full.checked=true;
    timers.shift()();
    assert.equal(a.full.checked,false);
    assert.equal(a.read.checked,true);
});
