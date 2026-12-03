<?php
namespace App\Services;
use App\Models\{Offer,DiscogsRun};
use Illuminate\Support\Facades\DB;

class DiscogsArtistProcessor {
    private function save(object $item,array $state):bool {
        DB::table('discogs_run_items')->where('id',$item->id)->update(['progress'=>json_encode($state),'next_attempt_at'=>null]);return false;
    }
    private function finish(object $item,Offer $offer,array $decision):bool {
        DB::transaction(function()use($item,$offer,$decision){
            $fresh=Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();$fresh->load('album');
            $original=$fresh->album_id;
            $sourceChanged=app(CatalogIdentity::class)->fingerprint($fresh)!==app(CatalogIdentity::class)->fingerprint($offer);
            if($sourceChanged)$decision=['status'=>'changed','reason'=>'La publicación cambió durante el análisis; requiere revisión manual.'];
            $previous=DB::table('discogs_identifications')->where('offer_id',$fresh->id)->first();
            if($previous?->status==='reverted')$decision=['status'=>'skipped','reason'=>'La asociación fue revertida; se conserva.'];
            elseif(!$sourceChanged && isset($decision['local_category']) && $previous?->status!=='confirmed'){
                $decision=app(DiscCategory::class)->decision($fresh,$decision['local_category']);
            }
            elseif($previous?->status==='confirmed'){
                if($sourceChanged||isset($decision['local_category'])||$decision['status']==='skipped')$decision=['status'=>'skipped','reason'=>'Se conserva la identificación anterior; sin cambios en su clasificación.'];
                else{
                    $taxonomy=$decision['taxonomy']??app(DiscogsTaxonomy::class)->missing();
                    $evidence=json_decode($previous->evidence??'[]',true)?:[];$evidence['taxonomy']=$taxonomy;
                    $decision=['status'=>'confirmed','artist_only'=>(bool)($evidence['artist_only']??false),'taxonomy_only_update'=>true,'taxonomy'=>$taxonomy,'evidence'=>$evidence,
                        'reason'=>'Artista confirmado conservado. '.$taxonomy['reason']];
                    app(DiscogsTaxonomy::class)->save($fresh,$taxonomy);
                }
            }elseif($decision['status']==='confirmed'){
                $decision['mapping']=app(CatalogIdentity::class)->confirm($fresh,$decision);
                if(isset($decision['taxonomy']))app(DiscogsTaxonomy::class)->save($fresh,$decision['taxonomy']);
            }
            app(DiscogsEnrichment::class)->finish($item,$fresh,$decision,$original,true);
        });return true;
    }
    public function advance(object $item,DiscogsRun $run):bool {
        $service=app(DiscogsEnrichment::class);$offer=Offer::with('album')->find($item->offer_id);
        if(!$offer){$service->completeItem($item);return true;}
        $previous=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();
        $localCategory=json_decode($previous?->evidence??'{}',true)['local_category']??null;
        if($previous?->status==='reverted'||($previous?->status==='confirmed'&&($offer->discogs_taxonomy_checked_at||$localCategory)))return $this->finish($item,$offer,['status'=>'skipped','reason'=>'Identificación anterior conservada.']);
        if($offer->excluded_reason||!in_array($offer->format,['cd','vinyl']))return $this->finish($item,$offer,['status'=>'skipped','reason'=>'El producto dejó de ser apto o no tiene formato CD/vinilo.']);
        $categories=app(DiscCategory::class);
        if($previous?->status!=='confirmed' && ($category=$categories->detect($offer))){
            return $this->finish($item,$offer,['local_category'=>$category]);
        }
        $state=$item->progress?json_decode($item->progress,true):[];$identity=app(CatalogIdentity::class);$options=$run->options??[];
        $state+=['fingerprint'=>$identity->fingerprint($offer),'search_step'=>0,'details'=>[]];
        unset($state['token'],$state['image'],$state['comparison']);
        if($state['fingerprint']!==$identity->fingerprint($offer))return $this->finish($item,$offer,['status'=>'changed','reason'=>'Cambió la publicación; requiere revisión manual.']);
        if(!isset($state['candidates'])){
            $remaining=3-count($state['examined_ids']??[]);
            $data=app(DiscogsReview::class)->search($offer,false,$state['search_step'],$options['artist']??null,true,$remaining);
            if($data['fallback']){$state['search_step']=$data['next_step'];return $this->save($item,$state);}
            if(!$data['candidates'] && $previous?->status!=='confirmed' && $categories->missingArtist($offer)){
                return $this->finish($item,$offer,['local_category'=>'Varios']);
            }
            if(!$data['candidates'])return $this->finish($item,$offer,['status'=>'not_found','reason'=>'Sin candidatos en el formato de la tienda; pendiente de revisión manual.']);
            $state['candidates']=$data['candidates'];$state['total']=$data['total'];$state['next_search_step']=$data['next_search_step']??null;return $this->save($item,$state);
        }
        $state['candidates']=array_slice($state['candidates'],0,3-count($state['examined_ids']??[]));
        $state['details']=array_slice($state['details'],0,count($state['candidates']));
        $loaded=array_merge(array_column($state['details'],'id'),$state['examined_ids']??[]);
        foreach($state['candidates'] as $candidate)if(!in_array((int)$candidate['id'],$loaded)){
            $state['details'][]=app(DiscogsClient::class)->get('/releases/'.(int)$candidate['id']);
            $loaded[]=(int)$candidate['id'];
            if(array_diff(array_column($state['candidates'],'id'),$loaded))return $this->save($item,$state);
            break;
        }
        $evaluated=[];$artists=[];$hint=$options['artist']??null;
        foreach($state['details'] as $release){
            foreach($release['artists']??[] as $artist){
                if(empty($artist['id'])||empty($artist['name']))continue;
                $single=$release;$single['artists']=[$artist];
                $evidence=app(DiscogsMatcher::class)->evaluate($offer,$single,'artist-only',$hint??$artist['name']);
                $evaluated[]=['release'=>$single,'evidence'=>$evidence];
                if($evidence['artist_score']<.90||$evidence['format_mismatch'])continue;
                $rank=[$evidence['title_score'],$evidence['barcode'],$evidence['catalog_number']??false,$evidence['artist_score']];
                $id=(int)$artist['id'];
                if(!isset($artists[$id])||$rank>$artists[$id]['rank'])$artists[$id]=['release'=>$single,'evidence'=>$evidence,'rank'=>$rank];
            }
        }
        $summaries=array_map(fn($c)=>array_diff_key($c,array_flip(['image','thumbnail'])),$state['candidates']);
        if(!$artists&&count($loaded)<3&&isset($state['next_search_step'])){$state['examined_ids']=$loaded;$state['search_step']=$state['next_search_step'];unset($state['candidates'],$state['next_search_step']);$state['details']=[];return $this->save($item,$state);}
        if($previous?->status==='confirmed'){
            $known=json_decode($previous->evidence??'[]',true)?:[];$reference=count($artists)===1?reset($artists):null;
            $id=(int)($known['artist_discogs_id']??$reference['release']['artists'][0]['id']??0);$name=$known['artist_name']??$offer->album?->artist??'';
            $taxonomy=app(DiscogsTaxonomy::class)->classify($offer,isset($artists[$id])?[$artists[$id]['release']]:[],$id,$name);
            return $this->finish($item,$offer,['status'=>'confirmed','taxonomy'=>$taxonomy]);
        }
        if(!$artists && $categories->missingArtist($offer)){
            return $this->finish($item,$offer,['local_category'=>'Varios']);
        }
        if(count($artists)!==1)return $this->finish($item,$offer,['status'=>'ambiguous','reason'=>count($artists)>1?'Los candidatos corresponden a artistas diferentes con nombres similares; requiere revisión manual.':'No se pudo confirmar el artista con los datos de la tienda; requiere revisión manual.','search_candidates'=>$summaries,'evidence'=>['scope'=>'artist_only']]);
        $winner=reset($artists);$artist=$winner['release']['artists'][0];
        $winner['evidence']['accepted']=true;
        $taxonomy=app(DiscogsTaxonomy::class)->classify($offer,[$winner['release']],(int)$artist['id'],app(DiscogsMatcher::class)->artistName($artist['name']));
        return $this->finish($item,$offer,['status'=>'confirmed','artist_only'=>true,'release'=>$winner['release'],'edition_confirmed'=>false,
            'taxonomy'=>$taxonomy,'evidence'=>$winner['evidence']+['artist_only'=>true,'scope'=>'artist_taxonomy','artist_discogs_id'=>(int)$artist['id'],'artist_name'=>app(DiscogsMatcher::class)->artistName($artist['name']),'edition_confirmed'=>false,'automatic_selection'=>true,'manual_review_required'=>false,'taxonomy'=>$taxonomy],
            'reason'=>'Artista identificado y normalizado. '.$taxonomy['reason'],'candidates'=>$evaluated]);
    }
}
