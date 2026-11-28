@if($featuredPublications->isNotEmpty())
<section class="featured-section" data-logo-carousel data-carousel-label="discos destacados" aria-labelledby="featured-title"><div class="featured-heading"><h2 id="featured-title">Destacados <span>para comparar</span></h2><a class="featured-all" href="{{ route('catalog',['sort'=>'stores']) }}#catalogo">Ver todo <span aria-hidden="true">→</span></a></div>
<div class="featured-track" data-logo-track role="region" tabindex="0" aria-label="Discos destacados. Desliza o usa las flechas para ver más.">@foreach($featuredPublications as $publication)@include('storefront.album-card',['featured'=>true])@endforeach</div>
<div class="featured-controls logo-carousel-controls"><button type="button" data-logo-prev aria-label="Ver discos destacados anteriores">‹</button><button type="button" class="logo-carousel-pause" data-logo-pause aria-label="Pausar avance de discos destacados">Pausar</button><button type="button" data-logo-next aria-label="Ver siguientes discos destacados">›</button></div>
</section>
@endif
