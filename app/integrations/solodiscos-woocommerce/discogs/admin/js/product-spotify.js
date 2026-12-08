(function ($) {
    'use strict';
    $(function () {
        const box = document.getElementById('sd-spotify-product');
        if (!box) return;
        const album = document.getElementById('sd-spotify-album');
        const mode = document.getElementById('sd-spotify-mode');
        const preview = document.getElementById('sd-spotify-preview');
        const status = document.getElementById('sd-spotify-status');
        const selection = document.getElementById('sd-spotify-selection');
        const results = document.getElementById('sd-spotify-results');
        const query = document.getElementById('sd-spotify-query');
        let request = null;
        let generation = 0;

        function cancelSearch() {
            generation++;
            if (request) request.abort();
            request = null;
        }
        function show(id, manual, label) {
            preview.replaceChildren();
            selection.textContent = (manual ? 'Álbum elegido manualmente' : 'Coincidencia automática') + (label ? ': ' + label : '') + (mode.value === 'hidden' ? ' · Oculto en la tienda' : '');
            if (!/^[a-zA-Z0-9]{22}$/.test(id)) return;
            const iframe = document.createElement('iframe');
            iframe.title = 'Vista previa de Spotify';
            iframe.src = 'https://open.spotify.com/embed/album/' + id;
            iframe.width = '100%';
            iframe.height = '352';
            iframe.allow = 'encrypted-media; fullscreen; picture-in-picture';
            preview.append(iframe);
        }
        function choose(id, label) {
            cancelSearch();
            album.value = id;
            show(id, true, label);
            status.textContent = 'Guarda o actualiza el producto para aplicar la selección.';
        }
        function search(automatic) {
            cancelSearch();
            const title = automatic ? (document.getElementById('title') || {}).value || query.value : query.value;
            if (!title.trim()) {
                status.textContent = 'Escribe el artista y el álbum para buscar.';
                return;
            }
            status.textContent = 'Buscando en Spotify…';
            results.replaceChildren();
            const current = generation;
            request = $.ajax({url: sdProductSpotify.url, method: 'POST', data: {
                action: 'sd_product_spotify', nonce: sdProductSpotify.nonce,
                product_id: box.dataset.product, query: title
            }}).done(function (response) {
                if (current !== generation) return;
                if (!response.success) {
                    status.textContent = response.data.message || 'No se pudo buscar en Spotify.';
                    return;
                }
                const albums = response.data.albums;
                if (automatic) {
                    if (albums.length) show(albums[0].id, false, albums[0].name + ' · ' + albums[0].artists);
                    else {
                        preview.replaceChildren();
                        selection.textContent = 'Sin coincidencia automática';
                    }
                } else {
                    albums.forEach(function (item) {
                        const row = document.createElement('div');
                        row.className = 'sd-spotify-result';
                        const name = document.createElement('span');
                        name.className = 'sd-spotify-result-name';
                        name.textContent = item.name + ' · ' + item.artists + (item.date ? ' · ' + item.date : '');
                        const details = document.createElement('div');
                        details.className = 'sd-spotify-result-details';
                        const cover = document.createElement('span');
                        cover.className = 'sd-spotify-cover';
                        cover.textContent = 'Sin carátula';
                        if (item.image && /^https:\/\//i.test(item.image)) {
                            const image = document.createElement('img');
                            image.alt = 'Carátula de ' + item.name;
                            image.width = 64;
                            image.height = 64;
                            image.loading = 'lazy';
                            image.addEventListener('error', function () { cover.textContent = 'Sin carátula'; });
                            image.src = item.image;
                            cover.replaceChildren(image);
                        }
                        details.append(cover, name);
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'button';
                        button.textContent = 'Elegir y previsualizar';
                        button.addEventListener('click', function () { choose(item.id, item.name); });
                        row.append(details, button);
                        results.append(row);
                    });
                }
                status.textContent = albums.length ? (automatic ? 'Revisa la coincidencia o busca otro álbum.' : 'Elige un álbum para ver el reproductor.') : 'No encontramos álbumes. Prueba otra búsqueda o pega un enlace de Spotify.';
            }).fail(function (xhr, textStatus) {
                if (current !== generation || textStatus === 'abort') return;
                status.textContent = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message || 'No se pudo conectar. Inténtalo de nuevo.';
            });
        }
        document.getElementById('sd-spotify-search').addEventListener('click', function () { search(false); });
        query.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(false); } });
        document.getElementById('sd-spotify-use-link').addEventListener('click', function () {
            const input = document.getElementById('sd-spotify-link').value.trim();
            const match = input.match(/^https:\/\/open\.spotify\.com\/(?:intl-[a-zA-Z-]+\/)?album\/([a-zA-Z0-9]{22})(?:\?[^\s]*)?\/?$/) || input.match(/^spotify:album:([a-zA-Z0-9]{22})$/) || input.match(/^([a-zA-Z0-9]{22})$/);
            if (!match) { status.textContent = 'Pega un enlace de álbum válido de open.spotify.com.'; return; }
            choose(match[1], 'enlace de Spotify');
        });
        document.getElementById('sd-spotify-link').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); document.getElementById('sd-spotify-use-link').click(); }
        });
        document.getElementById('sd-spotify-auto').addEventListener('click', function () {
            album.value = '';
            preview.replaceChildren();
            selection.textContent = 'Coincidencia automática';
            search(true);
        });
        mode.addEventListener('change', function () {
            selection.textContent = selection.textContent.replace(' · Oculto en la tienda', '') + (mode.value === 'hidden' ? ' · Oculto en la tienda' : '');
            status.textContent = mode.value === 'hidden' ? 'El reproductor quedará oculto al actualizar el producto.' : 'Guarda o actualiza el producto para aplicar la ubicación.';
        });
        $(document).on('sd:discogs-imported', function () {
            if (!album.value) search(true);
        });
        if (album.value) show(album.value, true);
        else search(true);
    });
})(jQuery);
