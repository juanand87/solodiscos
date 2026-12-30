@extends('layout')
@section('title','Importar artistas · Administración')
@section('content')
<div class="heading"><h1>Importar artistas</h1><a href="{{ route('admin.artists.index') }}">Listar artistas</a></div>
<section class="panel">
    <h2>Revisar un CSV</h2>
    <p>Sube el archivo procesado en UTF-8, separado por punto y coma. La vista previa guarda las propuestas para que puedas revisarlas por partes. Tú confirmas los cambios y el ranking por separado.</p>
    <details>
        <summary>Formato del archivo</summary>
        <p><code>Artista;Discos;Accion;Artistas_vinculados;Motivo;Ranking</code></p>
        <p>Usa CONSERVAR, UNIFICAR, CORREGIR, VINCULAR o REVISAR. Para colaboraciones, separa los nombres con <code>|&gt;</code>. El ranking admite los puestos del 1 al 200 sin repetir. Si deseas importar solo cambios, escribe 0 en todos los puestos.</p>
    </details>
    <form class="search" method="post" enctype="multipart/form-data" action="{{ route('admin.artists.csv.upload') }}">
        @csrf
        <label>Archivo CSV · hasta 8 MB <input type="file" name="csv" accept=".csv" required></label>
        <button class="button">Crear vista previa</button>
    </form>
</section>
<section class="panel">
    <h2>Mis importaciones</h2>
    @forelse($history as $item)
        <p><a href="{{ route('admin.artists.csv.show',$item->id) }}">Importación #{{ $item->id }} · {{ $item->created_at }}</a>
        · {{ number_format($item->total,0,',','.') }} filas @if($item->ranked_at) · Ranking confirmado @endif</p>
    @empty
        <p>Aún no has cargado archivos.</p>
    @endforelse
    {{ $history->links('pagination') }}
</section>
@if($ranking->isNotEmpty())
<section class="panel">
    <h2>Ranking vigente de artistas</h2>
    @include('artist-maintenance.ranking')
</section>
@endif
@endsection
