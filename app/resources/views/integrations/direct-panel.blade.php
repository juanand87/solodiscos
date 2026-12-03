<section class="panel" id="discogs-direct" hidden data-discogs-direct-panel
 @isset($artistRunId) data-artist-run="{{ $artistRunId }}" @endisset
 data-storage-key="{{ $directStorageKey??'solodiscos:discogs-direct-run' }}"
 data-status-template="{{ route('admin.integrations.direct.status',['run'=>'__RUN__']) }}"
 data-step-template="{{ route('admin.integrations.direct.step',['run'=>'__RUN__']) }}"
 data-control-template="{{ route('admin.integrations.control',['run'=>'__RUN__','action'=>'__ACTION__']) }}"
 data-offer-template="{{ route('admin.integrations.show',['offer'=>'__OFFER__']) }}">
<h2>{{ $directTitle??'Análisis directo de tu selección' }}</h2>
<p role="status" aria-live="polite" data-discogs-direct-message>Preparando el análisis…</p>
<progress data-discogs-direct-progress max="1" value="0" aria-label="Avance de la selección"></progress>
<p><strong data-discogs-direct-count>0 de 0</strong> publicaciones terminadas.</p>
<div class="integration-controls"><button type="button" class="button secondary" data-discogs-direct-pause>Pausar</button><button type="button" class="button" data-discogs-direct-resume hidden>Continuar esta selección</button><a href="{{ request()->url() }}" data-discogs-direct-refresh hidden>Actualizar resultados de la página →</a></div>
@if(request()->routeIs('admin.discogs.artist'))
<p class="muted">Con el cron de Laravel activo, puedes cerrar esta pantalla. El servidor continúa el mismo lote desde la última publicación pendiente. El botón Pausar detiene también el procesamiento por cron.</p>
@else
<p class="muted">Mantén abierta esta pantalla para continuar las consultas. Si la cierras, podrás retomar la selección desde aquí.</p>
@endif
<ul data-discogs-direct-results></ul>
</section>
