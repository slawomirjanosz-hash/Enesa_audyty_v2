import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';

const code = readFileSync(new URL('../../public/js/document-move.js', import.meta.url), 'utf8');
function fixture({workspace = 'projects-1', folderId = '2', ok = true, failed = false} = {}) {
    const calls = [], locations = [], status = {textContent:''};
    const node = dataset => ({dataset, events:{}, classes:new Set(), addEventListener(event, fn) {this.events[event] = fn;}, get classList() {return {add:name=>this.classes.add(name),remove:name=>this.classes.delete(name)};}});
    const row = node({documentMoveWorkspace:'projects-1', documentMoveFolder:'1', documentMoveUrl:'/projects/1/documents/3/folder', documentMoveField:'project_document_folder_id', documentMoveName:'Model.nwd'});
    const folder = node({documentDropWorkspace:workspace, documentDropFolder:folderId});
    folder.closest = () => ({querySelector:()=>status}); folder.contains = target => target === folder;
    folder.dispatchEvent = () => {}; folder.parentElement = null;
    const document = {querySelectorAll:s=>s.includes('drop-workspace')?[folder]:[row], querySelector:()=>({content:'csrf-test'})};
    vm.runInNewContext(code, {document, window:{location:{assign:url=>locations.push(url)},alert:()=>{}}, Event:class{}, fetch:async(url, options)=>{
        calls.push({url, options}); if(failed) throw new Error('Brak połączenia');
        return {ok,status:ok?200:403,json:async()=>ok?{redirect:'/projects/1?tab=documents'}:{message:'Brak uprawnień'}};
    }});
    const event = (target = folder) => ({target:{closest:()=>target},dataTransfer:{setData(){}},preventDefault(){this.prevented=true;},stopPropagation(){}});
    const start = () => row.events.dragstart(event(null));
    return {row, folder, status, calls, locations, event, start};
}
test('dropping on a different folder sends one scoped PATCH and reopens destination', async () => {
    const f = fixture(); f.start();
    const hover = f.event(); f.folder.events.dragover(hover);
    assert.equal(hover.prevented,true); assert.equal(f.folder.classes.has('document-drop-target'),true);
    await f.folder.events.drop(f.event());
    assert.equal(f.calls.length,1);
    assert.equal(f.calls[0].options.method,'PATCH');
    assert.equal(f.calls[0].options.headers['X-CSRF-TOKEN'],'csrf-test');
    assert.deepEqual(JSON.parse(f.calls[0].options.body),{project_document_folder_id:'2'});
    assert.equal(f.folder.open,true);
    assert.deepEqual(f.locations,['/projects/1?tab=documents']);
});
test('root folder sends null and drag end does not move anything', async () => {
    const f = fixture({folderId:''}); f.start(); await f.folder.events.drop(f.event());
    assert.equal(JSON.parse(f.calls[0].options.body).project_document_folder_id,null);
    const cancelled = fixture(); cancelled.start(); cancelled.row.events.dragend();
    await cancelled.folder.events.drop(cancelled.event()); assert.equal(cancelled.calls.length,0);
});
test('same folder, other workspaces, nested bubbling and external drags never send requests', async () => {
    for (const options of [{folderId:'1'}, {workspace:'projects-2'}, {workspace:'audits-1'}]) {
        const f = fixture(options);f.start();await f.folder.events.drop(f.event());assert.equal(f.calls.length,0);
    }
    const f = fixture();await f.folder.events.drop(f.event());assert.equal(f.calls.length,0);
    f.start();await f.folder.events.drop(f.event({}));assert.equal(f.calls.length,0);
});
test('permission and connection failures preserve file location and allow another attempt', async () => {
    for (const options of [{ok:false},{failed:true}]) {
        const f=fixture(options); f.start();await f.folder.events.drop(f.event());
        assert.deepEqual(f.locations,[]); assert.match(f.status.textContent,/Brak/);
        assert.equal(f.folder.classes.has('document-drop-target'),false);
        f.start();await f.folder.events.drop(f.event());assert.equal(f.calls.length,2);
    }
});
