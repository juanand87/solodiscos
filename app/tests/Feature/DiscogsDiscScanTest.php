<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Cache};
use App\Models\{ApiIntegration,Album,Offer,Store,User,DiscogsRun};
use App\Services\{DiscogsClient,DiscogsMatcher,DiscogsEnrichment,CatalogIdentity,DiscogsWait};

class DiscogsDiscScanTest extends TestCase {
    use RefreshDatabase;
    private string $token='discogs-private-token-example';
    protected function setUp():void {parent::setUp();Http::preventStrayRequests();}

    public function test_catalogue_normalizes_one_record_and_preserves_price_and_canonical_credit():void {
        $this->settings();
        $offer=$this->offer();
        $this->fake();
        $this->actingAs(User::factory()->create())->get(route('admin.integrations'))->assertOk()->assertSee('Ordenar disco por disco');
        $this->post(route('admin.integrations.start'),['mode'=>'catalogue','disc_scan'=>1,'artist_filter'=>'Floyd'])
            ->assertSessionHasNoErrors();
        $run=DiscogsRun::sole();
        $this->assertSame(1,$run->total);
        $this->assertTrue($run->options['disc_scan']);
        $this->assertSame(0,(int)$run->duration_days);
        $this->advance($run);
        $offer->refresh();
        $this->assertSame('Pink Floyd',$offer->album->artist);
        $this->assertSame('The Wall',$offer->album->title);
        $this->assertSame('vinyl',$offer->format);
        $this->assertSame(30000,(int)$offer->price);
        $this->assertDatabaseHas('discogs_identifications',['offer_id'=>$offer->id,'status'=>'confirmed']);
        $this->assertDatabaseHas('catalog_editions',['discogs_release_id'=>101,'format'=>'vinyl']);
        $this->assertSame(0,app(\App\Services\DiscogsDiscScan::class)->eligible('')->count());
    }

