(() => {
    'use strict';
    const root = document.querySelector('[data-order-work]');
    if (!root || root.dataset.watching) return;
    root.dataset.watching = '1';
    const form = document.querySelector('[data-mail-receive]');
    const button = form?.querySelector('[data-mail-receive-button]');
    const spinner = form?.querySelector('[data-mail-receive-spinner]');
    const note = document.querySelector('[data-mail-receive-status]');
    let timer, inFlight = false, receiving = button?.dataset?.receiving === '1', lastRevision = null, submitted = false, stopped = false, posting = false, refreshNeeded = false;
    const refreshMessages = async confirmed => {
        document.dispatchEvent(new CustomEvent('orders:mail-received', {detail:{confirmed}}));
        const threads = document.querySelector('[data-mail-threads]');
        if (!threads) return;
        const response = await fetch(window.location.href, {credentials:'same-origin', headers:{Accept:'text/html'}});
        if (!response.ok) throw Error('List unavailable');
        const template = document.createElement('template');
        template.innerHTML = await response.text();
        const updated = template.content.querySelector('[data-mail-threads]');
        if (updated) threads.replaceWith(updated);
    };
    const schedule = delay => { window.clearTimeout(timer); timer = window.setTimeout(poll, delay); };
    const poll = async () => {
        if (!root.isConnected || inFlight || stopped) return;
        if (posting) {schedule(1000); return;}
        if (document.hidden) {schedule(5000); return;}
        inFlight = true;
        try {
            const response = await fetch(root.dataset.workPoll, {credentials:'same-origin',headers:{Accept:'application/json'}});
            if ([401,403,404].includes(response.status)) {
                stopped = true;
                if (button) { button.disabled = true; button.setAttribute('aria-busy', 'false'); }
                if (spinner) spinner.hidden = true;
                if (note) note.textContent = 'Sesja wygasła lub dostęp do poczty uległ zmianie. Odśwież stronę, aby kontynuować.';
                return;
            }
            if (!response.ok) throw Error('Work status unavailable');
            const data = await response.json();
            if (posting) return;
            const state = data.receive;
            if (button) { button.disabled = !state.allowed || state.busy; button.setAttribute('aria-busy', String(state.busy)); }
            if (spinner) spinner.hidden = !state.busy;
            if (note) note.textContent = state.reason || state.label;
            if (data.activity_html) {
                const current = root.querySelector('[data-work-activity]');
                const template = document.createElement('template');
                template.innerHTML = data.activity_html;
                const updated = template.content.querySelector('[data-work-activity]');
                if (current && updated && current.outerHTML !== updated.outerHTML) current.replaceWith(updated);
            }
            const finished = !state.busy && (receiving || submitted || (lastRevision !== null && lastRevision !== state.revision));
            receiving = state.busy;
            submitted = false;
            lastRevision = state.revision;
            refreshNeeded = refreshNeeded || finished;
            if (refreshNeeded) {
                await refreshMessages(state.status === 'ready');
                refreshNeeded = false;
            }
        } catch (_) {
            if (note) note.textContent = 'Nie można teraz potwierdzić stanu pracy. Ponawiamy sprawdzenie; Twoja treść pozostaje zachowana.';
            // A lost response must not be interpreted as successful completion.
        } finally {
            inFlight = false;
            if (!stopped) schedule(receiving || submitted ? 2500 : 5000);
        }
    };
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        posting = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        spinner.hidden = false;
        note.textContent = 'Zlecanie odbioru poczty…';
        try {
            const response = await fetch(form.action, {method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body:new FormData(form)});
            if (!response.ok) {
                const error = await response.json().catch(() => ({}));
                throw Error(error.message || 'Nie udało się zlecić odbioru poczty.');
            }
            submitted = true;
            receiving = true;
            note.textContent = 'Odbieranie poczty… Nowe wiadomości pojawią się automatycznie.';
            schedule(500);
        } catch (error) {
            note.textContent = error.message + ' Sprawdzimy stan skrzynki przed kolejną próbą.';
            submitted = true;
            schedule(2500);
        } finally {
            posting = false;
        }
    });
    schedule(1500);
})();
