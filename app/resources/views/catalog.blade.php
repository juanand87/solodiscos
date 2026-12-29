@extends('layout')
@section('content')
@php($isLanding=!request()->filled('q')&&!request()->filled('format')&&!request()->filled('condition')&&(int)request('page',1)===1)
@php($category = request()->route('category'))
@if($isLanding) @include('storefront.home-hero')
@elseif($section)
<div class="catalog-intro">
    <a class="eyebrow" href="{{ route('catalog',['category'=>'vinilos']) }}">← Todos los vinilos</a>
    <h1>{{ $section[1] }}</h1>
    <p>{{ $section[2] }}</p>
    @if(request()->filled('q'))<p>Resultados para “{{ request('q') }}”</p>@endif
</div>
@elseif($category && !request()->filled('q'))
<div class="catalog-intro">
    <span class="eyebrow">Compara precios entre disquerías</span>
    <h1>{{ $category==='vinilos' ? 'Vinilos en Chile' : 'CDs en Chile' }}</h1>
    @if($category==='vinilos')
        <p>Busca vinilos nuevos y usados por artista o álbum. Compara el precio en pesos chilenos y revisa la edición, el estado del disco y el envío antes de elegir.</p>
    @else
        <p>Encuentra CDs nuevos y usados en disquerías chilenas. Compara precios en pesos chilenos y revisa si la edición incluye discos adicionales o pistas extra.</p>
    @endif
    @if($publications->currentPage()===1 && !request()->filled('condition'))
        <p><a href="{{ route('catalog',['category'=>$category,'condition'=>'new']) }}">Ver nuevos</a> ·
        @if($category==='cds')<a href="{{ route('catalog',['category'=>'cds','condition'=>'used']) }}">Ver usados</a> · @endif
        <a href="{{ route('public-stores.index') }}">Tiendas de discos en Chile</a></p>
    @endif
</div>
@else
<div class="catalog-intro"><span class="eyebrow">ENCUENTRA TU PRÓXIMA ESCUCHA</span><h1>{{ request('q')?'Resultados para “'.request('q').'”':'Tu próxima colección empieza aquí.' }}</h1><p>Distintas tiendas, todos los precios y una decisión que es tuya.</p></div>
@endif
@if(request('format')==='vinyl')
<nav class="format-chips" aria-label="Explorar vinilos" style="display:flex;flex-wrap:wrap;gap:8px;margin:12px 0">
    @foreach(\App\Services\VinylSections::PAGES as $path=>$item)
        <a style="flex:1 0 auto;justify-content:center" href="{{ route('catalog',['category'=>$path]) }}" @class(['format-chip','active'=>$category===$path]) @if($category===$path) aria-current="page" @endif>{{ $item[0] }}</a>
    @endforeach
