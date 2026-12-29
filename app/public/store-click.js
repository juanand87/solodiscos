(() => {
    let elapsed = 0;
    let since = document.visibilityState === 'visible' ? performance.now() : null;

    function pause() {
        if (since !== null) elapsed += performance.now() - since;
        since = null;
    }

    function resume() {
        if (since === null && document.visibilityState === 'visible') since = performance.now();
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') resume();
        else pause();
    });
    window.addEventListener('pagehide', pause);
    window.addEventListener('pageshow', resume);

    function measure(event) {
        if (event.defaultPrevented || (event.type === 'auxclick' && event.button !== 1)) return;
        const link = event.target.closest?.('a[data-click-proof]');
        if (!link || !link.dataset.clickProof) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin) return;

        const visible = elapsed + (since === null ? 0 : performance.now() - since);
        url.searchParams.set('visible_ms', String(Math.floor(visible)));
        url.searchParams.set('proof', link.dataset.clickProof);
        url.searchParams.set('gesture', event.isTrusted && !navigator.webdriver ? '1' : '0');
        // Keep native new-tab, keyboard and middle-click behaviour. Restore the clean link for copying.
        const original = link.getAttribute('href');
        link.href = url.href;
        setTimeout(() => { if (link.href === url.href) link.setAttribute('href', original); }, 0);
    }

    document.addEventListener('click', measure, true);
    document.addEventListener('auxclick', measure, true);
})();
