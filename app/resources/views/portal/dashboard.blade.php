@extends('portal.layout')
@section('portal-title','Tu tienda en SoloDiscos')
@section('portal-content')
<section class="store-summary">
    <h2>Mi catálogo</h2>
    <div class="summary-metrics">
        @foreach(['total'=>['disc','Productos registrados'], 'published'=>['eye','Publicados']] as $key=>[$icon,$label])
            <a class="summary-metric" href="{{ route('portal.catalog',$key==='published'?['state'=>'published']:[]) }}">
                @include('admin-icon',['icon'=>$icon])
                <strong>{{ number_format($counts[$key],0,',','.') }}</strong>
                <span>{{ $label }}</span>
            </a>
        @endforeach
    </div>
</section>
<section class="store-summary">
    <h2>Actividad de la tienda</h2>
    <form class="panel portal-filters" method="get" action="{{ route('portal.dashboard') }}">
        <label>Desde<input type="date" name="from" required value="{{ $dates['from'] }}"></label>
        <label>Hasta<input type="date" name="to" required value="{{ $dates['to'] }}"></label>
        <button class="button">Aplicar fechas</button>
        <a href="{{ route('portal.dashboard') }}">Últimos 30 días</a>
    </form>
    <div class="summary-metrics">
        @foreach([
            ['eye','Consultas de discos',number_format($views,0,',','.')],
            ['click','Clics a tienda',number_format($clicks,0,',','.')],
            ['ratio','Ratio clics / consultas',$views ? number_format(100*$clicks/$views,1,',','.').'%' : '—'],
        ] as [$icon,$label,$value])
            <div class="summary-metric">
                @include('admin-icon',['icon'=>$icon])
                <strong>{{ $value }}</strong>
                <span>{{ $label }}</span>
            </div>
        @endforeach
    </div>
</section>
<section class="panel"><h2>Actualización de tu catálogo</h2><p>Última extracción completada: <strong>{{ $store->last_success_at?->format('d/m/Y H:i')??'Todavía no registrada' }}</strong>.</p>@if($lastRun)<p>Último intento: {{ $lastRun->created_at->format('d/m/Y H:i') }} · {{ ['queued'=>'En cola','running'=>'En ejecución','success'=>'Completada','warning'=>'Completada con observaciones','failed'=>'Falló','cancelled'=>'Cancelada'][$lastRun->status]??$lastRun->status }}.</p>@endif<a href="{{ route('portal.catalog') }}">Revisar mi catálogo →</a></section>
@if($store->isAssociated())<section class="panel"><h2>Solicitudes de corrección</h2><p>{{ $pendingCorrections }} pendientes de revisión. Puedes consultar las respuestas en el portal.</p><a href="{{ route('portal.corrections') }}">Ver solicitudes →</a></section>@endif
@endsection
