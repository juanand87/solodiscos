@extends('layout')
@section('title','Vista previa de artistas · Administración')
@section('content')
<div class="heading">
    <h1>Importación #{{ $import->id }}</h1>
    <a href="{{ route('admin.artists.csv.index') }}">Importaciones y ranking vigente</a>
</div>
<section class="panel">
    <p>{{ number_format($import->total,0,',','.') }} filas del CSV. Los nombres marcados CONSERVAR mantienen su ficha. Las colaboraciones se revisan una vez por disco.</p>
    <p>
        @foreach(['CONSERVAR'=>'Conservar','UNIFICAR'=>'Unificar','CORREGIR'=>'Corregir','VINCULAR'=>'Vincular','REVISAR'=>'Revisar'] as $action=>$title)
            @unless($loop->first) · @endunless
            {{ $title }} <strong>{{ number_format($summary[$action]??0,0,',','.') }}</strong>
        @endforeach
    </p>
    <nav class="search" aria-label="Estado de la importación">
        @foreach(['ready'=>'Por confirmar','pending'=>'Pendientes','applied'=>'Aplicados','ranking'=>'Ranking'] as $key=>$label)
            <a class="button {{ $status===$key?'':'secondary' }}" href="{{ route('admin.artists.csv.show',[$import->id,'status'=>$key]) }}"
                @if($status===$key) aria-current="page" @endif>{{ $label }} ({{ $key==='ranking'?$rankCount:($stats[$key]??0) }})</a>
        @endforeach
    </nav>
</section>
<section class="panel">
@if($status==='ranking')
    <h2>Ranking de artistas</h2>
    @if(!$rankCount)
        <p>Este archivo no incluye puestos.</p>
    @else
        @if($import->ranked_at)
            <p>Ranking guardado el {{ $import->ranked_at }}.</p>
        @else
            <form method="post" action="{{ route('admin.artists.csv.confirm',$import->id) }}">
                @csrf
                <p>El ranking conserva los 200 nombres del archivo. Los que falten en el catálogo quedan señalados para revisión. Los rankings anteriores siguen disponibles en el historial.</p>
                <label><input type="checkbox" name="confirm" value="1" required> Revisé los 200 puestos y quiero usar este ranking.</label>
                <button name="mode" value="ranking" class="button">Guardar ranking de 200 artistas</button>
            </form>
        @endif
        @include('artist-maintenance.ranking')
    @endif
@else
    <form method="get" class="search">
        <input type="hidden" name="status" value="{{ $status }}">
        <label>Artista o disco <input name="q" maxlength="255" value="{{ request('q') }}"></label>
        <label>Acción
            <select name="action">
                <option value="">Todas</option>
                @foreach(['UNIFICAR'=>'Unificar','CORREGIR'=>'Corregir','VINCULAR'=>'Vincular','REVISAR'=>'Revisar'] as $value=>$label)
                    <option value="{{ $value }}" @selected(request('action')===$value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="button secondary">Filtrar</button>
    </form>
    @if($status==='ready')
        <p>Unificar y corregir cambian el nombre en todas sus fichas y en futuras importaciones. Vincular modifica solo el disco indicado. Comprueba el crédito de cada edición antes de marcarla.</p>
    @elseif($status==='pending')
        <p>Estas propuestas quedan fuera de la aplicación. Revisa los discos o vuelve a importar las filas corregidas con el ranking en cero.</p>
    @endif
    <form method="post" action="{{ route('admin.artists.csv.confirm',$import->id) }}">
        @csrf
        @if($status==='ready' && $rows->count() && in_array(request('action'),['UNIFICAR','CORREGIR'],true))
            <p><label><input type="checkbox" onchange="this.form.querySelectorAll('input[name=&quot;rows[]&quot;]').forEach(box => box.checked=this.checked)"> Seleccionar los {{ $rows->count() }} cambios de nombre de esta página</label></p>
        @endif
        <div class="table-wrap">
            <table>
                <thead><tr><th>Fila CSV</th><th>Artista original</th><th>Acción</th><th>Propuesta</th><th>Revisión</th></tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>
                            @if($status==='ready')
                                <label><input type="checkbox" name="rows[]" value="{{ $row->id }}"> {{ $row->line }}</label>
                            @else
                                {{ $row->line }}
                            @endif
                        </td>
                        <td>
                            <strong>{{ $row->artist }}</strong><br>
                            @if($row->album_id)
                                <a href="{{ route('admin.artists.credits',$row->album_id) }}" target="_blank" rel="noopener">{{ $row->title }} · #{{ $row->album_id }}</a>
                            @else
                                <a href="{{ route('admin.artists.albums',['q'=>$row->artist]) }}" target="_blank" rel="noopener">{{ $row->discs }} discos en el CSV</a>
                            @endif
                        </td>
                        <td>{{ $row->action }}</td>
                        <td style="overflow-wrap:anywhere">{{ str_replace('|>',' · ',$row->proposal) }}</td>
                        <td>
                            @if($row->note)<strong>{{ $row->note }}</strong>@endif
                            @if($row->applied_at)Guardado el {{ $row->applied_at }}@endif
                            @if($row->reason)<details><summary>Motivo del CSV</summary>{{ $row->reason }}</details>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Sin propuestas para esta selección.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($status==='ready' && $rows->count())
            <p><label><input type="checkbox" name="confirm" value="1" required> Confirmo mi selección de esta página.</label></p>
            <button class="button" name="mode" value="changes">Aplicar seleccionadas</button>
            <button class="button secondary" name="mode" value="pending">Dejar pendientes</button>
        @endif
    </form>
    {{ $rows->links('pagination') }}
@endif
</section>
@endsection
