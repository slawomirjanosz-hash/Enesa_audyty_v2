(() => {
    const selector='#project-frappe-gantt,#public-gantt';
    let drag=null, suppress=null;
    function finish(){if(drag)drag.surface.classList.remove('gantt-panning');drag=null;}
    function scan(){document.querySelectorAll(selector).forEach(node=>node.classList.add('gantt-pan-surface'));}
    document.addEventListener('mousedown',event=>{
        if(event.button!==0)return;
        const surface=event.target.closest(selector);
        if(!surface || event.target.closest('.bar-wrapper,.handle,button,a,input,select,textarea,.popup-wrapper'))return;
        const bounds=surface.getBoundingClientRect();
        if(event.clientX>=bounds.left+surface.clientWidth || event.clientY>=bounds.top+surface.clientHeight)return;
        // Read-only charts disable SVG hit testing, so also exclude visible task rectangles geometrically.
        if([...surface.querySelectorAll('.bar-wrapper .bar')].some(bar=>{const r=bar.getBoundingClientRect();return event.clientX>=r.left&&event.clientX<=r.right&&event.clientY>=r.top&&event.clientY<=r.bottom;}))return;
        finish();suppress=null;
        drag={surface,x:event.clientX,y:event.clientY,left:surface.scrollLeft,top:surface.scrollTop,moved:false};
        event.preventDefault();event.stopPropagation();
    },true);
    document.addEventListener('mousemove',event=>{
        if(!drag)return;
        if(!(event.buttons&1)||!drag.surface.isConnected){finish();return;}
        const dx=event.clientX-drag.x,dy=event.clientY-drag.y;
        if(!drag.moved && Math.max(Math.abs(dx),Math.abs(dy))<4)return;
        drag.moved=true;drag.surface.classList.add('gantt-panning');
        drag.surface.scrollLeft=drag.left-dx;drag.surface.scrollTop=drag.top-dy;
        event.preventDefault();event.stopPropagation();
    },true);
    document.addEventListener('mouseup',()=>{if(drag?.moved)suppress=drag.surface;finish();},true);
    document.addEventListener('click',event=>{if(suppress?.contains(event.target)){suppress=null;event.preventDefault();event.stopPropagation();}},true);
    window.addEventListener('blur',finish);
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',scan);else scan();
    new MutationObserver(scan).observe(document.documentElement,{childList:true,subtree:true});
})();
