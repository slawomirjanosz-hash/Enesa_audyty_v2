(() => {
    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/pwa-sw.js', {scope: '/', updateViaCache: 'none'}).catch(() => {});
        });
    }
    let installPrompt = null;
    let installedHere = false, installationPending = false, dismissed = false;
    const dismissalKey = 'pwa-install-dismissed-until';
    try { dismissed = Number(window.localStorage.getItem(dismissalKey)) > Date.now(); } catch (_) {}
    const dismiss = () => {
        dismissed = true;
        try { window.localStorage.setItem(dismissalKey, String(Date.now() + 7 * 86400000)); } catch (_) {}
    };
    const standalone = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const update = () => {
        const installed = standalone() || installedHere;
        document.querySelectorAll('[data-pwa-install]').forEach(button => {
            button.hidden = false;
            button.textContent = installed ? 'Pokaż instrukcję instalacji' : 'Zainstaluj aplikację';
        });
        document.querySelectorAll('[data-pwa-banner]').forEach(banner => { banner.hidden = installed || installationPending || dismissed; });
        document.querySelectorAll('[data-pwa-install-status]').forEach(status => {
            if (installed) status.textContent = 'Strona jest otwarta w trybie aplikacji. Jeśli nie masz jej ikony na ekranie telefonu, skorzystaj z instrukcji poniżej w przeglądarce telefonu.';
        });
        document.querySelectorAll('[data-pwa-install-instructions]').forEach(box => { box.hidden = false; });
        document.querySelectorAll('.pwa-install-link').forEach(link => { link.hidden = false; });
    };
    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        installPrompt = event;
        update();
    });
    document.addEventListener('click', async event => {
        if (event.target.closest('[data-pwa-dismiss]')) { dismiss(); update(); return; }
        if (!event.target.closest('[data-pwa-install]')) return;
        if (!installPrompt) {
            // A normal link opens /install on unsupported/embedded browsers and iOS.
            const guide = document.querySelectorAll('[data-pwa-install-instructions]')[0];
            if (guide) {
                event.preventDefault();
                guide.hidden = false;
                guide.scrollIntoView?.({behavior: 'smooth', block: 'start'});
                guide.focus?.({preventScroll: true});
                document.querySelectorAll('[data-pwa-install-status]').forEach(status => {
                    status.textContent = 'Wybierz poniżej instrukcję dla Androida lub iPhone’a. Jeśli link otwarto w innej aplikacji, najpierw otwórz go w Chrome lub Safari.';
                });
            }
            return;
        }
        event.preventDefault();
        const prompt = installPrompt;
        installPrompt = null;
        update();
        try {
            await prompt.prompt();
            const choice = await prompt.userChoice;
            installationPending = choice.outcome === 'accepted';
            update();
            document.querySelectorAll('[data-pwa-install-status]').forEach(status => {
                status.textContent = choice.outcome === 'accepted' ? 'Instalacja została zatwierdzona. Poszukaj ikony aplikacji na telefonie.' : 'Możesz zainstalować aplikację później z menu przeglądarki.';
            });
        } catch (_) {
            document.querySelectorAll('[data-pwa-install-status]').forEach(status => { status.textContent = 'Skorzystaj z instrukcji instalacji poniżej.'; });
        }
    });
    window.addEventListener('appinstalled', () => { installPrompt = null; installedHere = true; dismiss(); update(); });
    const displayMode = window.matchMedia('(display-mode: standalone)');
    if (displayMode.addEventListener) displayMode.addEventListener('change', update);
    else displayMode.addListener?.(update);
    update();
})();
