@extends('portal.layout')
@section('portal-title','Tiendas mayoristas')
@section('portal-content')
@if(request()->routeIs('admin.wholesalers'))
<p><a class="button" href="{{ route('admin.wholesalers.create') }}">Agregar mayorista</a></p>
@endif
@if($suppliers->isEmpty())
<p class="panel">Todavía no hay mayoristas registrados.</p>
@else
<div class="wholesaler-list">
@foreach($suppliers as $supplier)
    <details class="wholesaler-row">
        <summary>{{ $supplier->name }}</summary>
        <div class="wholesaler-details">
            <dl>
                @if($supplier->contact && strcasecmp(trim($supplier->contact), trim($supplier->email ?? '')) !== 0)
                    <div><dt>Contacto</dt><dd>{{ $supplier->contact }}</dd></div>
                @endif
                @if($supplier->phone)
                    <div><dt>Teléfono</dt><dd>{{ $supplier->phone }}</dd></div>
                @endif
                @if($supplier->email)
                    <div><dt>Correo</dt><dd><a href="mailto:{{ $supplier->email }}">{{ $supplier->email }}</a></dd></div>
                @endif
                @if($supplier->conditions)
                    <div class="wholesaler-terms"><dt>Condiciones comerciales</dt><dd>{{ $supplier->conditions }}</dd></div>
                @endif
            </dl>
            @unless($supplier->contact || $supplier->phone || $supplier->email || $supplier->conditions)
                <p>Aún no hay datos de contacto ni condiciones comerciales.</p>
            @endunless
            @if(request()->routeIs('admin.wholesalers'))
                <a href="{{ route('admin.wholesalers.edit',$supplier) }}">Editar mayorista</a>
            @endif
        </div>
    </details>
@endforeach
</div>
@endif
{{ $suppliers->links('pagination') }}
@endsection
