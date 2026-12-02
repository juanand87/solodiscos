@extends('layout')
@section('title','Analizar por artista · SoloDiscos')
@section('content')
@include('discogs.tabs')
<script src="{{ asset('integrations.js') }}?v=3" defer></script>
<h1>Analizar por artista</h1><p>Escribe el artista y procesa los productos cuyo título o artista contenga ese nombre, en todas las tiendas. Los ya confirmados o revertidos se conservan.</p>
<section class="panel">
@if($count!==null)<p><strong>{{ number_format($count,0,',','.') }}</strong> productos sin confirmar coinciden con «{{ $artist }}».</p>@endif
<form method="post" action="{{ route('admin.discogs.artist.start') }}" data-discogs-direct-form data-discogs-artist-form class="integration-form">@csrf<label>Artista a procesar<input name="artist" minlength="2" maxlength="100" required value="{{ $artist }}" placeholder="Pink Floyd"></label><button class="button" @disabled(!$integration->enabled)>Procesar este artista ahora</button></form>
<p class="muted">Solo se normaliza el artista. Las portadas no se comparan ni se utilizan para decidir. Se conservan el título actual del álbum, el formato y los datos de la tienda; las diferencias de edición no bloquean la clasificación.</p>
@if(!$integration->enabled)<p><a href="{{ route('admin.integrations') }}">Configura y activa Discogs antes de iniciar →</a></p>@endif
@if($run)<p>Hay un recorrido {{ $run->status==='paused'?'pausado':'en curso' }}: {{ $run->options['artist']??'' }}. <a href="{{ route('admin.discogs.artist') }}#discogs-direct-{{ $run->id }}">Retomar desde esta pantalla →</a> · <a href="{{ route('admin.discogs.run',$run) }}">Ver registro</a></p><form method="post" action="{{ route('admin.integrations.control',[$run,'stop']) }}">@csrf<button class="button secondary">Finalizar este recorrido</button></form>@endif
</section>
@include('integrations.direct-panel',['directTitle'=>'Avance del análisis por artista','directStorageKey'=>'solodiscos:discogs-artist-run'])
<p><a href="{{ route('admin.discogs.index',['status'=>'manual']) }}">Ver pendientes manuales →</a> · <a href="{{ route('admin.discogs.logs') }}">Ver registro de ejecuciones →</a></p>
@endsection
