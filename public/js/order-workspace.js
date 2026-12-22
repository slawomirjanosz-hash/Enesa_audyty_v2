(() => {
    'use strict';
    const watch = (panel) => {
        const url = panel.dataset.draftPoll || panel.dataset.analysisPoll;
        if (!url) return;
        let attempts = 0;
        const poll = async () => {
            if (!panel.isConnected) return;
            if (document.hidden) { window.setTimeout(poll, 5000); return; }
            try {
                const response = await fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                if (!response.ok) throw new Error('Status unavailable');
                const data = await response.json();
                if (!['queued', 'running', 'pending'].includes(data.status)) {
                    const template = document.createElement('template');
                    template.innerHTML = data.html;
                    const result = template.content.querySelector(panel.dataset.analysisPoll ? '.case-analysis-panel' : '.case-draft-panel');
                    if (result) panel.replaceWith(result);
                    return;
                }
            } catch (_) {
                // Preserve the user's work when a connection temporarily fails.
            }
            if (++attempts < 90) window.setTimeout(poll, 4000);
            else {
                const note = panel.querySelector('p');
                if (note) note.textContent = 'Przygotowanie trwa dłużej. Odśwież stronę, aby sprawdzić wynik; nie zlecaj ponownie tej samej pracy.';
            }
        };
        window.setTimeout(poll, 3000);
    };
    document.querySelectorAll('[data-draft-poll]').forEach(watch);
    document.querySelectorAll('[data-analysis-poll]').forEach(watch);
    const watchCase = (panel) => {
        if (!panel || panel.dataset.watching) return;
        panel.dataset.watching = '1';
        panel.addEventListener('input', () => { panel.dataset.edited = '1'; });
        panel.addEventListener('reset', () => { delete panel.dataset.edited; });
        let attempts = 0;
        const poll = async () => {
            if (!panel.isConnected) return;
            if (document.hidden) { window.setTimeout(poll, 5000); return; }
            try {
                const r = await fetch(panel.dataset.casePoll, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                if ([401,403,404].includes(r.status)) return;
                if (!r.ok) throw Error('Assistant unavailable');
                const data = await r.json();
                const template = document.createElement('template');
                template.innerHTML = data.html;
                const result = template.content.querySelector('.case-assistant-panel');
                if (result && result.dataset.revision !== panel.dataset.revision) {
                    if (panel.dataset.edited) {
                        const note = panel.querySelector('[data-case-state]');
                        if (note) note.textContent = 'Wynik AI jest aktualizowany. Zachowano wpisywaną wiadomość; nowy wynik zobaczysz po jej wysłaniu lub odświeżeniu.';
                        delete panel.dataset.watching;
                        return;
                    }
                    panel.replaceWith(result);
                    if (data.status === 'pending') watchCase(result);
                    return;
                }
                if (data.status !== 'pending') { delete panel.dataset.watching; return; }
            } catch (_) { /* Preserve edited correspondence during a temporary outage. */ }
            if (++attempts < 120) window.setTimeout(poll, 4000);
            else delete panel.dataset.watching;
        };
        window.setTimeout(poll, 2500);
    };
    document.querySelectorAll('[data-case-poll]').forEach(watchCase);
    document.querySelectorAll('[data-message-poll]').forEach((section) => {
        const poll = async () => {
            if (!section.isConnected) return;
            if (document.hidden) { window.setTimeout(poll, 15000); return; }
            try {
                const response = await fetch(section.dataset.messagePoll + '?after=' + encodeURIComponent(section.dataset.lastMessageId || '0'), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                if ([401, 403, 404].includes(response.status)) return;
                if (!response.ok) throw new Error('Mail updates unavailable');
                const data = await response.json();
                const list = section.querySelector('.case-message-list');
                if (data.html && list) {
                    const template = document.createElement('template');
                    template.innerHTML = data.html;
                    const items = Array.from(template.content.querySelectorAll('.case-message'));
                    for (const item of items.reverse()) {
                        if (section.querySelector('#' + item.id)) continue;
                        list.querySelector('.case-empty')?.remove();
                        list.prepend(item);
                        item.querySelectorAll('[data-analysis-poll], [data-draft-poll]').forEach(watch);
                    }
                    const note = section.querySelector('[data-mail-sync-status]');
                    if (note) note.textContent = 'Odebrano nowe wiadomości. Najnowsza korespondencja znajduje się na górze.';
                    watchCase(document.querySelector?.('[data-case-poll]'));
                }
                const count = section.querySelector('.case-count');
                if (count) count.textContent = String(data.total);
                section.dataset.lastMessageId = String(data.last_id);
            } catch (_) {
                // Retry quietly; never reload the page or replace edited response forms.
            }
            window.setTimeout(poll, 15000);
        };
        window.setTimeout(poll, 15000);
    });
    document.querySelectorAll('.case-workspace a[href^="#"]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const id = link.getAttribute('href').slice(1);
            const target = document.getElementById(id);
            if (!target) return;
            event.preventDefault();
            event.stopPropagation();
            if (target.tagName === 'DETAILS') target.open = true;
            target.scrollIntoView({behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start'});
            window.history.replaceState(null, '', '#' + id);
        });
    });
})();
