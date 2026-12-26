(() => {
    'use strict';
    const normalize = (root, changed = null, loadedConflict = false) => {
        const full = root.querySelector('input[type="checkbox"][value="system.full_access"]');
        const readOnly = root.querySelector('input[type="checkbox"][value="system.full_read_only"]');
        const note = root.querySelector('[data-access-mode-status]');
        if (note) { note.hidden = true; note.textContent = ''; }
        if (!loadedConflict && (!full?.checked || !readOnly?.checked)) return;
        // Existing conflicting selections retain the effective, restrictive mode.
        // Choosing operational access requires an explicit user interaction.
        if (changed && changed === full && readOnly) readOnly.checked = false;
        else if (full) full.checked = false;
        if (note) {
            note.hidden = false;
            note.textContent = changed
                ? 'Wybrano jeden tryb pełnego dostępu. Drugi został wyłączony.'
                : (readOnly?.checked ? 'Wczytany zestaw zawierał oba tryby. W formularzu pozostawiono tylko odczyt. Wybierz właściwy tryb i zapisz formularz.'
                    : 'Wczytany zestaw zawierał oba tryby. Dostęp operacyjny nie został zaznaczony. Wybierz dostępny tryb i zapisz formularz.');
        }
    };
    document.querySelectorAll('[data-permission-selection]').forEach(root => {
        root.addEventListener('change', event => {
            if (['system.full_access','system.full_read_only'].includes(event.target.value)) normalize(root, event.target);
        });
        root.closest('form')?.addEventListener('reset', () => window.setTimeout(() => normalize(root), 0));
        normalize(root);
    });
    window.PermissionAccessMode = {normalize};
})();
