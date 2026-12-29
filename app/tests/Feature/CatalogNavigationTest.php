<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Album,Offer,Store};

class CatalogNavigationTest extends TestCase {
    use RefreshDatabase;
    public function test_discogs_text_is_generated_immediately_and_reused_while_fresh(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        config(['services.argos.python'=>'/example/python']);
        \App\Models\ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $album = $this->catalogue()->album;
        $album->update(['identity_source_url'=>'https://www.discogs.com/master/123']);
        $url = route('albums.info.request',[$album->slug,'disco']);
        $page = route('albums.info',[$album->slug,'disco']);
        $this->get(\App\Services\AlbumUrl::route([$album,'cd']))->assertOk()
            ->assertSee('Más información de este disco')->assertDontSee('Más información del artista');
        $row = \Illuminate\Support\Facades\DB::table('discogs_texts')->where('resource','masters/123');
        $row->insert(['resource'=>'masters/123','status'=>'pending','expires_at'=>now()->addMinutes(30)]);
        $discogs = \Mockery::mock(\App\Services\DiscogsClient::class);
        $discogs->shouldReceive('get')->once()->with('/masters/123',[],false,true)->andReturn([
            'year'=>1985,'styles'=>['Synth-pop'],
            'tracklist'=>[['position'=>'1','title'=>'Mujer Contra Mujer','duration'=>'4:05']],
        ]);
        $this->app->instance(\App\Services\DiscogsClient::class,$discogs);
        $this->postJson($url)->assertOk()->assertSee('Mujer Contra Mujer')->assertSee('4:05')->assertSee('Synth-pop');
        $this->post($url)->assertRedirect($page);
        \Illuminate\Support\Facades\Queue::assertNothingPushed();
        $this->get($page)->assertOk()->assertSee('1985')->assertSee('Data provided by Discogs');
        $row->update(['expires_at'=>now()->subMinute()]);
        $this->get($page)->assertOk()->assertDontSee('Mujer Contra Mujer');
        $discogs->shouldReceive('get')->once()->with('/masters/123',[],false,true)->andThrow(new \App\Services\DiscogsWait(20));
        $this->post($url)->assertRedirect($page)->assertSessionHas('status','La consulta está en pausa. Vuelve a intentar en 20 segundos.');
        $this->assertSame('failed',$row->value('status'));
        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }
    public function test_artist_biography_is_shared_and_only_retranslated_when_the_profile_changes(): void
    {
        config(['services.argos.python'=>'/example/python']);
        \App\Models\ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $this->catalogue(2);
        [$first,$second] = Album::orderBy('id')->get()->all();
        foreach ([$first,$second] as $album) {
            $album->update(['artist'=>'Metallica','identity_source_url'=>'https://www.discogs.com/artist/18839']);
        }

        $discogs = \Mockery::mock(\App\Services\DiscogsClient::class);
        $discogs->shouldReceive('get')->times(3)->with('/artists/18839',[],false,true)->andReturn(
            ['profile'=>'American metal band.'],
            ['profile'=>'American metal band.'],
            ['profile'=>'American metal band formed in 1981.'],
        );
        $this->app->instance(\App\Services\DiscogsClient::class,$discogs);
        \Illuminate\Support\Facades\Process::fake([
            '*' => \Illuminate\Support\Facades\Process::sequence()
                ->push(\Illuminate\Support\Facades\Process::result(output:'Banda estadounidense de metal.'))
                ->push(\Illuminate\Support\Facades\Process::result(output:'Banda de metal formada en 1981.')),
        ]);

        $firstUrl = route('albums.info.request',[$first->slug,'artista']);
        $secondUrl = route('albums.info.request',[$second->slug,'artista']);
        $this->postJson($firstUrl)->assertOk()->assertSee('Banda estadounidense de metal.');
        $this->postJson($secondUrl)->assertOk()->assertSee('Banda estadounidense de metal.');
        $this->assertDatabaseCount('discogs_texts',1);

        $this->travel(31)->hours();
        $prune = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($event) => $event->description === 'discogs-texts:prune');
        $prune->run($this->app);
        $this->get(route('albums.info',[$second->slug,'artista']))->assertOk()->assertDontSee('Banda estadounidense de metal.');
        $this->postJson($secondUrl)->assertOk()->assertSee('Banda estadounidense de metal.');
        $translatesBiography = fn ($process) => str_starts_with($process->input,'American metal band');
        \Illuminate\Support\Facades\Process::assertRanTimes($translatesBiography,1);

