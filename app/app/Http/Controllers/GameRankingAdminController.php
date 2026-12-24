<?php

namespace App\Http\Controllers;

use App\Services\MonthlyGameRanking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GameRankingAdminController extends Controller
{
    public function __invoke(Request $request, MonthlyGameRanking $rankings)
    {
        $filters = $request->validate(['game'=>'nullable|in:covers,trivia','month'=>'nullable|date_format:Y-m']);
        $game = $filters['game'] ?? 'covers';
        $current = MonthlyGameRanking::month();
        $month = isset($filters['month']) ? $filters['month'].'-01' : $current;
        $months = DB::table('game_monthly_scores')->where('game',$game)->distinct()->orderByDesc('month')->pluck('month')
            ->push($current)->push($month)->unique()->sortDesc()->values();
        $ranking = $rankings->standings($game,$month)->paginate(50)->withQueryString();

        return view('games.admin-rankings',compact('game','month','months','ranking'));
    }
}
