(() => {
    const selector = 'input[type="time"],input[type="datetime-local"],select[data-quarter-time]';
    const states = new WeakMap();
    let serial = 0;
    const enhance = source => {
        if (states.has(source)) return;
        const datetime = source.type === 'datetime-local';
        const base = source.id || 'quarter-hour-' + (++serial);
        const label = (source.getAttribute('aria-label') || source.labels?.[0]?.textContent || source.closest('.field,.hr-field,.mf-group')?.querySelector('label')?.textContent || 'Godzina').trim().replace(/\s+/g,' ');
        const box = document.createElement('span');
        box.className = 'quarter-hour-picker' + (datetime ? ' quarter-hour-datetime' : '');
        box.dataset.timePicker = datetime ? 'datetime-local' : 'time';
        box.dataset.timeField = source.name || source.id || base;
        box.setAttribute('role','group'); box.setAttribute('aria-label',label);
        const create = (tag, part) => {
            const field = document.createElement(tag);
            field.id = base + '-quarter-' + part;
            field.className = source.className;
            field.style.cssText = source.style.cssText;
            field.style.width = '100%'; field.style.minWidth = '0'; field.style.margin = '0';
            field.dataset['time' + part[0].toUpperCase() + part.slice(1)] = '';
            field.setAttribute('aria-label',label + ' — ' + ({hour:'godzina',minute:'minuty',date:'data'}[part]));
            box.append(field);
            return field;
        };
        const date = datetime ? create('input','date') : null;
        if (date) date.type = 'date';
        const hour = create('select','hour'), minute = create('select','minute');
        hour.add(new Option('— godz. —',''));
        for (let h=0;h<24;h++) hour.add(new Option(String(h).padStart(2,'0'),String(h).padStart(2,'0')));
        ['00','15','30','45'].forEach(m=>minute.add(new Option(m,m)));
        const descriptor = Object.getOwnPropertyDescriptor(source instanceof HTMLSelectElement ? HTMLSelectElement.prototype : HTMLInputElement.prototype,'value');
        let writing = false;
        const fields = [date,hour,minute].filter(Boolean);
        const attributes = () => {
            const partial = date ? Boolean(date.value || hour.value) : (!hour.value && minute.value !== '00');
            fields.forEach(field => {
                field.disabled = source.disabled || source.readOnly;
                field.required = (source.required || partial) && !field.disabled;
                if (source.hasAttribute('aria-invalid')) field.setAttribute('aria-invalid',source.getAttribute('aria-invalid'));
                else field.removeAttribute('aria-invalid');
            });
            if (date) {
                date.min = source.min?.slice(0,10) || '';
                date.max = source.max?.slice(0,10) || '';
            }
        };
        const sync = () => {
            const value = descriptor.get.call(source);
            const [day,clock] = datetime ? value.split('T') : ['',value];
            const [h,m] = (clock || '').split(':');
            minute.querySelectorAll('[data-legacy-minute]').forEach(option=>option.remove());
            if (m && !['00','15','30','45'].includes(m)) {
                const legacy = new Option(m + ' (zapisane)',m); legacy.disabled = true; legacy.dataset.legacyMinute = '';
                minute.add(legacy);
            }
            if (date) date.value = day || '';
            hour.value = h || ''; minute.value = m || '00';
            fields.forEach(field=>field.setCustomValidity(''));
            attributes();
        };
        const commit = event => {
            event.stopPropagation();
            if (event.target === hour && (!hour.value || minute.selectedOptions[0]?.disabled)) minute.value = '00';
            if (['00','15','30','45'].includes(minute.value)) minute.querySelectorAll('[data-legacy-minute]').forEach(option=>option.remove());
            const clock = hour.value ? hour.value + ':' + minute.value : '';
            const value = datetime ? (date.value && clock ? date.value + 'T' + clock : '') : clock;
            writing = true; descriptor.set.call(source,value);
            fields.forEach(field=>field.setCustomValidity(''));
            attributes();
            const validity = source.validity;
            if (validity?.rangeUnderflow || validity?.rangeOverflow) (date || hour).setCustomValidity('Wybierz godzinę w dozwolonym zakresie.');
            source.dispatchEvent(new Event('input',{bubbles:true}));
            source.dispatchEvent(new Event('change',{bubbles:true}));
            writing = false;
        };
        fields.forEach(field=>field.addEventListener('change',commit));
        source.setAttribute('data-quarter-hour-source','');
        source.hidden = true; source.setAttribute('aria-hidden','true'); source.tabIndex = -1;
        // Quarter choices have a midnight base, not an arbitrary datetime min such as 12:07.
        if (source instanceof HTMLInputElement) source.step = 'any';
        states.set(source,{sync,attributes});
        source.after(box);
        try {
            Object.defineProperty(source,'value',{configurable:true,get(){return descriptor.get.call(this);},set(value){
                if (this instanceof HTMLSelectElement && /^\d{2}:\d{2}$/.test(String(value)) && ![...this.options].some(o=>o.value===String(value))) this.add(new Option(String(value),String(value)));
                descriptor.set.call(this,value); if (!writing) sync();
            }});
        } catch (_) { /* Native inputs remain usable via dispatched input/change events. */ }
        source.addEventListener('input',()=>{if(!writing && document.activeElement!==hour && document.activeElement!==minute && document.activeElement!==date) sync();});
        source.addEventListener('change',()=>{if(!writing && document.activeElement!==hour && document.activeElement!==minute && document.activeElement!==date) sync();});
        source.addEventListener('invalid',event=>{
            event.preventDefault();
            const target = fields.find(field=>!field.validity.valid) || (date || hour);
            if (source.validationMessage && target.validity.valid) target.setCustomValidity(source.validationMessage);
            target.focus(); target.reportValidity();
        });
        [...(source.labels || [])].forEach(element=>{
            if (element.htmlFor===source.id && source.id) element.htmlFor=(date || hour).id;
            else element.addEventListener('click',event=>{if(!event.target.closest('input,select,button,a')) (date || hour).focus();});
        });
        source.form?.addEventListener('reset',()=>setTimeout(sync,0));
        sync();
    };
    const scan = root => {
        if (root.matches?.(selector)) enhance(root);
        root.querySelectorAll?.(selector).forEach(enhance);
    };
    const init = () => {
        scan(document);
        new MutationObserver(records=>records.forEach(record=>{
            if (record.type==='attributes') {
                const state=states.get(record.target);
                if (state) record.attributeName==='value' ? state.sync() : state.attributes();
            } else record.addedNodes.forEach(node=>{if(node.nodeType===1) scan(node);});
        })).observe(document.body,{subtree:true,childList:true,attributes:true,attributeFilter:['disabled','readonly','required','min','max','aria-invalid','value']});
    };
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',init); else init();
})();
