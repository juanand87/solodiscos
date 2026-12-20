@extends('layout')

@section('title','Biografías · Administración')

@section('content')
<div class="heading"><h1>Biografías</h1></div>
@include('artist-maintenance.progress',['kind'=>'biographies'])
<section class="panel">
    <form method="get" class="search" action="{{ route('admin.artists.biographies') }}">
        <label>Estado
            <select name="status">
                <option value="">Todos</option>
                @foreach(['pending'=>'Pendiente','running'=>'En curso','ready'=>'Preparada','missing'=>'Sin datos suficientes','failed'=>'Error'] as $value=>$label)
                    <option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="button secondary">Filtrar</button>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Artista</th><th>Estado</th><th>Última actualización</th><th>Detalle</th></tr></thead>
            <tbody>
            @forelse($items as $item)
                <tr>
                    <td><strong>{{ $item->artist }}</strong></td>
                    <td>{{ ['pending'=>'Pendiente','running'=>'En curso','ready'=>'Preparada','missing'=>'Sin datos suficientes','failed'=>'Error'][$item->status] }}</td>
                    <td>{{ $item->updated_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $item->message ?? ($item->status === 'ready' && strtotime($item->biography_expires_at ?? '') <= now()->timestamp ? 'Pendiente de revalidación al abrir una ficha.' : '—') }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No hay artistas con este estado.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links('pagination') }}
</section>
@endsection
