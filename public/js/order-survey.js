(() => {
    'use strict';
    document.querySelector('[data-survey-dictate]')?.addEventListener('click', () => {
        document.getElementById('survey-instructions')?.focus();
        document.querySelector('.dictation-toggle')?.click();
    });
    document.querySelector('[data-survey-copy]')?.addEventListener('click', async () => {
        const field = document.querySelector('[data-survey-link]');
        const note = document.querySelector('[data-survey-copy-status]');
        if (!field) return;
        try { await navigator.clipboard.writeText(field.value); if (note) note.textContent = 'Skopiowano link. Możesz wkleić go do wiadomości.'; }
        catch (_) { field.focus(); field.select(); if (note) note.textContent = 'Zaznaczono link. Skopiuj go klawiszami Ctrl+C.'; }
    });
    document.querySelector('[data-survey-add]')?.addEventListener('click', () => {
        const list = document.querySelector('[data-survey-questions]');
        const template = document.querySelector('[data-survey-question-template]');
        const index = list.querySelectorAll('[data-survey-question]').length;
        if (index >= 20) return;
        list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(index)));
    });
    const panel = document.querySelector('[data-survey-poll]');
    if (panel) {
        let attempts = 0;
        const poll = async () => {
            if (!panel.isConnected) return;
            if (document.hidden) { window.setTimeout(poll, 5000); return; }
            try {
                const r = await fetch(panel.dataset.surveyPoll, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                if ([401,403,404].includes(r.status)) return;
                if (!r.ok) throw Error('Status unavailable');
                const data = await r.json();
                if (!['queued','generating'].includes(data.status)) { window.location.reload(); return; }
            } catch (_) { /* Keep the waiting screen during a temporary connection failure. */ }
            if (++attempts < 120) window.setTimeout(poll, 4000);
            else panel.textContent = 'Przygotowanie trwa dłużej. Odśwież stronę, aby sprawdzić wynik.';
        };
        window.setTimeout(poll, 3000);
    }
})();
