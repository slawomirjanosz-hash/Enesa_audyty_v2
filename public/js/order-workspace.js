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
    const watchReplyEditor = root => {
        if (!root || root.dataset.watching) return;
        root.dataset.watching = '1';
        root.addEventListener('input', () => {root.dataset.edited = '1';});
        root.addEventListener('change', () => {root.dataset.edited = '1';});
    };
    const refreshReply = data => {
        const root = document.querySelector?.('[data-reply-composer]');
        if (!root || !data.reply_html) return;
        const template = document.createElement('template');
        template.innerHTML = data.reply_html;
        const result = template.content.querySelector('[data-reply-composer]');
        if (!result || result.dataset.revision === root.dataset.revision) return;
        if (root.dataset.edited) {
            const note = root.querySelector('[data-reply-refresh-status]');
            if (note) {
                note.hidden = false;
                note.textContent = 'Korespondencja lub szkic zostały zaktualizowane. Zachowano Twoją treść; sprawdź jej aktualność przed wysłaniem.';
            }
            return;
        }
        root.replaceWith(result);
        watchReplyEditor(result);
    };
    document.querySelectorAll('[data-reply-composer]').forEach(watchReplyEditor);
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
                refreshReply(data);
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
    const organizeThread = (section, previousLatest) => {
        const latest = section.querySelector('[data-latest-message]');
        const history = section.querySelector('[data-message-history]');
        const historyList = section.querySelector('[data-message-history-list]');
        if (!latest || !history || !historyList) return;
        const cards = [...latest.querySelectorAll('.case-message'), ...historyList.querySelectorAll('.case-message')];
        cards.sort((a, b) => Number(b.dataset.messageDate) - Number(a.dataset.messageDate) || Number(b.dataset.messageId) - Number(a.dataset.messageId));
        const active = document.activeElement;
        const selection = active && typeof active.selectionStart === 'number' ? [active.selectionStart, active.selectionEnd] : null;
        cards.forEach((card, index) => {
            const body = card.querySelector('[data-message-body]');
            if (index === 0) {
                if (card.dataset.justReceived && body) body.open = true;
                if (card.parentElement !== latest) latest.append(card);
            } else {
                const edited = card.dataset.edited || (active && card.contains(active));
                if (edited) history.open = true;
                if ((card === previousLatest || card.dataset.justReceived) && !edited && body) body.open = false;
                if (historyList.children[index - 1] !== card) historyList.insertBefore(card, historyList.children[index - 1] || null);
            }
            delete card.dataset.justReceived;
        });
        history.hidden = cards.length < 2;
        const count = history.querySelector('[data-history-count]');
        if (count) count.textContent = String(Math.max(0, cards.length - 1));
        if (active && section.contains(active) && document.activeElement !== active && typeof active.focus === 'function') {
            active.focus({preventScroll: true});
            if (selection && typeof active.setSelectionRange === 'function') active.setSelectionRange(...selection);
        }
    };
    document.querySelectorAll('[data-message-poll]').forEach((section) => {
        let mailTimer, polling = false, confirmedCheck = false;
        section.addEventListener?.('input', event => {
            const card = event.target.closest('.case-message');
            if (card) card.dataset.edited = '1';
        });
        const poll = async () => {
            if (!section.isConnected || polling) return;
            if (document.hidden) { window.setTimeout(poll, 15000); return; }
            polling = true;
            try {
                const response = await fetch(section.dataset.messagePoll + '?after=' + encodeURIComponent(section.dataset.lastMessageId || '0'), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                if ([401, 403, 404].includes(response.status)) return;
                if (!response.ok) throw new Error('Mail updates unavailable');
                const data = await response.json();
                refreshReply(data);
                if (confirmedCheck && !data.html) {
                    const note = section.querySelector('[data-mail-sync-status]');
                    if (note) note.textContent = 'Sprawdzono skrzynkę. Brak nowych wiadomości w tej sprawie.';
                }
                confirmedCheck = false;
                const list = section.querySelector('.case-message-list');
                if (data.html && list) {
                    const template = document.createElement('template');
                    template.innerHTML = data.html;
                    const previousLatest = list.querySelector('.case-message');
                    const items = Array.from(template.content.querySelectorAll('.case-message'));
                    for (const item of items.reverse()) {
                        if (section.querySelector('#' + item.id)) continue;
                        list.querySelector('.case-empty')?.remove();
                        if (item.dataset) item.dataset.justReceived = '1';
                        list.prepend(item);
                        item.querySelectorAll('[data-analysis-poll], [data-draft-poll]').forEach(watch);
                    }
                    organizeThread(section, previousLatest);
                    const note = section.querySelector('[data-mail-sync-status]');
                    if (note) note.textContent = 'Odebrano nowe wiadomości. Najnowsza korespondencja znajduje się na górze.';
                    watchCase(document.querySelector?.('[data-case-poll]'));
                }
                const replyState = section.querySelector('[data-reply-state]');
                if (replyState && data.reply_state) {
                    replyState.dataset.tone = data.reply_state.tone;
                    replyState.querySelector('[data-reply-label]').textContent = data.reply_state.label;
                    const link = replyState.querySelector('[data-reply-link]');
                    link.hidden = !data.reply_state.message_id;
                    if (data.reply_state.message_id) link.href = '#message-' + data.reply_state.message_id;
                    else link.removeAttribute('href');
                }
                for (const delivery of data.delivery_states || []) {
                    const card = section.querySelector('#message-' + delivery.id);
                    const state = card?.querySelector('[data-send-state]');
                    if (state) {
                        state.textContent = delivery.label;
                        card.dataset.sendStatus = delivery.status;
                        card.dataset.deliveryConfirmed = delivery.confirmed ? '1' : '0';
                    }
                }
                const count = section.querySelector('.case-count');
                if (count) count.textContent = String(data.total);
                section.dataset.lastMessageId = String(data.last_id);
            } catch (_) {
                // Retry quietly; never reload the page or replace edited response forms.
            }
            finally { polling = false; }
            mailTimer = window.setTimeout(poll, 15000);
        };
        document.addEventListener?.('orders:mail-received', event => {
            confirmedCheck = event.detail?.confirmed === true;
            window.clearTimeout(mailTimer);
            return poll();
        });
        mailTimer = window.setTimeout(poll, 15000);
    });
    document.querySelectorAll('.case-workspace a[href^="#"]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const id = link.getAttribute('href').slice(1);
            const target = document.getElementById(id);
            if (!target) return;
            event.preventDefault();
            event.stopPropagation();
            for (let parent = target.parentElement; parent; parent = parent.parentElement) {
                if (parent.tagName === 'DETAILS') parent.open = true;
            }
            if (target.tagName === 'DETAILS') target.open = true;
            const messageBody = target.querySelector?.('[data-message-body]');
            if (messageBody) messageBody.open = true;
            target.scrollIntoView({behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start'});
            window.history.replaceState(null, '', '#' + id);
        });
    });
})();
