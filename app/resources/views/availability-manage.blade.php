@extends('layout')
@section('title',($cancel?'Cancelar aviso':'Confirmar aviso').' · SoloDiscos')
@section('content')
<section class="panel"><h1>{{ $cancel?'Cancelar aviso':'Confirma tu aviso' }}</h1>
<p>{{ $alert->album->artist }} — {{ $alert->album->title }} · {{ $alert->format==='cd'?'CD':'Vinilo' }}</p>
@if(session('availability_status'))<p role="status">{{ session('availability_status') }}</p>@endif
<p>{{ $cancel?'Dejarás de recibir este aviso de disponibilidad.':'Te avisamos por correo cuando esté nuevamente disponible.' }}</p>
<form method="post" action="{{ request()->fullUrl() }}">@csrf<button class="button">{{ $cancel?'Cancelar aviso':'Confirmar aviso' }}</button></form>
</section>
@endsection
