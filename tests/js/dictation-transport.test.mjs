import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

const source=fs.readFileSync(new URL('../../public/js/dictation-transport.js',import.meta.url),'utf8');
function setup({types=['audio/webm;codecs=opus'],rejectPermission=false,meta=true}={}) {
    const calls=[],timers=new Map(),states=[],texts=[],errors=[],recorders=[];
    let time=0,stopped=0,jobState='queued';
    const track={stop(){stopped++;}},stream={getTracks:()=>[track]};
    class Recorder {
        static isTypeSupported(type){return types.includes(type);}
        constructor(media,options){this.mimeType=options?.mimeType||'audio/mp4';this.state='inactive';recorders.push(this);}
        start(){this.state='recording';}
        stop(){this.state='inactive';this.ondataavailable({data:new Blob(['recording'],{type:this.mimeType})});this.onstop();}
    }
    const window={isSecureContext:true,MediaRecorder:Recorder};
    const navigator={mediaDevices:{getUserMedia:async()=>{if(rejectPermission)throw Object.assign(Error(),{name:'NotAllowedError'});return stream;}}};
    const fetch=async(url,options)=>{
        calls.push({url,options});
        return {ok:true,status:200,json:async()=>url==='/upload'?{status_url:'/status',cancel_url:'/cancel'}:{status:jobState,text:'Przygotuj dokument'}};
    };
    vm.runInNewContext(source,{window,navigator,fetch,AbortController,Blob,FormData:class{append(){}},
        document:{getElementById:()=>({textContent:JSON.stringify({endpoint:'/upload'})}),querySelector:selector=>selector.startsWith('meta')?(meta?{content:'csrf'}:null):{value:'form-csrf'}},
        setTimeout(fn){const id=++time;timers.set(id,fn);return id;},clearTimeout:id=>timers.delete(id),
        setInterval(){return ++time;},clearInterval(){}});
    const control=window.EnesaDictationTransport.start({state:(phase,text)=>states.push({phase,text}),text:text=>texts.push(text),error:text=>errors.push(text)});
    const flush=async()=>{for(let i=0;i<12;i++)await Promise.resolve();};
    return {window,control,calls,states,texts,errors,recorders,flush,timers,get stopped(){return stopped;},
        ready(){jobState='ready';},async poll(){const entry=[...timers].find(([id])=>id>1);if(entry){timers.delete(entry[0]);await entry[1]();await flush();}}};
}

test('WebM and Safari MP4 recordings use the same authenticated server and release the microphone before polling',async()=>{
    for(const types of [['audio/webm;codecs=opus'],['audio/mp4']]){
        const s=setup({types});await s.flush();
        assert.equal(s.recorders[0].mimeType,types[0]);
        assert.equal(s.states.at(-1).phase,'recording');
        s.control.stop();await s.flush();
        assert.equal(s.stopped>0,true);
        assert.equal(s.calls[0].url,'/upload');
        assert.equal(s.calls[0].options.headers['X-CSRF-TOKEN'],'csrf');
        s.ready();await s.poll();
        assert.deepEqual(s.texts,['Przygotuj dokument']);
        assert.equal(s.calls.at(-1).options.method,'DELETE');
    }
});

test('permission denial gives a precise message and cancellation discards late audio without uploading',async()=>{
    const denied=setup({rejectPermission:true});await denied.flush();
    assert.match(denied.errors[0],/Zezwól tej stronie/);
    assert.equal(denied.calls.length,0);
    const cancelled=setup();cancelled.control.cancel();await cancelled.flush();
    assert.equal(cancelled.stopped>0,true);
    assert.equal(cancelled.calls.length,0);
    assert.equal(cancelled.texts.length,0);
});

test('public questionnaire recordings use the existing form CSRF token when no page meta token is present',async()=>{
    const s=setup({meta:false});await s.flush();s.control.stop();await s.flush();
    assert.equal(s.calls[0].options.headers['X-CSRF-TOKEN'],'form-csrf');
});
