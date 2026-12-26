import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../public/js/order-workspace.js', import.meta.url), 'utf8');

function preparedReplyWorkspace(edited = false) {
    const timers = [], listeners = {}, note = {hidden:true};
    const replacement = {dataset:{revision:'new'},addEventListener(){}};
    const root = {dataset:{revision:'old'},value:'Moja poprawiona odpowiedź',
        addEventListener(name, fn){listeners[name]=fn;},querySelector:()=>note,
        replaceWith(node){this.replacement=node;}};
    const section = {isConnected:true,dataset:{messagePoll:'/updates'},querySelector:()=>null};
    const document = {hidden:false,
        querySelector:selector=>selector==='[data-reply-composer]'?root:null,
        querySelectorAll:selector=>selector==='[data-reply-composer]'?[root]:selector==='[data-message-poll]'?[section]:[],
        createElement:()=>({content:{querySelector:()=>replacement}})};
    vm.runInNewContext(source,{document,encodeURIComponent,window:{setTimeout(fn){timers.push(fn);}},
        fetch:async()=>({ok:true,status:200,json:async()=>({reply_html:'updated prepared reply',html:'',last_id:2,total:2})})});
    if(edited)listeners.input();
    return {timers,root,replacement,note};
}

test('a newly prepared AI response appears in correspondence without reloading the page', async () => {
    const state=preparedReplyWorkspace();
    await state.timers.shift()();
    assert.equal(state.root.replacement,state.replacement);
});

test('a new client message preserves edited reply text and warns that the draft needs review', async () => {
    const state=preparedReplyWorkspace(true);
    await state.timers.shift()();
    assert.equal(state.root.replacement,undefined);
    assert.equal(state.root.value,'Moja poprawiona odpowiedź');
    assert.equal(state.note.hidden,false);
    assert.match(state.note.textContent,/Zachowano Twoją treść/);
});

function workspace(fetchResult, hidden = false, analysis = false) {
    const timers = [];
    const calls = [];
    const ready = {className: 'case-draft-panel'};
    const panel = {dataset: analysis ? {analysisPoll: '/zlecenia/1/wiadomosci/2/analiza/status'} : {draftPoll: '/zlecenia/1/zadania/2/projekt-ai'}, isConnected: true, replaceWith(node) { this.replacement = node; }};
    const document = {hidden, querySelectorAll(selector) { return selector === (analysis ? '[data-analysis-poll]' : '[data-draft-poll]') ? [panel] : []; }, createElement() { return {content: {querySelector() { return ready; }}}; }};
    vm.runInNewContext(source, {document, window: {setTimeout(callback) { timers.push(callback); }, location: {reload() { throw new Error('Must preserve edited forms'); }}}, fetch: async (url, options) => { calls.push({url, options}); return fetchResult(); }});
    return {panel, timers, calls, ready};
}

test('a completed AI draft replaces its own panel without reloading or touching response forms', async () => {
    const state = workspace(() => ({ok: true, json: async () => ({status: 'ready', html: '<div class="case-draft-panel">Gotowe</div>'})}));
    await state.timers.shift()();
    assert.equal(state.panel.replacement, state.ready);
    assert.equal(state.calls[0].options.credentials, 'same-origin');
    assert.equal(state.timers.length, 0);
});

test('temporary polling failures are retried and hidden tabs avoid unnecessary requests', async () => {
    const state = workspace(() => { throw new Error('Offline'); });
    await state.timers.shift()();
    assert.equal(state.timers.length, 1);
    assert.equal(state.panel.replacement, undefined);
    const hidden = workspace(() => { throw new Error('Should not fetch'); }, true);
    await hidden.timers.shift()();
    assert.equal(hidden.calls.length, 0);
    assert.equal(hidden.timers.length, 1);
});

test('case analysis waits for pending results then replaces only its panel without reloading edits', async () => {
    let status = 'pending';
    const state = workspace(() => ({ok: true, json: async () => ({status, html: '<div class="case-analysis-panel">Plan i mail</div>'})}), false, true);
    await state.timers.shift()();
    assert.equal(state.panel.replacement, undefined);
    assert.equal(state.timers.length, 1);
    status = 'done';
    await state.timers.shift()();
    assert.equal(state.panel.replacement, state.ready);
    assert.match(state.calls[0].url, /analiza\/status$/);
    assert.equal(state.timers.length, 0);
});


