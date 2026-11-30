@php
$album=$publication->album;
$matching=$album->offers->where('format',$publication->format);
$own=$matching->where('store_id',$publicStore->id);
$price=$own->where('currency','CLP')->sortBy('price')->first()??$own->sortBy('price')->first();
$sellerCount=$matching->unique('store_id')->count();
$drop=$price?->getRelation('initialDiscount');
$parameters=[$album,$publication->format,'return_to'=>request()->getRequestUri()];
if(request()->filled('condition'))$parameters['condition']=request('condition');
@endphp
<a class="shop-product" data-catalog-product data-album-id="{{ $album->id }}" data-format="{{ $publication->format }}" href="{{ \App\Services\AlbumUrl::route($parameters) }}">
<div class="shop-product-cover"><span class="shop-product-format">{{ $publication->format==='cd'?'CD':'VINILO' }}</span>
@if($image=$own->firstWhere('image','!=',null)?->image)<img data-cover-image src="{{ $image }}" alt="Portada de {{ $album->artist }} — {{ $album->title }}" loading="lazy" referrerpolicy="no-referrer">@else<div class="shop-cover-placeholder"><span class="disc" aria-hidden="true"></span></div>@endif
@if($drop)<span class="shop-product-discount">−{{ number_format($drop['percent'],1,',','.') }}%</span>@endif</div>
<div class="shop-product-info"><span class="shop-product-artist">{{ $album->artist }}</span><h3>{{ $album->title }}</h3>
@if($price)<strong class="shop-product-price" title="Precio en {{ $publicStore->name }}">{{ $price->currency==='CLP'?'$':$price->currency.' ' }}{{ number_format($price->price,$price->currency==='CLP'?0:2,',','.') }}</strong>@endif
<span @class(['shop-product-compare','shop-product-single'=>$sellerCount===1])>
@if($sellerCount>1)<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 3v17M7 21h10M3 6h18M6 6l-4 9h8L6 6Zm12 0-4 9h8l-4-9Z"/></svg>Comparar ({{ $sellerCount }} tiendas)
@else<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m7 12 3 3 7-7"/></svg>Precio único<span class="sr-only"> en las tiendas monitoreadas</span>@endif
</span></div></a>
