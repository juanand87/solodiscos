<?php

namespace Tests\Feature;

use App\Models\{CustomerAccount,User};
use App\Services\MonthlyGameRanking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyGameRankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_rankings_are_separate_paginated_and_archived_with_all_positions(): void
    {
        $this->travelTo(now('America/Santiago')->startOfMonth()->addDays(2));
        $previous = MonthlyGameRanking::month();
        $ranking = app(MonthlyGameRanking::class);

        for ($i = 1; $i <= 11; $i++) {
            $player = CustomerAccount::create(['name'=>'Jugador '.$i,'email'=>"rank-$i@example.com",'password'=>'unused']);
            $ranking->update($player,'covers',300-$i,'cover-'.$i);
        }
        $ranking->update($player,'covers',100,'cover-11');
        $ranking->update($player,'trivia',60);
        $ranking->update($player,'trivia',-90);
        $this->assertDatabaseHas('game_monthly_scores',['game'=>'trivia','customer_account_id'=>$player->id,'points'=>0]);
        $this->assertDatabaseHas('game_monthly_scores',['game'=>'covers','customer_account_id'=>$player->id,'points'=>289]);
        $this->get(route('games.covers'))->assertOk()->assertDontSee('Jugador 11');
        $this->get(route('games.covers',['ranking'=>2]))->assertOk()->assertSee('Jugador 11');
        $this->get(route('admin.games.rankings'))->assertRedirect(route('login'));

        $this->travel(1)->month();
        $ranking->closePastMonths();
        $this->assertDatabaseHas('game_monthly_scores',['game'=>'covers','month'=>$previous,'position'=>11,'points'=>289]);
        $this->get(route('games.covers'))->assertOk()->assertDontSee('Jugador 11');
        $ranking->update($player,'covers',130,'new-month');
        $this->assertDatabaseHas('game_monthly_scores',['game'=>'covers','month'=>MonthlyGameRanking::month(),'points'=>130]);
        $this->actingAs(User::factory()->create())->get(route('admin.games.rankings',['game'=>'covers','month'=>substr($previous,0,7)]))
            ->assertOk()->assertSee('Jugador 11')->assertSee('289');
    }
}
