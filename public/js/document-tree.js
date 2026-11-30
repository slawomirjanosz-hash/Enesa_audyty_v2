(() => {
    if (window.documentTreeReady) return;
    window.documentTreeReady = true;
    document.querySelectorAll('[data-document-tree]').forEach(tree => {
        const key = 'document-tree:' + tree.dataset.documentTree;
        let saved = {};
        try { saved = JSON.parse(sessionStorage.getItem(key) || '{}') || {}; } catch (_) { /* Optional UI memory. */ }
        const nodes = () => [...tree.querySelectorAll('[data-document-folder],[data-document-sharing]')];
        const nodeKey = node => node.hasAttribute('data-document-folder') ? 'folder:' + node.dataset.documentFolder : 'sharing:' + node.dataset.documentSharing;
        nodes().forEach(node => {
            if (!node.hasAttribute('data-document-force-open') && typeof saved[nodeKey(node)] === 'boolean') node.open = saved[nodeKey(node)];
        });
        const remember = () => {
            nodes().forEach(node => { saved[nodeKey(node)] = node.open; });
            try { sessionStorage.setItem(key, JSON.stringify(saved)); } catch (_) { /* Storage is not required to open folders. */ }
        };
        tree.addEventListener('toggle', remember, true);
        tree.addEventListener('submit', remember);
        tree.querySelector('[data-document-tree-expand]')?.addEventListener('click', () => {
            tree.querySelectorAll('[data-document-folder]').forEach(node => { node.open = true; });
            remember();
        });
        tree.querySelector('[data-document-tree-collapse]')?.addEventListener('click', () => {
            nodes().forEach(node => { node.open = false; });
            remember();
        });
    });
})();
