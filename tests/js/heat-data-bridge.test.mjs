import {test} from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const code=readFileSync(new URL('../../public/js/internal-application-state-host.js',import.meta.url),'utf8');
test('annual bridge accepts only its own sandbox and fixed authenticated data endpoints',async()=>{
 const handlers=[],replies=[],calls=[],child={postMessage:r=>replies.push(r)},frame={contentWindow:child,dataset:{stateKey:'user-1-app-3',weatherUrl:'https://enesa.test/internal-applications/3/data/weather',priceUrl:'https://enesa.test/internal-applications/3/data/certificate-price'}};
 const ctx={URL,AbortSignal,location:{href:'https://enesa.test/internal-applications/3',origin:'https://enesa.test'},window:{addEventListener:(name,fn)=>handlers.push(fn)},document:{getElementById:id=>id==='internalApplicationFrame'?frame:{textContent:''}},fetch:async(url,options)=>{calls.push({url,options});return{ok:true,json:async()=>({provider:'NASA POWER'})};},localStorage:{getItem:()=>null,setItem(){}}};
 vm.runInNewContext(code,ctx);
 const message={channel:'enesa.heat-data.v1',id:'year-1',action:'weather',payload:{latitude:54.176,longitude:15.576,year:2025,url:'https://evil.test/secrets'}};
 for(const handler of handlers)await handler({source:{},data:message});assert.equal(calls.length,0);
 for(const handler of handlers)await handler({source:child,data:{...message,action:'fetch',url:'https://evil.test'}});assert.equal(calls.length,0);
 for(const handler of handlers)await handler({source:child,data:{...message,payload:{latitude:'NaN',longitude:15,year:2025}}});assert.equal(calls.length,0);assert.equal(replies.at(-1).ok,false);
 for(const handler of handlers)await handler({source:child,data:message});assert.equal(calls.length,1);const url=new URL(calls[0].url);assert.equal(url.origin,'https://enesa.test');assert.equal(url.pathname,'/internal-applications/3/data/weather');assert.equal(url.searchParams.get('year'),'2025');assert.equal(url.searchParams.has('url'),false);assert.equal(calls[0].options.credentials,'same-origin');assert.equal(replies.at(-1).ok,true);
 frame.dataset.priceUrl='https://evil.test/read';for(const handler of handlers)await handler({source:child,data:{...message,action:'price'}});assert.equal(calls.length,1);
});
