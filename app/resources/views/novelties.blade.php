@extends('layout')
@section('content')
<link rel="stylesheet" href="{{ asset('novelties.css') }}?v=1">
<div class="catalog-intro"><span class="eyebrow">DE VUELTA PARA TU COLECCIÓN</span><h1>Novedades</h1><p>Discos que vuelven a estar disponibles. Descubre las últimas reposiciones y compara dónde comprarlos.</p></div>
<form class="panel novelties-filters" method="get" action="{{ route('novelties') }}">
    <label>Artista o álbum<input type="search" name="q" value="{{ $filters['q']??'' }}" maxlength="150" placeholder="Encuentra tu próximo disco" data-artist-autocomplete="{{ route('search.artists') }}"></label>
    <label>Formato<select name="format"><option value="">CD y vinilo</option><option value="cd" @selected(($filters['format']??'')==='cd')>CD</option><option value="vinyl" @selected(($filters['format']??'')==='vinyl')>Vinilo</option></select></label>
    <label>Condición<select name="condition"><option value="">Todas</option>@foreach(['new'=>'Nuevo','used'=>'Usado','unknown'=>'Sin especificar'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['condition']??'')===$value)>{{ $label }}</option>@endforeach</select></label>
    <button class="button">Buscar</button><a href="{{ route('novelties') }}">Ver todas</a>
</form>
<section class="catalog-section" aria-label="Discos de vuelta en stock">
<div class="catalog-heading"><p>{{ number_format($publications->total(),0,',','.') }} {{ $publications->total()===1?'disco de vuelta':'discos de vuelta' }} · Más recientes primero</p></div>
<div class="album-grid">
@forelse($publications as $publication)
    <article class="novelty-card"><p class="novelty-date">De vuelta · <time datetime="{{ Carbon\Carbon::parse($publication->returned_at)->toIso8601String() }}">{{ Carbon\Carbon::parse($publication->returned_at)->timezone('America/Santiago')->format('d/m/Y') }}</time></p>@include('storefront.album-card')</article>
@empty
    <div class="panel empty full"><h2>{{ request()->filled('q')||request()->filled('format')||request()->filled('condition')?'No encontramos reposiciones con estos filtros':'Encuentra tu próxima escucha' }}</h2><p>Explora CDs y vinilos disponibles y compara sus precios entre tiendas.</p><a class="button" href="{{ route('catalog') }}">Explorar el catálogo</a></div>
@endforelse
</div>{{ $publications->links('pagination') }}
</section>
@endsection
