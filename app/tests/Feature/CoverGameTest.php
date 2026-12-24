<?php

namespace Tests\Feature;

use App\Models\{Album,Offer,Store};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoverGameTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_uses_distinct_available_albums_and_links_to_the_catalogue(): void
    {
        $store = Store::create(['name'=>'Music','url'=>'https://music.example','platform'=>'shopify']);
        for ($i = 1; $i <= 4; $i++) {
            $album = Album::create(['artist'=>'Artist '.$i,'title'=>'Album '.$i,'match_key'=>hash('sha256','game-'.$i)]);
            Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>(string)$i,
                'title'=>$album->title,'format'=>'cd','price'=>10000,'currency'=>'CLP',
                'availability'=>$i === 4 ? 'out_of_stock' : 'in_stock','checked_at'=>now(),
                'url'=>'https://music.example/'.$i,'image'=>'https://music.example/'.$i.'.jpg']);
        }

        $this->get('/juegos')->assertOk()->assertSee('Adivina la portada')
            ->assertSee('Juegos')->assertDontSee('https://music.example/1.jpg');
        $this->postJson(route('games.start'))->assertOk()->assertJsonPath('total',3);
        $rounds = collect(session('cover_game.rounds'));
        $this->assertCount(3,$rounds);
        $this->assertSame(3,$rounds->pluck('record.url')->unique()->count());
        $this->assertFalse($rounds->contains('record.title','Album 4'));
    }

    public function test_game_has_an_empty_state_when_the_catalogue_has_no_covers(): void
    {
        $this->get('/juegos')->assertOk()->assertSee('Adivina la portada');
        $this->postJson(route('games.start'))->assertUnprocessable();
    }

    public function test_server_validates_deadline_and_only_accepts_one_answer(): void
    {
        $round = ['record'=>['title'=>'Album','artist'=>'Artist','image'=>'https://music.example/cover.jpg','url'=>'/album/album/cd'],
            'choices'=>[],'correct'=>1];
        $game = ['rounds'=>[$round],'index'=>0,'score'=>0,'answered'=>false,'finished'=>false,'token'=>'test','deadline'=>microtime(true)+5];
        $this->withSession(['cover_game'=>$game])->postJson(route('games.answer'),['token'=>'test','choice'=>1])
            ->assertOk()->assertJsonPath('correct',true)->assertJsonPath('score',fn ($score) => $score > 100 && $score <= 200);
        $this->postJson(route('games.answer'),['token'=>'test','choice'=>1])->assertConflict();
        $game['deadline'] = microtime(true)-1;
        $this->withSession(['cover_game'=>$game])->postJson(route('games.answer'),['token'=>'test','choice'=>1])
            ->assertOk()->assertJsonPath('score',0);
    }

    public function test_question_sends_only_a_masked_image_and_no_correct_answer(): void
    {
        $original = imagecreatetruecolor(60,60);
        ob_start();
        imagepng($original);
        $bytes = ob_get_clean();
        imagedestroy($original);
        $client = \Mockery::mock(\App\Services\StoreClient::class);
        $client->shouldReceive('imageBytes')->once()->with('https://music.example/cover.jpg')->andReturn($bytes);
        $this->app->instance(\App\Services\StoreClient::class,$client);
        $record = ['title'=>'Album','artist'=>'Artist','image'=>'https://music.example/cover.jpg','url'=>'/album/album/cd'];
        $round = ['record'=>$record,'choices'=>[$record,$record,$record],'correct'=>0];
        $this->withSession(['cover_game'=>['rounds'=>[$round],'index'=>0,'score'=>0,'answered'=>false,'finished'=>false]])
            ->postJson(route('games.question'))->assertOk()->assertJsonMissingPath('correct')
            ->assertJsonMissingPath('record')->assertDontSee('https://music.example/cover.jpg');
    }

    public function test_registering_saves_guest_points_and_authenticated_answers_save_automatically(): void
    {
        $month = \App\Services\MonthlyGameRanking::month();
        $this->withSession(['cover_game'=>['guest_events'=>['guest-event'=>['delta'=>160,'month'=>$month]]]]);
        $this->post(route('games.account'),['mode'=>'register','name'=>'Melómano','email'=>'player@example.com',
            'password'=>'Secret123!','password_confirmation'=>'Secret123!'])->assertRedirect(route('games.covers'));
        $this->assertAuthenticated('customer');
        $this->assertGuest('web');
        $this->assertDatabaseHas('game_monthly_scores',['game'=>'covers','month'=>$month,'points'=>160]);
        $round = ['record'=>['title'=>'Album','artist'=>'Artist','image'=>'https://music.example/cover.jpg','url'=>'/album/album/cd'],
            'choices'=>[],'correct'=>1];
        $game = ['rounds'=>[$round],'index'=>0,'score'=>0,'points'=>25,'answered'=>false,'finished'=>false,'token'=>'wrong','deadline'=>microtime(true)+5];
        $this->withSession(['cover_game'=>$game])->postJson(route('games.answer'),['token'=>'wrong','choice'=>2])
            ->assertOk()->assertJsonPath('earned',-50)->assertJsonPath('score',0);
        $this->assertDatabaseHas('game_monthly_scores',['game'=>'covers','month'=>$month,'points'=>110]);
        $this->get('/juegos')->assertOk()->assertSee('Melómano')->assertDontSee('player@example.com');
    }
}
