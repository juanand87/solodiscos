@extends('layout')
@section('title','Opiniones de la comunidad · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('feedback.css') }}?v=1">
<span class="eyebrow">TE ESCUCHAMOS</span><h1>Opiniones de la comunidad</h1><p>Experiencias de quienes buscan discos en SoloDiscos. Las opiniones se publican de forma anónima después de su revisión.</p>
<div class="feedback-list">@forelse($opinions as $opinion)<article class="panel"><div class="feedback-public-stars" aria-label="{{ $opinion->rating }} de 5 estrellas">{{ str_repeat('★',$opinion->rating) }}<span aria-hidden="true">{{ str_repeat('☆',5-$opinion->rating) }}</span></div><p class="feedback-comment">{{ $opinion->comment }}</p><small>Visitante de SoloDiscos · {{ $opinion->created_at->format('d/m/Y') }}</small></article>@empty<div class="panel"><p>Aún no hay opiniones publicadas. Gracias por ayudarnos a mejorar.</p></div>@endforelse</div>{{ $opinions->links('pagination') }}
@endsection
