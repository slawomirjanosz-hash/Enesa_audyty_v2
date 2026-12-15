import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

function fixture() {
    const listeners = {}, calls = [], applied = [], errors = [];
    let response = {ok:true,status:200,json:async()=>({project_tasks:[{id:'task-1',start:'2026-05-01'}]})};
    let visible = true, modal = false;
    const surface = {classList:{toggle(){}},getClientRects:()=>visible?[{}]:[]};
    const button = {addEventListener:(type,fn)=>listeners[type]=fn,disabled:true};
    const window = {};
    vm.runInNewContext(readFileSync(new URL('../../public/js/project-gantt-undo.js',import.meta.url),'utf8'), {
        window, document:{addEventListener:(type,fn)=>listeners[type]=fn,querySelector:()=>modal?{}:null},
        fetch:async(url,options)=>{calls.push(JSON.parse(options.body));return response;},
    });
    const history=window.ProjectGanttUndo.create({button,surface,table:surface,url:'/undo',csrf:'csrf',apply:rows=>applied.push(rows),onError:error=>errors.push(error.message)});
    const key = (props={}) => {
        const event={ctrlKey:true,key:'z',target:{closest:()=>null},preventDefault(){this.prevented=true;},...props};
        listeners.keydown(event);return event;
    };
    return {batch:window.ProjectGanttUndo.batch,history,button,calls,applied,errors,key,click:()=>listeners.click(),hide:()=>visible=false,modal:()=>modal=true,fail:()=>response={ok:false,status:409,json:async()=>({message:'Zmieniono etap'})}};
}

test('button undoes successful operations in reverse order and stops when empty', async()=>{
    const f=fixture();
    assert(f.button.disabled);
    f.history.remember('first');f.history.remember('second');
    await f.click();await f.click();await f.click();
    assert.deepEqual(f.calls,[{tokens:['second']},{tokens:['first']}]);
    assert.equal(f.applied.length,2);assert(f.button.disabled);
});

test('Ctrl Z waits for the pending save so the saved operation can be reverted', async()=>{
    const f=fixture();let finish;
    const saving=f.history.run(async()=>{await new Promise(resolve=>finish=resolve);f.history.remember('saved');});
    await Promise.resolve();
    assert(f.key().prevented);assert.equal(f.calls.length,0);
    finish();await saving;await new Promise(resolve=>setImmediate(resolve));
    assert.deepEqual(f.calls,[{tokens:['saved']}]);assert(f.button.disabled);
});

test('text input modal hidden tab native undo and redo shortcut are left alone', async()=>{
    for (const props of [{target:{closest:()=>({})}},{shiftKey:true},{altKey:true},{defaultPrevented:true},{isComposing:true},{key:'a'}]) {
        const f=fixture();f.history.remember('one');assert(!f.key(props).prevented);assert.equal(f.calls.length,0);
    }
    const hidden=fixture();hidden.history.remember('one');hidden.hide();assert(!hidden.key().prevented);
    const modal=fixture();modal.history.remember('one');modal.modal();assert(!modal.key().prevented);
    assert(!fixture().key().prevented);
});

test('failed save does not poison the queue and conflicts clear stale undo history', async()=>{
    const f=fixture();
    await assert.rejects(f.history.run(async()=>{throw new Error('Zapis nieudany');}));
    await f.history.run(async()=>f.history.remember('valid'));
    f.fail();await f.click();
    assert.deepEqual(f.errors,['Zmieniono etap']);assert(f.button.disabled);assert.equal(f.applied.length,0);
});


test('all bar callbacks from one drag become one atomic undo request', async()=>{
    const f=fixture(),saved=[];
    const save=f.batch(async changes=>{saved.push(Array.from(changes,item=>item.id));f.history.remember(changes.map(item=>item.id));});
    await Promise.all([save({id:'parent'}),save({id:'child'}),save({id:'child'})]);
    await f.click();
    assert.deepEqual(saved,[['parent','child']]);
    assert.deepEqual(f.calls,[{tokens:['parent','child']}]);
    assert(f.button.disabled);
});
