import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
const source=fs.readFileSync(new URL('../../public/js/proceeding-picker.js',import.meta.url),'utf8');

function picker(fetcher){
    const timers=new Map(),calls=[];let next=0;
    class Element{
        constructor(tag='div'){this.tagName=tag;this.listeners={};this.attributes={};this.dataset={};this.children=[];this.hidden=false;this.value='';this.textContent='';}
        addEventListener(type,fn){(this.listeners[type]??=[]).push(fn);}
        dispatchEvent(event){for(const fn of this.listeners[event.type]||[])fn(event);return true;}
        setAttribute(name,value){this.attributes[name]=String(value);}
        removeAttribute(name){delete this.attributes[name];}
        append(child){child.parentElement=this;this.children.push(child);}
        replaceChildren(){this.children=[];}
        contains(node){for(let current=node;current;current=current.parentElement)if(current===this)return true;return false;}
        closest(){for(let current=this;current;current=current.parentElement)if(current.dataset.optionIndex!==undefined)return current;return null;}
        scrollIntoView(){}
        focus(){if(document.activeElement!==this){document.activeElement=this;this.dispatchEvent({type:'focus'});}}
    }
    const input=new Element('input'),list=new Element(),status=new Element(),root=new Element();list.id='court-options';list.hidden=true;
    root.dataset={optionsUrl:'/lookup',kind:'court'};root.append(input);root.append(list);root.append(status);
    root.querySelector=selector=>selector==='input'?input:selector==='[role="listbox"]'?list:status;
    const document={activeElement:null,querySelectorAll:()=>[root],createElement:tag=>new Element(tag),listeners:{},addEventListener(type,fn){(this.listeners[type]??=[]).push(fn);}};
    vm.runInNewContext(source,{document,location:{href:'https://example.invalid/case'},URL,AbortController,Event:class{constructor(type,options){this.type=type;Object.assign(this,options);}},setTimeout(fn){const id=++next;timers.set(id,fn);return id;},clearTimeout(id){timers.delete(id);},fetch:async(url,options)=>{calls.push({url,options});return fetcher(url,options);}});
    const run=()=>{const first=timers.entries().next().value;if(!first)return;timers.delete(first[0]);return first[1]();};
    const type=value=>{input.value=value;input.dispatchEvent({type:'input'});};
    const key=value=>{const event={type:'keydown',key:value,preventDefault(){this.prevented=true;}};input.dispatchEvent(event);return event;};
    return{input,list,status,root,document,run,type,key,calls,timers};
}
const response=data=>({ok:true,json:async()=>data});

test('keyboard selection announces options and keeps the selected court without reopening or submitting',async()=>{
    const value='Sąd Okręgowy w Gliwicach';const p=picker(()=>response({suggestions:[{value,detail:'Gliwice · Śląsk'}],total:1}));
    let changed=0;p.input.addEventListener('change',()=>changed++);p.input.focus();await p.run();
    assert.equal(p.input.attributes['aria-expanded'],'true');assert.equal(p.list.children[0].children[0].textContent,value);
    assert.equal(new URL(p.calls[0].url).searchParams.get('kind'),'court');
    assert.equal(p.key('ArrowDown').prevented,true);assert.equal(p.input.attributes['aria-activedescendant'],'court-options-0');
    assert.equal(p.key('Enter').prevented,true);assert.equal(p.input.value,value);assert.equal(p.list.hidden,true);assert.equal(changed,1);assert.equal(p.timers.size,0);
});

test('debouncing and request revisions prevent an older city response from replacing newer matches',async()=>{
    const resolve=[];const p=picker(()=>new Promise(done=>resolve.push(data=>done(response(data)))));
    p.input.focus();const old=p.run();p.type('Warszawa');p.type('Warszawa okręgowy');assert.equal(p.timers.size,1);const recent=p.run();
    assert.equal(p.calls[0].options.signal.aborted,true);
    resolve[1]({suggestions:[{value:'Sąd Okręgowy w Warszawie'}],total:1});await recent;
    resolve[0]({suggestions:[{value:'Sąd Okręgowy w Gliwicach'}],total:1});await old;
    assert.equal(p.list.children[0].children[0].textContent,'Sąd Okręgowy w Warszawie');
});

test('empty results and network failure preserve a manually entered court and normal Enter behavior',async()=>{
    const p=picker(()=>response({suggestions:[],total:0}));p.type('Własna nazwa sądu');p.input.focus();await p.run();
    assert.equal(p.list.hidden,true);assert.match(p.status.textContent,/własną nazwę/);assert.equal(p.key('Enter').prevented,undefined);assert.equal(p.input.value,'Własna nazwa sądu');
    const failed=picker(()=>{throw Error('Offline');});failed.type('Moja nazwa');failed.input.focus();await failed.run();
    assert.equal(failed.input.value,'Moja nazwa');assert.match(failed.status.textContent,/ręcznie/);
});

test('Escape and loss of focus invalidate pending results instead of reopening the list',async()=>{
    let finish;const p=picker(()=>new Promise(resolve=>finish=resolve));p.input.focus();const pending=p.run();p.key('Escape');
    finish(response({suggestions:[{value:'Spóźniona odpowiedź'}],total:1}));await pending;assert.equal(p.list.hidden,true);assert.equal(p.status.textContent,'');
    p.root.dispatchEvent({type:'focusout',relatedTarget:null});assert.equal(p.input.attributes['aria-expanded'],'false');
});

test('pointer selection uses literal text nodes and never interprets suggestion values as HTML',async()=>{
    const value='<img src=x onerror=alert(1)>';const p=picker(()=>response({suggestions:[{value}],total:1}));p.input.focus();await p.run();
    const option=p.list.children[0];assert.equal(option.children[0].tagName,'span');assert.equal(option.children[0].textContent,value);
    p.list.dispatchEvent({type:'click',target:option.children[0]});assert.equal(p.input.value,value);assert.equal(p.list.hidden,true);
});
