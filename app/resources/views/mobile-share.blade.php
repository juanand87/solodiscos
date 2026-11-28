<link rel="stylesheet" href="{{ asset('mobile-share.css') }}?v=1">
<script src="{{ asset('mobile-share.js') }}?v=1" defer></script>
<button class="mobile-share-launcher" type="button" data-mobile-share aria-label="Compartir SoloDiscos" aria-haspopup="dialog" aria-controls="mobile-share-dialog"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m9 10.5 6-4m-6 7 6 4"/></svg><span>Compartir</span></button>
<dialog class="mobile-share-dialog" id="mobile-share-dialog" aria-labelledby="mobile-share-title" data-share-url="{{ route('catalog') }}">
<button class="mobile-share-close" type="button" data-share-close aria-label="Cerrar opciones de compartir">×</button>
<h2 id="mobile-share-title">Comparte con tus amigos</h2><p>Ayúdalos a encontrar su próximo disco en SoloDiscos.</p>
<div class="mobile-share-options">
<a class="share-whatsapp" href="https://wa.me/?text={{ rawurlencode('Busca tu próximo disco y compara precios en SoloDiscos. '.route('catalog')) }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
<a class="share-facebook" href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode(route('catalog')) }}" target="_blank" rel="noopener noreferrer">Facebook</a>
<button class="share-instagram" type="button" data-share-instagram>Instagram</button><button type="button" data-share-copy>Copiar enlace</button>
</div><small>Instagram se abre desde el menú de compartir del teléfono. Si no aparece, puedes copiar el enlace.</small>
<p data-share-status role="status" aria-live="polite"></p>
<label data-share-fallback hidden>Enlace para copiar<input type="text" readonly value="{{ route('catalog') }}" aria-label="Enlace de SoloDiscos para copiar"></label>
</dialog>
