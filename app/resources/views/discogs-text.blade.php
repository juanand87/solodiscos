@extends('layout')
@section('title',($kind === 'artista' ? $album->artist : $album->title).' · SoloDiscos')
@section('content')
<a class="back" href="{{ \App\Services\AlbumUrl::route([$album]) }}">Volver al disco</a>
<section class="panel">
    <h1>{{ $kind === 'artista' ? 'Más información del artista' : 'Más información del disco' }}</h1>
    <h2>{{ $kind === 'artista' ? $album->artist : $album->title }}</h2>
    @if($source)
        <link rel="stylesheet" href="{{ asset('discogs-info.css') }}?v=2">
        @include('storefront.discogs-info-content')
    @elseif($entry?->status === 'processing')
        <p>Ya hay una consulta en curso para esta referencia.</p>
        <a class="button secondary" href="{{ route('albums.info',[$album->slug,$kind]) }}">Ver resultado</a>
    @elseif(in_array($entry?->status,['missing','no_details'],true))
        <p>Aún no hay información adicional para esta referencia.</p>
    @elseif(!$resource)
        <p>Esta ficha aún no tiene una referencia confirmada para esta información.</p>
    @else
        <p>{{ $entry?->status === 'failed' ? 'La consulta falló temporalmente. Puedes reintentar en unos minutos.' : 'Puedes solicitar la información de esta ficha.' }}</p>
        <form method="post" action="{{ route('albums.info.request',[$album->slug,$kind]) }}">
            @csrf
            <button class="button" type="submit">Consultar información</button>
        </form>
    @endif
</section>
@endsection
