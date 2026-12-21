import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const code = readFileSync(new URL('../../public/js/image-preview.js',import.meta.url),'utf8');
function setup() {
    const listeners = {}, windowEvents = {}, requests = [], revoked = [];
    let serial = 0;
    const node = (extra = {}) => ({dataset:{}, hidden:false, disabled:false, style:{}, listeners:{},
        setAttribute(name,value){this[name]=value;}, removeAttribute(name){delete this[name];},
        addEventListener(name,fn){this.listeners[name]=fn;}, focus(){document.activeElement=this;}, ...extra});
    const image=node(),status=node(),title=node(),counter=node(),previous=node(),next=node(),close=node(),download=node(),stage=node();
    const elements={'[data-image-display]':image,'[data-image-status]':status,'#image-modal-title':title,'[data-image-counter]':counter,'[data-image-previous]':previous,'[data-image-next]':next,'[data-image-close]':close,'[data-image-download]':download,'[data-image-stage]':stage};
    const modal=node({style:{display:'none'},querySelector:selector=>elements[selector]});
    const links=[0,1,2].map(i=>node({href:`https://app.test/documents/${i}`,dataset:{imageFormat:i===2?'heic':'png',imageTitle:`Zdjęcie ${i}`},textContent:'',getClientRects:()=>[{}],closest:()=>null,hasAttribute:()=>false}));
    links[2].dataset.imageSource='https://app.test/documents/2?preview=image&signature=valid';
    const table={querySelectorAll:()=>links};
    links.forEach(link=>link.closest=selector=>selector.startsWith('table')?table:null);
    const document={activeElement:null,getElementById:()=>modal,addEventListener:(name,fn)=>{listeners[name]=fn;}};
    class TestURL extends URL {static createObjectURL(){return 'blob:test-'+(++serial);}static revokeObjectURL(url){revoked.push(url);}}
    vm.runInNewContext(code,{document,window:{addEventListener:(name,fn)=>{windowEvents[name]=fn;}},location:{href:'https://app.test/documents',origin:'https://app.test'},URL:TestURL,Blob,AbortController,
        fetch:(url,options)=>new Promise(resolve=>requests.push({url,options,resolve}))});
    const click=(index,extra={})=>{let prevented=false;listeners.click({target:{closest:()=>links[index]},preventDefault(){prevented=true;},...extra});return prevented;};
    const finish=async(index,ok=true,statusCode=200)=>{requests[index].resolve({ok,status:statusCode,redirected:false,blob:async()=>new Blob(['bytes'])});await new Promise(resolve=>setImmediate(resolve));};
    return {image,status,title,counter,previous,next,close,download,stage,modal,links,listeners,windowEvents,requests,revoked,document,click,finish};
}
test('gallery follows table order skips filtered images and uses protected original and signed preview URLs',async()=>{
    const ui=setup();ui.links[1].getClientRects=()=>[];assert.equal(ui.click(0),true);
    assert.equal(ui.counter.textContent,'1 / 2');assert.equal(ui.status.dataset.loading,'true');
    assert.equal(ui.requests[0].options.credentials,'same-origin');await ui.finish(0);ui.image.onload();
    assert.equal(ui.image.hidden,false);assert.equal(ui.status.hidden,true);assert.equal(ui.download.href,ui.links[0].href);
    ui.next.listeners.click();assert.equal(ui.counter.textContent,'2 / 2');assert.equal(ui.requests[1].url,ui.links[2].dataset.imageSource);
    assert.equal(ui.download.href,ui.links[2].href);assert.equal(ui.next.disabled,true);assert.equal(ui.revoked.length,1);
});
test('rapid navigation and closing abort requests and ignore all late responses',async()=>{
    const ui=setup();ui.click(0);ui.next.listeners.click();assert.equal(ui.requests[0].options.signal.aborted,true);
    await ui.finish(0);assert.equal(ui.image.src,undefined);await ui.finish(1);const saved=ui.image.src;
    ui.next.listeners.click();ui.close.listeners.click();await ui.finish(2);
    assert.equal(ui.modal.style.display,'none');assert.equal(ui.image.src,undefined);assert.ok(ui.revoked.includes(saved));assert.equal(ui.document.activeElement,ui.links[0]);
});
test('permission failures and unreadable images clear the spinner and allow moving on without downloading',async()=>{
    const ui=setup();ui.click(0);await ui.finish(0,false,403);assert.match(ui.status.textContent,/dostępu/);assert.equal(ui.status.dataset.loading,'false');
    ui.next.listeners.click();await ui.finish(1);ui.image.onerror();assert.match(ui.status.textContent,/uszkodzony/);assert.equal(ui.image.hidden,true);
    ui.next.listeners.click();assert.equal(ui.requests.length,3);
});
test('keyboard arrows swipe and Escape work without intercepting modified download clicks',()=>{
    const ui=setup();assert.equal(ui.click(0,{ctrlKey:true}),false);assert.equal(ui.requests.length,0);ui.click(1);
    const key=value=>ui.windowEvents.keydown({key:value,preventDefault(){},stopPropagation(){}});
    key('ArrowLeft');assert.equal(ui.counter.textContent,'1 / 3');key('ArrowLeft');assert.equal(ui.requests.length,2);
    ui.stage.listeners.pointerdown({pointerType:'touch',clientX:200,clientY:100});ui.stage.listeners.pointerup({clientX:80,clientY:110});
    assert.equal(ui.counter.textContent,'2 / 3');key('Escape');assert.equal(ui.modal.style.display,'none');
});
