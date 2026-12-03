@extends('layout')
@section('title','Analizar por artista · SoloDiscos')
@section('content')
@include('discogs.tabs')
<script src="{{ asset('integrations.js') }}?v=4" defer></script>
<h1>Analizar por artista</h1><p>Escribe el artista para clasificar sus productos por artista, género y estilo, en todas las tiendas. Las identificaciones confirmadas se conservan.</p>
<section class="panel">
@if($count!==null)<p><strong>{{ number_format($count,0,',','.') }}</strong> productos por identificar o completar coinciden con «{{ $artist }}».</p>@endif
<form method="post" action="{{ route('admin.discogs.artist.start') }}" data-discogs-direct-form data-discogs-artist-form class="integration-form">@csrf<label>Artista a procesar<input name="artist" minlength="2" maxlength="100" required value="{{ $artist }}" placeholder="Pink Floyd"></label><input type="hidden" name="include_confirmed" value="0"><label class="check"><input type="checkbox" name="include_confirmed" value="1" checked> Completar género y estilo en discos ya identificados sin este análisis</label><button class="button" @disabled(!$integration->enabled)>Procesar este artista ahora</button></form>
<p class="muted">Género y estilo se obtienen de referencias del mismo álbum y formato. Si faltan datos, el artista confirmado se conserva. No se comparan portadas ni se exige una edición exacta. Se mantienen el título, formato, precio y stock de la tienda. Los análisis de género y estilo ya realizados y las asociaciones revertidas no se repiten en este lote.</p>
@if(!$integration->enabled)<p><a href="{{ route('admin.integrations') }}">Configura y activa Discogs antes de iniciar →</a></p>@endif
@if($run)<p>Hay un recorrido {{ $run->status==='paused'?'pausado':'en curso' }}: {{ $run->options['artist']??'' }}. <a href="{{ route('admin.discogs.artist') }}#discogs-direct-{{ $run->id }}">Retomar desde esta pantalla →</a> · <a href="{{ route('admin.discogs.run',$run) }}">Ver registro</a></p><form method="post" action="{{ route('admin.integrations.control',[$run,'stop']) }}">@csrf<button class="button secondary">Finalizar este recorrido</button></form>@endif
</section>
@include('integrations.direct-panel',['directTitle'=>'Avance del análisis por artista','directStorageKey'=>'solodiscos:discogs-artist-run','artistRunId'=>$run?->id])
<p><a href="{{ route('admin.discogs.index',['status'=>'manual']) }}">Ver pendientes manuales →</a> · <a href="{{ route('admin.discogs.logs') }}">Ver registro de ejecuciones →</a></p>
@endsection
