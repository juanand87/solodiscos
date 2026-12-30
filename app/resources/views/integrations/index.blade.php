@extends('layout')
@section('title','Integraciones · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('integrations.css') }}?v=2">
<script src="{{ asset('integrations.js') }}?v=3" defer></script>
@php($runLabels=['running'=>'En curso','paused'=>'Pausado','completed'=>'Completado','cancelled'=>'Finalizado'])
@php($identityLabels=['pending'=>'Pendiente','confirmed'=>'Identificado','ambiguous'=>'Ambiguo','not_found'=>'Sin coincidencia','error'=>'Con error','changed'=>'Origen modificado','reverted'=>'Revertido','skipped'=>'Omitido'])
<div class="heading"><div><span class="eyebrow">CATÁLOGO CENTRAL</span><h1>Integraciones</h1><p>Conecta fuentes de información e identifica artistas, álbumes y ediciones sin modificar los datos originales de las tiendas.</p></div></div>
@include('integrations.direct-panel')
<div class="integration-columns">
<section class="panel"><div class="section-heading"><h2>Discogs</h2><span class="tag">{{ $integration->enabled?'Activado':'Desactivado' }}</span></div>
<p>Identificación automática y extracción de género, estilo y datos de edición. El formato de la tienda siempre se conserva; las discrepancias quedan señaladas.</p>
<form method="post" action="{{ route('admin.integrations.save') }}" class="integration-form">@csrf @method('put')
<label>Token personal de Discogs<input type="password" name="token" autocomplete="new-password" maxlength="500" placeholder="{{ $integration->secret?'Token guardado; deja vacío para conservarlo':'Introduce el token de Discogs' }}"></label>
<small>No se muestra el token guardado. Se almacena cifrado y nunca se envía al navegador.</small>
<label>Máximo de solicitudes por minuto<input type="number" name="requests_per_minute" min="1" max="30" required value="{{ $integration->options['requests_per_minute']??15 }}"></label>
<p class="muted">El límite es global y se reduce si Discogs indica menos disponibilidad. Los errores y restricciones generan pausas, sin cambiar de clave ni intentar eludirlas.</p>
<input type="hidden" name="usage_authorized" value="0"><label class="check"><input type="checkbox" name="usage_authorized" value="1" @checked($integration->options['usage_authorized']??false)> Confirmo que he verificado con Discogs la autorización y condiciones aplicables a este uso comercial y al almacenamiento de datos.</label>
<p><a href="https://support.discogs.com/hc/en-us/articles/360009334593-API-Terms-of-Use" target="_blank" rel="noopener">Revisar condiciones de la API ↗</a> · <a href="https://www.discogs.com/settings/developers" target="_blank" rel="noopener">Obtener token ↗</a></p>
<input type="hidden" name="enabled" value="0"><label class="check"><input type="checkbox" name="enabled" value="1" @checked($integration->enabled)> Activar integración</label>
<label class="check"><input type="checkbox" name="remove_token" value="1"> Eliminar token guardado</label>
<button class="button">Guardar configuración</button></form>
<form method="post" action="{{ route('admin.integrations.test') }}" class="integration-test">@csrf<button class="button secondary" @disabled(!$integration->secret)>Probar conexión</button></form>
<small>Última prueba: {{ $integration->tested_at?->format('d/m/Y H:i')??'Sin comprobar' }} · {{ $integration->connection_status??'Pendiente' }}. Solicitudes realizadas: <strong data-discogs-requests>{{ number_format($integration->requests,0,',','.') }}</strong>.</small>
</section>
<section class="panel"><h2>Análisis automático</h2>
<p>El recorrido completo se distribuye inicialmente en 30 días. Es un objetivo de ritmo: pausas, reintentos, varios candidatos por disco o falta de ejecución del cron pueden ampliar el plazo. El análisis habitual omite las publicaciones ya procesadas.</p>
@if($run)
<div data-discogs-status-url="{{ route('admin.integrations.status') }}"><span class="tag" data-discogs-state>{{ $runLabels[$run->status]??$run->status }}</span><h3><span data-discogs-processed>{{ number_format($run->processed,0,',','.') }}</span> de {{ number_format($run->total,0,',','.') }} publicaciones</h3><progress data-discogs-progress max="{{ max(1,$run->total) }}" value="{{ $run->processed }}" aria-label="Avance del análisis"></progress><p data-discogs-message>{{ $run->message }}</p><small>Último avance: <span data-discogs-heartbeat>{{ $run->heartbeat_at?->format('d/m/Y H:i:s')??'Esperando al proceso programado' }}</span></small></div>
<div class="integration-controls">@if($run->status==='running')<form method="post" action="{{ route('admin.integrations.control',[$run,'pause']) }}">@csrf<button class="button secondary">Pausar</button></form>@elseif($run->status==='paused')<form method="post" action="{{ route('admin.integrations.control',[$run,'resume']) }}">@csrf<button class="button">Continuar</button></form>@endif
@if(in_array($run->status,['running','paused']))<form method="post" action="{{ route('admin.integrations.control',[$run,'stop']) }}">@csrf<button class="button secondary">Finalizar recorrido</button></form>@endif</div>
@endif
<form method="post" action="{{ route('admin.integrations.start') }}" class="integration-form">
    @csrf
    <input type="hidden" name="mode" value="catalogue">
    <input type="hidden" name="disc_scan" value="1">
    <h3>Ordenar disco por disco</h3>
    <p>Busca primero por código de barras y número de catálogo. Luego prueba artista y álbum en el formato de la tienda. Incluye identificaciones automáticas de solo artista. Las coincidencias dudosas quedan para revisión.</p>
    <label>Filtrar por artista (opcional) <input name="artist_filter" maxlength="150" placeholder="Ej. Guns"></label>
    <p>Al indicar un artista, sus publicaciones se procesan una por una, al ritmo que permite Discogs. Si dejas el filtro vacío, el recorrido se distribuye en los días que elijas.</p>
    <label>Duración en días para el catálogo sin filtro <input type="number" name="duration_days" value="30" min="1" max="90" required></label>
    <button class="button" @disabled(!$integration->enabled||($run&&in_array($run->status,['running','paused'])))>Iniciar recorrido disco por disco</button>
</form>
<form method="post" action="{{ route('admin.integrations.start') }}" class="integration-form">@csrf<input type="hidden" name="mode" value="catalogue"><label>Duración objetivo en días<input type="number" name="duration_days" value="30" min="1" max="90" required></label><button class="button" @disabled(!$integration->enabled||($run&&in_array($run->status,['running','paused'])))>Iniciar catálogo completo</button></form>
<div class="integration-counter-grid">@foreach(['confirmed'=>'Identificados','ambiguous'=>'Ambiguos','not_found'=>'Sin coincidencia','error'=>'Con error','changed'=>'Origen modificado','reverted'=>'Revertidos'] as $key=>$label)<div><strong>{{ number_format($counts[$key]??0,0,',','.') }}</strong><span>{{ $label }}</span></div>@endforeach</div>
<p class="muted">Para avanzar, el hosting debe ejecutar <code>php artisan schedule:run</code> cada minuto. El proceso de Discogs es independiente de <code>queue:drain</code>. También puedes ejecutar un ciclo desde Terminal con <code>php artisan discogs:work</code>.</p>
<p><a href="{{ route('admin.integrations') }}">Actualizar listado y contadores →</a></p>
</section></div>
<section class="panel"><h2>Publicaciones e identificaciones</h2><p>Selecciona hasta 100 publicaciones y pulsa «Procesar selección ahora». Se analizarán desde esta pantalla, sin cron ni Terminal y sin avanzar el recorrido general. No se exige aprobar resultados uno por uno. Los casos ambiguos conservan su identidad local.</p>
<form method="get" class="integration-filters"><label>Buscar<input name="q" value="{{ $filters['q']??'' }}" maxlength="150" placeholder="Título original de la tienda"></label><label>Estado<select name="status"><option value="">Todos</option>@foreach(['pending'=>'Pendientes','confirmed'=>'Identificados','ambiguous'=>'Ambiguos','not_found'=>'Sin coincidencia','error'=>'Con error','changed'=>'Origen modificado','reverted'=>'Revertidos','skipped'=>'Omitidos'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['status']??'')===$value)>{{ $label }}</option>@endforeach</select></label><label>Por página<select name="per_page">@foreach([25,50,100] as $size)<option value="{{ $size }}" @selected((int)($filters['per_page']??25)===$size)>{{ $size }}</option>@endforeach</select></label><button class="button secondary">Filtrar</button></form>
<form method="post" action="{{ route('admin.integrations.direct.start') }}" data-discogs-direct-form>@csrf<div class="integration-controls"><label class="check"><input type="checkbox" data-discogs-select-all> Seleccionar pendientes de esta página</label><button class="button" @disabled(!$integration->enabled)>Procesar selección ahora</button></div><noscript><p>Activa JavaScript para ejecutar el análisis directo desde esta pantalla. Como alternativa puedes utilizar el proceso programado.</p></noscript>
<div class="table-wrap"><table><thead><tr><th>Elegir</th><th>Publicación de tienda</th><th>Tienda</th><th>Artista / álbum actuales</th><th>Formato de tienda</th><th>Identificación</th><th>Detalle</th></tr></thead><tbody>
@foreach($offers as $offer)@php($match=$matches->get($offer->id))<tr><td><input aria-label="Seleccionar {{ $offer->title }}" type="checkbox" name="ids[]" value="{{ $offer->id }}" @disabled($match!==null)></td><td>{{ $offer->title }}</td><td>{{ $offer->store->name }}</td><td>{{ $offer->album?->artist??'Pendiente' }}<small>{{ $offer->album?->title??'Pendiente' }}</small></td><td>{{ ['cd'=>'CD','vinyl'=>'Vinilo','unknown'=>'Pendiente'][$offer->format]??$offer->format }}</td><td><span class="tag">{{ $identityLabels[$match?->status??'pending']??$match?->status }}</span>@if($match)<small>{{ $match->reason }}</small>@endif</td><td><a href="{{ route('admin.integrations.show',$offer) }}">Ver →</a></td></tr>@endforeach
</tbody></table></div></form>{{ $offers->links('pagination') }}</section>
<p class="muted">This application uses Discogs’ API but is not affiliated with, sponsored or endorsed by Discogs. ‘Discogs’ is a trademark of Zink Media, LLC.</p>
@endsection
