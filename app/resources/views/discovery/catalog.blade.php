@extends('layout')
@section('content')
<nav class="discovery-breadcrumb" aria-label="Ruta de navegación"><a href="{{ route('catalog') }}">Inicio</a><span aria-hidden="true">›</span><a href="{{ $hubType==='artist'?route('artists.index'):route('public-stores.index') }}">{{ $hubType==='artist'?'Artistas':'Tiendas de discos' }}</a><span aria-hidden="true">›</span><span>{{ $artistProfile['name']??$publicStore->name }}</span></nav>
<div class="heading"><div><span class="eyebrow">{{ $hubType==='artist'?'SU MÚSICA, TUS ALTERNATIVAS':'CATÁLOGO DE LA TIENDA' }}</span><h1>{{ $hubTitle }}</h1>
@if($hubType==='artist')<p>Explora los álbumes de {{ $artistProfile['name'] }} disponibles en las tiendas que reúne SoloDiscos. Entra en cada disco para comparar precios, condición y edición.</p>
@else<p>Consulta las publicaciones disponibles de {{ $publicStore->name }}. En cada ficha puedes comparar el disco con las alternativas de otras tiendas.</p><p class="muted">La compra se realiza directamente en {{ $publicStore->name }}.</p>@endif</div>
@if(isset($publicStore)&&$publicStore->logo_url)<img class="discovery-store-logo" src="{{ $publicStore->logo_url }}" alt="Logo de {{ $publicStore->name }}" referrerpolicy="no-referrer">@endif</div>
<form class="panel discount-filters discovery-filters" method="get"><label>Buscar disco<input name="q" value="{{ request('q') }}" maxlength="150" placeholder="Título del álbum"></label><label>Formato<select name="format"><option value="">CD y vinilo</option><option value="cd" @selected(request('format')==='cd')>CD</option><option value="vinyl" @selected(request('format')==='vinyl')>Vinilo</option></select></label><label>Condición<select name="condition"><option value="">Todas</option><option value="new" @selected(request('condition')==='new')>Nuevo</option><option value="used" @selected(request('condition')==='used')>Usado</option><option value="unknown" @selected(request('condition')==='unknown')>Sin especificar</option></select></label><button class="button">Filtrar</button><a href="{{ url($hubPath) }}">Restablecer</a></form>
<p class="discovery-count">{{ number_format($publications->total(),0,',','.') }} discos y formatos disponibles{{ request('format')==='cd'?' en CD':(request('format')==='vinyl'?' en vinilo':'') }}.</p>
<div class="album-grid" data-catalog-page>@forelse($publications as $publication)@include('storefront.album-card')
@if($loop->iteration === 10 && $loop->count >= 15)
    @include('storefront.in-feed')
@endif
@empty<div class="panel full"><h2>No hay discos disponibles con estos filtros</h2><a href="{{ url($hubPath) }}">Ver todo el catálogo</a></div>@endforelse</div>
{{ $publications->links('pagination') }}
@if(request()->filled('page')||request()->filled('format')||request()->filled('condition')||request()->filled('q'))<p><a href="{{ url($hubPath) }}">Ver el catálogo completo de {{ $artistProfile['name']??$publicStore->name }} →</a></p>@endif
@endsection
