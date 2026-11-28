<link rel="stylesheet" href="{{ asset('feedback.css') }}?v=2">
<script src="{{ asset('feedback.js') }}?v=3" defer></script>
<dialog class="feedback-dialog" id="feedback-dialog" aria-labelledby="feedback-title" data-visit-prefix="{{ url('/ir') }}/" data-invitation="{{ route('feedback.invitation') }}" data-dismiss="{{ route('feedback.dismiss') }}">
<button type="button" class="feedback-close" data-feedback-dismiss aria-label="No opinar y ver producto">×</button>
<span class="eyebrow">TE ESCUCHAMOS</span><h2 id="feedback-title">¿Qué te pareció esta nueva forma de buscar discos?</h2><p>Tu experiencia nos ayuda a mejorar SoloDiscos.</p>
<form action="{{ route('feedback.submit') }}" method="post" id="feedback-form">
<fieldset class="feedback-stars"><legend>Tu valoración, de 1 a 5 estrellas</legend>@for($star=1;$star<=5;$star++)<label><input type="radio" name="rating" value="{{ $star }}" required aria-label="{{ $star }} {{ $star===1?'estrella':'estrellas' }}"><span aria-hidden="true">★</span></label>@endfor</fieldset>
<label for="feedback-comment">Tu comentario<textarea id="feedback-comment" name="comment" rows="3" minlength="5" maxlength="2000" required placeholder="Cuéntanos qué te gustó o qué mejorarías"></textarea></label>
<label class="feedback-consent feedback-subscribe"><input type="checkbox" name="subscribe" value="1" id="feedback-subscribe"><span>Avísame cuando haya nuevos discos, descuentos y ofertas.</span></label>
<div id="feedback-email-field" hidden><label for="feedback-email">Correo electrónico<input id="feedback-email" name="email" type="email" autocomplete="email" maxlength="254" disabled></label><small>Al suscribirte aceptas recibir novedades de SoloDiscos por correo. Puedes darte de baja en cualquier momento. Tu correo no se publica.</small></div>
<small>Evita incluir datos personales en el comentario.</small>
<div class="feedback-honeypot" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off" aria-label="Dejar vacío"></div>
<label class="feedback-consent"><input type="checkbox" name="publish" value="1" required><span>Acepto la publicación anónima de mi valoración y comentario tras revisión. <a href="{{ route('policies.show','privacidad') }}" target="_blank" rel="noopener">Privacidad</a>.</span></label>
<p id="feedback-message" role="status" aria-live="polite"></p><div class="feedback-actions"><button class="button" type="submit">Enviar y ver producto</button><button class="button secondary" type="submit" data-subscribe-only formnovalidate hidden>Suscribirme y ver producto</button><button type="button" class="button secondary" data-feedback-dismiss>No opinar y ver producto</button></div>
</form>
<section class="feedback-share" data-feedback-share data-share-url="{{ route('catalog') }}" hidden>
<p data-share-thanks role="status"></p>
<p>Ayúdalos a encontrar su próximo disco y comparar precios entre tiendas.</p>
<div class="feedback-share-options">
<a class="feedback-social feedback-whatsapp" href="https://wa.me/?text={{ rawurlencode('Busca tu próximo disco y compara precios en SoloDiscos. '.route('catalog')) }}" target="_blank" rel="noopener noreferrer"><span aria-hidden="true">↗</span>WhatsApp</a>
<a class="feedback-social feedback-facebook" href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode(route('catalog')) }}" target="_blank" rel="noopener noreferrer"><span aria-hidden="true">f</span>Facebook</a>
<button class="feedback-social feedback-instagram" type="button" data-share-instagram><span aria-hidden="true">◎</span>Instagram</button>
<button class="feedback-social" type="button" data-share-copy><span aria-hidden="true">⧉</span>Copiar enlace</button>
</div>
<p class="feedback-share-help">Para Instagram, elige la aplicación en el menú del teléfono. Si no aparece, copia el enlace para compartirlo allí.</p>
<p data-share-status role="status" aria-live="polite"></p>
<label class="feedback-copy-fallback" hidden>Enlace para copiar<input type="text" readonly value="{{ route('catalog') }}" aria-label="Enlace de SoloDiscos para copiar"></label>
<button class="button secondary" type="button" data-share-finish>Seguir buscando discos</button>
</section></dialog>
