(() => {
    'use strict';
    if (window.parent === window || window.__enesaStateClient) return;
    window.__enesaStateClient = true;
    const channel = 'enesa.internal-app-state.v1';
    let ready = false, restoring = false, timer, last = '', sequence = 0;
    const pending = new Map();
    const adapter = () => window.enesaApplicationState;
    const announce = state => window.dispatchEvent(new CustomEvent('enesa-state:status', { detail: state }));
    function request(action, state, callback) {
        const id = 'state-' + (++sequence);
        if (callback) pending.set(id, callback);
        window.parent.postMessage({ channel, id, action, state }, '*');
    }
    const controls = () => [...document.querySelectorAll('input,select,textarea')].filter(el => !['password', 'file', 'hidden', 'submit', 'button', 'reset', 'image'].includes(el.type) && !el.hasAttribute('data-no-autosave'));
    const fieldKey = (el, i) => el.tagName + ':' + el.type + ':' + (el.id ? '#' + el.id : el.name ? el.name + ':' + i : i);
    function captureForm() {
        return controls().map((el, i) => ({ key: fieldKey(el, i), value: el.value, checked: el.checked, selected: el.multiple ? [...el.selectedOptions].map(option => option.value) : null }));
    }
    function restoreForm(fields) {
        if (!Array.isArray(fields)) return;
        const saved = new Map(fields.filter(v => v && typeof v.key === 'string').map(v => [v.key, v]));
        controls().forEach((el, i) => {
            const value = saved.get(fieldKey(el, i));
            if (!value) return;
            if (el.type === 'checkbox' || el.type === 'radio') el.checked = value.checked === true;
            else if (el.multiple && Array.isArray(value.selected)) [...el.options].forEach(option => option.selected = value.selected.includes(option.value));
            else if (typeof value.value === 'string') {
                const old = el.value;
                el.value = value.value;
                if (el.type === 'number' && !el.checkValidity()) { el.value = old; return; }
            }
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }
    function persist() {
        clearTimeout(timer);
        if (!ready || restoring) return;
        try {
            const custom = adapter();
            const state = custom?.capture ? { version: 1, kind: 'custom', payload: custom.capture() } : { version: 1, kind: 'form', payload: captureForm() };
            const json = JSON.stringify(state);
            if (json === last) return;
            request('write', state, response => { if (response.ok) last = json; announce(response.ok ? 'saved' : 'error'); });
        } catch { announce('error'); }
    }
    window.addEventListener('message', event => {
        if (event.source !== window.parent || event.data?.channel !== channel) return;
        const callback = pending.get(event.data.id);
        if (!callback) return;
        pending.delete(event.data.id);
        callback(event.data);
    });
    function init() {
        const restoreStored = response => {
            if (ready) return;
            restoring = true;
            try {
                const saved = response.state;
                if (response.ok && saved?.version === 1) {
                    if (saved.kind === 'custom' && adapter()?.restore) adapter().restore(saved.payload);
                    else if (saved.kind === 'form') restoreForm(saved.payload);
                }
                announce(response.ok ? (saved ? 'restored' : 'ready') : 'error');
            } catch { announce('error'); }
            restoring = false;
            ready = true;
            clearInterval(retry);
        };
        let attempts = 0;
        const retry = setInterval(() => {
            if (ready || ++attempts > 5) { clearInterval(retry); if (!ready) announce('error'); return; }
            request('read', undefined, restoreStored);
        }, 1000);
        request('read', undefined, restoreStored);
        document.addEventListener('input', () => { if (!restoring) { clearTimeout(timer); timer = setTimeout(persist, 180); } });
        document.addEventListener('change', persist);
        document.addEventListener('click', () => { if (!restoring) { clearTimeout(timer); timer = setTimeout(persist, 0); } });
        window.addEventListener('enesa-state:save', persist);
        window.addEventListener('pagehide', persist);
        document.addEventListener('visibilitychange', () => { if (document.hidden) persist(); });
        setInterval(persist, 2500);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
