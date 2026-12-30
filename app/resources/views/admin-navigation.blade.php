<header class="site-header admin-header">

<a class="brand" href="{{ Auth::guard('web')->check()?route('admin'):route('login') }}" aria-label="SoloDiscos, administración"><span class="disc" aria-hidden="true"></span><span class="wordmark">solo<span>discos</span><span class="brand-domain">.cl</span><i></i></span></a>

<span class="admin-area-label">Administración</span>

<div class="admin-header-actions"><a href="{{ route('catalog') }}">Ver sitio público ↗</a>@auth('web')<form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="admin-logout">Cerrar sesión</button></form>@endauth</div>

</header>

@auth('web')

@php($adminLinks=[

 ['admin','Tiendas',['admin','stores.*']],['offers','Publicaciones',['offers','offers.edit','offers.update','admin.discogs.*']],

 ['admin.wholesalers','Tiendas mayoristas',['admin.wholesalers*']],['admin.artists.index','Artistas',['admin.artists.*','covers.*']],['admin.featured.index','Destacados',['admin.featured.*']],['admin.integrations','Integraciones',['admin.integrations*']],['statistics.index','Estadísticas',['statistics.*']],

 ['admin.rankings','Rankings',['admin.rankings*']],['admin.games.rankings','Rankings de juegos',['admin.games.*']],['admin.corrections','Solicitudes de tiendas',['admin.corrections*']],

 ['admin.back-in-stock','De Regreso',['admin.back-in-stock*']],['admin.feedback','Opiniones',['admin.feedback','feedback.moderate']],['admin.subscribers','Suscriptores',['admin.subscribers*']],

 ['admin.smtp','Correo SMTP',['admin.smtp*']],['admin.chatbot','Chatbot IA',['admin.chatbot*']],['admin.integration.sales','Ventas integradas',['admin.integration.*']]

])

<link rel="stylesheet" href="{{ asset('admin-sidebar.css') }}?v=3">

<aside class="sd-sidebar">

<button type="button" class="sd-menu-button" aria-expanded="false" aria-controls="sd-menu" onclick="this.setAttribute('aria-expanded',this.getAttribute('aria-expanded')==='false'?'true':'false')">Menú</button>

<nav id="sd-menu" aria-label="Administración">

@foreach($adminLinks as [$route,$label,$patterns])

@if($route==='admin.artists.index')

<details @if(request()->routeIs(...$patterns)) open @endif>
    <summary>@include('admin-icon',['icon'=>'users']) Artistas</summary>
    @foreach(['admin.artists.index'=>['Listar artistas','users'],'admin.artists.csv.index'=>['Importar artistas','users'],'admin.artists.albums'=>['Vincular artistas','users'],'admin.artists.unify'=>['Unificar artistas','users'],'covers.index'=>['Portadas','image'],'admin.artists.biographies'=>['Biografías','report']] as $artistRoute=>[$name,$icon])
        <a href="{{ route($artistRoute) }}" @if(request()->routeIs($artistRoute==='admin.artists.csv.index'?'admin.artists.csv.*':$artistRoute)) aria-current="page" @endif>@include('admin-icon',['icon'=>$icon]) {{ $name }}</a>
    @endforeach
</details>

@elseif($route==='statistics.index')

<details @if(request()->routeIs('statistics.*')) open @endif><summary>@include('admin-icon',['icon'=>'chart']) Estadísticas</summary>

@foreach(['resumen'=>['Resumen general','Indicadores ejecutivos','grid'],'audiencia'=>['Audiencia','Tráfico y búsquedas','users'],'tiendas'=>['Tiendas','Rendimiento comercial y clics','store'],'catalogo'=>['Catálogo','Inventario, movimientos y precios','disc'],'mercado'=>['Inteligencia de mercado','Demanda y oportunidades','chart'],'informes'=>['Informes','Reportes y exportaciones','report']] as $key=>[$name,$description,$icon])
<a href="{{ route('statistics.index',array_merge(request()->routeIs('statistics.*')?request()->only('from','to','store_id','format','type','include_initial'):[],['section'=>$key])) }}" @if(request()->routeIs('statistics.index') && ($section??'resumen')===$key) aria-current="page" @endif>@include('admin-icon')<span>{{ $name }}<small>{{ $description }}</small></span></a>

@endforeach</details>

@else

<a href="{{ route($route) }}" @if(request()->routeIs(...$patterns)) aria-current="page" @endif>@include('admin-icon',['icon'=>['admin'=>'store','admin.wholesalers'=>'store','offers'=>'disc','admin.featured.index'=>'disc','admin.integrations'=>'plug','admin.rankings'=>'chart','admin.games.rankings'=>'chart','admin.corrections'=>'ticket','admin.back-in-stock'=>'disc','admin.feedback'=>'chat','admin.subscribers'=>'users','admin.smtp'=>'mail','admin.chatbot'=>'chat','admin.integration.sales'=>'bag'][$route]]) {{ $label }}</a>

@endif

@endforeach

</nav></aside>

@if(request()->routeIs('offers','offers.*','admin.discogs.*','admin.integrations.show'))<nav class="publications-subnav" aria-label="Publicaciones"><a href="{{ route('offers') }}">Listado de publicaciones</a><a href="{{ route('admin.discogs.index') }}">Revisión Discogs</a></nav>@endif

@endauth

