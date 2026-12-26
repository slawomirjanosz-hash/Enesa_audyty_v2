(() => {
    'use strict';
    const navigation = document.querySelector('[data-case-tabs]');
    if (!navigation) return;
    const links = [...navigation.querySelectorAll('[data-tab-link]')];
    const panels = [...document.querySelectorAll('[data-case-tab]')];
    const select = key => {
        if (!links.some(link => link.dataset.tabLink === key)) key = 'overview';
        panels.forEach(panel => { panel.hidden = panel.dataset.caseTab !== key; });
        if (document.documentElement) delete document.documentElement.dataset.initialCaseTab;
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
    const fromLocation = () => {
        const hash = location.hash.slice(1);
        const isMessage = hash === 'reply-draft' || /^message-\d+$/.test(hash);
        const isTask = /^task-\d+$/.test(hash) || hash === 'new-task';
        if (isMessage || isTask) {
            select(isMessage ? 'messages' : 'tasks');
            const message = document.getElementById(hash);
            if (message) {
                if (message.tagName === 'DETAILS') message.open = true;
                for (let parent = message.parentElement; parent; parent = parent.parentElement) {
                    if (parent.tagName === 'DETAILS') parent.open = true;
                }
                const content = message.querySelector('details');
                if (content) content.open = true;
                message.scrollIntoView({block: 'start'});
            }
            return;
        }
        select(hash || new URL(location.href).searchParams.get('tab'));
    };
    window.addEventListener('popstate', fromLocation);
    window.addEventListener('hashchange', fromLocation);
    document.addEventListener?.('click', event => {
        const link = event.target.closest('[data-open-reply]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        history.pushState(null, '', new URL(link.href));
        fromLocation();
        document.querySelector('#reply-draft textarea')?.focus({preventScroll: true});
    });
    fromLocation();
})();