        $this->travel(7)->hours();
        $this->postJson($firstUrl)->assertOk()->assertSee('Banda de metal formada en 1981.');
        $this->postJson($secondUrl)->assertOk()->assertSee('Banda de metal formada en 1981.');
        \Illuminate\Support\Facades\Process::assertRanTimes($translatesBiography,2);
        \Illuminate\Support\Facades\Process::assertRan(fn ($process) => $translatesBiography($process) && $process->timeout === 55);
        $this->assertDatabaseCount('discogs_texts',1);

        $this->travel(31)->hours();
        $prune->run($this->app);
        $this->assertDatabaseHas('discogs_texts',['resource'=>'artists/18839','body'=>'Banda de metal formada en 1981.']);
    }

    public function test_discogs_panel_has_its_own_request_limit(): void
    {
        $album = $this->catalogue()->album;
        $url = route('albums.info.request',[$album->slug,'artista']);
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->getJson(route('search.artists',['q'=>'Los Prisioneros']))->assertOk();
        }
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->postJson($url)->assertOk();
        }
        $this->postJson($url)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->travel(61)->seconds();
        $this->postJson($url)->assertOk();
    }

    public function test_artist_only_match_can_find_an_exact_discogs_master_for_the_inline_panel(): void
    {
        \App\Models\ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $album = $this->catalogue()->album;
        $album->update(['artist'=>'Mecano','title'=>'Descanso Dominical','identity_source_url'=>'https://www.discogs.com/artist/148781']);
        $discogs = \Mockery::mock(\App\Services\DiscogsClient::class);
        $discogs->shouldReceive('get')->once()->with('/database/search',[
            'artist'=>'Mecano','release_title'=>'Descanso Dominical','type'=>'master','per_page'=>10,
        ])->andReturn(['results'=>[['type'=>'master','id'=>123,'title'=>'Mecano - Descanso Dominical']]]);
        $discogs->shouldReceive('get')->once()->with('/masters/123',[],false,true)->andReturn(['year'=>1988,'genres'=>['Pop']]);
        $this->app->instance(\App\Services\DiscogsClient::class,$discogs);
        $this->postJson(route('albums.info.request',[$album->slug,'disco']))->assertOk()
            ->assertSee('1988')->assertSee('Pop')->assertSee('Data provided by Discogs');
    }
    public function test_public_catalogue_shows_whatsapp_group_invitation(): void {
        $offer=$this->catalogue();
        $invite='https://chat.whatsapp.com/GEf6WUtInc4K3uoB62zcBv?s=cl&p=a&iam=2';
        $this->get('/')->assertOk()
            ->assertSee('data-whatsapp-group-launcher',false)
            ->assertSee('data-mobile-nav-toggle aria-controls="main-navigation"',false)
            ->assertSee('Únete a nuestro grupo de WhatsApp')
            ->assertSee('Unirme al grupo de WhatsApp')
            ->assertSee($invite);
        $this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd']))->assertOk()->assertSee($invite);
        $this->get(route('login'))->assertOk()
            ->assertDontSee('data-whatsapp-group-launcher',false)
            ->assertDontSee('data-mobile-nav-toggle',false);
    }
    public function test_los_prisioneros_details_can_be_found_without_a_saved_reference(): void
    {
        config(['services.argos.python'=>'/example/python']);
        \App\Models\ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $album = $this->catalogue()->album;
        $album->update(['artist'=>'Los Prisioneros','title'=>'Cultura De La Basura']);
        $discogs = \Mockery::mock(\App\Services\DiscogsClient::class);
        $discogs->shouldReceive('get')->once()->with('/database/search',[
            'artist'=>'Los Prisioneros','release_title'=>'Cultura De La Basura','type'=>'master','per_page'=>10,
        ])->andReturn(['results'=>[]]);
        $discogs->shouldReceive('get')->once()->with('/database/search',[
            'q'=>'Los Prisioneros cultura de la basura','type'=>'master','per_page'=>10,
        ])->andReturn(['results'=>[
            ['type'=>'master','id'=>1,'title'=>'Otra Banda - La Cultura De La Basura'],
            ['type'=>'master','id'=>264901,'title'=>'Los Prisioneros - La Cultura De La Basura'],
        ]]);
        $discogs->shouldReceive('get')->once()->with('/masters/264901',[],false,true)->andReturn([
            'year'=>1987,'genres'=>['Rock'],'tracklist'=>[['position'=>'A1','title'=>'Somos Solo Ruido']],
        ]);
        $discogs->shouldReceive('get')->once()->with('/database/search',[
            'q'=>'Los Prisioneros','type'=>'artist','per_page'=>10,
        ])->andReturn(['results'=>[['type'=>'artist','id'=>2,'title'=>'Los Prisioneros']]]);
        $this->app->instance(\App\Services\DiscogsClient::class,$discogs);
        \Illuminate\Support\Facades\DB::table('discogs_texts')->insert([
            'resource'=>'artists/2','status'=>'ready','body'=>'Banda chilena formada en San Miguel.',
            'expires_at'=>now()->addHour(),
        ]);

        $recordUrl = route('albums.info.request',[$album->slug,'disco']);
        $artistUrl = route('albums.info.request',[$album->slug,'artista']);
        $this->postJson($recordUrl)->assertOk()->assertSee('Somos Solo Ruido')->assertSee('1987');
        $this->postJson($artistUrl)->assertOk()->assertSee('Banda chilena formada en San Miguel.');
        $this->postJson($recordUrl)->assertOk()->assertSee('Rock');
        $this->get(route('albums.info',[$album->slug,'artista']))->assertOk()->assertSee('Banda chilena formada en San Miguel.');
        $this->assertNull($album->fresh()->identity_source_url);
    }
    public function test_soda_stereo_biography_can_be_found_from_album_credits_after_a_paginated_artist_search(): void
    {
        config(['services.argos.python'=>'/example/python']);
        \App\Models\ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $album = $this->catalogue()->album;
        $album->update(['artist'=>'Soda Stereo','title'=>'Sueño Stereo']);
        $discogs = \Mockery::mock(\App\Services\DiscogsClient::class);
        $discogs->shouldReceive('get')->once()->with('/database/search',[
            'q'=>'Soda Stereo','type'=>'artist','per_page'=>10,
        ])->andReturn(['pagination'=>['pages'=>2],'results'=>[
            ['type'=>'artist','id'=>1,'title'=>'Soda Stereo (2)'],
        ]]);
        $discogs->shouldReceive('get')->once()->with('/database/search',[
            'artist'=>'Soda Stereo','release_title'=>'Sueño Stereo','type'=>'master','per_page'=>10,
        ])->andReturn(['results'=>[['type'=>'master','id'=>342422,'title'=>'Soda Stereo - Sueño Stereo']]]);
        $discogs->shouldReceive('get')->once()->with('/masters/342422')->andReturn(['artists'=>[
            ['id'=>2,'name'=>'Soda Stereo'],
            ['id'=>3,'name'=>'Otro artista'],
        ]]);
        $this->app->instance(\App\Services\DiscogsClient::class,$discogs);
        \Illuminate\Support\Facades\DB::table('discogs_texts')->insert([
            'resource'=>'artists/2','status'=>'ready','body'=>'Banda argentina de rock.',
            'expires_at'=>now()->addHour(),
        ]);

        $url = route('albums.info.request',[$album->slug,'artista']);
        $this->postJson($url)->assertOk()->assertSee('Banda argentina de rock.');
        $this->postJson($url)->assertOk()->assertSee('Banda argentina de rock.');
        $this->assertNull($album->fresh()->identity_source_url);
    }

    public function test_discogs_panel_uses_localized_master_links_with_titles(): void
    {
        \App\Models\ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $album = $this->catalogue()->album;
        $album->update(['artist'=>'Almendra','title'=>'Almendra','identity_source_url'=>'https://www.discogs.com/es/master/56252-Almendra-Almendra']);
        $discogs = \Mockery::mock(\App\Services\DiscogsClient::class);
        $discogs->shouldReceive('get')->once()->with('/masters/56252',[],false,true)->andReturn([
            'tracklist'=>[['title'=>'Muchacha (Ojos De Papel)']],
        ]);
        $this->app->instance(\App\Services\DiscogsClient::class,$discogs);

        $this->postJson(route('albums.info.request',[$album->slug,'disco']))->assertOk()->assertSee('Muchacha (Ojos De Papel)');
    }

    public function test_discogs_panel_uses_a_catalog_number_to_distinguish_self_titled_albums(): void
    {
        \App\Models\ApiIntegration::discogs()->update(['enabled'=>true,'secret'=>'test']);
        $first = $this->catalogue(2);
        $second = Offer::oldest('id')->firstOrFail();
        foreach ([$first,$second] as $offer) {
            $offer->album->update(['artist'=>'Almendra','title'=>'Almendra']);
        }
        $first->update(['description'=>'N° CATALOGO 88883794821 Sony Music']);
        $discogs = \Mockery::mock(\App\Services\DiscogsClient::class);
        $discogs->shouldReceive('get')->twice()->with('/database/search',[
            'artist'=>'Almendra','release_title'=>'Almendra','type'=>'master','per_page'=>10,
        ])->andReturn(['results'=>[
            ['type'=>'master','id'=>56252,'title'=>'Almendra - Almendra'],
            ['type'=>'master','id'=>1,'title'=>'Almendra - Almendra'],
        ]]);
        $discogs->shouldReceive('get')->once()->with('/database/search',[
            'type'=>'release','catno'=>'88883794821','per_page'=>10,
        ])->andReturn(['results'=>[
            ['type'=>'release','master_id'=>1,'catno'=>'12345','title'=>'Almendra - Almendra'],
            ['type'=>'release','master_id'=>56252,'catno'=>'88883-79482-1','title'=>'Almendra - Almendra'],
        ]]);
        $discogs->shouldReceive('get')->once()->with('/masters/56252',[],false,true)->andReturn([
            'tracklist'=>[['title'=>'Muchacha (Ojos De Papel)']],
        ]);
        $this->app->instance(\App\Services\DiscogsClient::class,$discogs);

        $this->postJson(route('albums.info.request',[$first->album->slug,'disco']))->assertOk()->assertSee('Muchacha (Ojos De Papel)');
        $this->postJson(route('albums.info.request',[$second->album->slug,'disco']))->assertOk()
            ->assertJsonPath('message','No encontramos una referencia identificada para esta información.');
    }

    public function test_admin_pins_viniloteca_offer_alongside_automatic_featured_discs(): void
    {
        $other = $this->catalogue();
        $viniloteca = Store::create(['name'=>'Viniloteca','url'=>'https://www.viniloteca.cl','platform'=>'shopify']);
        $offer = $other->replicate();
        $offer->fill(['store_id'=>$viniloteca->id,'external_id'=>'viniloteca-1'])->save();
        $automatic = Album::create(['artist'=>'Banda','title'=>'Otro disco','match_key'=>'otro-disco-destacado']);
        for ($index=0;$index<6;$index++) {
            $store=Store::create(['name'=>'Tienda '.$index,'url'=>'https://shop'.$index.'.example','platform'=>'shopify']);
            $other->replicate()->fill(['album_id'=>$automatic->id,'store_id'=>$store->id])->save();
        }

        $this->get(route('admin.featured.index'))->assertRedirect(route('login'));
        $this->actingAs(\App\Models\User::factory()->create());
        $this->get(route('admin.featured.index',['q'=>'Album 1']))->assertOk()->assertSee('Fijar en la portada');
        $this->post(route('admin.featured.store'),['offer_id'=>$other->id])->assertNotFound();
        $this->post(route('admin.featured.store'),['offer_id'=>$offer->id])->assertRedirect();
        $featured=$this->get('/')->assertOk()->viewData('featuredPublications');
        $this->assertSame([$offer->album_id,$automatic->id],$featured->pluck('album_id')->all());

        $offer->update(['availability'=>'out_of_stock']);
        $this->assertSame([$automatic->id],$this->get('/')->viewData('featuredPublications')->pluck('album_id')->all());
        $offer->update(['availability'=>'in_stock']);
        $this->assertSame($offer->album_id,$this->get('/')->viewData('featuredPublications')->first()->album_id);
        $this->delete(route('admin.featured.destroy',$offer))->assertRedirect();
        $this->assertSame([$automatic->id],$this->get('/')->viewData('featuredPublications')->pluck('album_id')->all());
    }
    private function catalogue(int $count=1): Offer {
        $store=Store::create(['name'=>'Shop','url'=>'https://shop.example','platform'=>'shopify','currency'=>'CLP','logo_url'=>'https://shop.example/logo.png']);
        for($i=1;$i<=$count;$i++){
            $album=Album::create(['match_key'=>hash('sha256','navigation-'.$i),'artist'=>'Artist','title'=>'Album '.$i]);
            $offer=Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>(string)$i,'title'=>'Artist - Album '.$i,'format'=>'cd','condition'=>'new','currency'=>'CLP','price'=>10000,'availability'=>'in_stock','checked_at'=>now(),'url'=>'https://shop.example/product/'.$i]);
        }
        return $offer;
    }
    public function test_in_feed_placement_and_short_pages(): void {
        $offer = $this->catalogue(39);
        $slot = 'data-ad-slot="6795967777"';
        $html = $this->get('/?q=Artist')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, $slot));
        $this->assertSame(10, substr_count(explode($slot, $html)[0], 'data-catalog-product'));
        $this->get('/?q=Artist&page=2')->assertOk()->assertDontSee($slot, false);
        $this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd']))->assertOk()
            ->assertSeeInOrder(['data-offer-price=', $slot, 'album-price-history'], false);
    }
    public function test_page_sizes_are_bounded_and_carried_through_pagination_and_album_links(): void {
        $this->catalogue(260);
        foreach([25,50,100,250] as $size){
            $response=$this->get(route('catalog',['q'=>'Artist','category'=>'cds','condition'=>'new','sort'=>'stores','per_page'=>$size]))->assertOk();
            $page=$response->viewData('publications');$this->assertCount($size,$page->items());$this->assertSame(260,$page->total());
            $this->assertStringContainsString('per_page='.$size,$page->url(2));
        }
        $this->assertCount(25,$this->get('/?q=Artist')->viewData('publications')->items());
        foreach([24,251,10000,'all'] as $size)$this->get('/?per_page='.$size)->assertRedirect()->assertSessionHasErrors('per_page');
        $return='/cds?q=Artist&condition=new&sort=stores&per_page=50&page=2';
        $response=$this->get($return)->assertOk();$first=$response->viewData('publications')->first();
        $response->assertSee(\App\Services\AlbumUrl::route([$first->album_id,'cd','return_to'=>$return]));
        $this->assertCount(50,$response->viewData('publications')->items());
    }
    public function test_cd_catalogue_alternates_cdmania_and_widely_available_albums_without_breaking_pagination(): void {
        $this->catalogue(32);
        $offers=Offer::orderBy('id')->get();
        $cdmania=Store::create(['name'=>'CDManía','url'=>'https://www.cdmania.cl','platform'=>'prestashop','active'=>true]);
        foreach($offers->take(8) as $offer){
            $copy=$offer->replicate();$copy->store_id=$cdmania->id;$copy->save();
        }
        $popular=$offers->slice(10,8);
        for($i=0;$i<3;$i++){
            $store=Store::create(['name'=>'Extra '.$i,'url'=>'https://comparison'.$i.'.example','platform'=>'shopify','active'=>true]);
            foreach($popular as $offer){$copy=$offer->replicate();$copy->store_id=$store->id;$copy->save();}
        }
        // A sold-out CDManía listing cannot promote an otherwise available album.
        $soldOut=$offers->last()->replicate();$soldOut->store_id=$cdmania->id;$soldOut->availability='out_of_stock';$soldOut->save();
        $response=$this->get('/cds')->assertOk();
        $page=$response->viewData('publications');$first=$page->pluck('album_id');
        $this->assertSame(32,$page->total());
        foreach(range(0,9) as $index){
            $expected=$index%2===0?$offers->take(8)->pluck('album_id'):$popular->pluck('album_id');
            $this->assertContains($first[$index],$expected);
        }
        $this->assertCount(25,$first->unique());
        $response->assertSessionHas('catalog.cdmania.picks',$first->take(10)->all());
        $second=$this->get('/cds?page=2')->assertOk()->viewData('publications')->pluck('album_id');
        $this->assertCount(7,$second);$this->assertCount(0,$first->intersect($second));
        // Other explicit sorting still uses its normal ranking.
        $offers->last()->update(['updated_at'=>now()->addMinute()]);
        $recent=$this->get('/cds?sort=recent')->assertOk()->viewData('publications')->first();
        $this->assertSame($offers->last()->album_id,$recent->album_id);
    }
    public function test_album_has_two_clear_return_links_and_preserves_origin_between_formats(): void {
        $offer=$this->catalogue();$vinyl=$offer->replicate();$vinyl->external_id='vinyl';$vinyl->format='vinyl';$vinyl->save();
        $return='/?q=Artist&format=cd&condition=new&sort=stores&per_page=100&page=3';
        $response=$this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd','return_to'=>$return]))->assertOk()->assertDontSee('Comprobado:')->assertDontSee('Sin envío')->assertSee('+ envío');
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());$xpath=new \DOMXPath($dom);
        $links=$xpath->query('//a[@data-catalog-return]');$this->assertSame(2,$links->length);
        foreach($links as $link)$this->assertSame($return,$link->getAttribute('href'));
        $response->assertSee(\App\Services\AlbumUrl::route([$offer->album_id,'vinyl','return_to'=>$return]));
    }
    public function test_return_links_only_accept_the_catalog_path(): void {
        $offer=$this->catalogue();
        foreach(['https://outside.example','//outside.example','/admin',"/?q=x\r\ny"] as $return){
            $response=$this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd','return_to'=>$return]))->assertOk();
            $this->assertSame(route('catalog').'#catalogo',$response->viewData('backUrl'));
        }
    }
    public function test_best_price_marks_all_visible_ties_and_respects_condition_filter(): void {
        $offer=$this->catalogue();
        foreach([['tie',10000,'new'],['higher',12000,'new'],['used',9000,'used']] as [$id,$price,$condition]){
            $copy=$offer->replicate();$copy->external_id=$id;$copy->price=$price;$copy->condition=$condition;$copy->save();
        }
        $check=function($response){
            $response->assertOk();$dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $xpath=new \DOMXPath($dom);return $xpath->query('//article[contains(concat(" ",normalize-space(@class)," ")," offer-best-price ")]');
        };
        $all=$check($this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd'])));$this->assertSame(1,$all->length);$this->assertStringContainsString('9.000',$all->item(0)->textContent);
        $new=$check($this->get(\App\Services\AlbumUrl::route([$offer->album_id,'cd','condition'=>'new'])));$this->assertSame(2,$new->length);
        foreach($new as $row){$this->assertStringContainsString('Mejor precio',$row->textContent);$this->assertStringContainsString('10.000',$row->textContent);}
    }
    public function test_guest_navigation_and_logo_controls_are_public_without_an_admin_button(): void {
        $this->catalogue();
        $this->get('/')->assertOk()->assertSee('Top 10 Tiendas')->assertSee('Ver tiendas anteriores')->assertSee('Pausar avance de tiendas')
            ->assertSee('Resultados por página')->assertSee('250 discos')->assertDontSee('href="'.route('login').'"',false)->assertSee('data-logo-carousel',false);
        $this->get('/login')->assertOk();
    }
    public function test_featured_shops_popular_first_disc_and_guest_rating():void {
        $offer=$this->catalogue(3);
        $offer->album->update(['artist'=>'Soda Stereo']);
        foreach(['CDManía','Viniloteca','A','B','C','D','E','F','G'] as $i=>$name){
            $store=Store::create(['name'=>$name,'url'=>"https://s$i.example",'platform'=>'shopify','active'=>true,'logo_url'=>"https://s$i.example/logo.png"]);
            if($i<2){$extra=$offer->replicate();$extra->store_id=$store->id;$extra->save();}
        }
        $page=$this->get('/?sort=featured')->assertOk()->assertSee('Destacados');
        $this->assertSame(1,$page->viewData('publications')->total());
        $this->assertSame($offer->album_id,$page->viewData('publications')->first()->album_id);
        $this->assertSame(3,$this->get('/?sort=stores')->assertOk()->viewData('publications')->total());
        $shops=$page->viewData('partnerStores');
        $this->assertCount(7,$shops);
        $this->assertEqualsCanonicalizing(['CDManía','Viniloteca'],$shops->where('featured_link',true)->pluck('name')->all());
        $url=route('albums.rate',$offer->album_id);
        $response=$this->post($url,['stars'=>3])->assertRedirect();
        $this->withCookie('album_voter',$response->getCookie('album_voter')->getValue())->post($url,['stars'=>5])->assertRedirect();
        $this->assertDatabaseCount('album_ratings',1);
        $this->assertDatabaseHas('album_ratings',['album_id'=>$offer->album_id,'stars'=>5]);
    }
    public function test_home_features_real_published_discs_without_duplicate_album_formats_or_invented_discounts(): void {
        $offer=$this->catalogue();$offer->update(['image'=>'https://shop.example/cover.jpg']);
        $other=Store::create(['name'=>'Other','url'=>'https://other.example','platform'=>'shopify','active'=>true]);
        $copy=$offer->replicate();$copy->store_id=$other->id;$copy->save();
        $this->assertCount(0,$this->get('/')->viewData('featuredPublications'));
        for($i=0;$i<4;$i++){
            $store=Store::create(['name'=>'Extra '.$i,'url'=>'https://extra'.$i.'.example','platform'=>'shopify','active'=>true]);
            $extra=$offer->replicate();$extra->store_id=$store->id;$extra->save();
        }
        $duplicate=$copy->replicate();$duplicate->external_id='same-disc-another-listing';$duplicate->save();
        $hidden=$offer->replicate();$hidden->external_id='hidden';$hidden->availability='out_of_stock';$hidden->save();
        $response=$this->get('/')->assertOk()->assertSee('Encuentra tu disco')->assertSee('Destacados')->assertSee('turntable-light.webp');
        $featured=$response->viewData('featuredPublications');$this->assertCount(1,$featured);$this->assertSame($offer->album_id,$featured->first()->album_id);
        $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());$xp=new \DOMXPath($dom);
        $this->assertSame(1,$xp->query('//h1')->length);$this->assertSame(1,$xp->query('//input[@id="home-query"]')->length);
        $this->assertSame(0,$xp->query('//span[@class="cover-discount"]')->length);
        $this->assertSame(1,$xp->query('//a[contains(@class,"featured-card")]')->length);
        $this->assertStringContainsString('6 tiendas',$xp->query('//a[contains(@class,"featured-card")]')->item(0)->textContent);
        $filtered=$this->get('/?q=Artist')->assertOk();$this->assertCount(0,$filtered->viewData('featuredPublications'));
    }
}
