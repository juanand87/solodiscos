@extends('layout')
@section('title','Vincular artistas · '.$album->title)
@section('content')
<div class="heading">
    <h1>Vincular artistas</h1>
    <a href="{{ route('admin.artists.albums',request()->only('q','artist','page')) }}">Volver a los discos</a>
</div>
<section class="panel">
    <h2>{{ $album->title }}</h2>
    <p>{{ $album->artist }} · Ficha #{{ $album->id }}</p>
    <p>Escribe un nombre por campo. Cada artista tendrá este disco en su perfil y todos compartirán la misma comparación de precios. Deja en blanco los nombres que quieras quitar.</p>
    <form method="post" action="{{ route('admin.artists.credits.save',$album->id) }}" data-artist-credits>
        @csrf
        @method('PUT')
        <div data-credit-list>
            @foreach([...(array)old('artists',$artists),''] as $name)
                <p><label>Artista {{ $loop->iteration }}
                    <input type="text" name="artists[]" maxlength="255" value="{{ is_string($name) ? $name : '' }}" data-artist-autocomplete="{{ route('search.artists') }}">
                </label></p>
            @endforeach
        </div>
        <template>
            <p><label>Artista adicional <input type="text" name="artists[]" maxlength="255" data-artist-autocomplete="{{ route('search.artists') }}"></label></p>
        </template>
        <button type="button" class="button secondary" data-add-credit hidden>Agregar artista</button>
        <button type="submit" class="button" name="action" value="save">Guardar vínculos</button>
    </form>
    @if($manual)
        <form method="post" action="{{ route('admin.artists.credits.save',$album->id) }}">
            @csrf
            @method('PUT')
            <p>Restaurar elimina los vínculos manuales de este disco y vuelve a usar los créditos del catálogo.</p>
            <button class="button secondary" name="action" value="reset">Restaurar créditos originales</button>
        </form>
    @endif
</section>
@endsection
