<?php
namespace App\Services;

use App\Models\Offer;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DiscogsReview {
    private function image(?string $url):?string {
        if(!$url||strlen($url)>3000)return null;
        $parts=parse_url($url);
        return ($parts['scheme']??'')==='https'&&($parts['host']??'')==='i.discogs.com'&&!isset($parts['user'])&&!isset($parts['pass'])&&!isset($parts['port'])?$url:null;
    }
    public function search(Offer $offer,bool $fallback=false,int $step=0,?string $artistHint=null,bool $artistOnly=false,int $candidateLimit=5,bool $albumReview=false,?string $manualQuery=null):array {
        $offer->load('album');$matcher=app(DiscogsMatcher::class);
        if(!$matcher->searchFormat($offer))throw ValidationException::withMessages(['format'=>'Primero indica CD o vinilo en la publicación de la tienda.']);
        $ids=app(ProductIdentifiers::class);
        $manualCode=$manualQuery===null?null:$ids->gtin($manualQuery);
        $queries=$manualQuery!==null
            ? [['type'=>'release','q'=>$matcher->withoutFormatLabels($manualQuery),'format'=>$matcher->searchFormat($offer)]]
            : $matcher->searchQueries($offer,$artistHint);
        if($manualCode!==null){
            $queries[0]['q']=preg_replace('/[\s-]+/u','',$manualQuery);
            $queries=[array_replace($queries[0],['barcode'=>$queries[0]['q']]),$queries[0]];
            unset($queries[0]['q']);
        }
        if($albumReview||$manualCode!==null){
            $expected=$matcher->expected($offer);
            $titles=array_filter([$expected['title'],$offer->album?->title,$offer->title]);
            $artist=$matcher->leadCredit($expected['artist']);
            $words=array_values(array_filter(explode(' ',$matcher->text($expected['title'])),fn($word)=>strlen($word)>=4));
            // Try separate title words so one retailer typo cannot hide the album.
            if($albumReview&&$artist&&count($words)>1)foreach([end($words),reset($words)] as $word){
                if(count($queries)>=5)break;
                $queries[]=['type'=>'release','artist'=>$artist,'release_title'=>$word,'format'=>$matcher->searchFormat($offer)];
            }
        }
        if($artistOnly){$artist=$artistHint??$matcher->expected($offer)['artist'];if($artist!=='')$queries[]=array_filter(['type'=>'release','artist'=>$matcher->artistName($artist),'format'=>$matcher->searchFormat($offer),'per_page'=>5]);}
        if($manualQuery===null&&isset($queries[0]['barcode'])){
            $lookup=array_replace($queries[0],['q'=>$queries[0]['barcode']]);
            unset($lookup['barcode']);
            array_splice($queries,1,0,[$lookup]);
            if($fallback)$step=2; // Legacy callers explicitly request the next title search.
        }elseif($fallback){$step=1;}
        $query=$queries[$step]??null;
        if(!$query)throw ValidationException::withMessages(['identity'=>'No hay otra variante de búsqueda. Revisa el artista y el título.']);
        if($manualQuery!==null&&($query['q']??$query['barcode'])==='')throw ValidationException::withMessages(['query'=>'Escribe el artista o el título del disco.']);
        $queryCode=$ids->gtin($query['barcode']??$query['q']??'');
        $storeCode=$queryCode!==null && isset($matcher->identifiers($offer)['barcodes'][$queryCode]);
        $query['per_page']=$candidateLimit;
        $data=app(DiscogsClient::class)->get('/database/search',$query);
        $candidates=[];
        foreach(array_slice($data['results']??[],0,$candidateLimit) as $result) {
            if(!empty($result['type'])&&$result['type']!=='release')continue;
            if(!in_array($matcher->searchFormat($offer),(array)($result['format']??[]),true))continue;
            $summary=app(DiscogsEnrichment::class)->searchCandidates([$result])[0]??null;if(!$summary)continue;
            $codes=$queryCode===null?[]:array_map(fn($code)=>$ids->gtin($code),$summary['barcodes']);
            $barcodeMatch=$queryCode!==null&&in_array($queryCode,$codes,true);
            if($albumReview||$manualCode!==null){
                $name=explode(' - ',$summary['title'],2);
                $album=explode(' = ',end($name),2)[0];
                $rank=0;
                foreach($titles as $title)$rank=max($rank,$matcher->albumTitleRank($title,$album));
                if(count($name)===2){
                    $credit=$matcher->artistName(explode(' = ',$name[0],2)[0]);
                    if($matcher->text($credit)===$matcher->text($expected['artist'])){
                        $rank=max($rank,$matcher->albumTitleRank($expected['title'],$matcher->compilationTitle($album,$credit)));
                    }
                    $fullStoreTitle=$matcher->text($matcher->artistName($matcher->title($offer->title)));
                    if($credit!=='' && $fullStoreTitle===$matcher->text($credit.' '.$album)){
                        $rank=max($rank,2);
                    }
                }
                if($barcodeMatch&&$storeCode)$rank+=3;
                if(!$rank&&$manualCode===null)continue;
                $summary['title_rank']=$rank;
            }
            $summary['image']=$this->image($result['cover_image']??null)??$this->image($result['thumb']??null);
            $summary['thumbnail']=$this->image($result['thumb']??null)??$summary['image'];$candidates[]=$summary;
        }
        if($albumReview||$manualCode!==null)usort($candidates,fn($a,$b)=>$b['title_rank']<=>$a['title_rank']);
        $exact=collect($candidates)->filter(fn($c)=>($c['title_rank']??0)>=3);
        $sameRecord=$exact->map(fn($c)=>$matcher->text($c['title']))->unique()->count()===1;
        $automaticId=$sameRecord?(int)$exact->first()['id']:null;
        $token=Str::random(40);$identity=app(CatalogIdentity::class);
        Cache::put('discogs:review:'.$token,['automatic_id'=>$automaticId,'offer_id'=>$offer->id,'fingerprint'=>$identity->fingerprint($offer),'store_image'=>$offer->image,'candidates'=>$candidates,'total'=>(int)($data['pagination']['items']??count($candidates))],now()->addHours(6));
        return ['automatic_id'=>$automaticId,'review_token'=>$token,'candidates'=>$candidates,'total'=>(int)($data['pagination']['items']??count($candidates)),
            'fallback'=>!$candidates&&isset($queries[$step+1]),'next_step'=>!$candidates&&isset($queries[$step+1])?$step+1:null,
            'next_search_step'=>isset($queries[$step+1])?$step+1:null,
            'format'=>$matcher->searchFormat($offer),'method'=>isset($query['barcode'])?'barcode':(isset($query['q'])?'general':'text')];
    }
    public function confirm(Offer $offer,string $token,int $releaseId,int $userId,bool $automatic=false):array {
        $snapshot=Cache::get('discogs:review:'.$token);$identity=app(CatalogIdentity::class);$matcher=app(DiscogsMatcher::class);
        if(!$snapshot||$snapshot['offer_id']!==$offer->id||!collect($snapshot['candidates'])->contains(fn($c)=>(int)$c['id']===$releaseId))throw ValidationException::withMessages(['candidate'=>'La selección venció o no corresponde a los candidatos mostrados. Busca nuevamente.']);
        if($snapshot['fingerprint']!==$identity->fingerprint($offer))throw ValidationException::withMessages(['offer'=>'La publicación cambió. Busca nuevamente antes de seleccionar.']);
        $release=app(DiscogsClient::class)->get('/releases/'.$releaseId);
        $format=$matcher->searchFormat($offer);
        if(!$format||!collect($release['formats']??[])->contains(fn($f)=>($f['name']??'')===$format)||(int)($release['id']??0)!==$releaseId||empty($release['artists'])||empty($release['title']))throw ValidationException::withMessages(['candidate'=>'La edición no coincide con el formato de la tienda o está incompleta. Elige otro candidato.']);
        if($automatic && (($snapshot['automatic_id']??null)!==$releaseId || !$matcher->evaluate($offer,$release,'barcode')['barcode'])){
            return ['manual_required'=>true];
        }
        $selection=$automatic?'Artista identificado automáticamente por código de barras.':'Artista seleccionado por administración.';
        DB::transaction(function()use($offer,$snapshot,$release,$releaseId,$identity,$matcher,$userId,$automatic,$selection){
            $offer=Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();$offer->load('album');
            if($snapshot['fingerprint']!==$identity->fingerprint($offer))throw ValidationException::withMessages(['offer'=>'La publicación cambió durante la consulta. Busca nuevamente.']);
            $previous=DB::table('discogs_identifications')->where('offer_id',$offer->id)->lockForUpdate()->first();
            $original=$previous?$previous->original_album_id:$offer->album_id;
            $originalIdentity=$previous?->original_identity??json_encode(['title'=>$offer->title,'format'=>$offer->format,'artist'=>$offer->album?->artist,'album'=>$offer->album?->title]);
            $evidence=$matcher->evaluate($offer,$release,$automatic?'barcode':'manual');
            $evidence['discogs_format']=$offer->format;$evidence['manual_selection']=!$automatic;$evidence['automatic_selection']=$automatic;$evidence['selected_by']=$userId;$evidence['selected_at']=now()->toIso8601String();$evidence['release_id']=$releaseId;
            // A reference identifies the artist; its album and edition are not
            // assigned to the store product in this workflow.
            $evidence['edition_confirmed']=false;$evidence['artist_only']=true;$evidence['scope']='artist_taxonomy';$evidence['manual_review_required']=false;
            $evidence['artist_discogs_id']=(int)($release['artists'][0]['id']??0);$evidence['artist_name']=implode(' / ',array_map(fn($a)=>$matcher->artistName($a['name']??''),$release['artists']));
            $taxonomy=app(DiscogsTaxonomy::class)->classify($offer,[$release],$evidence['artist_discogs_id'],$matcher->artistName($release['artists'][0]['name']??''));
            $evidence['taxonomy']=$taxonomy;
            $mapping=$identity->confirm($offer,['release'=>$release,'evidence'=>$evidence,'edition_confirmed'=>false,'artist_only'=>true]);
            app(DiscogsTaxonomy::class)->save($offer,$taxonomy);
            DB::table('discogs_identifications')->updateOrInsert(['offer_id'=>$offer->id],$mapping+[
                'original_album_id'=>$original,'fingerprint'=>$snapshot['fingerprint'],'lookup_key'=>app(DiscogsEnrichment::class)->lookupKey($offer),'status'=>'confirmed',
                'reason'=>$selection.' '.$taxonomy['reason'],
                'evidence'=>json_encode($evidence),'candidates'=>json_encode(array_map(fn($c)=>array_diff_key($c,array_flip(['image','thumbnail'])),$snapshot['candidates'])),
                'original_identity'=>$originalIdentity,'processed_at'=>now(),'created_at'=>$previous?->created_at??now(),'updated_at'=>now(),
            ]);
            $offer->update(['catalog_identity_id'=>DB::table('discogs_identifications')->where('offer_id',$offer->id)->value('id')]);
            $run=\App\Models\DiscogsRun::create(['mode'=>'single','status'=>'completed','duration_days'=>0,'total'=>1,'processed'=>1,'started_at'=>now(),'finished_at'=>now(),'options'=>['selected_by'=>$userId,'scope'=>'artist_taxonomy'],'message'=>$selection]);
            DB::table('discogs_run_items')->insert(['run_id'=>$run->id,'offer_id'=>$offer->id,'status'=>'done','attempts'=>0,'finished_at'=>now(),'result'=>json_encode(['status'=>'confirmed','reason'=>$selection.' '.$taxonomy['reason'],'artist_only'=>true,'artist_id'=>$evidence['artist_discogs_id'],'artist_name'=>$evidence['artist_name'],'edition_confirmed'=>false,'taxonomy'=>$taxonomy])]);
        });
        Cache::forget('discogs:review:'.$token);
        return ['message'=>'Artista guardado. Género y estilo se completan cuando la referencia corresponde al mismo álbum. Se conservan los datos de la tienda.'];
    }
}
