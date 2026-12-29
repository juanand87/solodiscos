<?php

namespace Tests\Feature;

use App\Models\{Offer, ScrapeRun, Store};
use App\Services\{BigStoreCatalog, CatalogImporter, StoreClient};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BigStoreCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_batches_resume_in_order_and_only_publish_confirmed_stock(): void
    {
        config(['scraping.transport'=>'http','scraping.jumpseller_pause_us'=>0]);
        $base = BigStoreCatalog::URL;
        $client = \Mockery::mock(StoreClient::class)->makePartial();
        $client->shouldReceive('validateUrl')->with($base)->andReturn(['1.1.1.1']);
        $this->app->instance(StoreClient::class,$client);
        $visited = [];
        $interrupted = false;
        Http::fake(function ($request) use (&$visited,&$interrupted) {
            $path = parse_url($request->url(),PHP_URL_PATH);
            if ($path==='/index.cgi/musica/') {
                parse_str(parse_url($request->url(),PHP_URL_QUERY),$query);
                $page = (int)$query['pagina'];
                $format = $query['formato'];
                $visited[] = [$format,$page];
                if ($format==='vinilo' && $page===2 && !$interrupted) {
                    $interrupted = true;
                    throw new \Illuminate\Http\Client\ConnectionException('Corte de prueba');
                }
                $id = $format==='vinilo' ? $page : 3;
                $next = $id===1 ? '<li><a href="?tpl=filtro&amp;pagina=2&amp;formato=vinilo">2</a></li>' : '';
                return Http::response('<ul><li><span class="current">'.$page.'</span></li>'.$next.'</ul>'
                    .'<div class="caja-productos"><form><input name="p" value="'.$id.'"></form>'
                    .'<h4><a href="/index.cgi/musica/disco-'.$id.'.html">Título abreviado</a></h4></div>');
            }
            preg_match('/disco-(\d+)\.html$/',$path,$matches);
            $id = (int)$matches[1];
            $format = $id===3 ? 'CD-Audio' : 'Vinilo';
            $stock = $id===2 ? 'Agregar al carrito' : 'En stock';
            return Http::response('<h3 class="titulo-producto">Artista: Álbum '.$id.' <span>'.$format.'</span></h3>'
                .'<div class="interiorproducto-der"><ul><li>Artista: <a>Artista</a></li></ul>'
                .'<ul class="producto-precio"><li>Precio:<strong>$19.900</strong></li></ul>'
                .'<form><input name="p" value="'.$id.'"></form><p>'.$stock.'</p></div>');
        });
        $store = Store::create(['name'=>'BigStore','url'=>$base,'platform'=>'bigstore','active'=>true,'currency'=>'CLP','logo_checked_at'=>now()]);
        $run = ScrapeRun::create(['store_id'=>$store->id]);
        app(CatalogImporter::class)->run($run);
        $this->assertSame('queued',$run->fresh()->status,$run->fresh()->message);
        $this->assertSame(2,$run->fresh()->continuation_state['bigstore_page']);
        app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('queued',$run->fresh()->status,$run->fresh()->message);
        $this->assertSame(2,$run->fresh()->continuation_state['bigstore_page']);
        $this->assertSame(1,$run->fresh()->continuation_state['connection_retries']);
        app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('queued',$run->fresh()->status,$run->fresh()->message);
        $this->assertSame(1,$run->fresh()->continuation_state['bigstore_collection']);
        app(CatalogImporter::class)->run($run->fresh());
        $this->assertSame('success',$run->fresh()->status,$run->fresh()->message);
        $this->assertSame([['vinilo',1],['vinilo',2],['vinilo',2],['cd-audio',1]],$visited);
        $this->assertSame(['cd','vinyl'],Offer::available()->orderBy('format')->pluck('format')->all());
        $this->assertDatabaseMissing('offers',['external_id'=>'2']);
    }
}
