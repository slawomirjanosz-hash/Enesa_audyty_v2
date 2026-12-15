(() => {
    const viewport = () => {
        document.documentElement.style.setProperty('--app-viewport-height', `${window.visualViewport?.height || window.innerHeight}px`);
        document.documentElement.style.setProperty('--app-viewport-top', `${window.visualViewport?.offsetTop || 0}px`);
        document.documentElement.style.setProperty('--app-viewport-left', `${window.visualViewport?.offsetLeft || 0}px`);
        document.documentElement.style.setProperty('--app-viewport-width', `${window.visualViewport?.width || window.innerWidth}px`);
    };
    viewport();
    window.visualViewport?.addEventListener('resize', viewport);
    window.visualViewport?.addEventListener('scroll', viewport);
    window.addEventListener('resize', viewport);
    // Explicit overlay conventions used by CRM, company cards, offers, tasks and PDF previews.
    const overlays = '[data-task-modal], .user-modal-overlay, .project-modal, .aw-modal, .modal-overlay, #modalOverlay, #userModalOverlay, #session-expired-modal, #pdf-modal, [id^="modal-"], [id$="-modal"]';
    const prepare = root => {
        root.querySelectorAll(overlays).forEach(modal => {
            if (getComputedStyle(modal).position === 'fixed') modal.dataset.appModal = '';
        });
        if (window.innerWidth > 1023) return;
        root.querySelectorAll('.content-area table:has(thead)').forEach(table => {
            if (table.closest('[contenteditable],.ql-editor,.tiptap,.rich-text,.offer-content')) return;
            let container = table.parentElement;
            if (!container) return;
            const scroll = getComputedStyle(container).overflowX;
            if (!['auto', 'scroll'].includes(scroll)) {
                container = document.createElement('div');
                table.before(container);
                container.append(table);
            }
            container.classList.add('app-table-scroll');
            if (table.querySelectorAll('thead tr:first-child th').length > 4) container.classList.add('app-table-wide');
            container.tabIndex = 0;
            container.setAttribute('role', 'region');
            container.setAttribute('aria-label', 'Tabela — przewiń w poziomie, aby zobaczyć pozostałe kolumny');
        });
    };
    prepare(document);
    window.addEventListener('resize', () => prepare(document));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && document.body.classList.contains('mobile-menu-open')) {
            document.querySelector('#mobileMenuToggle')?.click();
            document.querySelector('#mobileMenuToggle')?.focus();
        }
    });
})();
