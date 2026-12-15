(() => {
    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/pwa-sw.js', {scope: '/', updateViaCache: 'none'}).catch(() => {});
        });
    }
    let installPrompt = null;
    const standalone = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const update = () => {
        const installed = standalone();
        document.querySelectorAll('[data-pwa-install]').forEach(button => { button.hidden = installed || !installPrompt; });
        document.querySelectorAll('[data-pwa-install-status]').forEach(status => {
            if (installed) status.textContent = 'Korzystasz już z zainstalowanej aplikacji.';
        });
        document.querySelectorAll('[data-pwa-install-instructions]').forEach(box => { box.hidden = installed; });
        document.querySelectorAll('.pwa-install-link').forEach(link => { link.hidden = installed; });
    };
    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        installPrompt = event;
        update();
    });
    document.addEventListener('click', async event => {
        if (!event.target.closest('[data-pwa-install]') || !installPrompt) return;
        const prompt = installPrompt;
        installPrompt = null;
        update();
        try {
            await prompt.prompt();
            const choice = await prompt.userChoice;
            document.querySelectorAll('[data-pwa-install-status]').forEach(status => {
                status.textContent = choice.outcome === 'accepted' ? 'Instalacja została zatwierdzona. Poszukaj ikony aplikacji na telefonie.' : 'Możesz zainstalować aplikację później z menu przeglądarki.';
            });
        } catch (_) {
            document.querySelectorAll('[data-pwa-install-status]').forEach(status => { status.textContent = 'Skorzystaj z instrukcji instalacji poniżej.'; });
        }
    });
    window.addEventListener('appinstalled', () => { installPrompt = null; update(); });
    window.matchMedia('(display-mode: standalone)').addEventListener('change', update);
    update();
})();
