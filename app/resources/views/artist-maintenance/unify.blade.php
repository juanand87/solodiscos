@extends('layout')
@section('title','Unificar artistas · Administración')
@section('content')
<div class="heading">
    <h1>Unificar artistas</h1>
    <a href="{{ route('admin.artists.index') }}">Listar artistas</a>
</div>
@php
    $finished = $run?->phase==='finished';
    $active = (bool)$run?->enabled;
    $number = fn ($value)=>number_format($value,0,',','.');
@endphp
<section class="panel">
    <h2>{{ $active ? match ($run->phase) {
        'articles'=>'Unificando nombres con artículo',
        'review'=>'Buscando nombres parecidos',
        default=>'Unificando nombres',
    } : ($finished?'Recorrido terminado':($run?'Recorrido en pausa':'Recorrer el catálogo')) }}</h2>
    <p>Si un nombre tiene una única variante con El, Los, La, Las o The, se conserva el nombre con artículo. Cuando hay varias opciones, tú eliges en Pendientes.</p>
    <p>El recorrido sin IA también agrupa variantes de mayúsculas, etiquetas de formato y equivalencias conocidas. Cada disco conserva su ficha.</p>
    @if($run)
        <progress style="width:100%" value="{{ $run->processed }}" max="{{ max(1,$run->total) }}" aria-label="Fichas procesadas"></progress>
        <p>{{ $number($run->processed) }} de {{ $number($run->total) }} fichas procesadas · {{ $number($run->changed) }} nombres de ficha corregidos</p>
        <small>Último avance {{ $run->updated_at }}</small>
    @endif
    <form method="post" action="{{ route('admin.artists.unify.control',$active?'pause':'start') }}">
        @csrf
        <button class="button">{{ $active?'Pausar recorrido':($finished?'Volver a escanear':($run?'Reanudar recorrido':'Iniciar unificación')) }}</button>
    </form>
    @if($active)
        <p>El cron continúa aunque cierres esta página. <a href="{{ request()->fullUrl() }}">Actualizar avance</a></p>
    @endif
</section>
<section class="panel">
    <h2>Revisar coincidencias</h2>
    <nav class="search" aria-label="Decisiones">
        <a class="button {{ $status==='automatic'?'':'secondary' }}" href="{{ route('admin.artists.unify',['status'=>'automatic','q'=>request('q')]) }}"
           @if($status==='automatic') aria-current="page" @endif>Automáticos</a>
        @foreach(['pending'=>'Pendientes','accepted'=>'Unificados','distinct'=>'Distintos'] as $value=>$label)
            <a class="button {{ $status===$value?'':'secondary' }}" href="{{ route('admin.artists.unify',['status'=>$value,'q'=>request('q')]) }}"
               @if($status===$value) aria-current="page" @endif>{{ $label }} ({{ $number($counts[$value]??0) }})</a>
        @endforeach
    </nav>
    <form method="get" class="search">
        <input type="hidden" name="status" value="{{ $status }}">
        <label>Buscar artista <input name="q" value="{{ request('q') }}" maxlength="150"></label>
        <button class="button secondary">Buscar</button>
    </form>
    @if($status==='automatic')
        <div class="table-wrap">
            <table>
                <thead><tr><th>Nombre original</th><th>Artista unificado</th><th>Fichas</th></tr></thead>
                <tbody>
                @forelse($changes as $change)
                    <tr>
                        <td>{{ $change->variant }}</td>
                        <td><a href="{{ route('admin.artists.index',['q'=>$change->artist]) }}">{{ $change->artist }}</a></td>
                        <td>{{ $number($change->total) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">Sin correcciones automáticas para esta selección.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $changes->links('pagination') }}
    @else
    @if($status==='pending' && $reviews->count())
        <p>Elige el nombre que conservarán los dos grupos y las próximas importaciones. La decisión se aplica a todos los discos de ambos artistas.</p>
    @endif
    @forelse($reviews as $review)
        <form method="post" action="{{ route('admin.artists.unify.decide',$review->id) }}" class="panel">
            @csrf
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:1rem">
            @foreach(['left'=>$review->first,'right'=>$review->second] as $side=>$artist)
                @php($id=$review->{$side.'_id'})
                <div style="overflow-wrap:anywhere">
                    <strong>{{ $artist }}</strong>
                    @if(isset($examples[$id]))
                        <p>{{ $number($examples[$id]->total) }} {{ $examples[$id]->total===1?'disco':'discos' }} · {{ $examples[$id]->title }}</p>
                        <a href="{{ route('catalog',['q'=>$artist]) }}" target="_blank" rel="noopener">Ver en catálogo ↗</a>
                    @endif
                    @if($review->chosen_id==$id)
                        <p>Nombre elegido</p>
                    @elseif($finished && $status==='pending')
                        <div><button type="submit" class="button secondary" name="choice" value="{{ $side }}" aria-label="Unificar como {{ $artist }}">Unificar con este nombre</button></div>
                    @endif
                </div>
            @endforeach
            </div>
            @if($finished && $status==='pending')
                <p><button class="button secondary" type="submit" name="choice" value="distinct">Son artistas distintos</button></p>
            @endif
        </form>
    @empty
        <p>{{ $active ? 'Las propuestas se podrán revisar al completar el recorrido.' : 'Sin coincidencias para esta selección.' }}</p>
    @endforelse
    {{ $reviews->links('pagination') }}
    @endif
</section>
@endsection
