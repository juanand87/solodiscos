@extends('layout')
@section('title','Adivina la portada · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('cover-game.css') }}?v=5">
<script src="{{ asset('game-request.js') }}?v=1" defer></script>
<script src="{{ asset('cover-game.js') }}?v=8" defer></script>
@php($coverSeconds = \App\Services\GameScoring::COVER_SECONDS)
<section class="cover-game" data-cover-game data-csrf="{{ csrf_token() }}"
    data-start="{{ route('games.start') }}" data-question="{{ route('games.question') }}"
    data-begin="{{ route('games.begin') }}" data-answer="{{ route('games.answer') }}"
    data-finished="{{ $finished ?? '' }}" data-finished-total="{{ $finishedTotal }}" data-finished-correct="{{ $finishedCorrect }}"
    data-browse-ranking="{{ request()->filled('ranking') ? '1' : '0' }}">
    @include('games.navigation')
    <header class="game-heading">
        <div>
            <span class="eyebrow">Juegos musicales</span>
            <h1>Adivina la portada</h1>
            <p>Tienes {{ $coverSeconds }} segundos por portada. Cada acierto suma de 100 a 200 puntos. Cada error resta 50, con un mínimo de 0.</p>
        </div>
        <div class="game-best"><small>Tu puntaje</small><strong data-game-score>0</strong></div>
    </header>
        <div class="game-board">
            <div class="game-top">
                <a class="game-exit" href="{{ route('games.covers',['ranking'=>1]) }}#game-ranking" aria-label="Salir de la partida y ver el ranking">Salir</a>
                <span data-game-round>Pregunta 1</span>
                <progress data-game-progress aria-label="Preguntas completadas" max="10" value="0"></progress>
                <strong><span data-game-score>0</span> puntos</strong>
                <strong class="game-clock" data-game-clock data-seconds="{{ $coverSeconds }}" role="timer" aria-label="Tiempo restante">{{ $coverSeconds }} s</strong>
            </div>
            <div class="game-play" data-game-play>
                <div class="game-art" data-game-art>
                    <img data-game-image alt="Portada por descubrir" referrerpolicy="no-referrer" draggable="false" hidden>
                </div>
                <div class="game-controls">
                    <h2>¿Qué disco es?</h2>
                    <div class="game-options" data-game-options></div>
                    <p data-game-feedback role="status" aria-live="polite"></p>
                    <div class="game-actions">
                        <a data-game-album hidden>Ver disco<span class="game-link-detail"> y comparar precios</span> ↗</a>
                        <button type="button" data-game-next hidden>Siguiente portada →</button>
                    </div>
                </div>
            </div>
            <div class="game-finish" data-game-finish hidden>
                <h2>¡Ronda completada!</h2>
                <p data-game-result></p>
                @if($player)
                    <p>Tus puntos se guardan automáticamente en el ranking mensual.</p>
                @else
                    <p>Inicia sesión o crea una cuenta para sumar esta partida al ranking mensual.</p>
                    <div class="game-account-forms">
                        <form method="post" action="{{ route('games.account') }}">
                            @csrf<input type="hidden" name="mode" value="login">
                            <h3>Iniciar sesión</h3>
                            <label>Correo<input type="email" name="email" required autocomplete="email"></label>
                            <label>Contraseña<input type="password" name="password" required autocomplete="current-password"></label>
                            <button>Entrar</button>
                            <p><a href="{{ route('customer.password.request') }}">¿Olvidaste tu contraseña?</a></p>
                        </form>
                        <form method="post" action="{{ route('games.account') }}">
                            @csrf<input type="hidden" name="mode" value="register">
                            <h3>Crear cuenta</h3>
                            <label>Nombre público<input name="name" maxlength="60" required autocomplete="nickname"></label>
                            <label>Correo<input type="email" name="email" required autocomplete="email"></label>
                            <label>Contraseña<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
                            <label>Repetir contraseña<input name="password_confirmation" type="password" minlength="8" required autocomplete="new-password"></label>
                            <button>Registrarme</button>
                        </form>
                    </div>
                @endif
                <button type="button" data-game-replay>Volver a jugar</button>
            </div>
        </div>
        <noscript><p>Activa JavaScript para jugar.</p></noscript>
    <section class="panel game-ranking" id="game-ranking">
        <h2>Ranking mensual de portadas</h2>
        @if($player)<form action="{{ route('games.logout') }}" method="post">@csrf <span>{{ $player->name }}</span> <button class="link">Cerrar sesión</button></form>@endif
        @include('games.ranking-table')
    </section>
</section>
@endsection
