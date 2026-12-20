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
        try {
            for (let attempt = 0; attempt < 4; attempt++) {
                const response = await fetch(section.dataset.discogsUrl, {
                    method: 'POST',
                    headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': panel.dataset.csrf},
                });
                const data = await response.json();
                if (response.ok && typeof data.html === 'string') {
                    result.innerHTML = data.html;
                    return;
                }
                const seconds = Number(data.retry_after);
                if (seconds > 0 && seconds <= 8 && attempt < 3) {
                    await new Promise(resolve => setTimeout(resolve, (seconds + 0.25) * 1000));
                    continue;
                }
                message = seconds > 0 ? data.message + ' Reintenta en ' + seconds + ' s.' : (data.message || message);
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
            button.addEventListener('click', () => load(section), {once: true});
            result.append(' ', button);
        }
    }

    panel.addEventListener('toggle', async () => {
        if (!panel.open || started) return;
        started = true;
        const sections = [...panel.querySelectorAll('[data-discogs-url]')];
        for (const section of sections) {
            const result = section.querySelector('[data-discogs-result]');
            result.textContent = 'Cargando';
            result.setAttribute('aria-busy', 'true');
        }
        for (const section of sections) await load(section);
    });
})();
