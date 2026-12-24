@extends('layout')
@section('title','Ranking de juegos · Administración')
@section('content')
<div class="heading"><h1>Ranking de juegos</h1></div>
<section class="panel">
    <form method="get" class="search" action="{{ route('admin.games.rankings') }}">
        <label>Juego<select name="game">
            @foreach(\App\Services\MonthlyGameRanking::GAMES as $key=>$label)
                <option value="{{ $key }}" @selected($game === $key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>Mes<select name="month">
            @foreach($months as $period)
                <option value="{{ substr($period,0,7) }}" @selected($month === $period)>{{ \Illuminate\Support\Carbon::parse($period)->locale('es')->translatedFormat('F Y') }}</option>
            @endforeach
        </select></label>
        <button class="button">Ver ranking</button>
    </form>
    @include('games.ranking-table')
</section>
@endsection
