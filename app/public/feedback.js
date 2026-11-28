(() => {
    const dialog = document.querySelector('#feedback-dialog');
    if (!dialog || !dialog.showModal) return;
    const key = 'solodiscos.feedback.requested.v1';
    const marked = () => { try { return localStorage.getItem(key) === '1'; } catch { return false; } };
    const remember = () => { try { localStorage.setItem(key, '1'); } catch {} };
    if (marked()) return;
    const form = dialog.querySelector('form');
    const message = dialog.querySelector('#feedback-message');
    const subscribe = dialog.querySelector('#feedback-subscribe');
    const email = dialog.querySelector('#feedback-email');
    const sharePanel = dialog.querySelector('[data-feedback-share]');
    const shareStatus = dialog.querySelector('[data-share-status]');
    let sharing = false;
    let csrf = '', sending = false;
    const showShare = thanks => {
        if (!window.matchMedia('(max-width:640px)').matches || sharing) return false;
        sharing = true;
        form.hidden = true;
        dialog.querySelector('.eyebrow').textContent = 'LA MÚSICA SE COMPARTE';
        dialog.querySelector('#feedback-title').textContent = 'Comparte SoloDiscos con tus amigos';
        dialog.querySelector('#feedback-title + p').hidden = true;
        dialog.querySelector('[data-share-thanks]').textContent = thanks;
        sharePanel.hidden = false;
        dialog.querySelector('.feedback-close').setAttribute('aria-label', 'Cerrar');
        dialog.scrollTop = 0;
        sharePanel.querySelector('a').focus();
        return true;
    };
    const copyLink = async () => {
        try {
            await navigator.clipboard.writeText(sharePanel.dataset.shareUrl);
            shareStatus.textContent = 'Enlace copiado. Ya puedes pegarlo en tu red favorita.';
        } catch {
            const fallback = sharePanel.querySelector('.feedback-copy-fallback');
            fallback.hidden = false;
            const input = fallback.querySelector('input');
            input.focus(); input.select();
            shareStatus.textContent = 'Mantén presionado el enlace y elige Copiar.';
        }
    };
    dialog.querySelector('[data-share-copy]').addEventListener('click', copyLink);
    dialog.querySelector('[data-share-instagram]').addEventListener('click', async () => {
        if (navigator.share) {
            try {
                await navigator.share({ title: 'SoloDiscos', text: 'Busca tu próximo disco y compara precios entre tiendas.', url: sharePanel.dataset.shareUrl });
            } catch (error) {
                if (error.name !== 'AbortError') await copyLink();
            }
        } else await copyLink();
    });
    dialog.querySelector('[data-share-finish]').addEventListener('click', () => dialog.close());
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
        if (sharing) { dialog.close(); return; }
        remember();
        fetch(dialog.dataset.dismiss, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } }).catch(() => {});
        if (!showShare('Sin problema. Puedes seguir explorando SoloDiscos.')) dialog.close();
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
            showShare(message.textContent);
        } catch {
            message.textContent = 'No pudimos conectar. Revisa tu conexión e inténtalo de nuevo.';
        } finally {
            sending = false;
            if (!form.querySelector('textarea').disabled) button.disabled = false;
        }
    });
    // Ask once per browser, including closing or leaving without answering.
    window.setTimeout(async () => {
        if (marked() || document.visibilityState !== 'visible' || document.querySelector('dialog[open]')) return;
        try {
            const response = await fetch(dialog.dataset.invitation, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } });
            if (!response.ok) return;
            const state = await response.json();
            if (!state.eligible || marked() || document.visibilityState !== 'visible') return;
            csrf = state.csrf;
            remember();
            dialog.showModal();
        } catch { /* Never interrupt access to the disc if feedback is unavailable. */ }
    }, 4500);
})();