function mailboxWorkspace(response, hidden = false) {
    const timers = [], calls = [], inserted = [];
    const reply = {value: 'Niezapisany szkic odpowiedzi'};
    const existing = new Set(['message-1']);
    const items = ['message-3', 'message-2', 'message-1'].map(id => ({id, querySelectorAll: () => []}));
    const count = {}, note = {};
    const list = {querySelector: () => null, prepend(item) { inserted.unshift(item.id); existing.add(item.id); }};
    const section = {isConnected: true, dataset: {messagePoll: '/zlecenia/7/wiadomosci/nowe', lastMessageId: '1'}, querySelector(selector) {
        if (selector === '.case-message-list') return list;
        if (selector === '.case-count') return count;
        if (selector === '[data-mail-sync-status]') return note;
        return selector.startsWith('#') && existing.has(selector.slice(1)) ? {} : null;
    }};
    const document = {hidden, querySelectorAll: selector => selector === '[data-message-poll]' ? [section] : [], createElement: () => ({content: {querySelectorAll: () => items}})};
    vm.runInNewContext(source, {document, encodeURIComponent, window: {setTimeout(callback) { timers.push(callback); }, location: {reload() { throw Error('Must preserve reply'); }}}, fetch: async (url, options) => { calls.push({url, options}); return response(); }});
    return {timers, calls, inserted, reply, section, count, note};
}

test('automatic incoming mail is prepended once while existing reply forms remain untouched', async () => {
    const state = mailboxWorkspace(() => ({ok: true, status: 200, json: async () => ({html: 'server-rendered messages', last_id: 3, total: 3})}));
    await state.timers.shift()();
    assert.deepEqual(state.inserted, ['message-3', 'message-2']);
    assert.equal(state.reply.value, 'Niezapisany szkic odpowiedzi');
    assert.equal(state.section.dataset.lastMessageId, '3');
    assert.equal(state.count.textContent, '3');
    assert.match(state.calls[0].url, /after=1$/);
    await state.timers.shift()();
    assert.equal(state.inserted.length, 2);
    assert.match(state.calls[1].url, /after=3$/);
});

test('mail polling pauses in hidden tabs stops after revoked access and retries temporary failures', async () => {
    const hidden = mailboxWorkspace(() => { throw Error('Should not fetch'); }, true);
    await hidden.timers.shift()();
    assert.equal(hidden.calls.length, 0);
    const denied = mailboxWorkspace(() => ({ok: false, status: 403}));
    await denied.timers.shift()();
    assert.equal(denied.timers.length, 0);
    const offline = mailboxWorkspace(() => { throw Error('Offline'); });
    await offline.timers.shift()();
    assert.equal(offline.timers.length, 1);
    assert.equal(offline.reply.value, 'Niezapisany szkic odpowiedzi');
});

function caseWorkspace(edited = false) {
    const timers = [], listeners = {}, note = {};
    const result = {dataset: {revision: 'new'}};
    const panel = {isConnected: true, dataset: {casePoll: '/assistant', revision: 'old'}, addEventListener(name, fn) {listeners[name] = fn;}, querySelector() {return note;}, replaceWith(node) {this.replacement = node;}};
    const document = {hidden: false, querySelectorAll: selector => selector === '[data-case-poll]' ? [panel] : [], createElement: () => ({content: {querySelector: () => result}})};
    vm.runInNewContext(source, {document, window: {setTimeout(fn) {timers.push(fn);}}, fetch: async () => ({ok: true, json: async () => ({status: 'done', html: 'new assistant result'})})});
    if (edited) listeners.input();
    return {panel, result, note, timers};
}

test('compact assistant updates one panel when analysis finishes without adding task cards', async () => {
    const state = caseWorkspace();
    await state.timers.shift()();
    assert.equal(state.panel.replacement, state.result);
    assert.equal(state.timers.length, 0);
});

test('compact assistant never overwrites a clarification email being edited', async () => {
    const state = caseWorkspace(true);
    await state.timers.shift()();
    assert.equal(state.panel.replacement, undefined);
    assert.match(state.note.textContent, /Zachowano wpisywaną wiadomość/);
});

