<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Queue,DB};
use App\Models\{Store,ScrapeRun,Offer};
use App\Jobs\ScrapeStore;
use App\Services\{PrestashopCatalog,StoreClient,CatalogImporter,StockAvailabilityVerifier};
class PrestashopCatalogTest extends TestCase {
    use RefreshDatabase;
    protected function setUp():void {parent::setUp();config(['scraping.prestashop_pause_us'=>0]);}
    private function title(int $id,bool $cd=false):string {return 'Artist - Album '.$id.($cd?' (CD)':' (Vinilo)');}
    private function listing(array $ids,int $total=1,int $page=1,int $collection=0,bool $stock=true):string {
        $html='<h1><span class="heading-counter">Hay '.$total.' productos.</span></h1><ul class="product_list grid">';
        foreach($ids as $id){$title=$this->title($id,$collection===1);$html.='<li class="ajax_block_product"><a class="product-name" href="https://elevenstore.cl/elevenstore/inicio/'.$id.'-album.html" title="'.$title.'">Truncado...</a><a class="product_img_link"><img src="https://elevenstore.cl/elevenstore/'.$id.'-home_default/cover.jpg"></a><p class="product-desc">UPC: 075596065412</p><div class="content_price"><span class="product-price">$ 34.900</span><span class="old-price">$ 49.900</span></div><span class="availability">'.($stock?'En stock':'Agotado').'</span></li>';}
        $html.='</ul>';if($page*60<$total)$html.='<a rel="next" href="/elevenstore/'.($collection===0?'22-vinilos':'21-cd').'?n=60&amp;p='.($page+1).'">Siguiente</a>';return $html;
    }
    private function detail(int $id,int $quantity=2,bool $cd=false,bool $backorder=false):string {
        return '<h1>'.$this->title($id,$cd).'</h1><input id="product_page_product_id" value="'.$id.'"><img id="bigpic" src="https://elevenstore.cl/elevenstore/'.$id.'-large_default/cover.jpg"><div id="short_description_content">UPC: 075596065412<br>Formato: '.($cd?'CD':'Vinilo').'</div><span id="our_price_display">$ 34.900</span><meta itemprop="priceCurrency" content="CLP"><span id="quantityAvailable">'.$quantity.'</span><link itemprop="availability" href="https://schema.org/InStock"><script>var productHasAttributes = false; var productAvailableForOrder = true; var allowBuyWhenOutOfStock = '.($backorder?'true':'false').'; var quantitiesDisplayAllowed = true; var secure_key = "DO-NOT-STORE";</script>';
    }
    private function store():Store {$this->artisan('stores:add-elevenstore')->assertSuccessful();return Store::firstOrFail();}
    public function test_connection_reset_reuses_the_saved_elevenstore_page(): void {
        Queue::fake();
        $store=$this->store();
        $store->update(['next_page'=>35,'cycle_started_at'=>now(),'logo_checked_at'=>now()]);
        $run=ScrapeRun::create(['store_id'=>$store->id,'status'=>'failed','imported'=>1087,'current_page'=>35,
            'started_at'=>now(),'finished_at'=>now(),'message'=>'cURL error 56: Recv failure',
            'continuation_state'=>['prestashop_collection'=>1,'prestashop_page'=>2]]);
        $this->assertTrue(app(\App\Services\ScrapeDispatcher::class)->dispatch($store));
        $this->assertSame('queued',$run->fresh()->status);
        $this->assertSame(1,$store->runs()->count());
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('html')->once()->with(PrestashopCatalog::URL,'/21-cd',['n'=>60,'p'=>2])
            ->andThrow(new \Illuminate\Http\Client\ConnectionException('cURL error 56: Recv failure'));
        $this->app->instance(StoreClient::class,$client);
        app(CatalogImporter::class)->run($run->fresh());
        $run->refresh();
        $this->assertSame('queued',$run->status);
        $this->assertEquals(1087,$run->imported);
        $this->assertEquals(35,$store->fresh()->next_page);
        $this->assertSame(2,$run->continuation_state['prestashop_page']);
        $this->assertSame(1,$run->continuation_state['connection_retries']);
    }
    public function test_listing_preserves_full_titles_prices_and_rejects_partial_or_foreign_pages():void {
        $catalog=app(PrestashopCatalog::class);$batch=$catalog->listing($this->listing([43]),0,1);
        $this->assertSame($this->title(43),$batch['products'][0]['title']);$this->assertSame(34900,$batch['products'][0]['price']);$this->assertFalse($batch['has_next']);
        $fullEllipsis=str_replace('title="'.$this->title(43).'"','title="Artist - Album..."',$this->listing([43]));
        $this->assertSame('Artist - Album...',$catalog->listing($fullEllipsis,0,1)['products'][0]['title']);
        foreach([$this->listing([43],61),str_replace('/elevenstore/22-vinilos?n=60&amp;p=2','https://other.example/22-vinilos?n=60&amp;p=2',$this->listing(range(1,60),61)),'<html>Access denied</html>'] as $html){
            try {$catalog->listing($html,0,1);$this->fail('Expected invalid page');}catch(\RuntimeException $e){$this->assertNotEmpty($e->getMessage());}
        }
    }
    public function test_detail_reads_real_quantities_and_never_uses_cart_tokens_or_old_prices():void {
        $catalog=app(PrestashopCatalog::class);$product=$catalog->listing($this->listing([43]),0,1)['products'][0];
        $p=$catalog->detail($this->detail(43),$product);$this->assertSame(2,$p['source']['reported_stock_quantity']);$this->assertSame('in_stock',$p['availability']);$this->assertSame('075596065412',$p['source']['barcode']);
        $this->assertStringContainsString('large_default',$p['image']);$this->assertStringNotContainsString('DO-NOT-STORE',json_encode($p));
        $this->assertSame('out_of_stock',$catalog->detail($this->detail(43,0),$product)['availability']);$this->assertSame('backorder',$catalog->detail($this->detail(43,0,false,true),$product)['availability']);
        $unreported=$catalog->detail(str_replace('quantitiesDisplayAllowed = true','quantitiesDisplayAllowed = false',$this->detail(43)),$product);$this->assertNull($unreported['source']['reported_stock_quantity']);
        foreach([str_replace('productHasAttributes = false','productHasAttributes = true',$this->detail(43)),$this->detail(44),str_replace('content="CLP"','content="USD"',$this->detail(43))] as $html){
            try{$catalog->detail($html,$product);$this->fail('Expected invalid product');}catch(\RuntimeException $e){$this->assertNotEmpty($e->getMessage());}
        }
    }
    public function test_registration_is_idempotent_and_detects_root_url_duplicates():void {
        Queue::fake();$this->artisan('stores:add-elevenstore',['--scrape'=>true])->assertSuccessful();$this->artisan('stores:add-elevenstore',['--scrape'=>true])->assertSuccessful();
        $this->assertDatabaseCount('stores',1);$this->assertDatabaseCount('scrape_runs',1);Queue::assertPushed(ScrapeStore::class,1);
        Store::first()->update(['url'=>'https://www.elevenstore.cl','platform'=>'woocommerce']);$this->artisan('stores:add-elevenstore')->assertFailed();$this->assertDatabaseCount('stores',1);
    }
    public function test_import_chains_pages_and_categories_and_only_finishes_after_both():void {
        Queue::fake();$store=$this->store();$client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('html')->andReturnUsing(function($base,$path,$query=[]) {
            if($path==='/22-vinilos')return ($query['p']===1)?$this->listing(range(1,60),61):$this->listing([61],61,2);
            if($path==='/21-cd')return $this->listing([1001],1,1,1);
            preg_match('~/inicio/(\d+)-~',$path,$m);return $this->detail((int)$m[1],2,(int)$m[1]>1000);
        });$this->app->instance(StoreClient::class,$client);$run=ScrapeRun::create(['store_id'=>$store->id]);$importer=app(CatalogImporter::class);
        (new ScrapeStore($run->id))->handle($importer);$this->assertSame('queued',$run->fresh()->status);$this->assertSame(60,$run->fresh()->imported);$this->assertNull($store->fresh()->last_success_at);
        (new ScrapeStore($run->id))->handle($importer);$this->assertSame(1,$run->fresh()->continuation_state['prestashop_collection']);
        (new ScrapeStore($run->id))->handle($importer);$this->assertSame('success',$run->fresh()->status);$this->assertSame(62,$run->fresh()->imported);$this->assertDatabaseCount('offers',62);Queue::assertPushed(ScrapeStore::class,2);
        $this->assertSame(61,Offer::where('format','vinyl')->count());$this->assertSame(1,Offer::where('format','cd')->count());$this->assertSame('unknown',Offer::first()->condition);$this->assertSame(2,Offer::first()->stock_quantity);
    }
    public function test_incomplete_following_page_does_not_mark_previous_products_missing():void {
        Queue::fake();$store=$this->store();$client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('html')->andReturnUsing(function($base,$path,$query=[]){if($path==='/22-vinilos')return $query['p']===1?$this->listing(range(1,60),61):'<html>Error</html>';preg_match('~/inicio/(\d+)-~',$path,$m);return $this->detail((int)$m[1]);});
        $this->app->instance(StoreClient::class,$client);$run=ScrapeRun::create(['store_id'=>$store->id]);$importer=app(CatalogImporter::class);
        (new ScrapeStore($run->id))->handle($importer);(new ScrapeStore($run->id))->handle($importer);
        $this->assertSame('failed',$run->fresh()->status);$this->assertSame(60,Offer::whereNull('missing_since')->where('availability','in_stock')->count());$this->assertSame(0,DB::table('offer_events')->where('type','possible_sale')->count());
    }
    public function test_stock_verification_uses_product_page_and_quantity():void {
        $store=$this->store();$offer=Offer::create(['store_id'=>$store->id,'external_id'=>'43','title'=>'Disc','format'=>'vinyl','condition'=>'unknown','url'=>PrestashopCatalog::URL.'/inicio/43-album.html','price'=>34900,'currency'=>'CLP','availability'=>'in_stock']);
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('html')->once()->with(PrestashopCatalog::URL,'/inicio/43-album.html',[],false)->andReturn($this->detail(43,0));$this->app->instance(StoreClient::class,$client);
        $this->assertSame('out_of_stock',app(StockAvailabilityVerifier::class)->verify($offer));
    }
    public function test_repeated_products_between_pages_cannot_finish_the_catalogue():void {
        Queue::fake();$store=$this->store();$client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('html')->andReturnUsing(function($base,$path,$query=[]){
            if($path==='/22-vinilos')return $query['p']===1?$this->listing(range(1,60),61):$this->listing([1],61,2);
            preg_match('~/inicio/(\d+)-~',$path,$m);return $this->detail((int)$m[1]);
        });
        $this->app->instance(StoreClient::class,$client);$run=ScrapeRun::create(['store_id'=>$store->id]);$importer=app(CatalogImporter::class);
        (new ScrapeStore($run->id))->handle($importer);(new ScrapeStore($run->id))->handle($importer);
        $this->assertSame('failed',$run->fresh()->status);$this->assertNull($store->fresh()->last_success_at);
        $this->assertSame(60,Offer::whereNull('missing_since')->count());
        $this->assertSame(0,DB::table('offer_events')->where('type','possible_sale')->count());
    }
}
