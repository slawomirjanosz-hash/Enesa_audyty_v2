(() => {
    'use strict';
    const watch = (panel) => {
        const url = panel.dataset.draftPoll;
        if (!url) return;
        let attempts = 0;
        const poll = async () => {
            if (!panel.isConnected) return;
            if (document.hidden) { window.setTimeout(poll, 5000); return; }
            try {
                const response = await fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                if (!response.ok) throw new Error('Status unavailable');
                const data = await response.json();
                if (!['queued', 'running'].includes(data.status)) {
                    const template = document.createElement('template');
                    template.innerHTML = data.html;
                    const result = template.content.querySelector('.case-draft-panel');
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
