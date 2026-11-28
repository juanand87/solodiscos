@extends('layout')
@section('content')
<h1>Suscriptores de novedades</h1><p>Personas que solicitaron recibir nuevos discos, descuentos y ofertas. Los correos se conservan cifrados y no son públicos. Esta pantalla no envía campañas.</p>
<form method="get" class="panel"><label>Estado <select name="status"><option value="active" @selected(request('status','active')==='active')>Activos</option><option value="inactive" @selected(request('status')==='inactive')>Dados de baja</option></select></label> <button class="button">Filtrar</button> <a href="{{ route('admin.subscribers.export') }}">Exportar activos a CSV</a></form>
<p>{{ $subscribers->total() }} suscriptores</p>
@forelse($subscribers as $subscriber)<article class="panel"><strong style="overflow-wrap:anywhere">{{ $subscriber->email }}</strong><p>Consentimiento: {{ $subscriber->consented_at->format('d/m/Y H:i') }} · {{ $subscriber->unsubscribed_at?'Dado de baja':'Activo' }}</p>@unless($subscriber->unsubscribed_at)<p><a href="{{ Illuminate\Support\Facades\URL::signedRoute('newsletter.unsubscribe',$subscriber) }}">Enlace personal de baja</a></p><form method="post" action="{{ route('admin.subscribers.deactivate',$subscriber) }}">@csrf @method('PUT')<button class="button secondary">Dar de baja</button></form>@endunless</article>@empty<p>No hay suscriptores en este estado.</p>@endforelse
{{ $subscribers->links('pagination') }}
@endsection