function threadedMailbox(edited = false) {
    const timers = [];
    function list() {
        return {children:[], querySelectorAll(){return this.children.slice();}, querySelector(selector){return selector === '.case-message' ? this.children[0] || null : null;},
            insertBefore(card, reference){if(card.parentElement){const siblings=card.parentElement.children;siblings.splice(siblings.indexOf(card),1);}const index=reference?this.children.indexOf(reference):this.children.length;this.children.splice(index<0?this.children.length:index,0,card);card.parentElement=this;},
            append(card){this.insertBefore(card,null);},prepend(card){this.insertBefore(card,this.children[0]||null);}};
    }
    function card(id,date) {const body={open:id===3};return {id:'message-'+id,dataset:{messageId:String(id),messageDate:String(date)},body,
        querySelector:()=>body,querySelectorAll:()=>[],contains:()=>false};}
    const latest=list(), older=list(), previous=card(3,30), historyCount={}, total={}, note={};
    previous.reply={value:'Wpisywany szkic'};
    if(edited)previous.dataset.edited='1';
    latest.append(previous);older.append(card(2,20));older.append(card(1,10));
    const history={open:false,hidden:false,querySelector:()=>historyCount};
    const incoming=[card(5,5),card(4,40)];
    const section={isConnected:true,dataset:{messagePoll:'/updates',lastMessageId:'3'},addEventListener(){},contains:()=>false,
        querySelector(selector){
            if(selector==='.case-message-list'||selector==='[data-latest-message]')return latest;
            if(selector==='[data-message-history]')return history;
            if(selector==='[data-message-history-list]')return older;
            if(selector==='.case-count')return total;
            if(selector==='[data-mail-sync-status]')return note;
            return selector.startsWith('#')?[...latest.children,...older.children].find(c=>c.id===selector.slice(1))||null:null;
        }};
    const document={hidden:false,querySelectorAll:selector=>selector==='[data-message-poll]'?[section]:[],createElement:()=>({content:{querySelectorAll:()=>incoming}})};
    vm.runInNewContext(source,{document,encodeURIComponent,window:{setTimeout(fn){timers.push(fn);}},fetch:async()=>({ok:true,status:200,json:async()=>({html:'new cards',last_id:5,total:5})})});
    return {timers,latest,older,history,historyCount,previous,total};
}

test('new replies replace the latest mail while previous messages move intact into collapsed history', async () => {
    const state=threadedMailbox();
    await state.timers.shift()();
    assert.deepEqual(state.latest.children.map(c=>c.id),['message-4']);
    assert.deepEqual(state.older.children.map(c=>c.id),['message-3','message-2','message-1','message-5']);
    assert.equal(state.history.open,false);
    assert.equal(state.historyCount.textContent,'4');
    assert.equal(state.previous.body.open,false);
    assert.equal(state.previous.reply.value,'Wpisywany szkic');
    await state.timers.shift()();
    assert.equal(state.older.children.length,4);
});

test('an edited reply remains intact and visible when its mail moves into history', async () => {
    const state=threadedMailbox(true);
    await state.timers.shift()();
    assert.equal(state.history.open,true);
    assert.equal(state.older.children[0],state.previous);
    assert.equal(state.previous.body.open,true);
    assert.equal(state.previous.reply.value,'Wpisywany szkic');
});


test('SMTP status updates without new mail preserve the reply editor and refresh the response indicator', async () => {
    const timers = [], label = {}, delivery = {}, card = {dataset: {sendStatus:'queued'}, querySelector:()=>delivery};
    const link = {hidden:true}, summary = {dataset:{},querySelector:selector=>selector==='[data-reply-label]'?label:link};
    const editor = {value:'Nie zmieniaj szkicu'};
    const section = {isConnected:true,dataset:{messagePoll:'/updates',lastMessageId:'5'},querySelector:selector=>({
        '[data-reply-state]':summary,'#message-5':card,'.case-count':{}
    }[selector] || null)};
    const document = {hidden:false,querySelectorAll:selector=>selector==='[data-message-poll]'?[section]:[]};
    vm.runInNewContext(source,{document,encodeURIComponent,window:{setTimeout(fn){timers.push(fn);}},fetch:async()=>({ok:true,status:200,json:async()=>({html:'',last_id:5,total:2,reply_state:{tone:'sent',label:'Odpowiedź wysłana',message_id:5},delivery_states:[{id:5,status:'sent',confirmed:true,label:'Wysłano — przyjęte przez serwer SMTP'}]})})});
    await timers.shift()();
    assert.equal(summary.dataset.tone,'sent');
    assert.equal(label.textContent,'Odpowiedź wysłana');
    assert.equal(link.href,'#message-5');
    assert.equal(link.hidden,false);
    assert.equal(card.dataset.sendStatus,'sent');
    assert.equal(card.dataset.deliveryConfirmed,'1');
    assert.match(delivery.textContent,/serwer SMTP/);
    assert.equal(editor.value,'Nie zmieniaj szkicu');
});