    public function test_catalogue_number_falls_back_to_artist_title_after_bad_detail_without_guessing_an_edition(): void {
        $this->settings();
        $offer=$this->offer(['source_metadata'=>['catalog_number'=>'XX 32']]);
        Http::fake([
            'api.discogs.com/database/search*'=>Http::sequence()
                ->push(['results'=>[['id'=>500]]])->push(['results'=>[['id'=>101]]]),
            'api.discogs.com/releases/500'=>Http::response($this->release(['id'=>500,'title'=>'Otro disco'])),
            'api.discogs.com/releases/101'=>Http::response($this->release()),
        ]);
        $run=app(DiscogsEnrichment::class)->start([$offer->id],30,true);
        $this->advance($run);
        $queries=Http::recorded()->map(fn($pair)=>$pair[0]->data());
        $this->assertSame('XX 32',$queries[0]['catno']);
        $this->assertSame('Pink Floyd',$queries[2]['artist']);
        $this->assertSame('The Wall',$queries[2]['release_title']);
        $this->assertSame('Vinyl',$queries[2]['format']);
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);
        $this->assertDatabaseHas('discogs_identifications',['offer_id'=>$offer->id,'status'=>'confirmed','catalog_edition_id'=>null]);
    }

    public function test_catalogue_keeps_different_formats_and_manual_classifications_safe():void {
        $this->settings();
        $offer=$this->offer();
        $old=$offer->album_id;
        $reviewed=$this->offer(['reviewed'=>true]);
        $this->fake([$this->release(['formats'=>[['name'=>'CD']]])]);
        $run=app(DiscogsEnrichment::class)->start(null,30,true);
        $this->assertSame(1,$run->total);
        $this->advance($run);
        $this->assertSame($old,$offer->fresh()->album_id);
        $this->assertSame('vinyl',$offer->fresh()->format);
        $this->assertDatabaseMissing('discogs_identifications',['offer_id'=>$reviewed->id]);
        $this->assertDatabaseCount('catalog_albums',0);
    }
    public function test_existing_artist_scan_continues_after_first_disc_and_respects_the_api_pause():void {
        $api=$this->settings();
        $this->offer();
        $second=$this->offer(['source_metadata'=>[]]);
        $this->fake();
        $worker=app(DiscogsEnrichment::class);
        $run=$worker->start(null,30,true,'Floyd');
        $this->assertSame(2,$run->total);
        $run->update(['duration_days'=>30]); // Simulate a run created before the pacing change.
        $this->advance($run,2);
        $this->assertSame(1,$run->fresh()->processed);
        Http::assertSentCount(2);

        $api->update(['next_request_at'=>now()->addMinute()]);
        $this->assertSame(0,$worker->tick(1));
        Http::assertSentCount(2);

        $this->travel(61)->seconds();
        $worker->tick(1);
        Http::assertSentCount(3);
        $this->assertNotNull(DB::table('discogs_run_items')->where('run_id',$run->id)
            ->where('offer_id',$second->id)->value('progress'));
        $this->advance($run);
        $this->assertSame('completed',$run->fresh()->status);
        $this->assertSame(2,$run->fresh()->processed);
    }

    public function test_unfiltered_disc_scan_keeps_the_catalogue_schedule():void {
        $this->settings();
        $this->offer();
        $this->offer();
        $this->fake();
        $worker=app(DiscogsEnrichment::class);
        $run=$worker->start(null,30,true,'   ');
        $this->assertSame(30,(int)$run->duration_days);
        $this->advance($run,2);
        $this->travel(1)->minutes();
        $this->assertSame(0,$worker->tick(1));
        $this->assertSame(1,$run->fresh()->processed);
        Http::assertSentCount(2);
    }

    private function settings():ApiIntegration {
        $s=ApiIntegration::discogs();$s->update(['enabled'=>true,'secret'=>$this->token,'options'=>['requests_per_minute'=>15,'usage_authorized'=>true]]);return $s;
    }
    public function test_two_spellings_share_the_official_discogs_credit_and_preserve_other_guns():void {
        $this->settings();
        $original=$this->offer(['title'=>'Guns And Roses - Appetite For Destruction']);
        $other=$this->offer(['title'=>"GUNS/N ROSES - Appetite For Destruction"]);
        $different=$this->offer(['title'=>'Guns N Wankers - Appetite For Destruction']);
        $this->fake([$this->release(['artists'=>[['id'=>987,'name'=>"Guns N' Roses"]],'title'=>'Appetite For Destruction'])]);
        $run=app(DiscogsEnrichment::class)->start(null,30,true,'Guns');
        $this->advance($run,24);
        $this->assertSame("Guns N' Roses",$original->fresh()->album->artist);
        $this->assertSame($original->fresh()->album_id,$other->fresh()->album_id);
        $this->assertNotSame($original->fresh()->album_id,$different->fresh()->album_id);
        $this->assertDatabaseCount('catalog_albums',1);
        $this->assertDatabaseCount('catalog_artists',1);
    }

    public function test_serial_first_and_an_unknown_format_is_resolved_only_by_a_unique_edition():void {
        $this->settings();
        $offer=$this->offer(['format'=>'unknown','source_metadata'=>['serial_number'=>'SHDW 411']]);
        $this->fake();
        $this->advance(app(DiscogsEnrichment::class)->start([$offer->id],30,true));
        $this->assertSame('SHDW 411',Http::recorded()->first()[0]->data()['catno']);
        $this->assertSame('vinyl',$offer->fresh()->format);
        $this->assertNotNull(DB::table('discogs_identifications')->where('offer_id',$offer->id)->value('catalog_edition_id'));
        $values=['format'=>'unknown','album_id'=>$offer->album_id];
        app(CatalogIdentity::class)->preserveOnImport($offer->fresh(),$values);
        $this->assertSame('vinyl',$values['format']);
        $this->assertSame($offer->fresh()->album_id,$values['album_id']);
        $this->actingAs(User::factory()->create())->post(route('admin.integrations.revert',$offer))->assertRedirect();
        $this->assertSame('unknown',$offer->fresh()->format);
        $this->assertSame($offer->album_id,$offer->fresh()->album_id);
    }

    public function test_shared_master_from_five_suggestions_unites_cd_and_vinyl_without_selecting_a_pressing():void {
        $this->settings();
        $lp=$this->offer(['album_id'=>null,'title'=>'VINILO GUNS N ROSES : APPETITE FOR DESTRUCTION (LP)',
            'format'=>'vinyl','source_metadata'=>['barcode'=>'720642414811']]);
        $cd=$this->offer(['album_id'=>null,'title'=>'GUNS N ROSES : APPETITE FOR DESTRUCTION (CD)',
            'format'=>'cd','source_metadata'=>[]]);
        $results=array_map(fn($id)=>['id'=>$id,'master_id'=>9467,'title'=>"Guns N' Roses - Appetite For Destruction"],range(101,105));
        Http::fake([
            'api.discogs.com/database/search*'=>Http::sequence()
                ->push(['pagination'=>['items'=>145],'results'=>$results])
                ->push(['pagination'=>['items'=>327],'results'=>array_map(fn($id)=>['id'=>$id,'master_id'=>9467],
                    range(201,205))]),
            'api.discogs.com/masters/9467'=>Http::response(['id'=>9467,'title'=>'Appetite For Destruction',
                'artists'=>[['id'=>987,'name'=>"Guns N' Roses"]]]),
        ]);
        $run=app(DiscogsEnrichment::class)->start([$lp->id,$cd->id],30,true,'Guns');
        $this->advance($run);
        $this->assertSame("Guns N' Roses",$lp->fresh()->album->artist);
        $this->assertSame('Appetite For Destruction',$lp->fresh()->album->title);
        $this->assertSame($lp->fresh()->album_id,$cd->fresh()->album_id);
        $this->assertSame('vinyl',$lp->fresh()->format);
        $this->assertSame('cd',$cd->fresh()->format);
        $this->assertDatabaseHas('catalog_albums',['discogs_master_id'=>9467]);
        $this->assertDatabaseCount('catalog_editions',0);
        foreach ([$lp,$cd] as $offer) {
            $this->assertDatabaseHas('discogs_identifications',['offer_id'=>$offer->id,'status'=>'confirmed','catalog_edition_id'=>null]);
        }
        Http::assertSentCount(3);
    }

    public function test_conflicting_master_ids_on_the_first_page_do_not_pick_the_majority():void {
        $this->settings();
        $offer=$this->offer(['source_metadata'=>[]]);
        $results=array_map(fn($id)=>['id'=>$id,'master_id'=>$id===105?203:202],range(101,105));
        Http::fake(['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>130],'results'=>$results])]);
        $this->advance(app(DiscogsEnrichment::class)->start([$offer->id],30,true));
        $this->assertDatabaseCount('catalog_albums',0);
        $this->assertSame($offer->album_id,$offer->fresh()->album_id);
        $this->assertDatabaseHas('discogs_identifications',['offer_id'=>$offer->id,'status'=>'ambiguous']);
        Http::assertSentCount(2);
    }

    public function test_five_shared_suggestions_cannot_override_a_conflicting_master_title():void {
        $this->settings();
        $offer=$this->offer(['source_metadata'=>[]]);
        $results=array_map(fn($id)=>['id'=>$id,'master_id'=>202],range(101,105));
        Http::fake([
            'api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>42],'results'=>$results]),
            'api.discogs.com/masters/202'=>Http::response(['id'=>202,'title'=>'Another album','artists'=>[['id'=>45,'name'=>'Pink Floyd']]]),
        ]);
        $this->advance(app(DiscogsEnrichment::class)->start([$offer->id],30,true));
        $this->assertDatabaseCount('catalog_albums',0);
        $this->assertSame($offer->album_id,$offer->fresh()->album_id);
        $this->assertDatabaseHas('discogs_identifications',['offer_id'=>$offer->id,'status'=>'ambiguous']);
    }

    public function test_many_pressings_resolve_only_a_verified_master_and_never_invent_an_edition():void {
        $this->settings();
        $offer=$this->offer(['source_metadata'=>[]]);
        Http::fake([
            'api.discogs.com/database/search*'=>Http::sequence()
                ->push(['pagination'=>['items'=>130],'results'=>[['id'=>101]]])
                ->push(['pagination'=>['items'=>1],'results'=>[['id'=>202]]]),
            'api.discogs.com/masters/202'=>Http::response(['id'=>202,'title'=>'The Wall','artists'=>[['id'=>45,'name'=>'Pink Floyd']]]),
        ]);
        $this->advance(app(DiscogsEnrichment::class)->start([$offer->id],30,true));
        $this->assertSame('Pink Floyd',$offer->fresh()->album->artist);
        $this->assertDatabaseHas('catalog_albums',['discogs_master_id'=>202]);
        $this->assertDatabaseCount('catalog_editions',0);
        $this->assertDatabaseHas('discogs_identifications',['offer_id'=>$offer->id,'catalog_edition_id'=>null]);
        Http::assertSentCount(3);
    }

    public function test_a_prior_artist_credit_can_be_completed_but_a_different_discogs_artist_id_is_protected():void {
        $this->settings();
        $worker=app(DiscogsEnrichment::class);
        $a=$this->offer();
        $b=$this->offer();
        $initial=$worker->start([$a->id,$b->id]);
        foreach ([$a->id=>45,$b->id=>987] as $id=>$artistId) {
            $item=DB::table('discogs_run_items')->where('run_id',$initial->id)->where('offer_id',$id)->first();
            $worker->finish($item,Offer::findOrFail($id),[
                'status'=>'confirmed','artist_only'=>true,'reason'=>'Solo artista',
                'evidence'=>['artist_only'=>true,'artist_discogs_id'=>$artistId],
            ]);
        }
        $initial->update(['status'=>'completed']);
        $this->fake();
        $scan=$worker->start(null,30,true);
        $this->assertSame(2,$scan->total);
        $this->advance($scan);
        $this->assertSame('Pink Floyd',$a->fresh()->album->artist);
        $this->assertSame($b->album_id,$b->fresh()->album_id);
        $this->assertDatabaseHas('discogs_identifications',['offer_id'=>$b->id,'catalog_album_id'=>null,'reason'=>'Solo artista']);
        $result=DB::table('discogs_run_items')->where('run_id',$scan->id)->where('offer_id',$b->id)->value('result');
        $this->assertSame('ambiguous',json_decode($result,true)['status']);
    }

    private function offer(array $extra=[],?Store $store=null):Offer {
        $store??=Store::create(['name'=>'Shop '.Store::count(),'url'=>'https://shop'.Store::count().'.example','platform'=>'woocommerce','active'=>true]);
        $album=Album::firstOrCreate(['match_key'=>'dirty-pink'],['artist'=>'Vinilo Pink Floyd','title'=>'The Wall']);
        return Offer::create($extra+['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),'title'=>'Vinilo Pink Floyd - The Wall','format'=>'vinyl','condition'=>'new','currency'=>'CLP','price'=>30000,'availability'=>'in_stock','checked_at'=>now(),'description'=>'','url'=>$store->url.'/disc','source_metadata'=>['barcode'=>'0696998021211']]);
    }
    private function release(array $extra=[]):array {
        return array_replace(['id'=>101,'title'=>'The Wall','master_id'=>202,'artists'=>[['id'=>45,'name'=>'Pink Floyd']],'formats'=>[['name'=>'Vinyl','qty'=>'2','descriptions'=>['LP','Album']]],'year'=>2016,'country'=>'Chile','labels'=>[['id'=>30,'name'=>'Harvest','catno'=>'SHDW 411']],'identifiers'=>[['type'=>'Barcode','value'=>'0696998021211']],'genres'=>['Rock'],'styles'=>['Progressive Rock']],$extra);
    }
    private function fake(array $releases=[]):void {
        if(!$releases)$releases=[$this->release()];
        $responses=['api.discogs.com/database/search*'=>Http::response(['pagination'=>['items'=>count($releases)],'results'=>array_map(fn($r)=>['id'=>$r['id'],'title'=>'Pink Floyd - '.$r['title']],$releases)]),'api.discogs.com/oauth/identity'=>Http::response(['username'=>'private-user'])];
        foreach($releases as $r)$responses['api.discogs.com/releases/'.$r['id']]=Http::response($r);
        Http::fake($responses);
    }
    private function advance(DiscogsRun $run,int $steps=12):void {
        for($i=0;$i<$steps&&$run->fresh()->status==='running';$i++) {
            $service=app(DiscogsEnrichment::class);
            // Drive one persisted stage at a time without real sleeps or API calls.
            $item=DB::table('discogs_run_items')->where('run_id',$run->id)->where('status','pending')->orderBy('id')->first();if(!$item)break;
            ApiIntegration::where('provider','discogs')->update(['next_request_at'=>null]);
            $method=new \ReflectionMethod($service,'step');$method->invoke($service,$item);
        }
    }
}