</nav>
@endif
@unless($isLanding)
<form class="home-search mobile-catalog-search" role="search" method="get" action="{{ $section ? url()->current() : route('catalog') }}#catalogo">@foreach(request()->only($section?['condition','sort','per_page']:['format','condition','sort','per_page']) as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach<label class="sr-only" for="mobile-query">Buscar un artista o álbum</label><input id="mobile-query" type="search" name="q" data-artist-autocomplete="{{ route('search.artists') }}" value="{{ request('q') }}" placeholder="Busca un artista o álbum…"><button type="submit" aria-label="Buscar en el catálogo">→</button></form>
<div data-mobile-advanced-slot></div>
@endunless
@if($isLanding) @include('storefront.featured') @endif
<details class="catalog-advanced" id="busqueda-avanzada" open><summary>Búsqueda avanzada</summary>
<form class="search music-search" id="buscar" method="get" action="{{ $section ? url()->current() : route('catalog') }}#catalogo">
<div class="search-input-wrap"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><label class="sr-only" for="music-query">Artista o álbum</label><input id="music-query" name="q" data-artist-autocomplete="{{ route('search.artists') }}" aria-label="Artista o álbum" placeholder="Busca un artista o álbum" value="{{ request('q') }}"></div>
@unless($section)
<label class="search-select"><span>Formato</span><select name="format" aria-label="Formato"><option value="">CD y vinilo</option><option value="cd" @selected(request('format')==='cd')>CD</option><option value="vinyl" @selected(request('format')==='vinyl')>Vinilo</option></select></label>
@endunless
@if($category!=='vinilos/usados')
<label class="search-select"><span>Condición</span><select name="condition" aria-label="Condición"><option value="">Todas</option><option value="new" @selected(request('condition')==='new')>Nuevo</option><option value="used" @selected(request('condition')==='used')>Usado</option><option value="unknown" @selected(request('condition')==='unknown')>Sin especificar</option></select></label>
@endif
<input type="hidden" name="per_page" value="{{ $perPage }}">@if(request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}">@endif<button class="button lime-button">Buscar discos</button></form>
</details>
@if($isLanding && $partnerStores->isNotEmpty()) @include('storefront.store-strip') @endif
<section class="catalog-section" id="catalogo" data-catalog-page><div class="catalog-heading"><div><span class="eyebrow">LA BÚSQUEDA TERMINA. LA MÚSICA EMPIEZA.</span><h2>{{ request('q')?'Esto encontramos para ti':($category ? ($category==='cds'?'Catálogo de CDs':'Catálogo de vinilos') : 'Encuentra tu próximo favorito') }}</h2><p>{{ $publications->total() }} {{ $publications->total()===1?'publicación':'publicaciones' }} para explorar y comparar</p></div>@include('storefront.catalog-tools')</div>
<div class="album-grid">@forelse($publications as $publication)
@include('storefront.album-card')
@if($loop->iteration === 10 && $loop->count >= 15)
    @include('storefront.in-feed')
@endif

@empty<section class="panel empty full"><span class="empty-disc disc" aria-hidden="true"></span><h2>{{ request('q')?'No encontramos ese disco':'El catálogo está por comenzar' }}</h2><p>{{ request('q')?'Prueba con otro artista o modifica los filtros.':'Pronto podrás descubrir y comparar CDs y vinilos de distintas tiendas.' }}</p>@if(request()->filled('q')||request()->filled('format')||request()->filled('condition'))<a class="button" href="{{ route('catalog') }}">Explorar todo</a>@endif @auth<a class="button" href="{{ route('admin') }}">Conectar una tienda</a>@endauth</section>@endforelse</div>
{{ $publications->links('pagination') }}</section>
@if(!$section && $category && $publications->currentPage()===1 && !request()->hasAny(['q','condition','sort']))
<section class="panel">
    @if($category==='vinilos')
        <h2>¿Cómo comparar dos ediciones en vinilo?</h2>
        <p>Una misma portada puede corresponder a un LP sencillo o a una edición doble. Revisa el número de discos, el sello y el año de edición en la descripción de cada tienda. Si compras usado, comprueba por separado el estado del vinilo y el de la carátula.</p>
    @else
        <h2>¿Qué cambia entre dos ediciones de un CD?</h2>
        <p>Una reedición puede incluir una nueva masterización, canciones adicionales o un segundo disco. Para identificar la versión que buscas, compara el número de catálogo y la lista de canciones de cada tienda. Si el CD es usado, revisa si conserva el libreto original.</p>
    @endif
    <p>Para calcular el costo final, suma el despacho a tu comuna o consulta si hay retiro en tienda.</p>
    <a href="{{ $category==='vinilos' ? route('catalog',['category'=>'vinilos/ofertas']) : route('discounts',['format'=>'cd']) }}">Ver descuentos en {{ $category==='cds'?'CDs':'vinilos' }}</a>
    · <a href="{{ route('rankings',['format'=>request('format')]) }}">Comparar tiendas por precio</a>
</section>
@endif
@if($isLanding)
<section class="format-banners" aria-label="Explora por formato"><a class="format-banner vinyl-banner" href="{{ route('catalog',['category'=>'vinilos']) }}"><img src="{{ asset('images/vinyl-editorial.jpg') }}" alt="" loading="lazy"><div><span class="eyebrow">EL RITUAL DE SIEMPRE</span><h2>Hay cosas que<br>suenan mejor en vinilo.</h2><span class="banner-link">Encuentra el tuyo</span></div></a><a class="format-banner compact-banner" href="{{ route('catalog',['category'=>'cds']) }}"><div><span class="eyebrow">UN CLÁSICO QUE SIGUE GIRANDO</span><h2>Una colección.<br>Mil formas de escuchar.</h2><span class="banner-link">Explora los CDs</span></div><div class="mini-silver-disc" aria-hidden="true"></div>@if($bannerCovers->first())<img class="compact-cover" src="{{ $bannerCovers->first()->image }}" alt="" loading="lazy" referrerpolicy="no-referrer">@endif</a></section>
<section class="how-it-works" id="como-funciona"><div><span class="eyebrow">ASÍ DE SIMPLE</span><h2>Tu música, a tu manera.</h2></div><article><span class="how-icon">⌕</span><h3>Encuentra ese álbum</h3><p>Busca por artista o título y elige CD o vinilo.</p></article><article><span class="how-icon">≋</span><h3>Compara tus opciones</h3><p>Revisa precios, condición y la descripción de cada tienda.</p></article><article><span class="how-icon">◎</span><h3>Elige dónde comprar</h3><p>Visita la tienda y confirma todos los detalles antes de comprar.</p></article></section>
@endif
@endsection
