<nav class="game-navigation" aria-label="Juegos">
    <a href="{{ route('games.covers') }}" @if(request()->routeIs('games.covers')) aria-current="page" @endif>Portadas de discos</a>
    <a href="{{ route('games.trivia') }}" @if(request()->routeIs('games.trivia')) aria-current="page" @endif>Trivia musical</a>
</nav>
