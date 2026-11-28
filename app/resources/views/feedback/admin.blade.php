@extends('layout')
@section('content')
<h1>Opiniones de la comunidad</h1><p>Revisa contenido personal, spam o mensajes ajenos a la experiencia antes de publicar.</p><p><a href="{{ route('admin.subscribers') }}">Ver suscriptores de novedades →</a></p>
@forelse($opinions as $opinion)<article class="panel"><strong>{{ $opinion->rating }} / 5 · {{ ['pending'=>'Pendiente','approved'=>'Publicada','hidden'=>'Oculta'][$opinion->status] }}</strong><p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $opinion->comment }}</p><p>{{ $opinion->created_at->format('d/m/Y H:i') }}</p><form method="post" action="{{ route('feedback.moderate',$opinion) }}">@csrf @method('PUT')<button class="button" name="status" value="approved">Publicar</button> <button class="button secondary" name="status" value="hidden">Ocultar</button></form></article>@empty<p>No hay opiniones recibidas.</p>@endforelse
{{ $opinions->links('pagination') }}
@endsection
