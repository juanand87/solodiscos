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

        $response = $this->get('/juegos')->assertOk()->assertSee('Adivina la portada')
            ->assertSee('data-game-records',false)->assertSee('Juegos');
        $records = $response->viewData('records');
        $this->assertCount(3,$records);
        $this->assertSame(3,$records->pluck('url')->unique()->count());
        $this->assertFalse($records->contains('title','Album 4'));
    }

    public function test_game_has_an_empty_state_when_the_catalogue_has_no_covers(): void
    {
        $this->get('/juegos')->assertOk()->assertSee('Estamos preparando más portadas')
            ->assertDontSee('data-game-records',false);
    }
}
