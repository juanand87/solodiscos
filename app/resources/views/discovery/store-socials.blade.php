@php($socialLinks=app(\App\Services\StoreSocialLinks::class)->links($publicStore))
@if($socialLinks)<nav class="shop-socials" aria-label="Redes sociales de {{ $publicStore->name }}">
@foreach($socialLinks as $network=>$social)<a href="{{ $social['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $social['label'] }} de {{ $publicStore->name }} (abre en otra pestaña)" title="{{ $social['label'] }}">
<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
@switch($network)
@case('instagram')<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".9" fill="currentColor" stroke="none"/>@break
@case('facebook')<path d="M14 21v-8h3l.5-4H14V7c0-1.2.4-2 2-2h2V1.5A25 25 0 0 0 15 1c-3 0-5 1.8-5 5v3H7v4h3v8"/>@break
@case('tiktok')<path d="M14 3v12.5a4.5 4.5 0 1 1-4-4.47V15a1.5 1.5 0 1 0 1 1.5V3h3c.5 3 2.3 4.7 5 5v3a9 9 0 0 1-5-2"/>@break
@case('youtube')<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3Z" fill="currentColor" stroke="none"/>@break
@endswitch
</svg></a>@endforeach
</nav>@endif
