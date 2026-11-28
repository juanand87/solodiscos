@extends('layout')
@section('title','Portal de tiendas · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('portal.css') }}?v=4">
<div class="portal-shell">
<div class="heading"><div><span class="eyebrow">PORTAL DE TIENDAS</span><h1>@yield('portal-title','Tu tienda en SoloDiscos')</h1>@isset($store)<p>{{ $store->name }}</p>@endisset</div></div>
@if(Auth::guard('store')->check())
@php($portalStore=$store??Auth::guard('store')->user()->store)
@php($portalState=$portalStore->portalState())
<nav class="portal-nav" aria-label="Portal de tiendas"><a href="{{ route('portal.dashboard') }}">Resumen</a><a href="{{ route('portal.catalog') }}">Mi catálogo</a><a href="{{ route('portal.prices') }}">Oportunidad de mejora $</a><a href="{{ route('portal.statistics') }}">Estadísticas</a>@if($portalState!=='free')<a href="{{ route('portal.corrections') }}">Solicitudes</a><a href="{{ route('portal.plan') }}">Plan y acuerdo</a>@endif @if($portalState==='associated')<a href="{{ route('portal.integration') }}">Integración</a>@endif<form method="post" action="{{ route('portal.logout') }}">@csrf<button class="link">Salir del portal</button></form></nav>
@if($portalState==='limited')<aside class="notice" role="status"><strong>Tienda limitada · Visibilidad: {{ $portalStore->visibilityPercent() }}%</strong><p>Se publica hasta ese porcentaje de tus productos aptos. Tu catálogo privado se conserva completo. Incorpórate al Programa de Tiendas Asociadas para recuperar la publicación de todos tus productos aptos y habilitar solicitudes e integración.</p><a href="{{ route('portal.plan') }}">Ver plan y acuerdo</a></aside>@endif
@endif
@yield('portal-content')
</div>
@endsection
