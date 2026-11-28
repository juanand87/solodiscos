@extends('layout')
@section('title','Detalle de clics · SoloDiscos')
@section('content')
<h1>Clics hacia las publicaciones</h1><p><a href="{{ route('statistics.index',$filters) }}">Volver a estadísticas</a></p>
@include('click-details-content')
@endsection
