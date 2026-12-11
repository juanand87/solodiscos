@extends('layout')
@section('title', $administration ? 'Ranking de tiendas · Administración' : 'Tiendas recomendadas · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('rankings.css') }}">
@php($minimum=\App\Services\StoreRankings::MIN_COMPARABLE)
@if($administration)
<div class="recommendation-heading"><span class="eyebrow">ADMINISTRACIÓN</span><h1>Ranking de tiendas</h1>
<p>Un índice de 100 equivale al precio de referencia. Un índice de 90 indica precios un 10 % inferiores y uno de 110, un 10 % superiores. Pulsa la cantidad de discos para ver las comparaciones.</p></div>
@else
<div class="recommendation-heading"><span class="eyebrow">ENCUENTRA TU PRÓXIMO DISCO</span><h1>Top 10 tiendas recomendadas</h1><p>Una selección basada en los precios de discos comparables en distintas tiendas.</p></div>
@endif
<form class="panel ranking-filters" method="get">
<label>Formato<select name="format"><option value="">CD y vinilo</option><option value="cd" @selected($filters['format']==='cd')>CD</option><option value="vinyl" @selected($filters['format']==='vinyl')>Vinilo</option></select></label>
<label>Condición<select name="condition"><option value="">Nuevos y usados</option><option value="new" @selected($filters['condition']==='new')>Nuevo</option><option value="used" @selected($filters['condition']==='used')>Usado</option></select></label>
<input type="hidden" name="currency" value="CLP"><button class="button">{{ $administration ? 'Aplicar filtros' : 'Ver recomendaciones' }}</button></form>
@unless($administration)
<p class="recommendation-note">Estas recomendaciones se basan en precios observados de discos comparables. Una mejor posición no significa que la tienda sea la más barata en cada compra; revisa la edición, el estado y el envío. Las estrellas expresan precios relativos, no opiniones de clientes ni calidad de servicio.</p>
@endunless
@php($ranked=collect($recommendations)->where('eligible',true))
@php($rows=$administration ? collect($recommendations) : $ranked->take(10))

<section id="precios" class="panel recommendation-panel"><div class="section-heading">
@if($administration)
<h2>Todas las tiendas activas</h2><small>{{ $ranked->count() }} de {{ $rows->count() }} alcanzan el mínimo de {{ $minimum }} discos comparables</small>
@else
<h2>Top 10 tiendas recomendadas</h2><small>{{ $rows->count() }} de hasta 10 tiendas · mínimo {{ $minimum }} productos comparables</small>
@endif
</div>
<div class="table-wrap"><table data-ranking="recommended"><thead><tr><th>Posición / tienda</th><th>{{ $administration ? 'Índice de precios' : 'Precio relativo' }}</th><th>{{ $administration ? 'Discos comparables' : 'Productos recomendados' }}</th><th>Productos más baratos que otras tiendas</th></tr></thead><tbody>
@forelse($rows as $row)

<tr data-store-id="{{ $row['store']->id }}"><td>
@if($row['eligible'])<span class="ranking-position">{{ $loop->iteration }}</span>@endif
@include('ranking-store',['store'=>$row['store']])
@unless($row['eligible'])
    @php($missing=$minimum-$row['sample'])
    <small class="muted">{{ $missing === 1 ? 'Falta 1' : 'Faltan '.$missing }} para clasificar</small>
@endunless
</td>
@if($administration)
<td data-label="Índice de precios">@if($row['index'] !== null)<strong>{{ number_format($row['index'],2,',','.') }}</strong>@else<span class="muted">Sin datos</span>@endif</td>
@else
@php($tip=number_format(abs(100-$row['index']),1,',','.').'% '.($row['index']<=100?'por debajo':'por encima').' de la referencia en discos comparados con otras tiendas.')
<td><button type="button" class="price-rating" aria-label="{{ number_format($row['stars'],1,',','.') }} de 5 estrellas por posición en el ranking. {{ $tip }}" title="{{ $tip }}"><span class="rating-track" aria-hidden="true">★★★★★<span class="rating-fill" style="width:{{ $row['stars']*20 }}%">★★★★★</span></span><span class="rating-tooltip" role="tooltip">{{ $tip }}</span></button></td>
@endif
<td data-label="{{ $administration ? 'Discos comparables' : 'Productos recomendados' }}">@include('recommendation-count')</td><td data-label="Con mejor precio · incluye empates"><a class="sample-count" href="{{ route($administration?'admin.rankings.sample':'rankings.sample',['store'=>$row['store']->id,'condition'=>$filters['condition']?:'all','format'=>$filters['format'],'currency'=>$filters['currency'],'cheapest'=>1]) }}" title="Ver productos con el precio mínimo entre las tiendas comparadas. Incluye empates.">{{ number_format($row['cheaper_products'],0,',','.') }}</a></td></tr>
@empty<tr><td colspan="4">@if($administration)No hay tiendas activas.@else Todavía no hay tiendas con {{ $minimum }} productos comparables en esta selección.@endif</td></tr>@endforelse
</tbody></table></div><p class="muted">«Productos más baratos que otras tiendas» cuenta los productos de la muestra con el precio mínimo entre las tiendas comparadas, para el mismo álbum, formato y condición. Incluye empates. Precios + envío.</p></section>
<details class="recommendation-method"><summary>Cómo se elaboran las recomendaciones</summary><p>Usamos todos los productos comparables disponibles, con un mínimo de {{ $minimum }} por tienda. Cada producto se compara solo con el mismo álbum, formato y condición en al menos otra tienda. Para cada tienda y producto tomamos su precio mínimo y lo dividimos por la mediana del precio de las otras tiendas. Ordenamos las tiendas por la mediana de esas relaciones. La muestra puede ser diferente en cada tienda.</p><p>Las estrellas muestran la posición dentro del Top 10: el primer puesto tiene 5 y el décimo 3, con una progresión gradual entre ambos. Si hay menos de diez tiendas, se mantiene la escala por posición. El porcentaje al pasar el cursor muestra la diferencia real de precios respecto de la referencia. No se mezclan precios de nuevos con usados; en la vista general reunimos los resultados de sus comparaciones separadas.</p><p>Solo se incluyen productos con stock, identidad y precio válidos, comprobados en las últimas 72 horas. A los precios se suma el envío. Actualizamos los resultados como máximo cada cinco minutos y cuando cambian los datos.</p></details>
<p><a class="button secondary" href="{{ route($administration?'admin.rankings.statistics':'rankings.statistics',$filters) }}">Ver variedad, descuentos y otras estadísticas</a></p>
@if($administration)
@if($pausedStores->isNotEmpty())
<details class="panel"><summary>Tiendas pausadas ({{ $pausedStores->count() }})</summary>
<p>Estas tiendas quedan fuera del cálculo mientras estén pausadas.</p>
<ul>@foreach($pausedStores as $name)<li>{{ $name }}</li>@endforeach</ul></details>
@endif
<details class="panel"><summary>Control del ranking</summary><p>Las tiendas con menos de {{ $minimum }} discos comparables muestran un índice orientativo cuando hay datos. Reciben posición al alcanzar el mínimo. Solo las diez primeras aparecen en el ranking público.</p><a href="{{ route('statistics.index') }}">Estadísticas del catálogo</a></details>
@endif
@endsection
