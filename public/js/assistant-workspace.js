(() => {
    'use strict';
    const navigation = document.querySelector('[data-case-tabs]');
    if (!navigation) return;
    const links = [...navigation.querySelectorAll('[data-tab-link]')];
    const panels = [...document.querySelectorAll('[data-case-tab]')];
    const select = key => {
        if (!links.some(link => link.dataset.tabLink === key)) key = 'overview';
        panels.forEach(panel => { panel.hidden = panel.dataset.caseTab !== key; });
        links.forEach(link => {
            if (link.dataset.tabLink === key) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    };
    navigation.addEventListener('click', event => {
        const link = event.target.closest('[data-tab-link]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        const url = new URL(link.href);
        history.pushState(null, '', url);
        select(link.dataset.tabLink);
    });
    const fromLocation = () => select(location.hash.slice(1) || new URL(location.href).searchParams.get('tab'));
    window.addEventListener('popstate', fromLocation);
    window.addEventListener('hashchange', fromLocation);
    fromLocation();
})();
