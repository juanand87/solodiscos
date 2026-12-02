<header class="site-header admin-header">
<a class="brand" href="{{ Auth::guard('web')->check()?route('admin'):route('login') }}" aria-label="SoloDiscos, administración"><span class="disc" aria-hidden="true"></span><span class="wordmark">solo<span>discos</span><span class="brand-domain">.cl</span><i></i></span></a>
<span class="admin-area-label">Administración</span>
<div class="admin-header-actions"><a href="{{ route('catalog') }}">Ver sitio público ↗</a>@auth('web')<form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="admin-logout">Cerrar sesión</button></form>@endauth</div>
</header>
@auth('web')
@php($adminLinks=[
 ['admin','Mis tiendas',['admin','stores.*']],['offers','Publicaciones',['offers','offers.edit','offers.update','admin.discogs.*']],
 ['covers.index','Portadas',['covers.*']],['admin.integrations','Integraciones',['admin.integrations*']],['statistics.index','Estadísticas',['statistics.*']],
 ['admin.rankings','Rankings',['admin.rankings*']],['admin.corrections','Solicitudes de tiendas',['admin.corrections*']],
 ['admin.feedback','Opiniones',['admin.feedback','feedback.moderate']],['admin.subscribers','Suscriptores',['admin.subscribers*']],
 ['admin.smtp','Correo SMTP',['admin.smtp*']],['admin.chatbot','Chatbot IA',['admin.chatbot*']],['admin.integration.sales','Ventas integradas',['admin.integration.*']]
])
<nav class="admin-navigation" aria-label="Administración"><div class="admin-navigation-inner">@foreach($adminLinks as [$route,$label,$patterns])<a href="{{ route($route) }}" @class(['admin-nav-active'=>request()->routeIs(...$patterns)]) @if(request()->routeIs(...$patterns)) aria-current="page" @endif>{{ $label }}</a>@endforeach</div></nav>
@if(request()->routeIs('offers','offers.*','admin.discogs.*','admin.integrations.show'))<nav class="publications-subnav" aria-label="Publicaciones"><a href="{{ route('offers') }}">Listado de publicaciones</a><a href="{{ route('admin.discogs.index') }}">Revisión Discogs</a></nav>@endif
@endauth
