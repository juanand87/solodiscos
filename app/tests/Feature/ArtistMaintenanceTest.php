<?php

namespace Tests\Feature;

use App\Jobs\ScanCovers;
use App\Models\{Album,ApiIntegration,ArtistMaintenanceItem,CoverScan,Offer,Store,User};
use App\Services\DiscogsClient;
use App\Services\DiscogsWait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Process,Queue};
use Tests\TestCase;

class ArtistMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_artist_and_biography_lists_use_the_spanish_pager_and_preserve_filters(): void
    {
        for ($index = 1; $index <= 41; $index++) {
            $name = sprintf('Ejemplo %02d',$index);
            $this->album($name,'Disco');
            ArtistMaintenanceItem::create(['kind'=>'biographies','artist'=>$name,
                'artist_key'=>hash('sha256',$name),'aliases'=>[$name]]);
        }
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.artists.index',['q'=>'Ejemplo']))
            ->assertOk()->assertSee('Página 1 de 2')->assertSee('q=Ejemplo&amp;page=2',false);
        $this->get(route('admin.artists.biographies',['status'=>'pending','page'=>2]))
            ->assertOk()->assertSee('Página 2 de 2')->assertSee('Anterior')
            ->assertSee('status=pending&amp;page=1',false)->assertSee('Ejemplo 41')->assertDontSee('Showing');
    }

    public function test_cover_cron_advances_one_artist_at_a_time_and_preserves_progress_when_paused(): void
    {
        Queue::fake();
        $this->album('Adele','25');
        $this->album('Adele','25 CAN');
        $this->album('Almendra','Almendra');
        $this->album('Almendra','Almendra II');
        $this->album('Varios','Una recopilación');

        $this->get(route('admin.artists.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.artists.index'))->assertOk()->assertSee('Listar artistas')->assertSee('Revisar portadas');
        $this->post(route('admin.artists.control',['covers','start']))->assertRedirect(route('covers.index'));

        $this->artisan('artists:process covers')->assertSuccessful();
        $scan = CoverScan::sole();
        $this->assertSame('Adele',$scan->artist);
        $this->assertSame(['Adele'],$scan->artist_names);
        Queue::assertPushed(ScanCovers::class,1);

        $this->artisan('artists:process covers')->assertSuccessful();
        $this->assertDatabaseCount('cover_scans',1);
        $this->getJson(route('admin.artists.progress','covers'))->assertJsonPath('total',2)->assertJsonPath('current','Adele');
        $this->post(route('admin.artists.control',['covers','pause']))->assertRedirect();
        $scan->update(['status'=>'success','suggestions'=>1]);

        $this->artisan('artists:process covers')->assertSuccessful();
        $this->assertDatabaseCount('cover_scans',1);
        $this->post(route('admin.artists.control',['covers','start']))->assertRedirect();
        $this->artisan('artists:process covers')->assertSuccessful();
        $this->assertSame('Almendra',CoverScan::latest('id')->first()->artist);
        CoverScan::latest('id')->first()->update(['status'=>'success']);
        $this->artisan('artists:process covers')->assertSuccessful();

        $this->get(route('covers.index'))->assertOk()->assertSee('2 de 2 artistas procesados');
        $this->getJson(route('admin.artists.progress','covers'))->assertJsonPath('enabled',false)->assertJsonPath('completed',2);
    }

    public function test_biography_cron_prepares_a_shared_profile_and_publishes_it_for_the_other_discs(): void
    {
        $first = $this->album('Almendra','Almendra');
        $first->update(['identity_source_url'=>'https://www.discogs.com/artist/1006852']);
        $second = $this->album('Almendra','El Valle Interior');
        config(['services.argos.python'=>'/example/python']);
        ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $discogs = \Mockery::mock(DiscogsClient::class);
        $discogs->shouldReceive('get')->once()->with('/artists/1006852',[],false,true)->ordered()
            ->andThrow(new DiscogsWait(40));
        $discogs->shouldReceive('get')->once()->with('/artists/1006852',[],false,true)
            ->ordered()->andReturn(['profile'=>'Argentine rock band.']);
        $this->app->instance(DiscogsClient::class,$discogs);
        Process::fake(['*'=>Process::result(output:'Banda argentina de rock.')]);

        $this->actingAs(User::factory()->create())
            ->post(route('admin.artists.control',['biographies','start']))->assertRedirect(route('admin.artists.biographies'));
        $this->artisan('artists:process biographies')->assertSuccessful();
        $this->assertDatabaseHas('artist_maintenance_items',['artist'=>'Almendra','status'=>'pending','attempts'=>0]);
        $this->artisan('artists:process biographies')->assertSuccessful();
        Process::assertNothingRan();
        $this->travel(41)->seconds();
        $this->artisan('artists:process biographies')->assertSuccessful();

        $this->assertDatabaseHas('artist_maintenance_items',['artist'=>'Almendra','status'=>'ready','resource'=>'artists/1006852']);
        $this->assertDatabaseCount('discogs_texts',1);
        $this->assertSame(1,ArtistMaintenanceItem::count());
        $this->get(route('admin.artists.biographies'))->assertOk()->assertSee('Preparada')->assertSee('1 de 1 artistas procesados');
        $this->postJson(route('albums.info.request',[$second->slug,'artista']))->assertOk()->assertSee('Banda argentina de rock.');
        Process::assertRanTimes(fn ($process) => $process->input === 'Argentine rock band.',1);
    }

    private function album(string $artist, string $title): Album
    {
        $store = Store::firstOrCreate(['url'=>'https://music.example'],['name'=>'Tienda','platform'=>'shopify']);
        $album = Album::create(['artist'=>$artist,'title'=>$title,'match_key'=>hash('sha256',$artist.'|'.$title)]);
        Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>(string)$album->id,
            'url'=>'https://music.example/'.$album->slug,'image'=>'https://music.example/'.$album->slug.'.jpg',
            'title'=>$title,'format'=>'cd','price'=>10000,'currency'=>'CLP','availability'=>'in_stock','checked_at'=>now()]);

        return $album;
    }
}
