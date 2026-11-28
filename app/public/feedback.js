(() => {
    const dialog = document.querySelector('#feedback-dialog');
    if (!dialog || !dialog.showModal) return;
    const key = 'solodiscos.feedback.requested.v1';

    let requested = false;
    const marked = () => { try { return requested || localStorage.getItem(key) === '1'; } catch { return requested; } };
    const remember = () => { requested = true; try { localStorage.setItem(key, '1'); } catch {} };
    const form = dialog.querySelector('form');
    const message = dialog.querySelector('#feedback-message');
    const subscribe = dialog.querySelector('#feedback-subscribe');
    const email = dialog.querySelector('#feedback-email');
    let csrf = '', sending = false, pendingProduct = null, opening = false;
    const visitProduct = () => {
        const destination = pendingProduct;
        pendingProduct = null;
        if (dialog.open) dialog.close();
        if (destination) window.location.assign(destination);
    };
    subscribe.addEventListener('change', () => {
        dialog.querySelector('#feedback-email-field').hidden = !subscribe.checked;
        email.disabled = !subscribe.checked;
        email.required = subscribe.checked;
        dialog.querySelector('[data-subscribe-only]').hidden = !subscribe.checked;
        if (subscribe.checked) email.focus();
    });
    form.addEventListener('change', () => {
        const selected = Number(form.querySelector('[name="rating"]:checked')?.value || 0);
        form.querySelectorAll('.feedback-stars label').forEach((label, i) => label.classList.toggle('rated', i < selected));
    });
    const dismiss = () => {
        if (sending) return;
        remember();
        fetch(dialog.dataset.dismiss, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } }).catch(() => {});
        visitProduct();
    };
    dialog.querySelectorAll('[data-feedback-dismiss]').forEach(button => button.addEventListener('click', dismiss));
    dialog.addEventListener('cancel', event => { event.preventDefault(); dismiss(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const onlySubscribe = event.submitter?.hasAttribute('data-subscribe-only');
        if (sending || (onlySubscribe ? !subscribe.checked || !email.reportValidity() : !form.reportValidity())) return;
        sending = true;
        const button = form.querySelector('[type="submit"]');
        button.disabled = true;
        message.textContent = 'Enviando…';
        try {
            const body = new FormData(form);
            if (onlySubscribe) body.set('subscription_only', '1');
            const response = await fetch(form.action, { method: 'POST', body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } });
            const result = await response.json();
            if (!response.ok) {
                message.textContent = response.status === 422 ? Object.values(result.errors || {}).flat().join(' ') : 'No pudimos guardar tu opinión. Inténtalo de nuevo en unos minutos.';
                return;
            }
            remember();
            message.textContent = onlySubscribe ? '¡Gracias! Te suscribiste a las novedades de SoloDiscos.' : (subscribe.checked ? '¡Gracias! Recibimos tu opinión y tu suscripción a novedades.' : '¡Gracias! Tu opinión quedó pendiente de revisión.');
            form.querySelectorAll('input,textarea,button').forEach(input => input.disabled = true);
            const close = dialog.querySelector('.feedback-close');
            close.disabled = false;
            visitProduct();
        } catch {
            message.textContent = 'No pudimos conectar. Revisa tu conexión e inténtalo de nuevo.';
        } finally {
            sending = false;
            if (!form.querySelector('textarea').disabled) button.disabled = false;
        }
    });
    // Loading a disc never opens the invitation. Only a seller-product link does.
    const invitationController = new AbortController();
    const invitationTimeout = window.setTimeout(() => invitationController.abort(), 5000);
    const invitation = marked() ? Promise.resolve(null) : fetch(dialog.dataset.invitation, {
        credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' }, signal: invitationController.signal
    }).then(response => response.ok ? response.json() : null).catch(() => null);
    invitation.finally(() => window.clearTimeout(invitationTimeout));
    document.addEventListener('click', async event => {
        if (event.defaultPrevented || event.button !== 0 || marked()) return;
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download')) return;
        const destination = new URL(link.href, window.location.href);
        const prefix = new URL(dialog.dataset.visitPrefix, window.location.href);
        if (destination.origin !== prefix.origin || !destination.pathname.startsWith(prefix.pathname)
            || !/^\d+$/.test(destination.pathname.slice(prefix.pathname.length))) return;
        event.preventDefault();
        if (opening) return;
        opening = true;
        pendingProduct = destination.href;
        try {
            const state = await invitation;
            if (!state?.eligible || marked() || document.querySelector('dialog[open]')) { visitProduct(); return; }
            csrf = state.csrf;
            remember();
            dialog.showModal();
        } catch { visitProduct(); }
        finally { opening = false; }
    });
})();
