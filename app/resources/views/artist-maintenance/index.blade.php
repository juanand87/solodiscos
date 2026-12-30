@extends('layout')

@section('title','Artistas · Administración')

@section('content')
<div class="heading"><h1>Artistas</h1><a class="button secondary" href="{{ route('admin.artists.unify') }}">Unificar artistas</a></div>
<section class="panel">
    <form method="get" class="search" action="{{ route('admin.artists.index') }}">
        <label>Nombre del artista <input name="q" value="{{ request('q') }}" maxlength="150"></label>
        <button class="button secondary">Buscar</button>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Artista</th><th>Discos</th><th>Acciones</th></tr></thead>
            <tbody>
            @forelse($artists as $artist)
                <tr>
                    <td><strong>{{ $artist->artist }}</strong></td>
                    <td>{{ number_format($artist->albums,0,',','.') }}</td>
                    <td><a href="{{ route('covers.index',['artist'=>$artist->artist]) }}">Revisar portadas</a></td>
                </tr>
            @empty
                <tr><td colspan="3">No se encontraron artistas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $artists->links('pagination') }}
</section>
@endsection
