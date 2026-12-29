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

    public function test_cover_and_discogs_minutes_alternate_while_the_store_worker_stays_available(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
        $event = fn ($name) => $events->first(fn ($task) => str_contains((string)$task->command,$name));
        $covers = $event('artists:process');
        $this->assertStringContainsString('covers',$covers->command);
        $this->assertCount(1,$events->filter(fn ($task) => str_contains((string)$task->command,'artists:process')));
        $discogs = $event('discogs:work');
        ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $this->assertFalse($discogs->filtersPass($this->app));
        \App\Models\DiscogsRun::create(['mode'=>'artist','status'=>'running','started_at'=>now()]);
        $this->assertTrue($discogs->filtersPass($this->app));
        foreach ([0,1,2,3,58,59] as $minute) {
            $this->travelTo(now()->setTime(12,$minute));
            $this->assertTrue($event('queue:drain')->isDue($this->app));
            $this->assertSame($minute % 2 === 1,$covers->isDue($this->app));
            $this->assertSame($minute % 2 === 1,$event('covers:continue')->isDue($this->app));
            $this->assertSame($minute % 2 === 0,$discogs->isDue($this->app));
        }
    }

    public function test_paused_biography_sweep_preserves_progress_and_allows_album_visits(): void
    {
        $artist = $this->album('Almendra','Almendra');
        $artist->update(['identity_source_url'=>'https://www.discogs.com/artist/1006852']);
        config(['services.argos.python'=>'/example/python']);
        ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $maintenance = app(\App\Services\ArtistMaintenance::class);
        $maintenance->control('biographies','start');
        $this->artisan('artists:process biographies')->assertSuccessful();
        $this->assertDatabaseCount('artist_maintenance_items',0);
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.artists.biographies'))->assertOk()->assertSee('Recorrido automático en pausa')
            ->assertDontSee('Iniciar recorrido')->assertDontSee('Reanudar recorrido');
        $this->getJson(route('admin.artists.progress','biographies'))->assertJsonPath('enabled',false);
        $this->post(route('admin.artists.control',['biographies','start']))->assertSessionHas('status','Recorrido automático en pausa.');

        $discogs = \Mockery::mock(DiscogsClient::class);
        $discogs->shouldReceive('get')->once()->with('/artists/1006852',[],false,true)->andReturn(['profile'=>'Argentine rock band.']);
        $this->app->instance(DiscogsClient::class,$discogs);
        Process::fake(['*'=>Process::result(output:'Banda argentina de rock.')]);
        $this->postJson(route('albums.info.request',[$artist->slug,'artista']))->assertOk()->assertSee('Banda argentina de rock.');
    }

    public function test_biography_cron_prepares_a_shared_profile_and_publishes_it_for_the_other_discs(): void
    {
        config(['services.argos.scheduled_biographies'=>true]);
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

    public function test_cron_and_album_pages_share_one_translation_slot_across_artists(): void
    {
        config(['services.argos.scheduled_biographies'=>true]);
        config(['services.argos.python'=>'/example/python']);
        ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $first = $this->album('Almendra','Almendra');
        $first->update(['identity_source_url'=>'https://www.discogs.com/artist/1006852']);
        $second = $this->album('Metallica','Ride the Lightning');
        $second->update(['identity_source_url'=>'https://www.discogs.com/artist/18839']);
        $url = route('albums.info.request',[$second->slug,'artista']);

        $discogs = \Mockery::mock(DiscogsClient::class);
        $discogs->shouldReceive('get')->once()->with('/artists/1006852',[],false,true)
            ->andReturnUsing(function () use ($url) {
                $this->postJson($url)->assertStatus(409)->assertJsonPath('retry_after',2);
                Process::assertNothingRan();
                return ['profile'=>'Argentine rock band.'];
            });
        $discogs->shouldReceive('get')->once()->with('/artists/18839',[],false,true)
            ->andReturn(['profile'=>'American metal band.']);
        $this->app->instance(DiscogsClient::class,$discogs);
        Process::fake(['*'=>Process::result(output:'Biografía en español.')]);

        app(\App\Services\ArtistMaintenance::class)->control('biographies','start');
        $this->artisan('artists:process biographies')->assertSuccessful();
        $this->assertDatabaseHas('artist_maintenance_items',['artist'=>'Almendra','status'=>'ready']);
        $this->travel(6)->seconds();
        $response = $this->postJson($url)->assertOk();
        $this->assertStringContainsString('Biografía en español.',$response->json('html'));
        Process::assertRanTimes(function ($process) {
            foreach (['ARGOS_INTRA_THREADS','ARGOS_INTER_THREADS','OMP_NUM_THREADS','OPENBLAS_NUM_THREADS','MKL_NUM_THREADS'] as $key) {
                $this->assertSame('1',$process->environment[$key]);
            }
            return true;
        },2);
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
