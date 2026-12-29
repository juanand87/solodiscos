<section class="panel" data-artist-progress="{{ route('admin.artists.progress',$kind) }}" data-enabled="{{ $progress['enabled'] ? '1' : '0' }}">
    <h2>{{ $kind === 'covers' ? 'Recorrido de portadas por artista' : 'Recorrido de biografías' }}</h2>
    @if($kind === 'biographies' && !$configured)
        <p class="notice">Activa Discogs y configura Argos para generar las biografías.</p>
    @endif
    @php($processed=$progress['completed']+$progress['missing']+$progress['failed'])
    <p aria-live="polite">
        <strong data-state>{{ $progress['enabled'] ? 'Programado' : ($progress['finished_at'] ? 'Terminado' : 'Detenido') }}</strong>
        · <span data-counts>{{ $processed }} de {{ $progress['total'] }} artistas procesados</span>
        <span data-current>{{ $progress['current'] ? ' · '.$progress['current'] : '' }}</span>
    </p>
    <progress aria-label="Artistas procesados" value="{{ $processed }}" max="{{ max(1,$progress['total']) }}"></progress>
    <p data-results>{{ $progress['completed'] }} completados · {{ $progress['missing'] }} sin datos suficientes · {{ $progress['failed'] }} con error</p>
    @if($kind === 'biographies' && !config('services.argos.scheduled_biographies'))
        <p>Recorrido automático en pausa. Al visitar una ficha, la biografía y la lista de canciones se consultan en segundo plano si hace falta actualizar los datos.</p>
    @else
    <div class="search">
        <form method="post" action="{{ route('admin.artists.control',[$kind,$progress['enabled'] ? 'pause' : 'start']) }}">
            @csrf
            <button class="button">{{ $progress['enabled'] ? 'Pausar recorrido' : ($progress['total'] && !$progress['finished_at'] ? 'Reanudar recorrido' : 'Iniciar recorrido') }}</button>
        </form>
        @if($progress['failed'] || ($kind === 'biographies' && $progress['missing']))
            <form method="post" action="{{ route('admin.artists.control',[$kind,'retry']) }}">
                @csrf
                <button class="button secondary">{{ $kind === 'covers' ? 'Reintentar errores' : 'Reintentar biografías pendientes de datos' }}</button>
            </form>
        @endif
    </div>
    @endif
</section>
<script>
(() => {
    const panel = document.querySelector('[data-artist-progress]');
    if (panel.dataset.enabled !== '1') return;
    const refresh = async () => {
        try {
            const response = await fetch(panel.dataset.artistProgress, {cache:'no-store', headers:{Accept:'application/json'}});
            if (!response.ok) return;
            const data = await response.json();
            if (!data.enabled) {
                window.location.reload();
                return;
            }
            const processed = data.completed + data.missing + data.failed;
            const bar = panel.querySelector('progress');
            bar.max = Math.max(1,data.total);
            bar.value = processed;
            panel.querySelector('[data-counts]').textContent = processed + ' de ' + data.total + ' artistas procesados';
            panel.querySelector('[data-current]').textContent = data.current ? ' · ' + data.current : '';
            panel.querySelector('[data-results]').textContent = data.completed + ' completados · ' + data.missing
                + ' sin datos suficientes · ' + data.failed + ' con error';
        } catch {
            // A temporary error will be retried on the next refresh.
        }
    };
    window.setInterval(() => { if (!document.hidden) refresh(); }, 15000);
})();
</script>
