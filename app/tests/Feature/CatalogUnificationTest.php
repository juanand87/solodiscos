<?php

namespace Tests\Feature;

use App\Models\{Album,Offer,Store};
use App\Services\{AlbumUrl,CatalogDiscovery,ProductNormalizer};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogUnificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_artist_aliases_group_and_an_approved_album_keeps_offers_and_old_links(): void
    {
        $artist='Los Prisioneros';
        $title='La Cultura de la Basura';
        $oldArtist='Prisioneros, Los';
        $keep=Album::create(['artist'=>$artist,'title'=>$title,'match_key'=>hash('sha256','keep')]);
        $source=Album::create(['artist'=>$oldArtist,'title'=>$title.'; CD Simple','match_key'=>hash('sha256','source')]);
        $originalOfferTitle=$oldArtist.' - '.$source->title;
        $oldOffer=$this->offer($source,$originalOfferTitle);
        $this->offer($keep,$title);
        $this->offer($source,'Vinilo','vinyl');

        $directory=app(CatalogDiscovery::class);
        $legacyKey=substr(app(ProductNormalizer::class)->key($oldArtist,'__artist__'),0,16);
        $artistUrl=$directory->artistPath($artist);
        $this->get('/artistas/'.$legacyKey.'/prisioneros-los')->assertRedirect($artistUrl);
        $this->get($artistUrl)->assertOk()->assertViewHas('publications',fn ($page)=>$page->total()===3);
        $this->artisan('catalog:unify')->assertSuccessful();
        $this->assertSame($source->id,$oldOffer->fresh()->album_id);

        $this->artisan('catalog:unify',['--source'=>(string)$source->id,'--keep'=>(string)$keep->id])->assertSuccessful();
        $this->assertSame($keep->id,$oldOffer->fresh()->album_id);
        $this->assertSame($originalOfferTitle,$oldOffer->fresh()->title);
        $this->assertSame('used',$oldOffer->fresh()->condition);
        $this->get(AlbumUrl::route([$source,'cd']))->assertStatus(301)->assertRedirect(AlbumUrl::route([$keep,'cd']));
        $this->get($artistUrl)->assertOk()->assertViewHas('publications',fn ($page)=>$page->total()===2);
    }

    public function test_format_and_condition_are_parsed_before_cleaning_the_title(): void
    {
        $normalizer=app(ProductNormalizer::class);
        $result=$normalizer->parse('[CD] Prisioneros Los - La Cultura de la Basura; CD Doble 1era Edición usado');
        $this->assertSame('Los Prisioneros',$result['artist']);
        $this->assertSame('La Cultura de la Basura',$result['album']);
        $this->assertSame('cd',$result['format']);
        $this->assertSame('used',$result['condition']);
        $this->assertSame('Volumen 2',$normalizer->albumTitle('Volumen 2 [CD]'));
        $this->assertSame('Un Mundo Nuevo',$normalizer->albumTitle('Un Mundo Nuevo'));
    }

    private function offer(Album $album,string $title,string $format='cd'): Offer
    {
        $store=Store::create(['name'=>'Tienda','url'=>'https://'.uniqid().'.example','platform'=>'shopify','active'=>true]);
        return Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>uniqid(),
            'title'=>$title,'format'=>$format,'condition'=>'used','price'=>9900,'currency'=>'CLP',
            'availability'=>'in_stock','checked_at'=>now(),'url'=>$store->url.'/disc']);
    }
}
