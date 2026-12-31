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

    public function test_dirt_store_credits_only_strip_edition_suffixes_for_search():void {
        $matcher=app(DiscogsMatcher::class);
        $local=Album::create(['match_key'=>'alice-dirt','artist'=>'Alice In Chains','title'=>'Dirt']);
        foreach ([
            'Alice In Chains – Dirt (150 Gram Vinyl, Remastered)',
            'Alice In Chains – Dirt',
            'Alice In Chains – Dirt [20??] Ed. USA [NyS]',
            'Alice In Chains – Dirt Apple Red Vinyl',
            'Alice in Chains - Dirt 30th Anniversary',
            'ALICE IN CHAINS : DIRT (2LP YELLOW)',
            'VINILO ALICE IN CHAINS : DIRT (2LP YELLOW)',
            'VINILO ALICE IN CHAINS / DIRT (2LP)',
            'Alice In Chains Dirt (Vinilo) (2LP)',
            'CD ALICE IN CHAINS DIRT',
            'ALICE IN CHAINS – DIRT (30TH ANNIVERSARY) VINILO 2LP COLOREADO AMARILLO',
            'Dirt [20??] Ed. USA [NyS]',
        ] as $title) {
            $offer=$this->offer(['title'=>$title,'album_id'=>str_contains($title,' : ')?null:$local->id,'source_metadata'=>[]]);
            $query=$matcher->textQuery($offer);
            $this->assertSame('dirt',$matcher->text($query['release_title']??''),$title);
            $this->assertSame('alice in chains',$matcher->text($query['artist']??''),$title);
            $this->assertSame($title,$offer->title);
        }
        foreach (['Dirt Vol. 2','Dirt (Live)','Dirt II','Dirt (Acoustic)','Dirt (Remixes)','Dirt Red','30th Anniversary'] as $title) {
            $offer=$this->offer(['title'=>'Alice In Chains - '.$title,'source_metadata'=>[]]);
            $this->assertSame($title,$matcher->textQuery($offer)['release_title']);
        }
    }

    public function test_dirt_editions_join_the_existing_master_and_keep_each_store_offer():void {
        $this->settings();
        $artist=[['id'=>1234,'name'=>'Alice In Chains']];
        $lp=$this->offer(['album_id'=>null,'title'=>'Alice In Chains – Dirt (Yellow Opaque Vinyl)']);
        $cd=$this->offer(['album_id'=>null,'title'=>'CD - Alice In Chains - Dirt','format'=>'cd',
            'source_metadata'=>['barcode'=>'4006381333931']]);
        $variants=[$lp,$cd];
        foreach (['Dirt (150 Gram Vinyl, Remastered)','Dirt 30th Anniversary','Dirt Apple Red Vinyl','Dirt (2LP Yellow)'] as $title) {
            $local=Album::create(['match_key'=>sha1($title),'artist'=>'Alice In Chains','title'=>$title]);
            $variants[]=$this->offer(['album_id'=>$local->id,'title'=>'Alice In Chains - '.$title,
                'format'=>str_contains($title,'Anniversary')?'cd':'vinyl',
                'source_metadata'=>['edition_year'=>2022],'price'=>44990]);
        }
        $before=array_map(fn($offer)=>$offer->only(['title','format','source_metadata','price','condition','url']),$variants);
        $release=$this->release(['title'=>'Dirt','artists'=>$artist,'master_id'=>21666]);
        $disc=$this->release(['id'=>102,'title'=>'Dirt','artists'=>$artist,'master_id'=>21666,
            'formats'=>[['name'=>'CD','qty'=>'1']],'identifiers'=>[['type'=>'Barcode','value'=>'4006381333931']]]);
        Http::fake([
            'api.discogs.com/database/search*'=>function($request) {
                if (isset($request['barcode'])) return Http::response(['results'=>[['id'=>$request['barcode']==='4006381333931'?102:101]]]);
                if ($request['release_title']!=='Dirt') return Http::response(['results'=>[]]);
                if ($request['type']==='master') return Http::response(['results'=>[['id'=>21666]]]);
                if ($request['format']==='Vinyl') return Http::response(['results'=>[
                    ['id'=>103,'master_id'=>21666],['id'=>104,'master_id'=>21666],
                ]]);
                return Http::response(['results'=>[]]);
            },
            'api.discogs.com/releases/101'=>Http::response($release),
            'api.discogs.com/releases/102'=>Http::response($disc),
            'api.discogs.com/masters/21666'=>Http::response(['id'=>21666,'title'=>'Dirt','artists'=>$artist]),
        ]);
        $service=app(DiscogsEnrichment::class);
        $this->advance($service->start([$lp->id,$cd->id],30,true));
        // Retry the same local matches that had been inconclusive on the previous scan.
        foreach (['ambiguous','not_found'] as $i=>$status) {
            $previous=$variants[$i+2];
            DB::table('discogs_identifications')->insert([
                'offer_id'=>$previous->id,'status'=>$status,'original_album_id'=>$previous->album_id,
                'fingerprint'=>app(CatalogIdentity::class)->fingerprint($previous),
                'lookup_key'=>$service->lookupKey($previous),
            ]);
        }
        $main=$lp->fresh()->album;
        $this->assertSame('Dirt',$main->title);
        $this->assertSame('Alice In Chains',$main->artist);
        $this->assertSame($main->id,$cd->fresh()->album_id);
        $run=$service->start(null,30,true,'Alice In Chains');
        $this->assertSame(4,$run->total);
        $this->advance($run,30);
        $this->assertSame('completed',$run->fresh()->status);
        Http::assertSent(fn($r)=>($r['type']??null)==='master' && ($r['release_title']??null)==='Dirt');
        Http::assertSent(fn($r)=>str_ends_with($r->url(),'/masters/21666'));
        $this->assertDatabaseCount('catalog_albums',1);
        $this->assertDatabaseHas('catalog_albums',['discogs_master_id'=>21666]);
        $this->assertDatabaseCount('catalog_editions',2);
        foreach ($variants as $i=>$offer) {
            $offer->refresh();
            $this->assertSame($before[$i],$offer->only(array_keys($before[$i])));
            $this->assertSame($main->id,$offer->album_id,$offer->title);
            $link=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();
            $this->assertSame('confirmed',$link->status);
            $this->assertSame(21666,(int)json_decode($link->evidence,true)['master_id']);
            $edition=$link->catalog_edition_id;
            if ($i<2) $this->assertSame($offer->format,DB::table('catalog_editions')->where('id',$edition)->value('format'));
            else $this->assertNull($edition);
        }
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
