window.ProjectGanttUndo = {
    batch(save) {
        let batch = null;
        return change => {
            if (!batch) {
                const changes = new Map();
                const promise = Promise.resolve().then(() => {batch = null; return save([...changes.values()]);});
                batch = {changes,promise};
            }
            batch.changes.set(change.id, change);
            return batch.promise;
        };
    },
    create({button, surface, table, url, csrf, apply, onError = error => alert(error.message)}) {
        const history = [];
        let queue = Promise.resolve(), pending = 0;
        function update() {
            if (button) button.disabled = pending > 0 || !history.length;
            surface?.classList.toggle('gantt-history-busy', pending > 0);
            table?.classList.toggle('gantt-history-busy', pending > 0);
        }
        function run(operation) {
            pending++;
            update();
            const result = queue.then(operation);
            queue = result.catch(() => {});
            return result.finally(() => {pending--; update();});
        }
        function remember(token) {
            const tokens = (Array.isArray(token) ? token : [token]).filter(Boolean);
            if (tokens.length) {
                history.push(tokens);
                if (history.length > 30) history.shift();
            }
            update();
        }
        function undo() {
            return run(async () => {
                const tokens = history.at(-1);
                if (!tokens) return;
                const response = await fetch(url, {
                    method: 'POST', headers: {'Content-Type':'application/json', Accept:'application/json','X-CSRF-TOKEN':csrf},
                    body: JSON.stringify({tokens}),
                });
                const data = await response.json();
                if (!response.ok) {
                    if (response.status === 409 || response.status === 403 || response.status === 422) history.length = 0;
                    throw new Error(data.message || 'Nie udało się cofnąć zmiany harmonogramu.');
                }
                history.pop();
                apply(data.project_tasks);
            }).catch(onError);
        }
        button?.addEventListener('click', undo);
        document.addEventListener('keydown', event => {
            if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || event.key?.toLowerCase() !== 'z' || event.defaultPrevented || event.isComposing) return;
            if (!surface?.getClientRects().length || event.target?.closest('input,textarea,select,[contenteditable]:not([contenteditable="false"])') || document.querySelector('.project-modal.open,.aw-modal.open,dialog[open]')) return;
            if (history.length || pending) {event.preventDefault(); undo();}
        });
        update();
        return {run, remember};
    },
};
