<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Store,Offer,ScrapeRun};
use App\Services\{StoreClient,CatalogImporter};

class ShopifyCollectionsTest extends TestCase {
    use RefreshDatabase;
    public function test_kind_of_blue_uses_collection_and_explicit_vinyl_condition(): void {
        $product=['title'=>'Artista - Disco','product_type'=>'Vinilo','tags'=>['Reacondicionado']];
        $vinyl=\App\Services\KindOfBlueCatalog::source('lp',$product,[]);
        $this->assertSame('vinyl',$vinyl['declared_primary_format']);
        $this->assertSame('used',$vinyl['kindofblue_condition']);
        $this->assertNull(\App\Services\KindOfBlueCatalog::source('lp',array_replace($product,['tags'=>[]]),[]));
        $this->assertNull(\App\Services\KindOfBlueCatalog::source('cds-nuevos',['product_type'=>'DVD'],[]));
        $this->assertSame('new',\App\Services\KindOfBlueCatalog::source('cds-nuevos',['product_type'=>'CD'],[])['kindofblue_condition']);
        $this->assertSame('used',\App\Services\KindOfBlueCatalog::source('cds-reacondicionados',['product_type'=>'CD'],[])['kindofblue_condition']);
    }
    private function store(): Store { return Store::create(['name'=>'La Tienda Nacional','url'=>'https://latiendanacional.cl','platform'=>'shopify','currency'=>'CLP','logo_checked_at'=>now()]); }
    private function product(int $id,string $title,string $type='VINILO',bool $available=true): array {
        return ['title'=>$title,'product_type'=>$type,'handle'=>'disco-'.$id,'variants'=>[['id'=>$id,'title'=>'Default Title','price'=>'29990','available'=>$available,'sku'=>'SKU'.$id]]];
    }
    public function test_hitway_imports_only_music_collections_and_resumes_after_rate_limit(): void {
        $store=$this->store();
        $store->update(['name'=>'Hitway','url'=>'https://hitway.cl']);
        $client=\Mockery::mock(StoreClient::class);
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        $collections=[
            'longplay'=>['vinyl','new','VINILO'],
            '12-maxi-singles-nuevo'=>['vinyl','new',"12'' MAXI SINGLE"],
            'vinilo-de-epoca-long-play'=>['vinyl','used','VINILO USADO'],
            'vinilo-de-epoca-12-maxi-singles'=>['vinyl','used','12” MAXI SINGLE USADO'],
            'vinilo-de-epoca-7-singles'=>['vinyl','used','7” SINGLE USADO'],
            'cd'=>['cd','new','CD'],
            'cd-usado'=>['cd','used','CD USADO'],
            'cd-single-usado'=>['cd','used','CD SINGLE USADO'],
        ];
        $id=0;
        foreach ($collections as $slug=>[$format,$condition,$suffix]) {
            $args=[$store->url,"/collections/$slug/products.json",['limit'=>100,'page'=>1],false];
            if ($slug==='12-maxi-singles-nuevo') {
                $client->shouldReceive('get')->with(...$args)->once()->ordered()->andThrow(new \RuntimeException('La tienda respondió HTTP 429.'));
            }
            $items=[$this->product(++$id,"ARTISTA - DISCO | $suffix",'')];
            if ($slug==='cd') {
                $items[]=$this->product(91,'ARTISTA - VIDEO | DVD','DVD');
                $items[]=$this->product(92,'ARTISTA - CINTA | CASSETTE','');
                $items[]=$this->product(93,'LIBRO - BIOGRAFÍA','Libro');
                $items[]=$this->product(94,'ARTISTA - OTRO | VINILO','');
            }
            $client->shouldReceive('get')->with(...$args)->once()->ordered()->andReturn(['products'=>$items]);
        }
        app(CatalogImporter::class)->run($run);
        $this->assertSame('queued',$run->refresh()->status);
        $this->assertEquals(1,$store->fresh()->shopify_collection);
        $this->assertSame(1,$run->continuation_state['connection_retries']);
        app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('success',$run->refresh()->status);
        $this->assertEquals(8,$run->imported);
        $this->assertSame(8,$store->offers()->count());
        $id=0;
        foreach ($collections as $slug=>[$format,$condition]) {
            $offer=$store->offers()->where('external_id',(string)++$id)->firstOrFail();
            $this->assertSame([$format,$condition,$slug],[$offer->format,$offer->condition,$offer->source_metadata['collection']]);
            $this->assertSame('DISCO',$offer->album->title);
        }
    }
    public function test_only_configured_music_collections_are_imported_and_suffixes_do_not_split_albums(): void {
        $store=$this->store();$client=\Mockery::mock(StoreClient::class);
        Offer::create(['store_id'=>$store->id,'external_id'=>'3','title'=>'CONGRESO - POR AMOR AL VIENTO','format'=>'cd','currency'=>'CLP','availability'=>'in_stock','url'=>'https://latiendanacional.cl/products/disco-3','checked_at'=>now()]);
        $client->shouldReceive('get')->withArgs(fn($base,$path,$q)=>$path==='/collections/vinilos/products.json')->once()->andReturn(['products'=>[$this->product(1,'CONGRESO - POR AMOR AL VIENTO (LP) | VINILO'),$this->product(2,'(PREVENTA) LOS PRISIONEROS - BOX SET (3LP) | VINILO')]]);
        $client->shouldReceive('get')->withArgs(fn($base,$path,$q)=>$path==='/collections/cds/products.json')->once()->andReturn(['products'=>[$this->product(3,'CONGRESO - POR AMOR AL VIENTO (CD) | CD','CD',false),$this->product(4,'Libro - Música CD','LIBRO')]]);
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('success',$run->fresh()->status);
        $vinyl=Offer::where('external_id','1')->firstOrFail();$cd=Offer::where('external_id','3')->firstOrFail();
        $this->assertSame($vinyl->album_id,$cd->album_id);$this->assertSame('POR AMOR AL VIENTO',$vinyl->album->title);
        $this->assertTrue($vinyl->isPublished());$this->assertFalse($cd->isPublished());
        $preorder=Offer::where('external_id','2')->firstOrFail();$this->assertSame('LOS PRISIONEROS',$preorder->album->artist);$this->assertSame('preorder',$preorder->availability);
        $this->assertNotNull(Offer::where('external_id','4')->firstOrFail()->excluded_reason);
        $this->assertEquals(0,$store->fresh()->shopify_collection);
    }
    public function test_cds_failure_keeps_cursor_and_resumes_without_hiding_existing_stock(): void {
        $store=$this->store();$client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('get')->withArgs(fn($base,$path,$q)=>$path==='/collections/vinilos/products.json')->once()->andReturn(['products'=>[$this->product(1,'ARTISTA - ALBUM (LP) | VINILO')]]);
        $client->shouldReceive('get')->withArgs(fn($base,$path,$q)=>$path==='/collections/cds/products.json')->once()->andThrow(new \RuntimeException('HTTP 503'));
        $this->app->instance(StoreClient::class,$client);$run=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($run);
        $this->assertSame('failed',$run->fresh()->status);$this->assertEquals(1,$store->fresh()->shopify_collection);$this->assertSame(1,Offer::available()->count());
        $client=\Mockery::mock(StoreClient::class);$client->shouldReceive('get')->withArgs(fn($base,$path,$q)=>$path==='/collections/cds/products.json' && $q['page']===1)->once()->andReturn(['products'=>[]]);
        $this->app->instance(StoreClient::class,$client);$retry=ScrapeRun::create(['store_id'=>$store->id]);app(CatalogImporter::class)->run($retry);
        $this->assertSame('success',$retry->fresh()->status);$this->assertEquals(0,$store->fresh()->shopify_collection);$this->assertSame(1,Offer::available()->count());
    }
}
