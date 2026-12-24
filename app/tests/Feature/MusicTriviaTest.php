<?php

namespace Tests\Feature;

use App\Models\{CustomerAccount,Store};
use App\Services\GameScoring;
use Database\Seeders\MusicTriviaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MusicTriviaTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_limit_score_and_reloading_are_enforced_on_the_server(): void
    {
        for ($index = 1; $index <= 4; $index++) {
            DB::table('trivia_questions')->insert(['question'=>'Pregunta '.$index,'options'=>'["A","B","C"]','correct_index'=>1]);
        }
        $player = CustomerAccount::create(['name'=>'Jugadora','email'=>'trivia@example.com','password'=>'unused']);
        $this->get(route('games.trivia'))->assertOk()->assertSee('Ingresa para jugar');
        $this->postJson(route('games.trivia.question'))->assertUnauthorized();
        $this->actingAs($player,'customer');
        $score = 0;
        for ($slot = 1; $slot <= 3; $slot++) {
            $question = $this->postJson(route('games.trivia.question'))->assertOk()
                ->assertJsonPath('index',$slot)->assertJsonMissingPath('correctIndex');
            $id = $question->json('id');
            $this->postJson(route('games.trivia.question'))->assertJsonPath('id',$id);
            if ($slot === 2) DB::table('trivia_answers')->where('id',$id)->update(['deadline'=>microtime(true)-2]);
            $answer = $this->postJson(route('games.trivia.answer'),['id'=>$id,'choice'=>1])->assertOk();
            $earned = $answer->json('earned');
            $this->assertSame($slot !== 2,$earned >= 100);
            $score += $earned;
            $this->postJson(route('games.trivia.answer'),['id'=>$id,'choice'=>2])->assertJsonPath('score',$score);
        }
        $this->assertDatabaseHas('game_monthly_scores',['game'=>'trivia','customer_account_id'=>$player->id,'points'=>$score]);
        $this->postJson(route('games.trivia.question'))->assertJsonPath('finished',true)->assertJsonPath('score',$score);
        $this->assertDatabaseCount('trivia_answers',3);
        $this->travel(1)->day();
        $this->postJson(route('games.trivia.question'))->assertJsonPath('index',1);
        $this->assertSame(4,DB::table('trivia_answers')->distinct()->count('trivia_question_id'));
    }

    public function test_seed_builds_a_reusable_bank_of_a_thousand_questions_from_the_catalogue(): void
    {
        $store = Store::create(['name'=>'Music','url'=>'https://music.example','platform'=>'shopify']);
        foreach (array_chunk(range(1,510),50) as $batch) {
            DB::table('albums')->insert(array_map(fn ($i) => ['id'=>$i,'artist'=>'Artista '.$i,
                'title'=>'Disco '.$i,'match_key'=>hash('sha256','trivia-'.$i)],$batch));
            DB::table('offers')->insert(array_map(fn ($i) => ['store_id'=>$store->id,'album_id'=>$i,'external_id'=>(string)$i,
                'title'=>'Disco '.$i,'url'=>'https://music.example/'.$i,'price'=>10000,'currency'=>'CLP',
                'format'=>'cd','availability'=>'in_stock','checked_at'=>now()],$batch));
        }
        $this->seed(MusicTriviaSeeder::class);
        $this->seed(MusicTriviaSeeder::class);
        $this->assertDatabaseCount('trivia_questions',1000);
        $this->assertSame(1000,DB::table('trivia_questions')->distinct()->count('question'));
        $this->assertSame(150,GameScoring::points(10,10,5));
        $this->assertSame(100,GameScoring::points(10,10,10));
        $this->assertSame(0,GameScoring::points(10,10,11));
    }
}
