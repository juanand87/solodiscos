<?php

namespace Tests\Feature;

use App\Models\{Offer, ScrapeRun, Store};
use App\Services\{CatalogImporter, JumpsellerCatalog, StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JumpsellerCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_completes_both_categories_without_publishing_preorders(): void
    {
        config(['scraping.jumpseller_pause_us' => 0]);
        $base = 'https://misticavinilos.cl';
        $store = Store::create(['name' => 'Mística Vinilos', 'url' => 'https://www.misticavinilos.cl', 'platform' => 'jumpseller', 'active' => true, 'currency' => 'CLP', 'logo_checked_at' => now()]);
        config(['scraping.transport' => 'http']);
        $client = \Mockery::mock(StoreClient::class)->makePartial();
        $client->shouldReceive('validateUrl')->with($base)->andReturn(['1.1.1.1']);
        Http::fake(function ($request) use ($base) {
            $this->assertSame('misticavinilos.cl', parse_url($request->url(), PHP_URL_HOST));
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/vinilos') return Http::response($this->listing(['lp', 'preventa-lp']));
            if ($path === '/cd') return Http::response($this->listing(['lp', 'preventa-lp', 'compact-disc']));
            $title = $path === '/preventa-lp' ? 'Artist - New Album (Preventa)' : 'Artist - Album';
            return Http::response('<script type="application/ld+json">'.json_encode([
                '@type' => 'Product', 'url' => $base.$path, 'name' => $title, 'sku' => '194397403312',
                'offers' => ['availability' => 'https://schema.org/InStock', 'price' => '19900.0', 'priceCurrency' => 'CLP'],
            ]).'</script>');
        });
        $this->app->instance(StoreClient::class, $client);
        $run = ScrapeRun::create(['store_id' => $store->id]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('queued', $run->fresh()->status, $run->fresh()->message);
        $this->assertNull($store->fresh()->last_success_at);
        $state = $run->fresh()->continuation_state;
        $state['jumpseller_ids'] = array_fill_keys(array_keys($state['jumpseller_ids']), true);
        $run->update(['continuation_state' => $state]);
        app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('success', $run->fresh()->status, $run->fresh()->message);
        $this->assertEquals(2, $run->fresh()->imported);
        $this->assertSame(['cd', 'vinyl'], Offer::available()->orderBy('format')->pluck('format')->all());
        $this->assertDatabaseMissing('offers', ['url' => $base.'/preventa-lp', 'availability' => 'in_stock']);
    }

    public function test_product_description_can_contain_raw_track_separators(): void
    {
        $url = 'https://www.vinilosbrieba.cl/slayer-praying-to-satan';
        $json = json_encode(['@type'=>'Product','url'=>$url,'name'=>'Slayer','description'=>'TRACKLIST',
            'offers'=>['price'=>27900,'priceCurrency'=>'CLP','availability'=>'InStock']]);
        $html = '<script type="application/ld+json">'.str_replace('TRACKLIST', "War Ensemble\tSouth Of Heaven\nRaining Blood", $json).'</script>';
        $product = app(JumpsellerCatalog::class)->parseDetail($html, $url);
        $this->assertSame('War Ensemble South Of Heaven Raining Blood', $product['description']);
        $this->assertSame('in_stock', $product['availability']);
    }

    public function test_listing_rejects_a_response_with_missing_cards(): void
    {
        $this->expectException(\RuntimeException::class);
        app(JumpsellerCatalog::class)->listing('https://music.example', '<p class="theme-filters__count">1-30 de 480 productos</p>', 1);
    }

    public function test_brieba_reads_used_vinyl_from_its_own_category_and_theme(): void
    {
        $base = 'https://www.vinilosbrieba.cl';
        $client = \Mockery::mock(StoreClient::class);
        $client->shouldReceive('html')->once()->with($base, '/usados', ['page'=>94])->andReturn(
            '<div class="category-pager"><div class="count"><span>94</span><span>de</span><span>94</span></div></div>'
            .'<div data-productid="21"><h4><a href="/disco">Disco</a></h4></div>'
        );
        $client->shouldReceive('productPages')->once()->with($base, ['/disco'])->andReturnUsing(function () use ($base) {
            yield '<script type="application/ld+json">'.json_encode(['@type'=>'Product','url'=>$base.'/disco','name'=>'Disco',
                'offers'=>['availability'=>'InStock','price'=>20000,'priceCurrency'=>'CLP']]).'</script>';
        });
        $page = (new JumpsellerCatalog($client))->page('https://vinilosbrieba.cl', 1, 94);
        $this->assertFalse($page['has_next']);
        $this->assertSame('Vinilo Usado', $page['products'][0]['metadata']);
        $this->assertSame(['Vinilos Usados'], $page['products'][0]['source']['categories']);
    }

    public function test_literal_backslash_in_description_preserves_stock_and_valid_escapes(): void
    {
        $url = 'https://misticavinilos.cl/disco';
        $json = '{"@type":"Product","url":"'.$url.'","name":"Disco \"77\"","description":"sello\música","offers":{"priceCurrency":"CLP","price":26900,"availability":"OutOfStock"}}';
        $product = app(JumpsellerCatalog::class)->parseDetail('<script type="application/ld+json">'.$json.'</script>', $url);
        $this->assertSame('Disco "77"', $product['title']);
        $this->assertSame('sello\música', $product['description']);
        $this->assertSame('out_of_stock', $product['availability']);
    }

    public function test_failed_detail_keeps_current_page_for_retry(): void
    {
        config(['scraping.transport' => 'http']);
        $base = 'https://misticavinilos.cl';
        $client = \Mockery::mock(StoreClient::class)->makePartial();
        $client->shouldReceive('validateUrl')->with($base)->andReturn(['1.1.1.1']);
        $this->app->instance(StoreClient::class, $client);
        Http::fake([
            $base.'/vinilos*' => Http::response($this->listing(['lp', 'other'])),
            $base.'/lp' => Http::response('<script type="application/ld+json">'.json_encode([
                '@type' => 'Product', 'url' => $base.'/lp', 'name' => 'Artist - Album',
                'offers' => ['availability' => 'InStock', 'price' => 19900, 'priceCurrency' => 'CLP'],
            ]).'</script>'),
            $base.'/other' => Http::response('', 404),
        ]);
        $store = Store::create(['name' => 'Mística', 'platform' => 'jumpseller', 'url' => $base, 'next_page' => 1]);
        $run = ScrapeRun::create(['store_id' => $store->id]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertEquals(1, $store->fresh()->next_page);
        $this->assertSame(0, $store->offers()->count());
        $this->assertStringContainsString('404', $run->fresh()->message);
    }

    public function test_connection_failure_retries_same_page_three_times(): void
    {
        $store = Store::create(['name'=>'Brieba','platform'=>'jumpseller','url'=>'https://www.vinilosbrieba.cl','next_page'=>22,'logo_checked_at'=>now()]);
        $run = ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>244,'continuation_state'=>['jumpseller_page'=>22]]);
        $this->mock(JumpsellerCatalog::class)->shouldReceive('page')->with($store->url,0,22)->times(4)
            ->andThrow(new \Illuminate\Http\Client\ConnectionException('cURL error 7'));
        foreach (['queued','queued','queued','failed'] as $status) {
            app(CatalogImporter::class)->run($run->fresh());
            $this->assertSame($status,$run->fresh()->status);
            $this->assertEquals(244,$run->fresh()->imported);
            $this->assertEquals(22,$store->fresh()->next_page);
        }
    }

    public function test_brieba_resumes_partial_overlap_but_stops_on_a_replayed_page(): void
    {
        $url = 'https://www.vinilosbrieba.cl';
        $store = Store::create(['name'=>'Brieba','platform'=>'jumpseller','url'=>$url,'next_page'=>233,'logo_checked_at'=>now()]);
        $state = ['jumpseller_collection'=>1,'jumpseller_page'=>38,'jumpseller_ids'=>[101=>1]];
        $run = ScrapeRun::create(['store_id'=>$store->id,'started_at'=>now(),'imported'=>2670,'continuation_state'=>$state]);
        $batch = ['category'=>'Vinilo','page_count'=>38,'has_next'=>false,'products'=>[['id'=>101]]];
        $mixed = $batch;
        $mixed['products'][] = ['id'=>102,'title'=>'Artist - Album','metadata'=>'Vinilo Usado','description'=>'',
            'url'=>$url.'/album','image'=>null,'price'=>10000,'currency'=>'CLP','availability'=>'in_stock','source'=>[]];
        $this->mock(JumpsellerCatalog::class)->shouldReceive('page')->twice()->andReturn($batch,$mixed);
        $importer = app(CatalogImporter::class);
        $importer->run($run);
        $this->assertSame('failed',$run->fresh()->status);
        $this->assertEquals(233,$store->fresh()->next_page);
        $importer->run($run->fresh());
        $this->assertSame('warning',$run->fresh()->status,$run->fresh()->message);
        $this->assertEquals(2671,$run->fresh()->imported);
        $this->assertEquals(1,$store->offers()->count());
    }

    private function listing(array $paths, int $id = 0): string
    {
        $count = count($paths);
        $html = "<p class='theme-filters__count'>1-$count de $count productos</p>";
        foreach ($paths as $path) {
            $id++;
            $html .= "<article class='product-block' data-product-id='$id'><a class='product-block__name' href='/$path'>Disco</a></article>";
        }
        return $html;
    }
}
