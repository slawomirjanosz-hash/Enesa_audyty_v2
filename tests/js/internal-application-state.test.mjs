import {test} from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';

const code=readFileSync(new URL('../../public/js/internal-application-state-host.js',import.meta.url),'utf8');
function host(user=7,app=3,storage=new Map()) {
    let receive;
    const replies=[],status={textContent:''},child={postMessage:message=>replies.push(message)};
    const frame={contentWindow:child,dataset:{stateKey:`enesa:internal-application:v1:${user}:${app}`}};
    const context={window:{addEventListener:(name,fn)=>{receive=fn;}},document:{getElementById:id=>id==='internalApplicationFrame'?frame:status},localStorage:{getItem:key=>storage.get(key)??null,setItem:(key,value)=>storage.set(key,value)}};
    vm.runInNewContext(code,context);
    const send=(action,state,source=child,extra={})=>receive({source,data:{channel:'enesa.internal-app-state.v1',id:'request-1',action,state,...extra}});
    return{send,replies,status,storage,child,context};
}
test('sandbox can remember its own state without access to parent storage or arbitrary keys',()=>{
    const h=host();h.send('write',{version:1,kind:'custom',payload:{flow:123} },h.child,{key:'foreign-secret'});
    assert.equal(h.storage.size,1);assert.ok(h.storage.has('enesa:internal-application:v1:7:3'));
    h.send('read');assert.equal(h.replies.at(-1).state.payload.flow,123);
    assert.equal(h.replies.at(-1).ok,true);
});
test('state is isolated by authenticated user and application',()=>{
    const first=host();first.send('write',{version:1,kind:'form',payload:[]});
    const otherUser=host(8,3,first.storage);otherUser.send('read');assert.equal(otherUser.replies.at(-1).state,null);
    const otherApp=host(7,4,first.storage);otherApp.send('read');assert.equal(otherApp.replies.at(-1).state,null);
    const original=host(7,3,first.storage);original.send('read');assert.equal(original.replies.at(-1).state.kind,'form');
});
test('messages from other frames and unsupported operations are ignored',()=>{
    const h=host();h.send('write',{version:1,kind:'form',payload:[]},{postMessage(){}});
    h.send('write',{version:1,kind:'form',payload:[]},h.child,{channel:'other'});
    h.send('delete',{version:1,kind:'form',payload:[]});h.send('write',{version:1,kind:'script',payload:[]});
    assert.equal(h.storage.size,0);assert.equal(h.replies.length,0);
});
test('oversized state, corrupt cache and blocked storage fail without claiming a successful save',()=>{
    const h=host();h.send('write',{version:1,kind:'custom',payload:'x'.repeat(2*1024*1024)});
    assert.equal(h.storage.size,0);assert.equal(h.replies.at(-1).ok,false);
    h.storage.set('enesa:internal-application:v1:7:3','invalid-json');h.send('read');assert.equal(h.replies.at(-1).ok,false);
    h.context.localStorage.setItem=()=>{throw Error('quota');};h.send('write',{version:1,kind:'form',payload:[]});
    assert.equal(h.replies.at(-1).ok,false);assert.match(h.status.textContent,/niedostępny/);
});

