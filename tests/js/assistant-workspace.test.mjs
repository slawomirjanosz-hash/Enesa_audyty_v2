import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const source = fs.readFileSync(new URL('../../public/js/assistant-workspace.js', import.meta.url), 'utf8');

test('a mailbox link opens the exact message and expands its content instead of the overview', () => {
    const panels = ['overview','messages','documents'].map(key => ({dataset:{caseTab:key},hidden:false}));
    const links = panels.map(panel => ({dataset:{tabLink:panel.dataset.caseTab},setAttribute(){},removeAttribute(){}}));
    const content = {open:false};
    let scrolled = false;
    const message = {querySelector:()=>content,scrollIntoView(){scrolled=true;}};
    const navigation = {querySelectorAll:()=>links,addEventListener(){}};
    const document = {querySelector:()=>navigation,querySelectorAll:()=>panels,getElementById:id=>id==='message-42' ? message : null};
    vm.runInNewContext(source,{document,window:{addEventListener(){}},location:{hash:'#message-42',href:'https://example.invalid/case?tab=messages'},URL});
    assert.equal(panels[0].hidden,true);
    assert.equal(panels[1].hidden,false);
    assert.equal(content.open,true);
    assert.equal(scrolled,true);
});

test('opening an older message deep link expands every enclosing history disclosure', () => {
    const panels = ['overview','messages'].map(key => ({dataset:{caseTab:key},hidden:false}));
    const links = panels.map(panel => ({dataset:{tabLink:panel.dataset.caseTab},setAttribute(){},removeAttribute(){}}));
    const history = {tagName:'DETAILS',open:false,parentElement:null};
    const content = {open:false};
    const message = {parentElement:history,querySelector:()=>content,scrollIntoView(){}};
    const document = {querySelector:()=>({querySelectorAll:()=>links,addEventListener(){}}),querySelectorAll:()=>panels,getElementById:()=>message};
    vm.runInNewContext(source,{document,window:{addEventListener(){}},location:{hash:'#message-7',href:'https://example.invalid/case'},URL});
    assert.equal(history.open,true);
    assert.equal(content.open,true);
    assert.equal(panels[1].hidden,false);
});


test('initial head tab selection is released only after the actual panels have been selected', () => {
    const panels=['overview','tasks'].map(key=>({dataset:{caseTab:key},hidden:key!=='tasks'}));
    const links=panels.map(panel=>({dataset:{tabLink:panel.dataset.caseTab},setAttribute(){},removeAttribute(){}}));
    const target={tagName:'DETAILS',open:false,querySelector:()=>null,scrollIntoView(){}};
    const root={dataset:{initialCaseTab:'tasks'}};
    const document={documentElement:root,querySelector:()=>({querySelectorAll:()=>links,addEventListener(){}}),querySelectorAll:()=>panels,getElementById:()=>target};
    vm.runInNewContext(source,{document,window:{addEventListener(){}},location:{hash:'#new-task',href:'https://example.invalid/case'},URL});
    assert.equal(panels[0].hidden,true);
    assert.equal(panels[1].hidden,false);
    assert.equal(root.dataset.initialCaseTab,undefined);
    assert.equal(target.open,true);
});
