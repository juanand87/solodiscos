<section class="store-strip" data-logo-carousel aria-label="Tiendas del catálogo">
<div class="store-strip-heading"><span class="store-strip-caption"><strong>Tiendas destacadas</strong></span><div class="logo-carousel-controls"><button type="button" data-logo-prev aria-label="Ver tiendas anteriores">‹</button><button type="button" data-logo-next aria-label="Ver siguientes tiendas">›</button><button type="button" class="logo-carousel-pause" data-logo-pause aria-label="Pausar avance de tiendas">Pausar</button></div></div>
<div class="store-strip-logos" data-logo-track tabindex="0" role="region" aria-label="Logos de las tiendas. Usa las flechas para navegar.">@foreach($partnerStores as $store)
@if($store->featured_link)<a class="store-strip-item" data-logo-item title="{{ $store->name }}" href="{{ url(app(\App\Services\CatalogDiscovery::class)->storePath($store)) }}">@else<span class="store-strip-item" data-logo-item>@endif
@if($store->logo_url)<img data-store-logo src="{{ $store->logo_url }}" alt="{{ $store->name }}" loading="lazy" referrerpolicy="no-referrer">@else<span>{{ $store->name }}</span>@endif @if($store->featured_link)</a>@else</span>@endif @endforeach</div>
</section>
