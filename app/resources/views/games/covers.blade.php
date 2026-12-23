@extends('layout')
@section('title','Adivina la portada · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('cover-game.css') }}?v=1">
<script src="{{ asset('cover-game.js') }}?v=1" defer></script>
<section class="cover-game" data-cover-game>
    <header class="game-heading">
        <div>
            <span class="eyebrow">Juegos musicales</span>
            <h1>Adivina la portada</h1>
            <p>Reconoce el disco detrás de la imagen borrosa. Elige entre tres alternativas.</p>
        </div>
        <div class="game-best"><small>Tu récord</small><strong data-game-best>0</strong></div>
    </header>
    @if($records->count() >= 3)
        <div class="game-board">
            <div class="game-top">
                <span data-game-round>Pregunta 1</span>
                <progress data-game-progress aria-label="Preguntas completadas" max="10" value="0"></progress>
                <strong><span data-game-score>0</span> puntos</strong>
            </div>
            <div class="game-play" data-game-play>
                <div class="game-art" data-game-art>
                    <img data-game-image alt="Portada por descubrir" referrerpolicy="no-referrer">
                </div>
                <div class="game-controls">
                    <h2>¿Qué disco es?</h2>
                    <div class="game-options" data-game-options></div>
                    <p data-game-feedback role="status" aria-live="polite"></p>
                    <div class="game-actions">
                        <a data-game-album hidden>Ver disco y comparar precios ↗</a>
                        <button type="button" data-game-next hidden>Siguiente portada →</button>
                    </div>
                </div>
            </div>
            <div class="game-finish" data-game-finish hidden>
                <h2>¡Ronda completada!</h2>
                <p data-game-result></p>
                <button type="button" data-game-replay>Volver a jugar</button>
            </div>
        </div>
        <script type="application/json" data-game-records>@json($records, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)</script>
        <noscript><p>Activa JavaScript para jugar.</p></noscript>
    @else
        <div class="panel"><p>Estamos preparando más portadas para el juego.</p><a href="{{ route('catalog') }}">Explorar discos →</a></div>
    @endif
</section>
@endsection
