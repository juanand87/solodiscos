@foreach($priceStats as $condition => $stats)
<section class="album-market">
    <h3>{{ ['new'=>'Nuevos','used'=>'Usados','unknown'=>'Condición sin especificar'][$condition] }} · {{ $stats['stores'] }} {{ $stats['stores'] === 1 ? 'tienda' : 'tiendas' }}</h3>
    <dl>
        <div><dt>Mejor precio</dt><dd>${{ number_format($stats['best'],0,',','.') }}</dd></div>
        @if($stats['stores'] > 1)
            <div><dt>Promedio por tienda</dt><dd>${{ number_format($stats['average'],0,',','.') }}</dd></div>
            <div><dt>Ahorro frente al promedio</dt><dd>${{ number_format($stats['saving'],0,',','.') }}</dd></div>
        @endif
        <div><dt>Mínimo histórico</dt><dd>${{ number_format($stats['minimum'],0,',','.') }}</dd></div>
    </dl>
    @if($stats['chart'])
        <details>
            <summary>Precio mínimo diario · últimos 30 días</summary>
            @include('price-chart',['chart'=>$stats['chart']])
        </details>
    @else
        <small>El gráfico aparecerá cuando haya precios de dos días distintos en los últimos 30 días.</small>
    @endif
</section>
@endforeach
@if($priceStats)
<p class="market-note">Precios en pesos chilenos sin envío. El promedio usa la oferta más barata de cada tienda. El histórico considera las publicaciones visibles en esta ficha desde que SoloDiscos empezó a seguirlas.</p>
@endif
