(() => {
    // Discard pending invitations left by the previous automatic-sharing flow.
    try { sessionStorage.removeItem('solodiscos.feedback.share-on-return.v1'); } catch {}
    const button = document.querySelector('[data-mobile-share]');
    const dialog = document.querySelector('#mobile-share-dialog');
    if (!button || !dialog || !dialog.showModal) return;
    const status = dialog.querySelector('[data-share-status]');
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(dialog.dataset.shareUrl);
            status.textContent = 'Enlace copiado. Puedes pegarlo donde quieras.';
        } catch {
            const fallback = dialog.querySelector('[data-share-fallback]');
            fallback.hidden = false;
            const input = fallback.querySelector('input');
            input.focus(); input.select();
            status.textContent = 'Mantén presionado el enlace y elige Copiar.';
        }
    };
    button.addEventListener('click', () => {
        if (!document.querySelector('dialog[open]')) dialog.showModal();
    });
    dialog.querySelector('[data-share-close]').addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-share-copy]').addEventListener('click', copy);
    dialog.querySelector('[data-share-instagram]').addEventListener('click', async () => {
        if (!navigator.share) { await copy(); return; }
        try {
            await navigator.share({ title: 'SoloDiscos', text: 'Busca tu próximo disco y compara precios entre tiendas.', url: dialog.dataset.shareUrl });
        } catch (error) { if (error.name !== 'AbortError') await copy(); }
    });
    window.matchMedia('(max-width:640px)').addEventListener('change', event => {
        if (!event.matches && dialog.open) dialog.close();
    });
})();
