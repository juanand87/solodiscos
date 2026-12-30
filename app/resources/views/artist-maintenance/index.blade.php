@extends('layout')

@section('title','Artistas · Administración')

@section('content')
<div class="heading"><h1>Artistas</h1><a class="button secondary" href="{{ route('admin.artists.unify') }}">Unificar artistas</a></div>
<section class="panel">
    <form method="get" class="search" action="{{ route('admin.artists.index') }}">
        <label>Nombre del artista <input name="q" value="{{ request('q') }}" maxlength="150"></label>
        <label>Resultados por página
            <select name="per_page" data-auto-submit>
                @foreach([50, 100, 250, 'all'] as $size)
                    <option value="{{ $size }}" @selected((string)$perPage === (string)$size)>{{ $size === 'all' ? 'Todas' : $size }}</option>
                @endforeach
            </select>
        </label>
        <button class="button secondary">Buscar</button>
        <a class="button" href="{{ route('admin.artists.csv.index') }}">Importar CSV</a>
        <a class="button secondary" href="{{ route('admin.artists.export', request()->only('q')) }}" download>Exportar CSV</a>
        <a class="button secondary" href="{{ route('admin.artists.albums',request()->only('q')) }}">Vincular artistas</a>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Artista</th><th>Discos</th><th>Acciones</th></tr></thead>
            <tbody>
            @forelse($artists as $artist)
                <tr>
                    <td><strong>{{ $artist->artist }}</strong></td>
                    <td>{{ number_format($artist->albums,0,',','.') }}</td>
                    <td>
                        <a href="{{ route('admin.artists.albums',['artist'=>$artist->artist]) }}">Ver discos y vincular</a>
                        · <a href="{{ route('covers.index',['artist'=>$artist->artist]) }}">Revisar portadas</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="3">No se encontraron artistas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($perPage !== 'all')
        {{ $artists->links('pagination') }}
    @endif
</section>
@endsection
