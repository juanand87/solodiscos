@extends('layout')
@section('title','Cancelar suscripción · SoloDiscos')
@section('content')<section class="panel"><h1>Cancelar suscripción</h1>@if($subscriber->unsubscribed_at)<p>Tu suscripción está cancelada.</p>@else<p>Dejarás de recibir novedades, descuentos y ofertas de SoloDiscos.</p><form method="post" action="{{ request()->fullUrl() }}">@csrf<button class="button">Confirmar baja</button></form>@endif</section>@endsection
