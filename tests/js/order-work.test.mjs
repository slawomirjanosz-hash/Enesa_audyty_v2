import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source=fs.readFileSync(new URL('../../public/js/order-work.js',import.meta.url),'utf8');

function workScreen(globalList=false,initialBusy=false) {
    let timerId=0, submit;
    const timers=new Map(), calls=[], events=[];
    const button={disabled:initialBusy,dataset:{receiving:initialBusy?'1':'0'},setAttribute(name,value){this[name]=value;}}, spinner={hidden:!initialBusy}, note={};
    const editor={value:'Moja niezapisana odpowiedź'};
    const threads={replaceWith(updated){this.updated=updated;}};
    const replacement={id:'new-threads'};
    const form={action:'/receive',querySelector:selector=>selector==='[data-mail-receive-button]'?button:spinner,
        addEventListener(name,fn){if(name==='submit')submit=fn;}};
    const activity={outerHTML:'unchanged'};
    const root={isConnected:true,dataset:{workPoll:'/status'},querySelector:()=>activity};
    const document={hidden:false,
        querySelector:selector=>({'[data-order-work]':root,'[data-mail-receive]':form,'[data-mail-receive-status]':note,'[data-mail-threads]':globalList?threads:null}[selector]||null),
        createElement:()=>({content:{querySelector:selector=>selector==='[data-mail-threads]'?replacement:activity}}),
        dispatchEvent(event){events.push(event);}};
    const state={receive:{status:'running',busy:true,allowed:true,label:'Odbieranie poczty…',revision:'a'},activity_html:'busy'};
    let fail=false, denied=false;
    const fetch=async(url,options)=>{
        calls.push({url,options});
        if(fail)throw Error('Network failed');
        if(denied)return {ok:false,status:403};
        return {ok:true,status:options.method==='POST'?202:200,json:async()=>state,text:async()=>'<section>New threads</section>'};
    };
    vm.runInNewContext(source,{document,fetch,FormData:class{},CustomEvent:class{constructor(type,options){this.type=type;this.detail=options.detail;}},
        window:{location:{href:'/mail?page=1'},setTimeout(fn){const id=++timerId;timers.set(id,fn);return id;},clearTimeout(id){timers.delete(id);}}});
    return {button,spinner,note,editor,state,calls,events,threads,replacement,document,
        submit:()=>submit({preventDefault(){}}),
        async next(){const [id,fn]=timers.entries().next().value;timers.delete(id);await fn();},
        fail(){fail=true;},deny(){denied=true;},timers};
}

test('receive locks repeated clicks shows live work then refreshes correspondence without losing unsent text',async()=>{
    const s=workScreen();
    await s.submit();
    await s.submit();
    assert.equal(s.calls.filter(c=>c.options.method==='POST').length,1);
    assert.equal(s.button.disabled,true);
    assert.equal(s.spinner.hidden,false);
    await s.next();
    assert.equal(s.button['aria-busy'],'true');
    s.state.receive={status:'ready',busy:false,allowed:true,label:'Sprawdzono skrzynki',revision:'b'};
    await s.next();
    assert.equal(s.button.disabled,false);
    assert.equal(s.spinner.hidden,true);
    assert.equal(s.events[0].type,'orders:mail-received');
    assert.equal(s.events[0].detail.confirmed,true);
    assert.equal(s.editor.value,'Moja niezapisana odpowiedź');
});

test('the mail overview refreshes actual thread HTML after receipt without reloading the application',async()=>{
    const s=workScreen(true);
    await s.submit();
    s.state.receive={status:'ready',busy:false,allowed:true,label:'Sprawdzono',revision:'b'};
    await s.next();
    assert.equal(s.threads.updated,s.replacement);
    assert.equal(s.calls.at(-1).url,'/mail?page=1');
});

test('opening correspondence during an existing receipt still refreshes mail if it finishes before the first poll',async()=>{
    const s=workScreen(false,true);
    s.state.receive={status:'ready',busy:false,allowed:true,label:'Sprawdzono',revision:'b'};
    await s.next();
    assert.equal(s.events[0].detail.confirmed,true);
    assert.equal(s.button.disabled,false);
});

test('failed or interrupted checks never announce successful receipt and retain edited text',async()=>{
    const s=workScreen();
    await s.submit();
    s.fail();
    await s.next();
    assert.equal(s.events.length,0);
    assert.equal(s.button.disabled,true);
    assert.match(s.note.textContent,/Nie można teraz potwierdzić/);
    assert.equal(s.editor.value,'Moja niezapisana odpowiedź');
    const failed=workScreen();
    await failed.submit();
    failed.state.receive={status:'failed',busy:false,allowed:true,label:'Błąd odbioru',revision:'b'};
    await failed.next();
    assert.equal(failed.events[0].detail.confirmed,false);
    assert.equal(failed.note.textContent,'Błąd odbioru');
});

test('hidden pages pause work polling and revoked access stops it',async()=>{
    const hidden=workScreen();
    hidden.document.hidden=true;
    await hidden.next();
    assert.equal(hidden.calls.length,0);
    const denied=workScreen();
    denied.deny();
    await denied.next();
    assert.equal(denied.timers.size,0);
    assert.equal(denied.spinner.hidden,true);
    assert.equal(denied.button.disabled,true);
    assert.match(denied.note.textContent,/dostęp do poczty/);
});
