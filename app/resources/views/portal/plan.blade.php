@extends('portal.layout')
@section('portal-title','Plan y acuerdo')
@section('portal-content')
<section class="panel"><span class="eyebrow">PROGRAMA DE TIENDAS ASOCIADAS SOLODISCOS</span><h2>{{ $store->isAssociated()?'Tu tienda ya está asociada':'Incorpora tu tienda al programa' }}</h2>
<p>Al firmar se activa automáticamente la asociación: oportunidades completas, solicitudes, integración y el 100% de tus productos aptos publicados. No se requiere tener el plugin conectado para conservar estos accesos.</p>
@if($store->commercial_agreement_reference)<p>Registro: {{ $store->commercial_agreement_reference }} · {{ $store->commercial_agreement_signed_at }}.</p>@endif
@if($store->commercial_agreement_terminated_at)<p>Último término: {{ $store->commercial_agreement_terminated_at }}.</p>@endif
@foreach($signatures as $signature)<p>Firmado el {{ $signature->signed_at->format('d/m/Y H:i') }} · versión {{ $signature->version }} · <a href="{{ route('portal.plan.receipt',$signature->id) }}">Ver copia firmada</a> · <a href="{{ route('portal.plan.receipt',[$signature->id,'download'=>1]) }}">Descargar comprobante (.html)</a></p>@endforeach
</section>
<section class="panel"><h2>Acuerdo de adhesión para revisión</h2><p>Versión {{ $plan['version'] }}. Tu firma quedará vinculada al texto que se muestra aquí; la lectura por sí sola no activa la asociación.</p>
<p>SoloDiscos: <strong>{{ $plan['legal_identity']['name'] }}</strong>, RUT {{ $plan['legal_identity']['rut'] }}.</p>
@foreach($plan['sections'] as $section)<h3>{{ $section['title'] }}</h3><p>{{ $section['text'] }}</p>@endforeach
<p><a href="{{ route('portal.plan.plugin') }}">Descargar plugin y código fuente (.zip)</a>@if($store->isAssociated()) · <a href="{{ route('portal.integration') }}">Configurar integración</a>@endif</p>
<p style="overflow-wrap:anywhere">Paquete disponible: versión {{ $plan['plugin_version'] }} · SHA-256 <code>{{ $pluginHash??'No disponible' }}</code>. Esta huella identifica el paquete; no acredita certificación de seguridad.</p></section>
@unless($store->isAssociated())
<section class="panel"><h2>Firma del representante de la tienda</h2><p>Firma electrónica simple desde tu cuenta con correo verificado. No usa ClaveÚnica ni requiere un servicio de pago por firma.</p>
<form method="post" action="{{ route('portal.plan.sign') }}">@csrf<input type="hidden" name="nonce" value="{{ $nonce }}">
<label>Razón social o nombre del titular de la tienda<input name="business_name" maxlength="255" required value="{{ old('business_name') }}" autocomplete="organization"></label>
<label>RUT de la tienda o titular<input name="business_rut" maxlength="12" required placeholder="76.879.846-K" value="{{ old('business_rut') }}"></label>
<label>Firma: nombre completo del representante<input name="representative_name" maxlength="255" required value="{{ old('representative_name') }}" autocomplete="name"></label>
<label>RUT del representante<input name="representative_rut" maxlength="12" required value="{{ old('representative_rut') }}" placeholder="12.345.678-5"></label>
<label class="check"><input type="checkbox" name="authority" value="1" required> Declaro tener facultades para representar a la tienda y que los datos ingresados son correctos.</label>
<label class="check"><input type="checkbox" name="acceptance" value="1" required> He leído y acepto el acuerdo de esta versión y deseo firmarlo electrónicamente para incorporar la tienda.</label>
<label>Confirma tu contraseña del portal<input type="password" name="password" required autocomplete="current-password"></label>
<p>Se conservarán el texto aceptado, nombre y RUT declarados, cuenta, correo verificado, fecha y huellas de integridad. No se certifican la identidad ni las facultades declaradas mediante un proveedor externo.</p>
<button class="button">Firmar acuerdo e ingresar al programa</button></form></section>
@endunless
@if($store->isAssociated())<section class="panel"><h2>Terminar el acuerdo</h2><p>Puedes terminarlo sin permanencia mínima. La tienda pasa al estado Limitada, conserva la visibilidad configurada por SoloDiscos y se revoca la integración. Los acuerdos firmados y las operaciones anteriores se conservan.</p><form method="post" action="{{ route('portal.plan.terminate') }}">@csrf<label class="check"><input type="checkbox" name="confirm_termination" value="1" required> Quiero comunicar el término y desconectar la integración de mi tienda.</label><button class="button secondary">Terminar acuerdo y desconectar</button></form></section>@endif
@endsection