(() => {
    if (window.taskModalScrollInitialized) return;
    window.taskModalScrollInitialized = true;
    const dialogs = [...document.querySelectorAll('dialog:not([popover]), [data-task-modal], [data-app-modal], #ic-panel')];
    let position = null;
    const visible = dialog => {
        if (dialog.id === 'ic-panel' && window.innerWidth > 1023) return false;
        if (dialog.hidden) return false;
        if (dialog instanceof HTMLDialogElement && !dialog.open) return false;
        const style = getComputedStyle(dialog);
        return style.display !== 'none' && style.visibility !== 'hidden' && dialog.getClientRects().length > 0;
    };
    const update = () => {
        const menuOpen = window.innerWidth <= 1023 && document.body.classList.contains('mobile-menu-open');
        if (menuOpen || dialogs.some(visible)) {
            if (position) return;
            // Fixing the body also prevents background swipes in mobile Safari.
            position = {x: window.scrollX, y: window.scrollY};
            document.body.style.setProperty('--task-modal-page-top', `${-position.y}px`);
            document.body.style.setProperty('--task-modal-page-left', `${-position.x}px`);
            document.documentElement.classList.add('task-modal-scroll-locked');
            document.body.classList.add('task-modal-scroll-locked');
        } else if (position) {
            const previous = position;
            position = null;
            document.documentElement.classList.remove('task-modal-scroll-locked');
            document.body.classList.remove('task-modal-scroll-locked');
            document.body.style.removeProperty('--task-modal-page-top');
            document.body.style.removeProperty('--task-modal-page-left');
            window.scrollTo({left: previous.x, top: previous.y, behavior: 'instant'});
        }
    };
    const observer = new MutationObserver(update);
    dialogs.forEach(dialog => {
        observer.observe(dialog, {attributes: true, attributeFilter: ['open', 'style', 'class', 'hidden']});
        dialog.addEventListener('close', update);
    });
    observer.observe(document.body, {attributes: true, attributeFilter: ['class']});
    window.addEventListener('resize', update);
    window.addEventListener('pageshow', update);
    update();
})();
