<link rel="stylesheet" href="{{ asset('discogs-info.css') }}">
<script src="{{ asset('discogs-info.js') }}" defer></script>
<details class="discogs-info" data-discogs-info data-csrf="{{ csrf_token() }}">
    <summary>Más información de este disco</summary>
    <div class="discogs-info-grid">
        @foreach(['disco'=>$album->title,'artista'=>'Sobre '.$album->artist] as $kind=>$title)
            <section data-discogs-url="{{ route('albums.info.request',[$album->slug,$kind]) }}">
                <h2>{{ $title }}</h2>
                <div data-discogs-result aria-live="polite"></div>
                <noscript><a href="{{ route('albums.info',[$album->slug,$kind]) }}">Consultar información</a></noscript>
            </section>
        @endforeach
    </div>
    <small>SoloDiscos usa la API de Discogs de forma independiente, sin patrocinio ni respaldo de Discogs. Discogs es una marca de Zink Media, LLC.</small>
</details>
