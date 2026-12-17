@extends('layout')
@section('title','Destacados · SoloDiscos')
@section('content')
<div class="heading"><div><h1>Destacados para comparar</h1>
<p>Fija discos de Viniloteca para que aparezcan al comienzo del carrusel de la portada.</p></div></div>

<section class="panel">
    <h2>Discos fijados</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Disco</th><th>Formato</th><th>Estado</th><th>Acción</th></tr></thead>
        <tbody>
        @forelse($pinned as $offer)
            <tr>
                <td>{{ $offer->album?->artist }}{{ $offer->album?->artist ? ' — ' : '' }}{{ $offer->album?->title ?? $offer->title }}</td>
                <td>{{ $offer->format === 'cd' ? 'CD' : 'Vinilo' }}</td>
                <td>{{ in_array($offer->id, $visibleIds, true) ? 'Disponible' : 'Oculto hasta que vuelva a estar disponible' }}</td>
                <td><form method="post" action="{{ route('admin.featured.destroy',$offer) }}">@csrf @method('DELETE')
                    <button class="button secondary" type="submit">Quitar fijo</button>
                </form></td>
            </tr>
        @empty
            <tr><td colspan="4">Todavía no hay discos fijados.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>

<section class="panel">
    <h2>Productos disponibles de Viniloteca</h2>
    <form method="get" action="{{ route('admin.featured.index') }}">
        <label for="featured-search">Artista, disco o publicación</label>
        <input id="featured-search" name="q" type="search" value="{{ $search }}" maxlength="150">
        <button class="button" type="submit">Buscar</button>
    </form>
    <div class="table-wrap"><table>
        <thead><tr><th>Publicación</th><th>Formato</th><th>Precio</th><th>Acción</th></tr></thead>
        <tbody>
        @forelse($offers as $offer)
            <tr>
                <td>{{ $offer->title }}</td>
                <td>{{ $offer->format === 'cd' ? 'CD' : 'Vinilo' }}</td>
                <td>{{ $offer->currency }} {{ number_format($offer->price,$offer->currency === 'CLP' ? 0 : 2,',','.') }}</td>
                <td><form method="post" action="{{ route('admin.featured.store') }}">@csrf
                    <input type="hidden" name="offer_id" value="{{ $offer->id }}">
                    <button class="button secondary" type="submit">Fijar en la portada</button>
                </form></td>
            </tr>
        @empty
            <tr><td colspan="4">No hay productos disponibles que coincidan con la búsqueda.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $offers->links() }}
</section>
@endsection
