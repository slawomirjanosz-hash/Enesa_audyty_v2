(() => {
    if (window.enesaDictationLoaded) return;
    window.enesaDictationLoaded = true;
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const selector = 'textarea,input:not([type]),input[type="text"],[contenteditable="true"],[contenteditable="plaintext-only"]';
    const blocked = '[inert],[hidden],[aria-hidden="true"],[data-full-read-only-form],[data-dictation="off"]';
    const eligible = field => {
        if (!field?.matches?.(selector) || !field.isConnected || field.closest(blocked)) return false;
        if (field.matches(':disabled') || field.readOnly || field.getAttribute('aria-readonly') === 'true') return false;
        if (!field.getClientRects().length || getComputedStyle(field).visibility === 'hidden') return false;
        if (field.tagName === 'INPUT') {
            if (/^(numeric|decimal|tel|email|url)$/.test(field.inputMode)) return false;
            if (/(password|one-time-code|username|postal-code|cc-)/i.test(field.autocomplete)) return false;
            if (/(password|token|secret|api.?key|postcode|postal|nip|regon|iban|swift|(^|[_-])krs($|[_-]))/i.test(field.name + ' ' + field.id)) return false;
        }
        return true;
    };
    const init = () => {
        const dock = document.createElement('div');
        dock.className = 'dictation-dock'; dock.hidden = true;
        const button = document.createElement('button');
        button.type = 'button'; button.className = 'btn-icon dictation-toggle';
        button.innerHTML = '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2M12 19v3M8 22h8"/></svg>';
        const status = document.createElement('span');
        status.className = 'dictation-status'; status.id = 'dictation-status';
        status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite');
        status.hidden = true;
        button.setAttribute('aria-describedby', status.id);
        dock.append(button, status); document.body.append(dock);
        const popover = typeof dock.showPopover === 'function';
        if (popover) dock.setAttribute('popover', 'manual');
        let target = null, session = null, noticeTimer = null;
        const say = message => {
            clearTimeout(noticeTimer);
            status.textContent = message; status.hidden = !message;
        };
        const appearance = () => {
            const active = Boolean(session);
            const supported = Boolean(Recognition && window.isSecureContext);
            button.setAttribute('aria-pressed', String(active));
            button.setAttribute('aria-disabled', String(!supported));
            button.setAttribute('aria-label', active ? 'Zatrzymaj dyktowanie' : (supported ? 'Dyktuj tekst po polsku' : 'Dyktowanie niedostępne — pokaż pomoc'));
            button.title = active ? 'Zatrzymaj dyktowanie' : (supported ? 'Dyktuj po polsku. Dźwięk rozpoznaje usługa przeglądarki.' : 'Dyktowanie niedostępne w tej przeglądarce — kliknij, aby zobaczyć pomoc.');
        };
        const end = (message = '') => {
            const old = session; session = null;
            if (old) {
                clearTimeout(old.timer);
                try { old.recognition.abort(); } catch (_) { /* A stopped browser service needs no further cleanup. */ }
            }
            appearance(); say(message);
            if (message) noticeTimer = setTimeout(() => say(''), 8000);
        };
        const hide = () => {
            end(); target?.classList.remove('dictation-target'); target = null;
            if (popover && dock.matches(':popover-open')) dock.hidePopover();
            dock.hidden = true;
        };
        const place = () => {
            if (!eligible(target)) { hide(); return; }
            const rect = target.getBoundingClientRect();
            const viewport = window.visualViewport;
            const top = viewport?.offsetTop || 0, left = viewport?.offsetLeft || 0;
            const width = viewport?.width || window.innerWidth, height = viewport?.height || window.innerHeight;
            if (rect.bottom <= top || rect.top >= top + height || rect.right <= left || rect.left >= left + width) { hide(); return; }
            dock.style.left = Math.max(left + 4, Math.min(rect.right - button.offsetWidth - 4, left + width - button.offsetWidth - 4)) + 'px';
            dock.style.top = Math.max(top + 4, rect.top + Math.min(3, Math.max(0, (rect.height - button.offsetHeight) / 2))) + 'px';
            // A transformed dialog can establish a fixed containing block in older browsers.
            if (!popover) {
                const actual = dock.getBoundingClientRect();
                dock.style.left = (parseFloat(dock.style.left) + parseFloat(dock.style.left) - actual.left) + 'px';
                dock.style.top = (parseFloat(dock.style.top) + parseFloat(dock.style.top) - actual.top) + 'px';
            }
        };
        const show = field => {
            if (!eligible(field)) { hide(); return; }
            if (target !== field) {
                end(); target?.classList.remove('dictation-target'); target = field;
                target.classList.add('dictation-target');
            }
            const host = field.closest('dialog[open]') || document.body;
            if (dock.parentElement !== host) {
                if (popover && dock.matches(':popover-open')) dock.hidePopover();
                host.append(dock);
            }
            dock.hidden = false;
            if (popover && !dock.matches(':popover-open')) dock.showPopover();
            appearance(); place();
        };
        const writer = field => {
            if (field.matches('input,textarea')) {
                let expected = field.value, start = field.selectionStart ?? expected.length, finish = field.selectionEnd ?? start;
                return text => {
                    if (field.value !== expected) return false;
                    const before = expected.slice(0, start), after = expected.slice(finish);
                    const prefix = before && !/\s$/.test(before) && !/^[,.;:!?)]/.test(text) ? ' ' : '';
                    const suffix = after && !/^\s|^[,.;:!?)]/.test(after) ? ' ' : '';
                    let chunk = prefix + text + suffix;
                    const available = field.maxLength < 0 ? Infinity : field.maxLength - before.length - after.length;
                    if (chunk.length > available) { say('Osiągnięto limit długości pola.'); return false; }
                    field.value = before + chunk + after;
                    start = finish = before.length + chunk.length; expected = field.value;
                    field.setSelectionRange(start, finish);
                    field.dispatchEvent(new Event('input', {bubbles: true}));
                    return true;
                };
            }
            const container = field.closest('.ql-container');
            const quill = container ? window.Quill?.find?.(container) : null;
            if (quill?.insertText) {
                let selection = quill.getSelection() || {index: quill.getLength() - 1, length: 0};
                let expected = quill.getText();
                return text => {
                    if (quill.getText() !== expected) return false;
                    const before = expected.slice(0, selection.index), after = expected.slice(selection.index + selection.length);
                    const chunk = (before && !/\s$/.test(before) ? ' ' : '') + text + (after && !/^\s|^[,.;:!?)]/.test(after) ? ' ' : '');
                    if (selection.length) quill.deleteText(selection.index, selection.length, 'user');
                    quill.insertText(selection.index, chunk, 'user');
                    selection = {index: selection.index + chunk.length, length: 0};
                    quill.setSelection(selection.index, 0, 'silent'); expected = quill.getText();
                    return true;
                };
            }
            const selection = window.getSelection();
            let range = selection?.rangeCount ? selection.getRangeAt(0).cloneRange() : document.createRange();
            if (!field.contains(range.commonAncestorContainer)) { range.selectNodeContents(field); range.collapse(false); }
            let expected = field.innerHTML;
            return text => {
                if (field.innerHTML !== expected) return false;
                const leading = document.createRange(), trailing = document.createRange();
                leading.selectNodeContents(field); leading.setEnd(range.startContainer, range.startOffset);
                trailing.selectNodeContents(field); trailing.setStart(range.endContainer, range.endOffset);
                const before = leading.toString(), after = trailing.toString();
                range.deleteContents();
                const node = document.createTextNode((before && !/\s$/.test(before) && !/^[,.;:!?)]/.test(text) ? ' ' : '') + text + (after && !/^\s|^[,.;:!?)]/.test(after) ? ' ' : ''));
                range.insertNode(node); range.setStartAfter(node); range.collapse(true);
                selection.removeAllRanges(); selection.addRange(range);
                expected = field.innerHTML;
                field.dispatchEvent(new Event('input', {bubbles: true}));
                return true;
            };
        };
        const start = () => {
            if (!eligible(target)) { hide(); return; }
            if (!Recognition || !window.isSecureContext) {
                say('Ta przeglądarka nie obsługuje dyktowania. Możesz użyć mikrofonu klawiatury telefonu albo otworzyć program w Chrome.'); return;
            }
            const field = target;
            let recognition, insert;
            try { recognition = new Recognition(); insert = writer(field); }
            catch (_) { say('Nie udało się uruchomić mikrofonu. Spróbuj ponownie.'); return; }
            const current = {recognition, field, insert, seen: new Set(), timer: null, writing: false};
            session = current; appearance();
            recognition.lang = 'pl-PL'; recognition.continuous = true; recognition.interimResults = true;
            recognition.maxAlternatives = 1;
            say('Uruchamianie mikrofonu… Dźwięk rozpoznaje usługa przeglądarki.');
            recognition.onstart = () => {
                if (session !== current) return;
                clearTimeout(current.timer); say('Słucham… Kliknij mikrofon, aby zakończyć.');
            };
            recognition.onresult = event => {
                if (session !== current) return;
                if (!eligible(field) || field !== target) { hide(); return; }
                let interim = '';
                for (let i = event.resultIndex ?? 0; i < event.results.length; i++) {
                    const result = event.results[i], text = (result[0]?.transcript || '').trim();
                    if (!result.isFinal) { interim += text + ' '; continue; }
                    if (!text || current.seen.has(i)) continue;
                    current.seen.add(i); current.writing = true;
                    const accepted = insert(text); current.writing = false;
                    if (!accepted) { end('Dyktowanie zatrzymane. Sprawdź treść i limit długości pola.'); return; }
                }
                say(interim ? 'Słucham: ' + interim.trim().slice(-200) : 'Słucham… Kliknij mikrofon, aby zakończyć.');
            };
            recognition.onerror = event => {
                if (session !== current) return;
                const messages = {
                    'not-allowed': 'Zezwól tej stronie na dostęp do mikrofonu w ustawieniach przeglądarki.',
                    'service-not-allowed': 'Usługa dyktowania jest niedostępna w tej przeglądarce. Możesz użyć mikrofonu klawiatury telefonu.',
                    'audio-capture': 'Nie wykryto dostępnego mikrofonu. Sprawdź jego podłączenie i uprawnienia.',
                    'network': 'Nie udało się połączyć z usługą rozpoznawania mowy. Sprawdź połączenie z internetem.',
                    'no-speech': 'Nie rozpoznano mowy. Kliknij mikrofon i spróbuj ponownie.',
                    'language-not-supported': 'Ta przeglądarka nie obsługuje dyktowania po polsku.',
                };
                end(messages[event.error] || 'Dyktowanie zostało zatrzymane. Możesz spróbować ponownie.');
            };
            recognition.onend = () => {
                if (session !== current) return;
                session = null; clearTimeout(current.timer); appearance(); say('Dyktowanie zakończone. Możesz poprawić tekst.');
                noticeTimer = setTimeout(() => say(''), 5000);
            };
            current.timer = setTimeout(() => { if (session === current) end('Mikrofon nie został uruchomiony. Sprawdź uprawnienia i spróbuj ponownie.'); }, 15000);
            try { recognition.start(); } catch (_) { end('Nie udało się uruchomić dyktowania. Spróbuj ponownie.'); }
        };
        button.addEventListener('pointerdown', event => event.preventDefault());
        button.addEventListener('click', event => {
            event.preventDefault(); event.stopPropagation();
            if (session) {
                const current = session; say('Kończenie dyktowania…');
                try { current.recognition.stop(); } catch (_) { end('Dyktowanie zakończone.'); return; }
                clearTimeout(current.timer);
                current.timer = setTimeout(() => { if (session === current) end('Dyktowanie zakończone.'); }, 3000);
            } else start();
        });
        document.addEventListener('focusin', event => {
            if (dock.contains(event.target)) return;
            show(event.target.closest?.(selector));
        });
        document.addEventListener('pointerdown', event => {
            if (dock.contains(event.target)) return;
            if (event.target === target || target?.contains(event.target)) {
                if (session) end(); // Manual cursor movement ends this insertion session.
            } else hide();
        }, true);
        document.addEventListener('input', event => { if (session && !session.writing && (event.target === target || target?.contains(event.target))) end(); }, true);
        document.addEventListener('keydown', event => { if (event.key === 'Escape' && session) { event.preventDefault(); event.stopPropagation(); end('Dyktowanie zakończone.'); } }, true);
        document.addEventListener('submit', hide, true);
        document.addEventListener('reset', hide, true);
        document.addEventListener('visibilitychange', () => { if (document.hidden) hide(); });
        window.addEventListener('pagehide', hide);
        window.addEventListener('resize', () => { if (target) place(); });
        document.addEventListener('scroll', () => { if (target) place(); }, true);
        window.visualViewport?.addEventListener('resize', () => { if (target) place(); });
        window.visualViewport?.addEventListener('scroll', () => { if (target) place(); });
        new MutationObserver(() => { if (target && !eligible(target)) hide(); }).observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ['disabled', 'readonly', 'contenteditable', 'hidden', 'aria-hidden', 'aria-readonly', 'inert', 'data-full-read-only-form', 'open', 'style', 'class']});
        appearance();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
