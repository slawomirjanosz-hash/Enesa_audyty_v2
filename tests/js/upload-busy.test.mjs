import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const code=readFileSync(new URL('../../public/js/upload-busy.js',import.meta.url),'utf8');
function setup(){
    const events={},frames=[],timers=[];let sent=0;
    const node=()=>({children:[],attributes:{},hidden:false,append(...nodes){this.children.push(...nodes);},setAttribute(name,value){this.attributes[name]=value;},getAttribute(name){return this.attributes[name]??null;},removeAttribute(name){delete this.attributes[name];},dispatchEvent(){this.reset=true;},remove(){this.removed=true;}});
    const pick={disabled:true},status={textContent:'Wysyłanie'},tree=node();tree.querySelector=s=>s.includes('pick')?pick:status;
    const body=node(),document={body,createElement:()=>node(),querySelectorAll:()=>[tree]};
    vm.runInNewContext(code,{document,window:{addEventListener:(name,fn)=>{events[name]=fn;}},requestAnimationFrame:fn=>frames.push(fn),setTimeout:fn=>timers.push(fn),HTMLFormElement:{prototype:{submit(){sent++;}}},Event:class{}});
    const form=node();form.target='';form.matches=()=>true;form.querySelectorAll=()=>[{disabled:false,files:[{size:1024},{size:2048}]}];
    const submit=(extra={})=>{const event={target:form,defaultPrevented:false,preventDefault(){this.defaultPrevented=true;},...extra};events.submit(event);return event;};
    return {overlay:body.children[0],form,submit,events,paint:()=>{while(frames.length)frames.shift()();},fallback:()=>timers.forEach(fn=>fn()),sent:()=>sent,pick,status,tree};
}
test('native upload paints a busy status before sending once without disabling file inputs',()=>{
    const ui=setup(),event=ui.submit();assert.equal(ui.overlay.hidden,false);assert.equal(ui.sent(),0);
    assert.equal(event.defaultPrevented,true);assert.equal(ui.form.attributes['aria-busy'],'true');assert.equal(ui.submit().defaultPrevented,true);
    ui.paint();ui.fallback();assert.equal(ui.sent(),1);
});
test('AJAX cancelled empty-file and new-window submissions keep their original handling',()=>{
    for(const mode of ['cancelled','empty','new-window']){
        const ui=setup();if(mode==='empty')ui.form.querySelectorAll=()=>[];if(mode==='new-window')ui.form.target='_blank';
        ui.submit({defaultPrevented:mode==='cancelled'});ui.paint();assert.equal(ui.overlay.hidden,true);assert.equal(ui.sent(),0);
    }
});
test('submit button values and action overrides survive native submission and are restored on browser back',()=>{
    const ui=setup();ui.form.setAttribute('action','/original');
    ui.submit({submitter:{name:'operation',value:'upload',hasAttribute:key=>key==='formaction',getAttribute:()=>'/chosen'}});
    assert.equal(ui.form.attributes.action,'/chosen');assert.equal(ui.form.children[0].name,'operation');assert.equal(ui.form.children[0].value,'upload');
    ui.paint();assert.equal(ui.sent(),1);ui.events.pagehide();ui.events.pageshow();
    assert.equal(ui.form.attributes.action,'/original');assert.equal(ui.form.children[0].removed,true);
    assert.equal(ui.pick.disabled,false);assert.equal(ui.status.textContent,'');assert.equal(ui.tree.reset,true);assert.equal(ui.form.attributes['aria-busy'],undefined);
    ui.submit();ui.fallback();assert.equal(ui.sent(),2);
});
