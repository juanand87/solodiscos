@extends('portal.layout')
@section('portal-title','Tiendas mayoristas')
@section('portal-content')
@if(request()->routeIs('admin.wholesalers'))
<p><a class="button" href="{{ route('admin.wholesalers.create') }}">Agregar mayorista</a></p>
@endif
@forelse($suppliers as $supplier)
<article class="panel">
<h2>{{ $supplier->name }}</h2>
@if($supplier->contact)<p>Contacto: {{ $supplier->contact }}</p>@endif
@if($supplier->phone)<p>Teléfono: {{ $supplier->phone }}</p>@endif
@if($supplier->email)<p>Correo: <a href="mailto:{{ $supplier->email }}">{{ $supplier->email }}</a></p>@endif
@if($supplier->conditions)<h3>Condiciones comerciales</h3><p class="portal-message">{{ $supplier->conditions }}</p>@endif
@if(request()->routeIs('admin.wholesalers'))<a href="{{ route('admin.wholesalers.edit',$supplier) }}">Editar mayorista</a>@endif
</article>
@empty<p class="panel">Todavía no hay mayoristas registrados.</p>@endforelse
{{ $suppliers->links('pagination') }}
@endsection
