<?php

namespace Tests\Feature;

use App\Models\{Store, ScrapeRun, User};
use App\Services\{CatalogImporter, MerchantXmlCatalog, StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MerchantXmlCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_registers_monophone_once_and_preserves_admin_changes(): void
    {
        $this->seed(\Database\Seeders\MonophoneSeeder::class);
        $store=Store::sole();
        $this->assertSame('merchant_xml',$store->platform);
        $this->assertEquals(6,$store->interval_hours);
        $this->assertSame(MerchantXmlCatalog::MONOPHONE,$store->merchant_feed_url);
        $store->update(['active'=>false,'interval_hours'=>24]);
        $this->seed(\Database\Seeders\MonophoneSeeder::class);
        $this->assertFalse(Store::sole()->active);
        $this->assertEquals(24,$store->fresh()->interval_hours);
    }

    private function item(string $id, string $type='VINILOS &gt; LP', string $condition='used', string $stock='in_stock'): string
    {
        return <<<XML
        <item><g:id>$id</g:id><title>NEW ORDER – Technique</title>
        <link>https://monophone.cl/productos/$id</link><g:product_type>$type</g:product_type>
        <g:shipping><g:price>1000 CLP</g:price></g:shipping>
        <g:price>18000 CLP</g:price><g:condition>$condition</g:condition>
        <g:availability>$stock</g:availability><g:brand>Factory</g:brand>
        <g:gtin>0198029936520</g:gtin><g:image_link>https://blob.monophone.cl/cover.webp</g:image_link>
        </item>
        XML;
    }

    private function rss(string $items): string
    {
        return '<rss xmlns:g="http://base.google.com/ns/1.0" version="2.0"><channel>'.$items.'</channel></rss>';
    }

    private function runFeed(Store $store, string $xml): ScrapeRun
    {
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('merchantXml')->once()->with(MerchantXmlCatalog::MONOPHONE)->andReturn($xml);
        $this->app->instance(StoreClient::class,$client);
        $run=ScrapeRun::create(['store_id'=>$store->id]);
        app(CatalogImporter::class)->run($run);
        return $run->refresh();
    }

    private function store(): Store
    {
        return Store::create(['name'=>'Monophone','url'=>'https://monophone.cl','platform'=>'merchant_xml',
            'currency'=>'CLP','merchant_feed_url'=>MerchantXmlCatalog::MONOPHONE,'logo_checked_at'=>now()]);
    }

    public function test_one_feed_imports_only_matching_music_and_tracks_existing_stock(): void
    {
        $store=$this->store();
        $items=$this->item('001').$this->item('2','CDS &gt; Digipack','new')
            .$this->item('3','CASSETTES').$this->item('4','Libros de vinilos')
            .$this->item('5','CD','refurbished').$this->item('6','CD','new','backorder')
            .$this->item('7','DVD').$this->item('8','CD','new','out_of_stock');
        $run=$this->runFeed($store,$this->rss($items));
        $this->assertSame('success',$run->status,$run->message);
        $this->assertEquals(2,$run->imported);
        $vinyl=$store->offers()->where('external_id','001')->firstOrFail();
        $cd=$store->offers()->where('external_id','2')->firstOrFail();
        $this->assertSame(['vinyl','used','NEW ORDER','Technique'],[$vinyl->format,$vinyl->condition,$vinyl->album->artist,$vinyl->album->title]);
        $this->assertSame(['cd','new'],[$cd->format,$cd->condition]);
        $this->assertSame('0198029936520',$vinyl->source_metadata['barcode']);
        $this->assertEquals(18000,$vinyl->price);
        $this->assertSame('https://blob.monophone.cl/cover.webp',$vinyl->image);
        $cd->update(['reviewed'=>true,'condition'=>'used']);
        $this->travel(1)->hour();
        $run=$this->runFeed($store,$this->rss(str_replace('in_stock','out_of_stock',$items)));
        $this->assertSame('success',$run->status,$run->message);
        $this->assertSame('out_of_stock',$vinyl->fresh()->availability);
        $this->assertSame('used',$cd->fresh()->condition);
        $this->assertSame(2,$store->offers()->count());
    }

    public function test_malformed_duplicate_empty_or_depleted_catalogue_preserves_offers(): void
    {
        $store=$this->store();
        $items=implode('',array_map(fn ($i)=>$this->item((string)$i),range(1,12)));
        $this->assertSame('success',$this->runFeed($store,$this->rss($items))->status);
        $last=$store->fresh()->last_success_at;
        $this->travel(1)->hour();
        $one=$this->item('1');
        foreach ([$this->rss(''),substr($this->rss($items),0,-8),$this->rss($one.$one),$this->rss($one),
            '<!DOCTYPE rss>'.$this->rss($items),str_replace('CLP','USD',$this->rss($items))] as $xml) {
            $this->assertSame('failed',$this->runFeed($store,$xml)->status);
            $this->assertTrue($last->eq($store->fresh()->last_success_at));
            $this->assertSame(12,$store->offers()->whereNull('missing_since')->where('checked_at','<=',$last)->count());
        }
    }

    public function test_atom_alternate_namespace_sale_and_another_domain(): void
    {
        $xml=<<<XML
        <feed xmlns="http://www.w3.org/2005/Atom" xmlns:m="http://base.google.com/ns/1.0">
        <entry><id>urn:demo</id><m:id>xy</m:id><title>Band - Album</title><link href="https://shop.example/album"/>
        <m:price>22.50 USD</m:price><m:sale_price>19.99 USD</m:sale_price><m:condition>new</m:condition>
        <m:availability>in stock</m:availability><m:product_type>Music &gt; Vinyl Records</m:product_type></entry></feed>
        XML;
        $items=app(MerchantXmlCatalog::class)->parse($xml,'https://shop.example','USD');
        $this->assertSame('xy',$items[0]['id']);
        $this->assertEquals(19.99,$items[0]['price']);
        $this->assertSame('vinyl',$items[0]['source']['declared_primary_format']);
    }

    public function test_admin_can_register_monophone_and_other_feeds_require_a_url(): void
    {
        $this->actingAs(User::factory()->create());
        $client=\Mockery::mock(StoreClient::class);
        $client->shouldReceive('validateUrl')->andReturn(['93.184.215.14']);
        $this->app->instance(StoreClient::class,$client);
        $this->get(route('stores.create'))->assertOk()->assertSee('Google Merchant Center')->assertSee('merchant_feed_url');
        $data=['name'=>'Monophone','url'=>'https://monophone.cl','currency'=>'CLP','platform'=>'merchant_xml','interval_hours'=>6,'active'=>1];
        $this->post(route('stores.store'),$data)->assertSessionHasNoErrors();
        $this->assertSame(MerchantXmlCatalog::MONOPHONE,Store::firstOrFail()->merchant_feed_url);
        $data['url']='https://shop.example';
        $this->post(route('stores.store'),$data)->assertSessionHasErrors('merchant_feed_url');
        $this->post(route('stores.store'),$data+['merchant_feed_url'=>'https://shop.example/feed.xml'])->assertSessionHasNoErrors();
    }
}
