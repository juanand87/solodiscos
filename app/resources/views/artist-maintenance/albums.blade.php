@extends('layout')
@section('title','Vincular artistas · Administración')
@section('content')
<div class="heading">
    <h1>Vincular artistas</h1>
    <a href="{{ route('admin.artists.index') }}">Listar artistas</a>
</div>
<section class="panel">
    <form method="get" class="search" action="{{ route('admin.artists.albums') }}">
        @if(request()->filled('artist'))
            <input type="hidden" name="artist" value="{{ request('artist') }}">
            <strong>{{ request('artist') }}</strong>
        @endif
        <label>Artista o título del disco
            <input type="search" name="q" value="{{ request('q') }}" maxlength="255">
        </label>
        <button class="button secondary">Buscar</button>
        @if(request()->filled('artist') || request()->filled('q'))
            <a href="{{ route('admin.artists.albums') }}">Quitar filtros</a>
        @endif
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Disco</th><th>Crédito de la ficha</th><th>Artistas vinculados</th><th>Acciones</th></tr></thead>
            <tbody>
            @forelse($albums as $album)
                <tr>
                    <td><strong>{{ $album->title }}</strong><br><small>Ficha #{{ $album->id }}</small></td>
                    <td>{{ $album->artist }}</td>
                    <td>{{ implode(' · ', $credits[$album->id] ?? [$album->artist]) }}</td>
                    <td><a href="{{ route('admin.artists.credits',['album'=>$album->id]+request()->only('q','artist','page')) }}">Vincular artistas</a></td>
                </tr>
            @empty
                <tr><td colspan="4">No se encontraron discos.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $albums->links('pagination') }}
</section>
@endsection
