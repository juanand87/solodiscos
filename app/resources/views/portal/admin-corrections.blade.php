@extends('portal.layout')
@section('portal-title','Tiendas y tickets')
@section('portal-content')
<nav class="portal-nav" aria-label="Tiendas y tickets">
@foreach(['tiendas'=>'Tiendas','tickets'=>'Tickets'] as $key=>$label)
<a href="{{ route('admin.corrections',['section'=>$key]) }}" @if($section===$key) aria-current="page" style="font-weight:700;text-decoration:underline" @endif>{{ $label }}</a>
@endforeach
</nav>
@if($section==='tiendas')
<section class="panel"><h2>Tiendas con usuarios registrados ({{ $stores->total() }})</h2>
@forelse($stores as $registeredStore)
<h3>{{ $registeredStore->name }}</h3><p>{{ $registeredStore->url }}</p>
<div class="table-wrap"><table><thead><tr><th>Usuario</th><th>Correo</th><th>Verificación del correo</th><th>Fecha de registro</th></tr></thead><tbody>
@foreach($registeredStore->portalAccounts as $account)
<tr><td>{{ $account->name }}</td><td>{{ $account->email }}</td><td>{{ $account->email_verified_at?'Verificado':'Pendiente' }}</td><td>{{ $account->created_at?->format('d/m/Y') }}</td></tr>
@endforeach
</tbody></table></div>
@empty<p>Aún no hay tiendas con usuarios registrados.</p>@endforelse
</section>{{ $stores->links('pagination') }}
@else
<form method="get" class="panel portal-filters"><input type="hidden" name="section" value="tickets"><label>Estado<select name="status">@foreach(App\Models\StoreCorrection::STATUSES as $key=>$label)<option value="{{ $key }}" @selected($status===$key)>{{ $label }}</option>@endforeach</select></label><button class="button">Filtrar</button></form>
@forelse($corrections as $correction)<article class="panel"><span class="tag">{{ App\Models\StoreCorrection::STATUSES[$correction->status] }}</span><h2>{{ $correction->offer->title }}</h2><p>{{ $correction->store->name }} · {{ $correction->account->email }} · {{ App\Models\StoreCorrection::FIELDS[$correction->field] }} · {{ $correction->created_at->format('d/m/Y H:i') }}</p><p class="portal-message">{{ $correction->message }}</p><p><a href="{{ route('offers.edit',$correction->offer) }}">Revisar y editar publicación →</a></p>
@if($correction->status==='pending')<p>Si corresponde, guarda primero la corrección en la publicación. Este formulario solo registra la respuesta y cierra la solicitud; no modifica automáticamente el catálogo.</p><form method="post" action="{{ route('admin.corrections.review',$correction) }}">@csrf @method('PUT')<label>Resultado<select name="status"><option value="resolved">Resuelta</option><option value="rejected">Rechazada</option></select></label><label>Respuesta para la tienda<textarea name="response" rows="3" required minlength="5" maxlength="4000">{{ old('response') }}</textarea></label><button class="button">Guardar respuesta</button></form>@else<p class="portal-message">{{ $correction->response }}</p>@endif</article>@empty<p class="panel">No hay solicitudes en este estado.</p>@endforelse{{ $corrections->links('pagination') }}
@endif
@endsection
