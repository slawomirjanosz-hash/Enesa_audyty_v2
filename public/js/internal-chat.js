(() => {
    const rules = {
        merge(older, latest) { return [...new Map([...older, ...latest].map(m => [m.id, m])).values()].sort((a, b) => a.id - b.id); },
        receipt(message) { return message.read_at ? '✓✓ Odczytano ' + message.read_at : '✓ Wysłano'; },
        readId(messages, {open, focused, visible, bottom}) {
            if (!open || !focused || !visible || !bottom) return 0;
            return messages.filter(m => !m.own && !m.read_at).reduce((id, m) => Math.max(id, m.id), 0);
        },
    };
    window.InternalChatRules = rules;
    const root = document.getElementById('internal-chat');
    if (!root) return;
    const find = name => root.querySelector(`[data-ic-${name}]`);
    const panel = root.querySelector('#ic-panel'), launch = root.querySelector('.ic-launch');
    const list = find('list'), users = find('users'), thread = find('thread'), messagesEl = find('messages');
    const form = find('form'), body = root.querySelector('#ic-body'), mail = find('mail');
    const readonly = root.dataset.readonly === '1';
    let active = null, version = 0, messages = [], beforeMore = false, page = 1, mode = 'list';
    let pendingTask = null, peoplePage = 1, searchTimer, sending = false, polling = false, acknowledged = 0;
    let retry = null, listSignature = '';
    const drafts = new Map();
    function error(text = '') { find('error').textContent = text; find('error').hidden = !text; }
    async function api(path = '', data) {
        const response = await fetch(root.dataset.base + path, {
            method: data ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
            headers: {'Accept': 'application/json', ...(data ? {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content} : {})},
            ...(data ? {body: JSON.stringify(data)} : {}),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.message || 'Nie udało się połączyć z czatem. Odśwież stronę i spróbuj ponownie.');
        return result;
    }
    function button(text, action, className = 'ic-row') {
        const el = document.createElement('button'); el.type = 'button'; el.className = className; el.textContent = text;
        el.addEventListener('click', () => Promise.resolve(action()).catch(e => error(e.message))); return el;
    }
    function saveDraft() { if (active) drafts.set(active, {body: body.value, mail: mail.checked, retry}); }
    function show() { panel.hidden = false; launch.setAttribute('aria-expanded', 'true'); window.audWidgetClose?.(); }
    function view(next) {
        mode = next; list.hidden = next !== 'list'; users.hidden = next !== 'users'; thread.hidden = next !== 'thread';
        find('back').hidden = next === 'list'; find('new').hidden = readonly || next === 'users';
    }
    function close() { saveDraft(); panel.hidden = true; launch.setAttribute('aria-expanded', 'false'); launch.focus(); }
    async function loadList(append = false, badgeOnly = false) {
        const stamp = version;
        const data = await api('?page=' + (append ? page + 1 : 1));
        find('badge').textContent = data.total_unread > 99 ? '99+' : data.total_unread;
        find('badge').hidden = !data.total_unread;
        launch.setAttribute('aria-label', data.total_unread ? `Otwórz czat. Nieprzeczytane: ${data.total_unread}` : 'Otwórz czat');
        if (stamp !== version || mode !== 'list') return;
        if (badgeOnly && page > 1) return;
        const signature = JSON.stringify(data.conversations);
        if (!append && signature === listSignature) return;
        listSignature = append ? '' : signature;
        if (!append) { list.replaceChildren(); page = 1; } else { page++; list.querySelector('[data-more]')?.remove(); }
        if (!data.conversations.length && !append) list.append(button('Brak rozmów. Wybierz osobę, aby napisać.', () => newConversation()));
        data.conversations.forEach(c => {
            const row = button('', () => openThread(c.id));
            const title = document.createElement('strong'); title.textContent = c.name; row.append(title);
            if (c.unread) { const badge = document.createElement('span'); badge.className = 'ic-unread'; badge.textContent = c.unread; title.append(badge); }
            const subtitle = document.createElement('small'); subtitle.textContent = c.context ? 'Zadanie: ' + c.context.title : 'Rozmowa bezpośrednia'; row.append(subtitle); list.append(row);
        });
        if (data.has_more) { const more = button('Więcej rozmów', () => loadList(true)); more.dataset.more = '1'; list.append(more); }
    }
    async function home() {
        saveDraft(); active = null; version++; pendingTask = null; page = 1; listSignature = ''; view('list'); find('title').textContent = 'Czat'; error(); await loadList();
    }
    async function people(append = false) {
        const stamp = version, search = find('search').value;
        const params = new URLSearchParams({search, page: append ? peoplePage + 1 : 1});
        if (pendingTask) { params.set('kind', pendingTask.kind); params.set('task_id', pendingTask.task_id); }
        const data = await api('/users?' + params);
        if (stamp !== version || mode !== 'users' || search !== find('search').value) return;
        const container = find('people');
        if (!append) { container.replaceChildren(); peoplePage = 1; } else { peoplePage++; container.querySelector('[data-more]')?.remove(); }
        if (!data.users.length && !append) { const note = document.createElement('p'); note.className = 'ic-note'; note.textContent = 'Brak dostępnych użytkowników.'; container.append(note); }
        data.users.forEach(user => container.append(button(user.name + (user.job_title ? ' · ' + user.job_title : ''), async () => {
            const task = pendingTask, current = version;
            const started = await api('', {kind: 'direct', ...task, recipient_id: user.id});
            if (version === current && mode === 'users') await openThread(started.id, Boolean(task));
        })));
        if (data.has_more) { const more = button('Więcej osób', () => people(true)); more.dataset.more = '1'; container.append(more); }
    }
    async function newConversation(task = null) {
        saveDraft(); active = null; version++; pendingTask = task; show(); view('users'); error();
        find('title').textContent = task ? 'Pytanie o zadanie' : 'Nowa rozmowa'; find('search').value = '';
        find('recipient-note').textContent = task ? 'Wybierz osobę mającą dostęp do tego zadania.' : 'Wybierz użytkownika z listy.';
        await people(); find('search').focus();
    }
    function atBottom() { return messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight < 35; }
    function render(scrollBottom = false, prepend = false) {
        const previousHeight = messagesEl.scrollHeight, previousTop = messagesEl.scrollTop;
        messagesEl.replaceChildren();
        if (!messages.length) { const note = document.createElement('p'); note.className = 'ic-note'; note.textContent = 'Napisz pierwszą wiadomość.'; messagesEl.append(note); }
        messages.forEach(m => {
            const item = document.createElement('article'); item.className = 'ic-message' + (m.own ? ' ic-own' : '');
            const text = document.createElement('div'); text.textContent = m.body; item.append(text);
            const footer = document.createElement('footer'); footer.textContent = m.time;
            if (m.own) { const receipt = document.createElement('span'); receipt.className = m.read_at ? 'ic-read' : ''; receipt.textContent = ' · ' + rules.receipt(m); footer.append(receipt); }
            if (m.own && m.mail_status !== 'off') {
                const note = document.createElement('div'); note.textContent = {sent: 'Powiadomienie mailowe wysłane', pending: 'Wysyłanie powiadomienia mailowego…', failed: 'Wiadomość zapisana. Nie udało się wysłać maila.'}[m.mail_status] || ''; footer.append(note);
            }
            item.append(footer); messagesEl.append(item);
        });
        messagesEl.scrollTop = scrollBottom ? messagesEl.scrollHeight : previousTop + (prepend ? Math.max(0, messagesEl.scrollHeight - previousHeight) : 0);
    }
    async function acknowledge() {
        const id = rules.readId(messages, {open: !panel.hidden && mode === 'thread', focused: document.hasFocus(), visible: !document.hidden, bottom: atBottom()});
        if (readonly || !active || !id || id <= acknowledged) return;
        const conversation = active; acknowledged = id;
        try { await api('/' + conversation + '/read', {through_id: id}); await loadList(); }
        catch (e) { if (active === conversation) acknowledged = 0; error(e.message); }
    }
    async function refresh(older = false) {
        if (!active) return;
        const stamp = version, conversation = active;
        const data = await api('/' + conversation + (older && messages.length ? '?before=' + messages[0].id : ''));
        if (stamp !== version || active !== conversation || mode !== 'thread') return;
        const bottom = atBottom(), first = !messages.length;
        const merged = rules.merge(messages, data.messages), changed = JSON.stringify(merged) !== JSON.stringify(messages);
        messages = merged;
        if (older || first) beforeMore = data.has_more;
        find('older').hidden = !beforeMore;
        find('title').textContent = data.name;
        const context = find('context'); context.hidden = !data.context;
        if (data.context) { context.textContent = 'Zadanie: ' + data.context.title + ' ↗'; context.href = data.context.url; }
        form.hidden = readonly || !data.can_send; find('blocked').hidden = !readonly && data.can_send;
        if (readonly) find('blocked').textContent = 'Tryb tylko do odczytu. Wysyłanie i potwierdzanie odczytu jest wyłączone.';
        if (changed || first) render(!older && (first || bottom), older);
        await acknowledge();
    }
    async function openThread(id, question = false) {
        if (sending) return;
        saveDraft(); active = id; version++; messages = []; acknowledged = 0; beforeMore = false; view('thread'); show(); error();
        const draft = drafts.get(id); body.value = draft?.body || ''; mail.checked = draft?.mail ?? question; retry = draft?.retry || null;
        messagesEl.replaceChildren(); await refresh(); if (!readonly) body.focus();
    }
    form.addEventListener('submit', async event => {
        event.preventDefault(); if (sending || readonly || !active || !body.value.trim()) return;
        const conversation = active, stamp = version, text = body.value.trim(), notify = mail.checked;
        if (!retry || retry.body !== text || retry.notify_mail !== notify) retry = {body: text, notify_mail: notify, client_id: crypto.randomUUID()};
        sending = true; form.querySelector('button').disabled = true; body.disabled = true; mail.disabled = true; error();
        try {
            const data = await api('/' + conversation + '/messages', retry);
            drafts.delete(conversation);
            if (active === conversation && version === stamp) {
                body.value = ''; mail.checked = false; retry = null; messages = rules.merge(messages, [data.message]); render(true);
                if (data.message.mail_status === 'failed') error('Wiadomość została zapisana w czacie, ale mail nie został wysłany.');
                await refresh();
            }
        } catch (e) { error(e.message); }
        finally { sending = false; form.querySelector('button').disabled = false; body.disabled = false; mail.disabled = false; }
    });
    launch.addEventListener('click', () => { if (!panel.hidden) close(); else { show(); (active ? refresh() : home()).catch(e => error(e.message)); } });
    find('close').addEventListener('click', close);
    find('back').addEventListener('click', () => { if (!sending) home().catch(e => error(e.message)); });
    find('new').addEventListener('click', () => { if (!sending) newConversation().catch(e => error(e.message)); });
    find('older').addEventListener('click', async () => { find('older').disabled = true; try { await refresh(true); } catch (e) { error(e.message); } finally { find('older').disabled = false; } });
    find('search').addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => people().catch(e => error(e.message)), 250); });
    panel.addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); close(); } });
    messagesEl.addEventListener('scroll', () => acknowledge());
    window.addEventListener('focus', () => acknowledge());
    document.addEventListener('click', async event => {
        const trigger = event.target.closest('[data-task-chat]'); if (!trigger || readonly || sending) return;
        const task = {kind: trigger.dataset.chatKind, task_id: Number(trigger.dataset.chatTask)};
        trigger.disabled = true;
        try {
            const started = await api('', task); await openThread(started.id, true);
        } catch (e) { await newConversation(task).catch(failure => error(failure.message)); }
        finally { trigger.disabled = false; }
    });
    async function poll() {
        if (document.hidden || polling) return; polling = true;
        try { await loadList(false, true); if (!panel.hidden && active) await refresh(); }
        catch (e) { if (!panel.hidden) error(e.message); }
        finally { polling = false; }
    }
    find('new').hidden = readonly;
    const linked = Number(new URL(location.href).searchParams.get('chat'));
    if (Number.isSafeInteger(linked) && linked > 0) openThread(linked).catch(e => error(e.message));
    poll(); setInterval(poll, 10000);
})();
