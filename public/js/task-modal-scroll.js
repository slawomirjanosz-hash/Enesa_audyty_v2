(() => {
    if (window.taskModalScrollInitialized) return;
    window.taskModalScrollInitialized = true;
    const dialogs = [...document.querySelectorAll('dialog.board-dialog, [data-task-modal]')];
    if (!dialogs.length) return;
    let position = null;
    const visible = dialog => {
        if (dialog.hidden) return false;
        if (dialog instanceof HTMLDialogElement && !dialog.open) return false;
        const style = getComputedStyle(dialog);
        return style.display !== 'none' && style.visibility !== 'hidden' && dialog.getClientRects().length > 0;
    };
    const update = () => {
        if (dialogs.some(visible)) {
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
    window.addEventListener('pageshow', update);
    update();
})();
