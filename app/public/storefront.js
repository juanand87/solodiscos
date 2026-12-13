(() => {
    const mobileNavToggle = document.querySelector('[data-mobile-nav-toggle]');
    if (mobileNavToggle) {
        const nav = document.getElementById(mobileNavToggle.getAttribute('aria-controls'));
        const phone = window.matchMedia('(max-width: 640px)');
        const isOpen = () => mobileNavToggle.getAttribute('aria-expanded') === 'true';
        const setOpen = open => mobileNavToggle.setAttribute('aria-expanded', String(open));

        setOpen(false);
        mobileNavToggle.addEventListener('click', () => setOpen(!isOpen()));
        phone.addEventListener('change', () => {
            const focusInNav = nav.contains(document.activeElement);
            setOpen(false);
            if (phone.matches && focusInNav) mobileNavToggle.focus();
        });
        mobileNavToggle.closest('header').addEventListener('keydown', event => {
            if (event.key === 'Escape' && phone.matches && isOpen()) {
                event.preventDefault();
                setOpen(false);
                mobileNavToggle.focus();
            }
        });
    }

    document.querySelector('[data-offer-sort]')?.addEventListener('change', event => {
        const section = document.querySelector('.album-alternatives');
        const direction = event.target.value === 'desc' ? -1 : 1;
        const offers = [...section.querySelectorAll(':scope > [data-offer-price]')];
        offers.sort((left, right) => left.dataset.offerCurrency.localeCompare(right.dataset.offerCurrency)
            || direction * (Number(left.dataset.offerPrice) - Number(right.dataset.offerPrice)));
        const ad = section.querySelector('.catalog-ad');
        offers.forEach(offer => section.insertBefore(offer, ad));
    });
    document.querySelectorAll('[data-auto-submit]').forEach(select => select.addEventListener('change', () => select.form.requestSubmit()));
    const storage = {
        get(key) { try { return sessionStorage.getItem(key); } catch { return null; } },
        set(key, value) { try { sessionStorage.setItem(key, value); } catch {} },
        remove(key) { try { sessionStorage.removeItem(key); } catch {} }
    };
    const catalogStateKey = 'solodiscos:catalog-position';
    document.querySelectorAll('[data-catalog-product]').forEach(link => link.addEventListener('click', () => {
        storage.set(catalogStateKey, JSON.stringify({ url: location.pathname + location.search, y: Math.round(scrollY) }));
    }));
    document.querySelectorAll('[data-catalog-return]').forEach(link => link.addEventListener('click', () => {
        try {
            const state = JSON.parse(storage.get(catalogStateKey) || 'null');
            const requested = new URL(location.href).searchParams.get('return_to');
            if (state && /^(?:\/|\/artistas\/[a-f0-9]{16}\/[a-z0-9-]+|\/tiendas-de-discos\/[1-9][0-9]*\/[a-z0-9-]+)(?:\?[^\r\n#]*)?$/.test(state.url) && (!requested || requested === state.url)) {
                link.href = state.url;
                storage.set('solodiscos:restore-catalog', '1');
            }
        } catch {}
    }));
    const restoreCatalog = () => {
        if (!document.querySelector('[data-catalog-page]') || !storage.get('solodiscos:restore-catalog')) return;
        storage.remove('solodiscos:restore-catalog');
        try {
            const state = JSON.parse(storage.get(catalogStateKey) || 'null');
            if (!state || state.url !== location.pathname + location.search || !Number.isFinite(state.y)) return;
            requestAnimationFrame(() => {
                scrollTo({ top: Math.max(0, state.y), behavior: 'instant' });
                requestAnimationFrame(() => scrollTo({ top: Math.max(0, state.y), behavior: 'instant' }));
            });
        } catch {}
    };
    window.addEventListener('pageshow', restoreCatalog);
    if (document.readyState === 'complete') restoreCatalog();

    const carousel = document.querySelector('[data-carousel]');
    if (carousel) {
        const slides = [...carousel.querySelectorAll('[data-slide]')];
        const dots = [...carousel.querySelectorAll('[data-slide-to]')];
        const pause = carousel.querySelector('[data-carousel-pause]');
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        let current = 0;
        let paused = reduceMotion.matches;
        let timer;
        function show(index) {
            current = (index + slides.length) % slides.length;
            slides.forEach((slide, i) => { slide.hidden = i !== current; });
            dots.forEach((dot, i) => dot.setAttribute('aria-current', String(i === current)));
            carousel.dataset.theme = current === 1 ? 'light' : 'dark';
        }
        function start() {
            clearInterval(timer);
            const running = !paused && !document.hidden && !carousel.querySelector(':focus-visible');
            carousel.dataset.playing = String(running);
            pause.textContent = paused ? 'Reproducir' : 'Pausar';
            pause.setAttribute('aria-label', paused ? 'Reproducir banners' : 'Pausar banners');
            pause.setAttribute('aria-pressed', String(paused));
            if (running) timer = setInterval(() => show(current + 1), 6000);
        }
        dots.forEach((dot, i) => dot.addEventListener('click', () => { show(i); start(); }));
        carousel.querySelector('[data-carousel-prev]').addEventListener('click', () => { show(current - 1); start(); });
        carousel.querySelector('[data-carousel-next]').addEventListener('click', () => { show(current + 1); start(); });
        pause.addEventListener('click', () => { paused = !paused; start(); });
        carousel.addEventListener('focusin', start);
        carousel.addEventListener('focusout', () => setTimeout(start, 0));
        document.addEventListener('visibilitychange', start);
        reduceMotion.addEventListener('change', () => { paused = reduceMotion.matches; start(); });
        show(0); start();
    }
    document.querySelectorAll('img[data-cover-image]').forEach(image => {
        const fallback = () => { image.hidden = true; image.closest('.cover').classList.add('cover-missing'); };
        image.addEventListener('error', fallback);
        if (image.complete && image.naturalWidth === 0) fallback();
    });
    const mobileNavigation = window.matchMedia('(max-width:640px)');
    const advanced = document.querySelector('.catalog-advanced');
    const advancedSlot = document.querySelector('[data-mobile-advanced-slot]');
    const storeStrip = document.querySelector('.store-strip');
    const rememberPosition = element => {
        if (!element) return null;
        const marker = document.createComment('Original catalog position');
        element.before(marker);
        return marker;
    };
    const advancedPosition = rememberPosition(advanced);
    const stripPosition = rememberPosition(storeStrip);
    const alternatives = document.querySelector('.album-alternatives');
    const albumHeading = alternatives && document.querySelector('.publication-heading');
    const purchaseNotice = alternatives && document.querySelector('.purchase-notice');
    const artistLinks = alternatives && document.querySelector('.album-discovery-links');
    const albumPositions = [albumHeading, purchaseNotice, artistLinks].map(rememberPosition);
    function arrangeMobileNavigation() {
        if (advanced && advancedSlot) {
            if (mobileNavigation.matches) advancedSlot.append(advanced);
            else advancedPosition.after(advanced);
            advanced.open = !mobileNavigation.matches;
        }
        if (storeStrip) {
            if (mobileNavigation.matches) document.querySelector('main').append(storeStrip);
            else stripPosition.after(storeStrip);
        }
        if (alternatives && albumHeading) {
            if (mobileNavigation.matches) {
                alternatives.querySelector('.section-heading').after(albumHeading);
                if (purchaseNotice) alternatives.after(purchaseNotice);
                if (artistLinks) (purchaseNotice || alternatives).after(artistLinks);
            } else {
                [albumHeading, purchaseNotice, artistLinks].forEach((element, index) => {
                    if (element) albumPositions[index].after(element);
                });
            }
        }
    }
    advanced?.addEventListener('toggle', () => {
        const mainQuery = document.querySelector(mobileNavigation.matches ? '#home-query, #mobile-query' : '#music-query');
        if (advanced.open && mainQuery && mainQuery.id !== 'music-query') {
            advanced.querySelector('[name="q"]').value = mainQuery.value;
        }
    });
    mobileNavigation.addEventListener('change', arrangeMobileNavigation);
    arrangeMobileNavigation();
})();

(() => {
    const ad = document.querySelector('.catalog-ad');
    if (!ad) return;

    function loadAd() {
        try {
            (window.adsbygoogle = window.adsbygoogle || []).push({});
        } catch {
            ad.hidden = true;
        }
    }

    if (!('IntersectionObserver' in window)) {
        loadAd();
        return;
    }
    const observer = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return;
        observer.disconnect();
        loadAd();
    }, {rootMargin: '450px 0px'});
    observer.observe(ad);
})();
