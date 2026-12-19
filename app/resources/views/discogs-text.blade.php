@extends('layout')
@section('title',($kind === 'artista' ? $album->artist : $album->title).' · SoloDiscos')
@section('content')
<a class="back" href="{{ \App\Services\AlbumUrl::route([$album]) }}">Volver al disco</a>
<section class="panel">
    <h1>{{ $kind === 'artista' ? 'Más información del artista' : 'Más información del disco' }}</h1>
    <h2>{{ $kind === 'artista' ? $album->artist : $album->title }}</h2>
    @if($source)
        @foreach(preg_split('/\R/u',$entry->body) as $line)
            @if(trim($line) !== '')<p>{{ $line }}</p>@endif
        @endforeach
        <small>Traducción automática cuando hay texto disponible. <a href="{{ $source }}">Data provided by Discogs</a>.</small>
        <p><small>SoloDiscos usa la API de Discogs y opera de forma independiente, sin patrocinio ni respaldo de Discogs. Discogs es una marca de Zink Media, LLC.</small></p>
    @elseif($entry?->status === 'pending')
        <p>Estamos preparando la información. Vuelve a consultar en unos segundos.</p>
        <a class="button secondary" href="{{ route('albums.info',[$album->slug,$kind]) }}">Actualizar estado</a>
    @elseif($entry?->status === 'missing')
        <p>Discogs aún no aporta información adicional para esta referencia.</p>
    @elseif(!$resource)
        <p>Esta ficha aún no tiene una referencia confirmada en Discogs para esta información.</p>
    @else
        <p>{{ $entry?->status === 'failed' ? 'La consulta falló temporalmente. Puedes reintentar en unos minutos.' : 'Puedes solicitar la información de esta ficha.' }}</p>
        <form method="post" action="{{ route('albums.info.request',[$album->slug,$kind]) }}">
            @csrf
            <button class="button" type="submit">Consultar Discogs</button>
        </form>
    @endif
</section>
@endsection
