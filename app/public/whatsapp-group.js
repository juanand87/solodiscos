(() => {
    const launcher = document.querySelector('[data-whatsapp-group-launcher]');
    const dialog = document.getElementById('whatsapp-group');
    if (!launcher || typeof dialog?.showModal !== 'function') return;

    launcher.setAttribute('aria-haspopup', 'dialog');
    launcher.setAttribute('aria-controls', dialog.id);
    launcher.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        dialog.showModal();
    });
    dialog.addEventListener('close', () => launcher.focus());
})();
