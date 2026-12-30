@extends('layout')
@section('title','Unificar artistas · Administración')
@section('content')
<div class="heading">
    <h1>Unificar artistas</h1>
    <a href="{{ route('admin.artists.index') }}">Listar artistas</a>
</div>
@php
    $finished = $run?->phase==='finished';
    $number = fn ($value)=>number_format($value ?? 0,0,',','.');
@endphp
<section class="panel" id="artist-scan">
    <h2>{{ $finished?'Recorrido terminado':($run?'Recorrido en pausa':'Recorrer el catálogo') }}</h2>
    <p>Si un nombre tiene una única variante con El, Los, La, Las o The, se conserva el nombre con artículo. Cuando hay varias opciones, tú eliges en Pendientes.</p>
    <p>El recorrido sin IA también agrupa variantes de mayúsculas, etiquetas de formato y equivalencias conocidas. Cada disco conserva su ficha.</p>
    <div id="scan-progress" @if(!$run) hidden @endif>
        <progress style="width:100%" value="{{ $run?->processed ?? 0 }}" max="{{ max(1,$run?->total ?? 0) }}" aria-label="Fichas procesadas"></progress>
        <p>{{ $number($run?->processed) }} de {{ $number($run?->total) }} fichas procesadas · {{ $number($run?->changed) }} nombres de ficha corregidos</p>
        <small>Último avance {{ $run?->updated_at }}</small>
    </div>
    <form method="post" action="{{ route('admin.artists.unify.control','start') }}">
        @csrf
        <input type="hidden" name="run_id" value="{{ $run?->id ?? 0 }}">
        <button class="button" disabled>{{ $finished?'Volver a escanear':($run?'Reanudar recorrido':'Iniciar unificación') }}</button>
    </form>
    <p role="status">Mantén esta página abierta durante el recorrido. Al salir, se guarda el avance del último lote procesado.</p>
    <noscript>Activa JavaScript para iniciar el recorrido.</noscript>
</section>
<script>
(() => {
    const panel = document.getElementById('artist-scan');
    const form = panel.querySelector('form');
    const button = form.querySelector('button');
    const heading = panel.querySelector('h2');
    const status = panel.querySelector('[role="status"]');
    const progress = panel.querySelector('#scan-progress');
    const bar = progress.querySelector('progress');
    const phases = {
        catalog: 'Unificando nombres',
        articles: 'Unificando nombres con artículo',
        review: 'Buscando nombres parecidos',
    };
    const number = new Intl.NumberFormat('es-CL');
    let running = false;
    let leaving = false;
    window.addEventListener('pagehide', () => { leaving = true; });
    window.addEventListener('pageshow', event => {
        if (event.persisted) location.reload();
    });

    async function request(url) {
        const response = await fetch(url, {
            method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}
        });
        if (!response.ok) throw new Error();
        const run = await response.json();
        form.elements.run_id.value = run.id;
        progress.hidden = false;
        bar.max = Math.max(1, run.total);
        bar.value = run.processed;
        progress.querySelector('p').textContent = number.format(run.processed) + ' de ' +
            number.format(run.total) + ' fichas procesadas · ' + number.format(run.changed) + ' nombres de ficha corregidos';
        progress.querySelector('small').textContent = 'Último avance ' + run.updated_at;
        heading.textContent = phases[run.phase] || 'Recorrido terminado';
        return run;
    }

    button.disabled = false;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (running) {
            running = false;
            button.disabled = true;
            status.textContent = 'Pausando al terminar el lote actual…';
            return;
        }
        running = true;
        button.textContent = 'Pausar recorrido';
        status.textContent = 'Mantén esta página abierta para continuar procesando los lotes.';
        try {
            let run = await request(form.action);
            while (!leaving && running && Number(run.enabled)) {
                run = await request(@json(route('admin.artists.unify.control','batch')));
            }
            if (leaving) return;
            if (Number(run.enabled)) await request(@json(route('admin.artists.unify.control','pause')));
            location.reload();
        } catch {
            running = false;
            button.disabled = false;
            button.textContent = 'Volver a intentar';
            status.textContent = 'Se interrumpió el recorrido. Actualiza la página para comprobar el último avance guardado.';
        }
    });
})();
</script>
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
        <p>{{ $run && !$finished ? 'Las propuestas se podrán revisar al completar el recorrido.' : 'Sin coincidencias para esta selección.' }}</p>
    @endforelse
    {{ $reviews->links('pagination') }}
    @endif
</section>
@endsection
