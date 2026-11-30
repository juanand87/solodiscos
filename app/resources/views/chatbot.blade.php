@if(app(\App\Services\AiDiscSearch::class)->ready())
<link rel="stylesheet" href="{{ asset('chatbot.css') }}?v=1"><script src="{{ asset('chatbot.js') }}?v=1" defer></script>
<button type="button" class="disc-chat-launch" aria-haspopup="dialog" aria-controls="disc-chat" aria-expanded="false">Buscar con IA <span aria-hidden="true">✦</span></button>
<dialog id="disc-chat" class="disc-chat" aria-labelledby="disc-chat-title" data-endpoint="{{ route('chat.ask') }}" data-csrf="{{ csrf_token() }}">
<header class="disc-chat-header"><div><strong id="disc-chat-title">Encuentra tu próximo disco</strong><small>Asistente de SoloDiscos · IA</small></div><button type="button" data-chat-close aria-label="Cerrar asistente">×</button></header>
<div class="disc-chat-content"><p>¿Qué artista o álbum buscas? Puedes indicar CD o vinilo, condición y presupuesto.</p><p class="disc-chat-privacy">Tu consulta se envía a OpenAI para interpretarla. No incluyas datos personales. <a href="{{ route('policies.show','privacidad') }}">Privacidad</a></p>
<div class="disc-chat-examples"><button type="button" data-chat-example="Busco vinilos de Soda Stereo por menos de 30000 pesos">Soda Stereo hasta $30.000</button><button type="button" data-chat-example="Busco CDs de Queen">Queen en CD</button></div>
<div data-chat-results aria-live="polite" aria-busy="false"></div></div>
<form class="disc-chat-form"><label class="sr-only" for="disc-chat-message">Tu búsqueda</label><input id="disc-chat-message" name="message" maxlength="600" required autocomplete="off" placeholder="Ej.: el vinilo más barato de Queen"><button type="submit">Buscar</button><button type="button" data-chat-reset>Nueva búsqueda</button></form>
<p class="disc-chat-note">Precios registrados en CLP + envío. Compras en cada tienda. Puede haber ediciones distintas.</p>
</dialog>
@endif
