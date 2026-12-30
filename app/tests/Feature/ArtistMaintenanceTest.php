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

    private function finishScan(\App\Services\ArtistUnification $service): void
    {
        $run = $service->current();
        for ($i=0;$i<20 && $service->current()->enabled;$i++) {
            $service->tick($run->id);
        }
        $this->assertSame('finished',$service->current()->phase);
    }

    public function test_article_candidates_are_compared_across_batches_in_both_orders(): void
    {
        $withArticle=$this->album('The Doors','Morrison Hotel');
        $withoutArticle=$this->album('Cuarteto de Nos','Raro');
        $rows=[];
        for ($i=0;$i<500;$i++) {
            $name=hash('sha256','artist-'.$i);
            $rows[]=['artist'=>$name,'title'=>'Prueba','match_key'=>$name];
        }
        foreach (array_chunk($rows,100) as $batch) \DB::table('albums')->insert($batch);
        $this->album('El Cuarteto de Nos','Bipolar');
        $this->album('Doors','L.A. Woman');
        $service=app(\App\Services\ArtistUnification::class);
        $service->control('start');
        $this->finishScan($service);
        $this->assertSame('finished',$service->current()->phase);
        $this->assertSame('El Cuarteto de Nos',$withoutArticle->fresh()->artist);
        $this->assertSame(2,Album::where('artist_rule_id',$withArticle->fresh()->artist_rule_id)->count());
        $this->assertSame(2,(int)$service->current()->changed);
    }

    public function test_only_an_exact_unambiguous_article_is_automatic_and_applies_to_later_imports(): void
    {
        $this->actingAs(User::factory()->create());
        $service=app(\App\Services\ArtistUnification::class);
        $pairs = [
            'CUARTETO DE NOS'=>'El Cuarteto de Nos',
            'Bunkers'=>'Los Bunkers',
            'Ley'=>'La Ley',
            'Ketchup'=>'Las Ketchup',
            'Beatles'=>'The Beatles',
        ];
        foreach ($pairs as $bare=>$full) {
            $this->album($bare,'Disco A');
            $this->album($full,'Disco B');
        }
        $this->album('El Cuarteto de Noz','Dudoso');
        $this->album('Ángeles','A');
        $this->album('Los Angeles','B');
        $this->album('Planetas','Uno');
        $this->album('Los Planetas','Dos');
        $this->album('The Planetas','Tres');
        $service->control('start');
        $this->finishScan($service);
        $this->assertSame(5,(int)$service->current()->changed);
        foreach ($pairs as $bare=>$full) {
            $this->assertSame(2,Album::where('artist',$full)->count());
            $this->assertSame($full,$this->album(mb_strtolower($bare),'Próximo disco')->artist);
        }
        $this->assertDatabaseHas('albums',['artist'=>'El Cuarteto de Noz']);
        $this->assertDatabaseHas('albums',['artist'=>'Ángeles']);
        $this->assertDatabaseHas('albums',['artist'=>'Planetas']);
        $this->get(route('admin.artists.unify',['status'=>'automatic','q'=>'Cuarteto']))
            ->assertOk()->assertSee('CUARTETO DE NOS')->assertSee('El Cuarteto de Nos');
        $this->get(route('admin.artists.unify',['q'=>'Planetas']))->assertOk()->assertSee('Los Planetas')->assertSee('The Planetas');
        $service->control('start');
        $this->finishScan($service);
        $this->assertSame(0,(int)$service->current()->changed);
    }

    public function test_existing_pending_article_pairs_are_resolved_and_distinct_decisions_survive(): void
    {
        $service=app(\App\Services\ArtistUnification::class);
        $this->album('Cuarteto de Nos','A');
        $this->album('El Cuarteto de Nos','B');
        $this->album('Clash','C');
        $this->album('The Clash','D');
        $service->control('start');
        // Simulate a previous scan that finished before the article phase was added.
        $this->finishScan($service);
        $rules=\DB::table('artist_name_rules')->orderBy('id')->pluck('id','name');
        \DB::table('artist_name_rules')->update(['target_id'=>null]);
        foreach ($rules as $name=>$id) {
            Album::where('original_artist',$name)->update(['artist'=>$name,'artist_rule_id'=>$id]);
        }
        \DB::table('artist_name_reviews')->where('left_id',$rules['Cuarteto de Nos'])->update(['status'=>'pending','chosen_id'=>null]);
        \DB::table('artist_name_reviews')->where('left_id',$rules['Clash'])->update(['status'=>'distinct','chosen_id'=>null]);
        $service->control('start');
        $this->finishScan($service);
        $this->assertSame(2,Album::where('artist','El Cuarteto de Nos')->count());
        $this->assertSame(1,Album::where('artist','Clash')->count());
        $this->assertDatabaseMissing('artist_name_reviews',['status'=>'pending']);
        $this->assertDatabaseHas('artist_name_reviews',['status'=>'distinct','left_id'=>$rules['Clash']]);
    }

    public function test_initial_letter_typos_are_only_suggested_and_automatic_changes_can_be_inspected(): void
    {
        $this->actingAs(User::factory()->create());
        $this->album('[Vinilo] Coldplay','Parachutes');
        $this->album('Coldplay','X&Y');
        $candidate=$this->album('Koldplay','En vivo');
        $service=app(\App\Services\ArtistUnification::class);
        $service->control('start');
        $this->finishScan($service);
        $this->assertSame('Koldplay',$candidate->fresh()->artist);
        $this->get(route('admin.artists.unify',['status'=>'automatic','q'=>'Coldplay']))
            ->assertOk()->assertSee('[Vinilo] Coldplay')->assertSee('Artista unificado');
        $this->get(route('admin.artists.unify'))->assertOk()->assertSee('Koldplay')->assertSee('Coldplay');
    }

    public function test_scanning_multiple_batches_keeps_album_links_and_recovers_from_a_saved_cursor(): void
    {
        $service=app(\App\Services\ArtistUnification::class);
        $first=$this->album('Los Prisioneros','Corazones');
        $rows=[];
        for ($i=1;$i<=500;$i++) {
            $rows[]=['artist'=>'[VINILO] Los Prisioneros','title'=>'Álbum '.$i,'match_key'=>hash('sha256','lot'.$i)];
        }
        foreach (array_chunk($rows,100) as $chunk) \DB::table('albums')->insert($chunk);
        $last=Album::latest('id')->first();
        $service->control('start');
        $this->assertSame(501,(int)$service->current()->total);
        $this->actingAs(User::factory()->create());
        $this->assertFalse(collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->contains(fn ($event)=>$event->description==='artists:unify'));
        $id = $service->current()->id;
        $this->get(route('admin.artists.unify'))->assertOk()->assertSee('Reanudar recorrido');
        $this->assertSame(0,(int)$service->current()->processed);
        $this->postJson(route('admin.artists.unify.control','batch'),['run_id'=>$id])
            ->assertOk()->assertJson(['processed'=>500]);
        $this->postJson(route('admin.artists.unify.control','pause'),['run_id'=>$id])->assertOk();
        $this->postJson(route('admin.artists.unify.control','batch'),['run_id'=>$id])
            ->assertOk()->assertJson(['processed'=>500]);
        $this->postJson(route('admin.artists.unify.control','start'),['run_id'=>$id])->assertOk();
        $this->finishScan($service);
        $this->assertSame(501,(int)$service->current()->processed);
        $this->assertSame(500,(int)$service->current()->changed);
        $this->assertSame('Los Prisioneros',$last->fresh()->artist);
        $this->assertSame($first->fresh()->artist_rule_id,$last->fresh()->artist_rule_id);
        $this->assertSame($first->slug,$first->fresh()->slug);
        $this->get(route('admin.artists.unify'))->assertOk()->assertSee('Volver a escanear');
        $service->control('start');
        $this->finishScan($service);
        $this->assertSame(0,(int)$service->current()->changed);
        $this->assertSame('[VINILO] Los Prisioneros',$last->fresh()->original_artist);
    }

    public function test_a_distinct_artist_stays_separate_when_another_variant_is_approved(): void
    {
        $user=User::factory()->create();
        $a=$this->album('Metallica','Uno');
        $b=$this->album('Metallika','Dos');
        $c=$this->album('Metallixa','Tres');
        $unifier=app(\App\Services\ArtistUnification::class);
        $unifier->control('start');
        $this->finishScan($unifier);
        $pairs=\DB::table('artist_name_reviews')->orderBy('id')->get();
        $this->assertCount(3,$pairs);
        $unifier->decide($pairs[2]->id,'distinct',$user->id);
        $unifier->decide($pairs[0]->id,'left',$user->id);
        $this->assertSame($a->artist,$b->fresh()->artist);
        $this->assertSame('Metallixa',$c->fresh()->artist);
        $this->assertDatabaseMissing('artist_name_reviews',['status'=>'pending']);
        $this->assertDatabaseHas('artist_name_reviews',['left_id'=>$a->fresh()->artist_rule_id,
            'right_id'=>$c->fresh()->artist_rule_id,'status'=>'distinct']);
    }

    public function test_artist_unification_is_resumable_and_applies_reviews_to_future_imports(): void
    {
        $this->get(route('admin.artists.unify'))->assertRedirect(route('login'));
        $this->post(route('admin.artists.unify.control','start'))->assertRedirect(route('login'));
        $this->postJson(route('admin.artists.unify.control','batch'),['run_id'=>1])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.artists.index'))->assertSee('Unificar artistas');
        $this->get(route('admin.artists.unify'))->assertOk()->assertSee('Iniciar unificación');
        foreach (['Los Prisioneros','Prisioneros','Prisioneros Los','PRISIONEROS, LOS'] as $index=>$artist) {
            $this->album($artist,'Disco '.$index);
        }
        $first=$this->album('Metallica','Master of Puppets');
        $other=$this->album('Metallika','Ride the Lightning');
        $this->album('Robert Smith','Solo');
        $this->album('Robert Smyth','Otro disco');
        $service=app(\App\Services\ArtistUnification::class);
        $this->postJson(route('admin.artists.unify.control','start'),['run_id'=>0])->assertOk();
        $id = $service->current()->id;
        $this->postJson(route('admin.artists.unify.control','batch'),['run_id'=>$id+1])->assertConflict();
        $this->assertSame(0,(int)$service->current()->processed);
        for ($i=0;$i<10 && $service->current()->enabled;$i++) {
            $this->postJson(route('admin.artists.unify.control','batch'),['run_id'=>$id])->assertOk();
        }
        $this->assertSame('finished',$service->current()->phase);
        $this->assertSame(4,Album::where('artist','Los Prisioneros')->count());
        $this->get(route('admin.artists.index',['q'=>'prisioneros']))->assertOk()
            ->assertViewHas('artists',fn($list)=>$list->total()===1 && (int)$list->first()->albums===4);
        $this->get(route('admin.artists.unify',['q'=>'Metal']))->assertOk()->assertSee('Metallica')
            ->assertSee('Metallika')->assertSee('Ride the Lightning')->assertSee('Son artistas distintos');
        $review=\DB::table('artist_name_reviews')->where('left_id',$first->fresh()->artist_rule_id)->sole();
        $this->post(route('admin.artists.unify.decide',$review->id),['choice'=>'left'])->assertRedirect();
        $this->assertSame('Metallica',$other->fresh()->artist);
        $this->assertSame('Metallika',$other->fresh()->original_artist);
        $this->assertSame('Metallica',$this->album('METALLIKA','Otro')->artist);
        $this->post(route('admin.artists.unify.decide',$review->id),['choice'=>'right'])->assertStatus(409);
        $pending=\DB::table('artist_name_reviews')->where('status','pending')->sole();
        $this->post(route('admin.artists.unify.decide',$pending->id),['choice'=>'distinct'])->assertRedirect();
        $service->control('start');
        $this->finishScan($service);
        $this->assertDatabaseCount('artist_name_reviews',2);
        $this->assertSame('Robert Smyth',$this->album('Robert Smyth','B')->artist);
        $this->get(route('admin.artists.unify',['status'=>'accepted']))->assertOk()->assertSee('Nombre elegido');
        $this->get(route('admin.artists.unify',['status'=>'distinct']))->assertOk()->assertSee('Robert Smyth');
        $this->get(route('admin.artists.index',['q'=>'Metallika']))->assertSee('Metallica');
    }

    public function test_artist_and_biography_lists_use_the_spanish_pager_and_preserve_filters(): void
    {
        for ($index = 1; $index <= 51; $index++) {
            $name = sprintf('Ejemplo %02d',$index);
            $this->album($name,'Disco');
            ArtistMaintenanceItem::create(['kind'=>'biographies','artist'=>$name,
                'artist_key'=>hash('sha256',$name),'aliases'=>[$name]]);
        }
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.artists.index',['q'=>'Ejemplo']))
            ->assertOk()->assertSee('Página 1 de 2')->assertSee('q=Ejemplo&amp;page=2',false)
            ->assertSee('Ejemplo 50')->assertDontSee('Ejemplo 51');
        $this->get(route('admin.artists.biographies',['status'=>'pending','page'=>2]))
            ->assertOk()->assertSee('Página 2 de 2')->assertSee('Anterior')
            ->assertSee('status=pending&amp;page=1',false)->assertSee('Ejemplo 41')->assertDontSee('Showing');
    }

    public function test_artist_export_includes_all_filtered_results_and_counts_discs(): void
    {
        $url = route('admin.artists.export');
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        $first = $this->album('Música Uno','Primero');
        $first->update(['original_artist'=>'Alias anterior']);
        $this->album('Música Uno','Segundo');
        $this->album('Alias Dos','Otro');
        $this->album('=Prueba','Otro');

        $this->get(route('admin.artists.index',['q'=>'Alias','per_page'=>50]))
            ->assertOk()->assertSee($url.'?q=Alias')->assertSee('Exportar CSV');
        $response = $this->get($url.'?q=Alias&per_page=50&page=2')->assertOk()->assertDownload();
        $this->assertSame("\xEF\xBB\xBFArtista;Discos\n\"Alias Dos\";1\n\"Música Uno\";2\n",$response->streamedContent());
        $this->assertStringContainsString("'=Prueba;1",$this->get($url)->streamedContent());
    }

    public function test_artist_page_sizes_preserve_search_and_all_ignores_the_previous_page(): void
    {
        $this->actingAs(User::factory()->create());
        $this->album('Otro artista','Disco');
        for ($i=1;$i<=101;$i++) {
            $this->album(sprintf('Grupo %03d',$i),'Disco');
        }
        $url = route('admin.artists.index');
        $this->get($url.'?q=Grupo&per_page=100')->assertOk()
            ->assertSee('q=Grupo&amp;per_page=100&amp;page=2',false)
            ->assertSee('Grupo 100')->assertDontSee('Grupo 101');
        $this->get($url.'?q=Grupo&per_page=100&page=2')->assertOk()
            ->assertSee('Grupo 101')->assertDontSee('Grupo 001');
        $this->get($url.'?per_page=250')->assertOk()
            ->assertViewHas('artists',fn($artists)=>$artists->perPage()===250);
        $this->get($url.'?q=Grupo&per_page=all&page=2')->assertOk()
            ->assertSee('Todas')->assertSee('Grupo 001')->assertSee('Grupo 101')
            ->assertDontSee('Otro artista')->assertDontSee('aria-label="Paginación"',false);
        $this->get($url.'?per_page=99999')->assertSessionHasErrors('per_page');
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

    public function test_linked_album_appears_in_both_profiles_and_the_filtered_csv_with_one_comparison(): void
    {
        $album = $this->album('Ana Belén / Víctor Manuel','En vivo');
        $this->album('Ana Belén','Solista');
        $second = $album->offers()->first()->replicate();
        $second->store_id = Store::create(['name'=>'Otra','url'=>'https://otra.example','platform'=>'shopify','active'=>true])->id;
        $second->price = 13000;
        $second->save();
        $listing = route('admin.artists.albums');
        $editor = route('admin.artists.credits',$album->id);
        $save = route('admin.artists.credits.save',$album->id);
        $discovery = app(\App\Services\CatalogDiscovery::class);
        $this->get($listing)->assertRedirect(route('login'));
        $this->putJson($save,['action'=>'reset'])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->get($listing.'?q=En+vivo')->assertOk()->assertSee($editor);
        $this->get($editor)->assertOk()->assertSee('Guardar vínculos');
        $this->from($editor)->put($save,[
            'action'=>'save','artists'=>['Ana Belén','Víctor Manuel','Ana Belén',''],
        ])->assertRedirect($editor)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('album_artist_links',2);
        $this->assertSame('Ana Belén / Víctor Manuel',$album->fresh()->artist);
        $this->assertSame(2,$album->offers()->count());
        $this->get($editor)->assertOk()->assertSee('Restaurar créditos originales');
        $this->get($listing.'?artist=Ana+Bel%C3%A9n')->assertOk()->assertSee('En vivo')->assertSee('Solista');
        $this->get($listing.'?q=Manuel')->assertOk()->assertSee('En vivo')->assertDontSee('Solista');
        $this->get(route('admin.artists.index'))->assertOk()->assertSee('Ver discos y vincular')
            ->assertDontSee('Ana Belén / Víctor Manuel')->assertViewHas('artists',fn($rows)=>
                $rows->pluck('albums','artist')->all()===['Ana Belén'=>2,'Víctor Manuel'=>1]);
        $csv=$this->get(route('admin.artists.export'))->streamedContent();
        $this->assertStringContainsString('"Ana Belén";2',$csv);
        $this->assertStringContainsString('"Víctor Manuel";1',$csv);
        $this->assertStringNotContainsString('Ana Belén / Víctor Manuel',$csv);

        $comparison = \App\Services\AlbumUrl::route([$album,'cd']);
        foreach (['Ana Belén'=>2,'Víctor Manuel'=>1] as $name=>$count) {
            $path=$discovery->artistPath($name);
            $this->get($path)->assertOk()->assertSee($comparison)
                ->assertViewHas('publications',fn($page)=>$page->total()===$count &&
                    $page->where('album_id',$album->id)->count()===1);
            $this->get($comparison)->assertOk()->assertSee($path)
                ->assertViewHas('album',fn($record)=>$record->id===$album->id && $record->offers->count()===2);
        }

        $this->from($editor)->put($save,['action'=>'save','artists'=>[' ']])->assertSessionHasErrors('artists');
        $this->assertDatabaseCount('album_artist_links',2);
        $this->from($editor)->put($save,['action'=>'save','artists'=>['Ana Belén']])->assertRedirect($editor);
        $this->assertDatabaseCount('album_artist_links',1);
        $this->get($discovery->artistPath('Víctor Manuel'))->assertNotFound();
        $this->from($editor)->put($save,['action'=>'reset'])->assertRedirect($editor);
        $this->assertDatabaseCount('album_artist_links',0);
        $this->get(route('admin.artists.index'))->assertSee('Ana Belén / Víctor Manuel');
    }

    public function test_confirmed_discogs_credits_are_reversible_and_punctuation_is_never_split(): void
    {
        $this->actingAs(User::factory()->create());
        $album=$this->album('Invitados','Edición conjunta');
        $work=\DB::table('catalog_albums')->insertGetId(['identity_key'=>'work:1','title'=>$album->title,'public_album_id'=>$album->id]);
        foreach (['AC/DC','Earth, Wind & Fire'] as $index=>$name) {
            $artist=\DB::table('catalog_artists')->insertGetId(['identity_key'=>'discogs:'.($index+1),'name'=>$name]);
            \DB::table('catalog_album_artists')->insert(['catalog_album_id'=>$work,'artist_id'=>$artist,'position'=>$index]);
        }
        $discovery=app(\App\Services\CatalogDiscovery::class);
        $this->get($discovery->artistPath('AC/DC'))->assertOk()->assertSee('Edición conjunta');
        $directory = route('admin.artists.index');
        $this->get($directory)->assertOk()->assertSee('AC/DC')->assertSee('Earth, Wind &amp; Fire',false)->assertDontSee('Invitados');
        $save=route('admin.artists.credits.save',$album->id);
        $this->put($save,['action'=>'save','artists'=>['AC/DC','Otro artista']])->assertSessionHasNoErrors();
        $this->get($directory)->assertSee('AC/DC')->assertSee('Otro artista')->assertDontSee('Earth, Wind');
        $this->get(route('catalog',['q'=>'Otro artista']))->assertOk()->assertSee('Edición conjunta')
            ->assertSee('AC/DC / Otro artista');
        $this->get($discovery->artistPath('Otro artista').'?q=AC')->assertOk()->assertSee('Edición conjunta');
        $this->get(route('admin.artists.export',['q'=>'Otro artista']))->assertDownload();
        $this->put($save,['action'=>'reset'])->assertSessionHasNoErrors();
        $this->get($directory)->assertSee('Earth, Wind')->assertDontSee('Otro artista');
        $this->assertDatabaseCount('catalog_album_artists',2);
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
