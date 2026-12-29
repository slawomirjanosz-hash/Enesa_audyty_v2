(() => {
    'use strict';
    const channel = 'enesa.internal-app-state.v1';
    const limit = 2 * 1024 * 1024;
    const frame = document.getElementById('internalApplicationFrame');
    const status = document.getElementById('internalApplicationStateStatus');
    if (!frame || !frame.dataset.stateKey) return;
    const key = frame.dataset.stateKey;
    const dataBusy = new Set();
    window.addEventListener('message', async event => {
        const message = event.data;
        if (event.source !== frame.contentWindow || !message || message.channel !== 'enesa.heat-data.v1' || typeof message.id !== 'string' || message.id.length > 100) return;
        if (!['weather', 'price'].includes(message.action)) return;
        const answer = result => frame.contentWindow?.postMessage({ channel: 'enesa.heat-data.v1', id: message.id, ...result }, '*');
        if (dataBusy.has(message.action)) { answer({ ok: false, error: 'Poczekaj na zakończenie poprzedniego pobierania.' }); return; }
        const source = message.action === 'weather' ? frame.dataset.weatherUrl : frame.dataset.priceUrl;
        if (!source) { answer({ ok: false, error: 'Brak połączenia z usługą danych.' }); return; }
        const url = new URL(source, location.href);
        if (url.origin !== location.origin) return;
        if (message.action === 'weather') {
            const p = message.payload;
            if (!p || ![p.latitude, p.longitude, p.year].every(Number.isFinite)) { answer({ ok: false, error: 'Niepoprawna lokalizacja lub rok.' }); return; }
            for (const name of ['latitude', 'longitude', 'year']) url.searchParams.set(name, p[name]);
        }
        dataBusy.add(message.action);
        try {
            const response = await fetch(url.href, { credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(90000) });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Nie udało się pobrać danych.');
            answer({ ok: true, data });
        } catch (error) { answer({ ok: false, error: error.message || 'Błąd połączenia z usługą danych.' }); }
        finally { dataBusy.delete(message.action); }
    });
    const show = text => { if (status) status.textContent = text; };
    const reply = (id, result) => frame.contentWindow?.postMessage({ channel, id, ...result }, '*');
    window.addEventListener('message', event => {
        // The HTML remains in an opaque sandbox. Its own scoped state is the
        // only data it may read or write; storage keys never come from it.
        if (event.source !== frame.contentWindow) return;
        const message = event.data;
        if (!message || message.channel !== channel || typeof message.id !== 'string' || message.id.length > 100) return;
        if (!['read', 'write'].includes(message.action)) return;
        try {
            if (message.action === 'read') {
                const raw = localStorage.getItem(key);
                if (raw && raw.length > limit) throw new Error('size');
                const state = raw ? JSON.parse(raw) : null;
                reply(message.id, { ok: true, state });
                show(raw ? 'Przywrócono zapis z tej przeglądarki. Dane są osobne dla Twojego konta i tej aplikacji.' : 'Ustawienia będą zapamiętywane na tym urządzeniu, osobno dla Twojego konta.');
            } else {
                if (!message.state || message.state.version !== 1 || !['form', 'custom'].includes(message.state.kind)) return;
                const raw = JSON.stringify(message.state);
                if (raw.length > limit) throw new Error('size');
                localStorage.setItem(key, raw);
                reply(message.id, { ok: true });
                show('Zapisano automatycznie w tej przeglądarce. Dane są osobne dla Twojego konta i tej aplikacji.');
            }
        } catch {
            reply(message.id, { ok: false });
            show('Automatyczny zapis jest niedostępny lub pamięć jest pełna. Zapisz ważne wyniki do pliku.');
        }
    });
})();
