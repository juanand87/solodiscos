<header class="site-header admin-header">
<a class="brand" href="{{ Auth::guard('web')->check()?route('admin'):route('login') }}" aria-label="SoloDiscos, administración"><span class="disc" aria-hidden="true"></span><span class="wordmark">solo<span>discos</span><span class="brand-domain">.cl</span><i></i></span></a>
<span class="admin-area-label">Administración</span>
<div class="admin-header-actions"><a href="{{ route('catalog') }}">Ver sitio público ↗</a>@auth('web')<form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="admin-logout">Cerrar sesión</button></form>@endauth</div>
</header>
@auth('web')
@php($adminLinks=[
 ['admin','Tiendas',['admin','stores.*']],['offers','Publicaciones',['offers','offers.edit','offers.update','admin.discogs.*']],
 ['covers.index','Portadas',['covers.*']],['admin.integrations','Integraciones',['admin.integrations*']],['statistics.index','Estadísticas',['statistics.*']],
 ['admin.rankings','Rankings',['admin.rankings*']],['admin.corrections','Solicitudes de tiendas',['admin.corrections*']],
 ['admin.feedback','Opiniones',['admin.feedback','feedback.moderate']],['admin.subscribers','Suscriptores',['admin.subscribers*']],
 ['admin.smtp','Correo SMTP',['admin.smtp*']],['admin.chatbot','Chatbot IA',['admin.chatbot*']],['admin.integration.sales','Ventas integradas',['admin.integration.*']]
])
<link rel="stylesheet" href="{{ asset('admin-sidebar.css') }}?v=2">
<aside class="sd-sidebar">
<button type="button" class="sd-menu-button" aria-expanded="false" aria-controls="sd-menu" onclick="this.setAttribute('aria-expanded',this.getAttribute('aria-expanded')==='false'?'true':'false')">Menú</button>
<nav id="sd-menu" aria-label="Administración">
@foreach($adminLinks as [$route,$label,$patterns])
@if($route==='statistics.index')
<details @if(request()->routeIs('statistics.*')) open @endif><summary>Estadísticas</summary>
@foreach(['resumen'=>'Resumen general','audiencia'=>'Audiencia','catalogo'=>'Catálogo','tiendas'=>'Tiendas'] as $key=>$name)
<a href="{{ route('statistics.index',array_merge(request()->routeIs('statistics.*')?request()->only('from','to','store_id','format','type','include_initial'):[],['section'=>$key])) }}" @if(request()->routeIs('statistics.index') && ($section??'resumen')===$key) aria-current="page" @endif>{{ $name }}</a>
@endforeach</details>
@else
<a href="{{ route($route) }}" @if(request()->routeIs(...$patterns)) aria-current="page" @endif>{{ $label }}</a>
@endif
@endforeach
</nav></aside>
@if(request()->routeIs('offers','offers.*','admin.discogs.*','admin.integrations.show'))<nav class="publications-subnav" aria-label="Publicaciones"><a href="{{ route('offers') }}">Listado de publicaciones</a><a href="{{ route('admin.discogs.index') }}">Revisión Discogs</a></nav>@endif
@endauth
