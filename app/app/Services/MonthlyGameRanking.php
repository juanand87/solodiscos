<?php

namespace App\Services;

use App\Models\CustomerAccount;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MonthlyGameRanking
{
    public const GAMES = ['covers'=>'Portadas de discos','trivia'=>'Trivia musical'];

    public static function month(): string
    {
        return now('America/Santiago')->startOfMonth()->toDateString();
    }

    public function update(CustomerAccount $player, string $game, int $delta, ?string $event = null): int
    {
        return DB::transaction(function () use ($player,$game,$delta,$event) {
            CustomerAccount::whereKey($player->id)->lockForUpdate()->firstOrFail();
            $month = self::month();
            $scores = DB::table('game_monthly_scores')->where(['game'=>$game,'month'=>$month,'customer_account_id'=>$player->id]);
            $points = (int)$scores->value('points');
            if ($event !== null && !DB::table('cover_ranking_events')->insertOrIgnore([
                'event'=>$event,'customer_account_id'=>$player->id,'month'=>$month,
            ])) return $points;

            $points = max(0,$points+$delta);
            $scores->updateOrInsert(['game'=>$game,'month'=>$month,'customer_account_id'=>$player->id],['points'=>$points]);
            return $points;
        });
    }

    public function standings(string $game, string $month): Builder
    {
        return DB::table('game_monthly_scores as scores')->join('customer_accounts as players','players.id','=','scores.customer_account_id')
            ->where('scores.game',$game)->where('scores.month',$month)
            ->orderByDesc('scores.points')->orderBy('scores.customer_account_id')
            ->select(['players.name','scores.points','scores.position']);
    }

    public function closePastMonths(): void
    {
        $current = self::month();
        $periods = DB::table('game_monthly_scores')->where('month','<',$current)->whereNull('position')
            ->distinct()->get(['game','month']);
        foreach ($periods as $period) {
            DB::transaction(function () use ($period) {
                $rows = DB::table('game_monthly_scores')->where('game',$period->game)->where('month',$period->month);
                $positions = (clone $rows)->orderByDesc('points')->orderBy('customer_account_id')->lockForUpdate()->pluck('id');
                foreach ($positions as $index=>$id) {
                    (clone $rows)->where('id',$id)->update(['position'=>$index+1]);
                }
            });
        }
    }
}
