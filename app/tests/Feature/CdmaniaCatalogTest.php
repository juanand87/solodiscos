<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Queue};
use App\Jobs\ScrapeStore;
use App\Models\{Album,Offer,ScrapeRun,Store,User};
use App\Services\{CatalogImporter,CdmaniaCatalog,ProductNormalizer,StockAvailabilityVerifier,StoreClient};
class CdmaniaCatalogTest extends TestCase {
    use RefreshDatabase;
    private function product(int $number=1,array $changes=[]):array{return array_replace([
        'id'=>sprintf('10000000-0000-4000-8000-%012d',$number),'slug'=>'album--'.$number,'title'=>'30','artist'=>'Adele','album'=>'30','format'=>'CD','condition'=>'new','stock'=>3,
        'price'=>12000,'salePrice'=>null,'status'=>'active','deletedAt'=>null,'images'=>['https://images.example/cover.jpg'],'categories'=>[['name'=>'CD','slug'=>'cd']],'formats'=>[['name'=>'CD']],'genres'=>[['name'=>'Pop']],
        'sku'=>'123456789012','shortDescription'=>'Formato: CD','description'=>'Descripción pública.','vendor'=>['id'=>CdmaniaCatalog::VENDOR,'smtpPassword'=>'never-copy-this','spotifyClientSecret'=>'never-copy-this'],'privateNotes'=>'never-copy-this',
    ],$changes);}
    private function store():Store{return Store::create(['name'=>'CDManía','url'=>CdmaniaCatalog::URL,'platform'=>'cdmania','currency'=>'CLP','default_condition'=>'unknown','logo_checked_at'=>now()]);}
    private function client(array $products):void{
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->with(CdmaniaCatalog::API,'/api/products',['vendorId'=>CdmaniaCatalog::VENDOR,'limit'=>100,'offset'=>0],true)->andReturn(['products'=>$products,'total'=>count($products),'limit'=>100,'offset'=>0]);
        $this->app->instance(StoreClient::class,$client);
    }
    private function import(Store $store,array $products):ScrapeRun{
        $this->client($products);$run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);return $run->fresh();
    }
    public function test_import_uses_structured_identity_condition_price_and_quantity_without_private_payload():void{
        $store=$this->store();$store->update(['currency'=>'USD']);$normalizer=app(ProductNormalizer::class);$album=Album::create(['artist'=>'Adele','title'=>'30','match_key'=>$normalizer->key('Adele','30')]);
        $run=$this->import($store,[$this->product(1,['salePrice'=>10000]),$this->product(2,['format'=>'Vinilo','condition'=>'used','categories'=>[['name'=>'Vinilos','slug'=>'vinilos']]]),$this->product(3,['stock'=>0])]);
        $this->assertSame('success',$run->status,$run->message);$this->assertDatabaseCount('offers',2);
        $cd=$store->offers()->where('format','cd')->firstOrFail();$this->assertSame($album->id,$cd->album_id);$this->assertSame('new',$cd->condition);$this->assertEquals(10000,$cd->price);$this->assertSame(3,$cd->stock_quantity);$this->assertSame('reported',$cd->stock_quantity_source);
        $this->assertSame('CLP',$cd->currency);$this->assertStringStartsWith('https://cdmania.cl/productos/',$cd->url);$this->assertStringNotContainsString('never-copy-this',json_encode($cd->source_metadata));$this->assertArrayNotHasKey('vendor',$cd->source_metadata);
        $this->assertSame('used',$store->offers()->where('format','vinyl')->firstOrFail()->condition);
    }
    public function test_stock_reductions_sold_out_and_restock_are_recorded_without_duplicate_initial_sales():void{
        $store=$this->store();$this->import($store,[$this->product()]);$this->assertSame(0,DB::table('offer_events')->where('type','possible_sale')->count());
        $this->import($store,[$this->product(1,['stock'=>1])]);$this->assertEquals(2,DB::table('offer_events')->where('type','possible_sale')->sum('units'));
        $this->import($store,[$this->product(1,['stock'=>0])]);$this->assertSame(0,$store->offers()->available()->count());$this->assertEquals(3,DB::table('offer_events')->where('type','possible_sale')->sum('units'));$this->assertSame(1,DB::table('offer_events')->where('type','out_of_stock')->count());
        $this->import($store,[$this->product(1,['stock'=>2])]);$this->assertSame(1,$store->offers()->available()->count());$this->assertSame(1,DB::table('offer_events')->where('type','restocked')->count());
    }
    public function test_invalid_incomplete_or_wrong_vendor_response_never_unpublishes_existing_offers():void{
        $store=$this->store();$this->import($store,[$this->product()]);$offer=$store->offers()->first();$offer->update(['checked_at'=>now()->subHour()]);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->andReturn(['products'=>[],'total'=>10,'offset'=>0,'limit'=>100]);$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);$this->assertSame('failed',$run->fresh()->status);$this->assertNull($offer->fresh()->missing_since);$this->assertSame('in_stock',$offer->fresh()->availability);
        $run=$this->import($store,[$this->product(1,['vendor'=>['id'=>'different-vendor']])]);$this->assertSame('failed',$run->status);$this->assertNull($offer->fresh()->missing_since);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->andThrow(new \RuntimeException('HTTP 500: private-error-body'));$this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);$this->assertSame('failed',$run->fresh()->status);$this->assertStringNotContainsString('private-error-body',$run->fresh()->message);$this->assertNull($offer->fresh()->missing_since);
    }
    public function test_pagination_is_vendor_scoped_and_checks_page_offsets_and_repeated_ids():void{
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->with(CdmaniaCatalog::API,'/api/products',['vendorId'=>CdmaniaCatalog::VENDOR,'limit'=>100,'offset'=>100],true)->andReturn(['products'=>[$this->product()],'total'=>101,'offset'=>100,'limit'=>100]);
        $batch=(new CdmaniaCatalog($client))->page(CdmaniaCatalog::URL,2);$this->assertFalse($batch['has_next']);$this->assertCount(1,$batch['products']);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->andReturn(['products'=>[$this->product(),$this->product()],'total'=>2,'offset'=>0,'limit'=>100]);
        $this->expectException(\RuntimeException::class);$this->expectExceptionMessage('repitió identificadores');(new CdmaniaCatalog($client))->page(CdmaniaCatalog::URL,1);
    }
    public function test_unknown_stock_does_not_fabricate_reported_quantities_and_other_formats_stay_unpublished():void{
        $store=$this->store();$run=$this->import($store,[$this->product(1,['stock'=>null]),$this->product(2,['stock'=>'invalid']),$this->product(3,['type'=>'book','format'=>'Libro','categories'=>[['name'=>'Libros']]])]);
        $this->assertSame('success',$run->status,$run->message);$known=$store->offers()->where('external_id',$this->product()['id'])->firstOrFail();$this->assertSame(1,$known->stock_quantity);$this->assertSame('estimated',$known->stock_quantity_source);
        $this->assertSame(1,$store->offers()->available()->count());$this->assertNotNull($store->offers()->where('external_id',$this->product(3)['id'])->value('excluded_reason'));
    }
    public function test_cd_bundles_include_the_audio_disc_and_cassettes_are_excluded_even_with_a_cd_category():void{
        $store=$this->store();$run=$this->import($store,[$this->product(1,['title'=>'Demi Lovato - Dont Forget','format'=>'CD, DVD','categories'=>[['name'=>'CD'],['name'=>'DVD']]]),$this->product(2,['title'=>'Greatest CD Hits','format'=>'Cassette'])]);
        $this->assertSame('success',$run->status,$run->message);$this->assertSame(1,$store->offers()->available()->count());
        $cd=$store->offers()->where('external_id',$this->product()['id'])->firstOrFail();$this->assertSame('cd',$cd->format);$this->assertNull($cd->excluded_reason);
        $cassette=$store->offers()->where('external_id',$this->product(2)['id'])->firstOrFail();$this->assertNotNull($cassette->excluded_reason);
    }
    public function test_registration_is_repeatable_and_does_not_queue_duplicates():void{
        Queue::fake();$this->artisan('stores:add-cdmania',['--scrape'=>true])->assertSuccessful();$this->artisan('stores:add-cdmania',['--scrape'=>true])->assertSuccessful();
        $this->assertDatabaseCount('stores',1);$this->assertDatabaseCount('scrape_runs',1);Queue::assertPushed(ScrapeStore::class,1);
        $this->assertSame(CdmaniaCatalog::LOGO,Store::first()->logo_url);
    }
    public function test_specific_platform_rejects_other_domains_and_accepts_cdmania_in_admin():void{
        $this->actingAs(User::factory()->create());$client=\Mockery::mock(StoreClient::class);$client->shouldReceive('validateUrl')->with(CdmaniaCatalog::URL)->once()->andReturn(['203.0.113.1']);$this->app->instance(StoreClient::class,$client);
        $data=['name'=>'CDManía','url'=>'https://www.cdmania.cl','platform'=>'cdmania','currency'=>'CLP','default_condition'=>'unknown','interval_hours'=>48,'active'=>1];
        $this->post(route('stores.store'),$data)->assertRedirect(route('admin'))->assertSessionHasNoErrors();$this->assertSame(CdmaniaCatalog::URL,Store::first()->url);
        $data['url']='https://different.example';$this->post(route('stores.store'),$data)->assertSessionHasErrors('url');$this->assertDatabaseCount('stores',1);
    }
    public function test_missing_stock_verification_uses_the_same_public_product_api():void{
        $store=$this->store();$this->import($store,[$this->product()]);$offer=$store->offers()->first();
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->once()->with(CdmaniaCatalog::API,'/api/products/'.$offer->external_id,[],false)->andReturn($this->product(1,['stock'=>0]));$this->app->instance(StoreClient::class,$client);
        $this->assertSame('out_of_stock',app(StockAvailabilityVerifier::class)->verify($offer));
    }
}
