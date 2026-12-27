(() => {
    'use strict';
    const configNode = document.getElementById('dictation-config');
    const config = configNode ? JSON.parse(configNode.textContent) : {};
    const supported = () => Boolean(config.endpoint && window.isSecureContext && navigator.mediaDevices?.getUserMedia && window.MediaRecorder);
    const token = () => document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('input[name="_token"]')?.value || '';
    window.EnesaDictationTransport = {
        supported,
        start(callbacks) {
            let active = true, stream, recorder, timer, ticker, polling, cancelUrl, chunks = [], bytes = 0;
            const abort = new AbortController();
            const clear = () => {clearTimeout(timer); clearTimeout(polling); clearInterval(ticker);};
            const stopTracks = () => stream?.getTracks().forEach(track => track.stop());
            const remove = () => {
                if (cancelUrl) fetch(cancelUrl, {method:'DELETE',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':token()}}).catch(() => {});
            };
            const cancel = () => {
                if (!active) return;
                active = false; clear(); abort.abort();
                if (recorder?.state === 'recording') recorder.stop();
                stopTracks(); chunks = []; remove();
            };
            const fail = message => {if (!active) return; cancel(); callbacks.error(message);};
            const request = async (url, options = {}) => {
                const r = await fetch(url, {credentials:'same-origin',signal:abort.signal,headers:{Accept:'application/json','X-CSRF-TOKEN':token()},...options});
                const data = await r.json().catch(() => ({}));
                if (!r.ok) throw Error(data.message || (r.status === 413 ? 'Nagranie jest za duże.' : 'Nie udało się przetworzyć nagrania. Sprawdź połączenie i spróbuj ponownie.'));
                return data;
            };
            const upload = async () => {
                stopTracks(); clear();
                if (!active) return;
                if (!bytes) {fail('Nie zarejestrowano dźwięku. Spróbuj ponownie.'); return;}
                callbacks.state('processing', 'Przesyłanie nagrania do serwera aplikacji…');
                const body = new FormData();
                body.append('audio', new Blob(chunks, {type:recorder.mimeType}), 'dictation.audio');
                chunks = [];
                try {
                    const created = await request(config.endpoint, {method:'POST',body});
                    cancelUrl = created.cancel_url;
                    if (!active) {remove(); return;}
                    let attempts = 0;
                    const poll = async () => {
                        if (!active) return;
                        try {
                            const result = await request(created.status_url);
                            if (!active) return;
                            if (result.status === 'ready') {
                                active = false; clear(); remove();
                                callbacks.text(result.text || '');
                                return;
                            }
                            if (['failed','cancelled'].includes(result.status)) {fail(result.error || 'Przetwarzanie nagrania zostało przerwane.'); return;}
                            callbacks.state('processing', result.status === 'processing' ? 'Rozpoznawanie mowy na serwerze…' : 'Nagranie czeka na rozpoznanie…');
                            if (++attempts >= 180) {fail('Przetwarzanie trwa zbyt długo. Spróbuj ponownie za chwilę.'); return;}
                            polling = setTimeout(poll, 2000);
                        } catch (error) {if (active) fail(error.message);}
                    };
                    polling = setTimeout(poll, 500);
                } catch (error) {if (active) fail(error.message);}
            };
            const stop = () => {
                if (!active || recorder?.state !== 'recording') return;
                clear(); callbacks.state('processing', 'Kończenie nagrania…');
                recorder.stop();
            };
            callbacks.state('starting', 'Zezwól stronie na użycie mikrofonu. Nagranie przetworzy serwer aplikacji.');
            Promise.resolve().then(() => navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true},video:false})).then(media => {
                stream = media;
                if (!active) {stopTracks(); return;}
                const type = ['audio/webm;codecs=opus','audio/mp4','audio/ogg;codecs=opus','audio/webm'].find(t => window.MediaRecorder.isTypeSupported?.(t));
                recorder = new window.MediaRecorder(stream, type ? {mimeType:type} : {});
                recorder.ondataavailable = event => {
                    if (!active || !event.data.size) return;
                    bytes += event.data.size;
                    if (bytes > 5 * 1024 * 1024) {fail('Nagranie jest za duże. Nagraj krótszy fragment.'); return;}
                    chunks.push(event.data);
                };
                recorder.onerror = () => fail('Nagrywanie zostało przerwane. Sprawdź mikrofon i spróbuj ponownie.');
                recorder.onstop = upload;
                recorder.start(1000);
                let seconds = 0;
                callbacks.state('recording', 'Nagrywanie… 0 / 60 s. Kliknij mikrofon, aby zakończyć.');
                ticker = setInterval(() => {seconds++; callbacks.state('recording', 'Nagrywanie… '+seconds+' / 60 s. Kliknij mikrofon, aby zakończyć.');}, 1000);
                timer = setTimeout(stop, 60000);
            }).catch(error => {
                const message = {
                    NotAllowedError:'Zezwól tej stronie na dostęp do mikrofonu w ustawieniach przeglądarki.',
                    NotFoundError:'Nie znaleziono mikrofonu. Sprawdź jego podłączenie.',
                    NotReadableError:'Nie można odczytać mikrofonu. Sprawdź, czy nie używa go inny program.',
                }[error.name] || 'Nie udało się uruchomić nagrywania. Sprawdź mikrofon i spróbuj ponownie.';
                fail(message);
            });
            return {stop,cancel};
        }
    };
})();
