(() => {
    const panel = document.querySelector('[data-discogs-info]');
    if (!panel) return;
    let started = false;

    async function load(section) {
        const result = section.querySelector('[data-discogs-result]');
        result.setAttribute('aria-busy', 'true');
        result.textContent = 'Cargando';
        let message = 'No pudimos cargar la información. Puedes volver a intentar.';
        let retry = true;
        let retryAfter = 0;
        try {
            for (let attempt = 0; attempt < 4; attempt++) {
                const response = await fetch(section.dataset.discogsUrl, {
                    method: 'POST',
                    headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': panel.dataset.csrf},
                });
                const data = await response.json().catch(() => null);
                if (response.ok && typeof data?.html === 'string') {
                    result.innerHTML = data.html;
                    return;
                }
                retryAfter = Math.ceil(Math.max(
                    0, Number(data?.retry_after) || 0, Number(response.headers.get('Retry-After')) || 0,
                ));
                if (response.status === 429 && !retryAfter) retryAfter = 60;
                if (retryAfter > 0 && retryAfter <= 8 && attempt < 3) {
                    await new Promise(resolve => setTimeout(resolve, (retryAfter + 0.25) * 1000));
                    continue;
                }
                message = retryAfter > 0
                    ? 'La consulta está en pausa. Vuelve a intentar en ' + retryAfter + ' s.'
                    : (data?.message || message);
                retry = !response.ok;
                break;
            }
        } catch {
            // Keep the album usable when the request fails.
        } finally {
            result.removeAttribute('aria-busy');
        }
        result.textContent = message;
        if (retry) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'button secondary';
            button.textContent = 'Volver a intentar';
            if (retryAfter > 0) {
                button.disabled = true;
                setTimeout(() => { button.disabled = false; }, (retryAfter + 0.25) * 1000);
            }
            button.addEventListener('click', () => load(section), {once: true});
            result.append(' ', button);
        }
    }

    function start() {
        if (started) return;
        started = true;
        document.removeEventListener('visibilitychange', prepareInBackground);
        panel.querySelectorAll('[data-discogs-url]').forEach(section => load(section));
    }

    function prepareInBackground() {
        if (started || document.visibilityState !== 'visible') return;
        const prepare = () => {
            if (document.visibilityState === 'visible') start();
        };
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(prepare, {timeout: 1500});
        } else {
            window.setTimeout(prepare, 500);
        }
    }

    function afterPageLoad() {
        if (started) return;
        document.addEventListener('visibilitychange', prepareInBackground);
        prepareInBackground();
    }

    panel.addEventListener('toggle', () => {
        if (panel.open) start();
    });
    if (document.readyState === 'complete') afterPageLoad();
    else window.addEventListener('load', afterPageLoad, {once: true});
})();
