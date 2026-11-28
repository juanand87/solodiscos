@extends('portal.layout')
@section('portal-title','Detalle de clics de mi tienda')
@section('portal-content')
<p><a href="{{ route('portal.statistics') }}">Volver a estadísticas</a></p>
@include('click-details-content')
@endsection
