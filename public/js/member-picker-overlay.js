(() => {
    const init = () => document.querySelectorAll('[data-member-overlay]').forEach(picker => {
        const summary = picker.querySelector('summary');
        const panel = picker.querySelector('.project-member-panel');
        const options = picker.querySelector('.project-member-options');
        const hide = () => {
            if (typeof panel.hidePopover === 'function' && panel.matches(':popover-open')) panel.hidePopover();
        };
        const position = () => {
            if (!picker.open) { hide(); return; }
            if (!summary.getClientRects().length) { picker.open = false; hide(); return; }
            const rect = summary.getBoundingClientRect();
            const viewport = window.visualViewport;
            const top = viewport?.offsetTop || 0;
            const bottom = top + (viewport?.height || innerHeight);
            if (rect.bottom < top || rect.top > bottom) { picker.open = false; hide(); return; }
            const below = bottom - rect.bottom - 8;
            const above = rect.top - top - 8;
            const upward = below < 240 && above > below;
            const height = Math.min(300, Math.max(70, upward ? above : below));
            const width = Math.min(rect.width, (viewport?.width || innerWidth) - 16);
            panel.style.width = width + 'px';
            panel.style.maxHeight = height + 'px';
            options.style.maxHeight = Math.max(30, height - 66) + 'px';
            panel.style.left = Math.max(8, Math.min(rect.left, innerWidth - width - 8)) + 'px';
            if (typeof panel.showPopover === 'function' && !panel.matches(':popover-open')) panel.showPopover();
            const actualHeight = Math.min(panel.getBoundingClientRect().height, height);
            panel.style.top = (upward ? rect.top - actualHeight - 4 : rect.bottom + 4) + 'px';
        };
        picker.addEventListener('toggle', position);
        panel.addEventListener('input', () => queueMicrotask(position));
        window.addEventListener('resize', position);
        window.addEventListener('scroll', position, true);
        window.visualViewport?.addEventListener('resize', position);
        window.visualViewport?.addEventListener('scroll', position);
        document.addEventListener('pointerdown', event => { if (!picker.contains(event.target)) { picker.open = false; hide(); } }, true);
        document.addEventListener('focusin', event => { if (picker.open && !picker.contains(event.target)) { picker.open = false; hide(); } });
        window.addEventListener('keydown', event => {
            if (event.key === 'Escape' && picker.open) { event.preventDefault(); event.stopPropagation(); picker.open = false; hide(); summary.focus({preventScroll:true}); }
        }, true);
        picker.closest('form')?.addEventListener('reset', () => { picker.open = false; hide(); });
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
