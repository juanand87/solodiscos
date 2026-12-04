@extends('portal.layout')
@section('portal-title','Solicitudes')
@section('portal-content')
<section class="panel"><h2>Solicitudes para tiendas asociadas</h2><p>Ingresa al Programa de Tiendas Asociadas para crear solicitudes y consultar las respuestas de SoloDiscos.</p><p>Tus registros anteriores se conservan y volverán a estar disponibles al incorporarte.</p>@if(config('store-portal.show_agreement'))
<a class="button" href="{{ route('portal.plan') }}">Ver plan y acuerdo</a>
@endif
</section>
@endsection
