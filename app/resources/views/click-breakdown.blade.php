<link rel="stylesheet" href="{{ asset('click-quality.css') }}?v=1">
@php
    $clickRoute = request()->routeIs('portal.*') ? 'portal.statistics.clicks' : 'statistics.clicks';
    $period = array_intersect_key($filters,array_flip(['from','to','format','store_id','offer_id']));
    if (request()->routeIs('portal.*')) unset($period['store_id']);
@endphp
<section class="click-quality" aria-label="Clasificación de clics a tienda">
    <h3>Clics a tienda por clasificación</h3>
    <p>Últimos 30 días dentro de las fechas seleccionadas. El promedio usa solo los clics con tiempo medido.</p>
    <div class="click-quality-grid">
        @foreach($breakdown as $key=>$group)
            <a href="{{ route($clickRoute,$period+['quality'=>$key]) }}" class="click-quality-card" data-quality="{{ $key }}"
               @if(($filters['quality']??null)===$key) aria-current="page" @endif>
                <span>{{ $group['label'] }}</span>
                <strong>{{ number_format($group['total'],0,',','.') }}</strong>
                <small>{{ $group['average']===null ? 'Sin medición' : 'Tiempo visible promedio · '.\App\Models\OutboundClick::durationLabel($group['average']) }}</small>
            </a>
        @endforeach
    </div>
    @if($details??false)
        <details>
            <summary>¿Cómo se clasifican los clics?</summary>
            <p>El reloj suma el tiempo que la página estuvo visible antes de salir a la tienda. Se pausa al cambiar de pestaña o minimizar el navegador.</p>
            <p><strong>Probablemente humanos.</strong> Al menos 3 segundos visibles, enlace de la sesión y una activación del usuario detectada por el navegador.</p>
            <p><strong>Sin verificar.</strong> Menos de 3 segundos, señales incompletas o registros anteriores a la medición.</p>
            <p><strong>Sospechosos.</strong> Señales de automatización, tiempo imposible o accesos directos repetidos a la misma publicación sin recorrido registrado, desde el tercer clic en 30 segundos.</p>
            <p>Son estimaciones. Los totales de clics incluyen las tres categorías.</p>
        </details>
        @if(!empty($filters['quality']))<a href="{{ route($clickRoute,$period) }}">Ver todas las clasificaciones</a>@endif
    @endif
</section>
