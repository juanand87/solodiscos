@php($inviteUrl = 'https://chat.whatsapp.com/GEf6WUtInc4K3uoB62zcBv?s=cl&p=a&iam=2')
<link rel="stylesheet" href="{{ asset('whatsapp-group.css') }}?v=2">
<script src="{{ asset('whatsapp-group.js') }}?v=1" defer></script>

<a class="whatsapp-group-launcher" href="{{ $inviteUrl }}" target="_blank" rel="noopener noreferrer"
    aria-label="Únete a nuestra comunidad en WhatsApp" data-whatsapp-group-launcher>
    <svg viewBox="0 0 16 16" width="24" height="24" fill="currentColor" aria-hidden="true">
        <path d="M13.601 2.326A7.854 7.854 0 0 0 7.99 0C3.62 0 .061 3.558.057 7.93c0 1.4.366 2.762 1.057 3.965L0 16l4.236-1.11a7.9 7.9 0 0 0 3.791.966h.004c4.37 0 7.93-3.558 7.933-7.933a7.9 7.9 0 0 0-2.363-5.597ZM8.031 14.52a6.58 6.58 0 0 1-3.351-.916l-.24-.143-2.515.659.672-2.45-.157-.252A6.56 6.56 0 0 1 1.394 7.93c0-3.636 2.96-6.594 6.6-6.594a6.54 6.54 0 0 1 4.662 1.934 6.56 6.56 0 0 1 1.972 4.657c0 3.636-2.96 6.593-6.597 6.593Zm3.616-4.932c-.198-.1-1.173-.578-1.354-.644-.182-.067-.314-.1-.446.1-.132.197-.512.643-.628.775-.115.133-.23.149-.429.05-.198-.1-.836-.309-1.593-.984-.588-.524-.985-1.171-1.1-1.369-.116-.198-.013-.305.086-.403.089-.088.198-.231.297-.347.099-.115.132-.198.198-.33.067-.132.034-.248-.016-.347-.05-.1-.446-1.074-.611-1.47-.161-.386-.324-.333-.446-.34-.116-.005-.248-.006-.38-.006s-.347.05-.529.248c-.182.198-.694.678-.694 1.653 0 .974.711 1.916.81 2.048.099.132 1.397 2.134 3.386 2.993.473.204.842.326 1.13.417.475.151.907.13 1.248.079.38-.057 1.173-.48 1.338-.942.165-.462.165-.859.115-.942-.049-.082-.181-.132-.38-.231Z"/>
    </svg>
    <span>Únete a nuestra <strong>comunidad</strong></span>
</a>

<dialog class="whatsapp-group-dialog" id="whatsapp-group" aria-labelledby="whatsapp-group-title" aria-describedby="whatsapp-group-intro">
    <form method="dialog" class="whatsapp-group-close-form">
        <button type="submit" class="whatsapp-group-close" aria-label="Cerrar invitación" autofocus>×</button>
    </form>
    <h2 id="whatsapp-group-title">Únete a nuestro grupo de WhatsApp</h2>
    <p id="whatsapp-group-intro">Compra y vende los vinilos y CDs que más te gustan. Comparte tus hallazgos, recomienda discos y conversa con otras personas que disfrutan la música tanto como tú.</p>
    <p class="whatsapp-group-tip">Si vendes un disco, agrega fotos, el formato, su estado, el precio y tu ciudad. Si buscas uno, cuéntanos qué edición te interesa.</p>
    <a class="whatsapp-group-join" href="{{ $inviteUrl }}" target="_blank" rel="noopener noreferrer">Unirme al grupo de WhatsApp</a>
</dialog>
