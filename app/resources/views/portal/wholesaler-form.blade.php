@extends('portal.layout')
@section('portal-title',$supplier->exists?'Editar mayorista':'Agregar mayorista')
@section('portal-content')
<form class="panel" method="post" action="{{ $supplier->exists?route('admin.wholesalers.update',$supplier):route('admin.wholesalers.store') }}">
@csrf
@if($supplier->exists) @method('PUT') @endif
<label>Nombre de la tienda<input name="name" maxlength="255" required value="{{ old('name',$supplier->name) }}"></label>
<label>Persona de contacto<input name="contact" maxlength="255" value="{{ old('contact',$supplier->contact) }}"></label>
<label>Teléfono<input name="phone" type="tel" maxlength="50" value="{{ old('phone',$supplier->phone) }}"></label>
<label>Correo<input name="email" type="email" maxlength="254" value="{{ old('email',$supplier->email) }}"></label>
<label>Condiciones comerciales<textarea name="conditions" rows="5" maxlength="8000">{{ old('conditions',$supplier->conditions) }}</textarea></label>
<button class="button">Guardar mayorista</button> <a href="{{ route('admin.wholesalers') }}">Cancelar</a>
</form>
@endsection
