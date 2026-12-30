(() => {
    let nextId = 0;
    function attach(input) {
        const number = nextId++;
        const form = input.form;
        if (!form) return;
        const list = document.createElement('ul');
        list.id = `artist-suggestions-${number}`;
        list.className = 'artist-suggestions';
        list.hidden = true;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', 'Artistas del catálogo');
        const status = document.createElement('span');
        status.className = 'artist-autocomplete-status';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        document.body.append(list, status);
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-haspopup', 'listbox');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('autocomplete', 'off');
        let timer, controller, version = 0, active = -1, items = [], composing = false;
        const cache = new Map();

        function close() {
            clearTimeout(timer);
            controller?.abort();
            version++;
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            status.textContent = '';
            active = -1;
        }
        function position() {
            if (list.hidden) return;
            const rect = (input.closest('.home-search, .search-input-wrap, .shop-search') || input).getBoundingClientRect(), viewport = window.visualViewport;
            const leftEdge = viewport?.offsetLeft || 0, topEdge = viewport?.offsetTop || 0;
            const width = viewport?.width || innerWidth, height = viewport?.height || innerHeight;
            if (rect.bottom < topEdge || rect.top > topEdge + height || !rect.width) { close(); return; }
            const availableBelow = topEdge + height - rect.bottom - 8;
            const above = availableBelow < 150 && rect.top - topEdge > availableBelow;
            list.style.width = `${Math.min(Math.max(rect.width, 240), width - 16)}px`;
            list.style.left = `${Math.max(leftEdge + 8, Math.min(rect.left, leftEdge + width - parseFloat(list.style.width) - 8))}px`;
            list.style.maxHeight = `${Math.min(360, Math.max(48, above ? rect.top - topEdge - 12 : availableBelow))}px`;
            list.style.top = `${above ? rect.top - Math.min(list.scrollHeight, parseFloat(list.style.maxHeight)) - 5 : rect.bottom + 5}px`;
        }
        function select(index) {
            if (!items[index]) return;
            input.value = items[index].name;
            close();
            if (!form.hasAttribute('data-artist-credits')) form.requestSubmit();
        }
        function highlight(index) {
            active = index;
            [...list.children].forEach((option, i) => option.setAttribute('aria-selected', String(i === active)));
            if (active < 0) input.removeAttribute('aria-activedescendant');
            else {
                input.setAttribute('aria-activedescendant', list.children[active].id);
                const option = list.children[active];
                // Scroll only the popup. scrollIntoView can move the whole page and
                // obscure a fixed dropdown while navigating suggestions by keyboard.
                if (option.offsetTop < list.scrollTop) list.scrollTop = option.offsetTop;
                else if (option.offsetTop + option.offsetHeight > list.scrollTop + list.clientHeight) list.scrollTop = option.offsetTop + option.offsetHeight - list.clientHeight;
            }
        }
        function render(values) {
            items = values.filter(item => item && typeof item.name === 'string').slice(0, 8);
            list.replaceChildren(); active = -1;
            input.removeAttribute('aria-activedescendant');
            items.forEach((item, i) => {
                const option = document.createElement('li');
                option.id = `${list.id}-${i}`;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                const symbol = document.createElement('span'); symbol.className = 'artist-suggestion-symbol'; symbol.textContent = '♪'; symbol.setAttribute('aria-hidden', 'true');
                const name = document.createElement('span'); name.className = 'artist-suggestion-name'; name.textContent = item.name;
                const kind = document.createElement('span'); kind.className = 'artist-suggestion-kind'; kind.textContent = 'Artista';
                option.append(symbol, name, kind);
                option.addEventListener('pointerdown', event => event.preventDefault());
                option.addEventListener('click', () => select(i));
                list.append(option);
            });
            list.hidden = !items.length;
            input.setAttribute('aria-expanded', String(!!items.length));
            status.textContent = items.length ? `${items.length} artistas disponibles. Usa las flechas para elegir.` : 'Sin sugerencias de artistas. Puedes buscar el texto que escribiste.';
            position();
        }
        async function suggest() {
            close();
            const term = input.value.trim();
            if (composing || term.length < 2 || term.length > 150) return;
            const request = version;
            const url = new URL(input.dataset.artistAutocomplete, location.origin);
            url.searchParams.set('q', term);
            const fields = new FormData(form);
            for (const field of ['format', 'condition', 'store_id']) {
                const value = field === 'store_id' ? (input.dataset.artistStore || fields.get(field)) : fields.get(field);
                if (value) url.searchParams.set(field, value);
            }
            const key = url.href;
            if (cache.has(key) && Date.now() - cache.get(key).at < 30000) { render(cache.get(key).items); return; }
            controller = new AbortController();
            try {
                const response = await fetch(url, {signal: controller.signal, headers: {Accept: 'application/json'}});
                if (!response.ok) return;
                const data = await response.json();
                if (request !== version || document.activeElement !== input || !Array.isArray(data.items)) return;
                cache.set(key, {items: data.items, at: Date.now()});
                if (cache.size > 30) cache.delete(cache.keys().next().value);
                render(data.items);
            } catch { /* Suggestions are optional: the ordinary search remains available. */ }
        }
        function schedule() {
            close();
            if (!composing) timer = setTimeout(suggest, 180);
        }
        input.addEventListener('input', schedule);
        input.addEventListener('focus', schedule);
        input.addEventListener('blur', close);
        input.addEventListener('compositionstart', () => { composing = true; close(); });
        input.addEventListener('compositionend', () => { composing = false; schedule(); });
        input.addEventListener('keydown', event => {
            if (composing || event.isComposing) return;
            if (event.key === 'Escape') { close(); return; }
            if (list.hidden) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                highlight(event.key === 'ArrowDown' ? (active + 1) % items.length : (active < 0 ? items.length - 1 : (active - 1 + items.length) % items.length));
            } else if (event.key === 'Enter' && active >= 0) { event.preventDefault(); select(active); }
            else if (event.key === 'Tab') close();
        });
        form.addEventListener('submit', close);
        form.addEventListener('change', event => { if (event.target !== input) { cache.clear(); close(); } });
        window.addEventListener('pagehide', close);
        window.addEventListener('resize', position);
        window.addEventListener('scroll', position, true);
        window.visualViewport?.addEventListener('resize', position);
        window.visualViewport?.addEventListener('scroll', position);
    }

    document.querySelectorAll('[data-artist-autocomplete]').forEach(attach);
    const editor = document.querySelector('[data-artist-credits]');
    if (editor) {
        const add = editor.querySelector('[data-add-credit]');
        const list = editor.querySelector('[data-credit-list]');
        add.hidden = false;
        add.addEventListener('click', () => {
            const row = editor.querySelector('template').content.cloneNode(true);
            const input = row.querySelector('input');
            list.append(row);
            attach(input);
            input.focus();
        });
    }
})();
