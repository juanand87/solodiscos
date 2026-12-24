@extends('layout')
@section('title','Trivia musical · SoloDiscos')
@section('content')
<link rel="stylesheet" href="{{ asset('cover-game.css') }}?v=3">
<script src="{{ asset('trivia-game.js') }}?v=1" defer></script>
<section class="cover-game">
    @include('games.navigation')
    <header class="game-heading"><div>
        <h1>Trivia musical</h1>
        <p>Tres preguntas al día, diez segundos por pregunta. Cada acierto vale 100 puntos, más hasta 100 por rapidez.</p>
    </div></header>
    @if($player)
        <section class="game-board trivia-board" data-trivia data-csrf="{{ csrf_token() }}"
            data-question="{{ route('games.trivia.question') }}" data-answer="{{ route('games.trivia.answer') }}">
            <div class="game-top">
                <span data-trivia-index></span>
                <strong><span data-trivia-score>0</span> puntos hoy</strong>
                <strong class="game-clock" data-trivia-clock hidden>10 s</strong>
            </div>
            <h2 data-trivia-prompt>¿Cuánto sabes de música?</h2>
            <div class="game-options" data-trivia-options></div>
            <p data-trivia-feedback role="status"></p>
            <div class="game-actions"><button type="button" data-trivia-next>Jugar</button></div>
            <noscript><p>Activa JavaScript para jugar.</p></noscript>
        </section>
    @else
        <section class="panel">
            <h2>Ingresa para jugar</h2>
            <p>Tu cuenta de SoloDiscos guarda tus puntos y tus tres preguntas de cada día.</p>
            <div class="game-account-forms">
                @foreach(['login'=>'Iniciar sesión','register'=>'Crear cuenta'] as $mode=>$label)
                    <form method="post" action="{{ route('games.account') }}">
                        @csrf
                        <input type="hidden" name="mode" value="{{ $mode }}">
                        <input type="hidden" name="return_to" value="trivia">
                        <h3>{{ $label }}</h3>
                        @if($mode === 'register')<label>Nombre público<input name="name" required maxlength="60" autocomplete="nickname"></label>@endif
                        <label>Correo<input type="email" name="email" required autocomplete="email"></label>
                        <label>Contraseña<input type="password" name="password" required autocomplete="{{ $mode === 'register' ? 'new-password' : 'current-password' }}"></label>
                        @if($mode === 'register')<label>Repetir contraseña<input type="password" name="password_confirmation" required autocomplete="new-password"></label>@endif
                        <button class="button">{{ $label }}</button>
                        @if($mode === 'login')<p><a href="{{ route('customer.password.request') }}">¿Olvidaste tu contraseña?</a></p>@endif
                    </form>
                @endforeach
            </div>
        </section>
    @endif
    <section class="panel game-ranking">
        <h2>Ranking de trivia</h2>
        <table><thead><tr><th>Posición</th><th>Jugador</th><th>Puntos acumulados</th></tr></thead><tbody>
        @forelse($ranking as $row)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $row->name }}</td><td>{{ $row->points }}</td></tr>
        @empty
            <tr><td colspan="3">Todavía no hay puntajes.</td></tr>
        @endforelse
        </tbody></table>
    </section>
</section>
@endsection
