<?php
namespace App\Services;
use App\Models\{Offer,DiscogsRun};
use Illuminate\Support\Facades\{DB,Cache};

class DiscogsArtistProcessor {
    private function save(object $item,array $state):bool {
        DB::table('discogs_run_items')->where('id',$item->id)->update(['progress'=>json_encode($state),'next_attempt_at'=>null]);return false;
    }
    private function finish(object $item,Offer $offer,array $decision):bool {
        DB::transaction(function()use($item,$offer,$decision){
            $fresh=Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();$fresh->load('album');
            $original=$fresh->album_id;
            if(app(CatalogIdentity::class)->fingerprint($fresh)!==app(CatalogIdentity::class)->fingerprint($offer)||$fresh->image!==$offer->image)$decision=['status'=>'changed','reason'=>'La publicación cambió durante el análisis; requiere revisión manual.'];
            $previous=DB::table('discogs_identifications')->where('offer_id',$fresh->id)->first();
            if($previous&&in_array($previous->status,['confirmed','reverted'])){$decision=['status'=>'skipped','reason'=>'La publicación ya fue confirmada o revertida; se conserva su identificación.'];}
            elseif($decision['status']==='confirmed')$decision['mapping']=app(CatalogIdentity::class)->confirm($fresh,$decision);
            app(DiscogsEnrichment::class)->finish($item,$fresh,$decision,$original,true);
        });return true;
    }
    public function advance(object $item,DiscogsRun $run):bool {
        $service=app(DiscogsEnrichment::class);$offer=Offer::with('album')->find($item->offer_id);
        if(!$offer){$service->completeItem($item);return true;}
        $previous=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();
        if($previous&&in_array($previous->status,['confirmed','reverted']))return $this->finish($item,$offer,['status'=>'skipped','reason'=>'Identificación ya confirmada o revertida; se conserva.']);
        if($offer->excluded_reason||!in_array($offer->format,['cd','vinyl']))return $this->finish($item,$offer,['status'=>'skipped','reason'=>'El producto dejó de ser apto o no tiene formato CD/vinilo.']);
        $state=$item->progress?json_decode($item->progress,true):[];$identity=app(CatalogIdentity::class);$options=$run->options??[];
        $state+=['fingerprint'=>$identity->fingerprint($offer),'image'=>$offer->image,'search_step'=>0,'details'=>[]];
        if($state['fingerprint']!==$identity->fingerprint($offer)||$state['image']!==$offer->image)return $this->finish($item,$offer,['status'=>'changed','reason'=>'Cambió la publicación o su portada; requiere revisión manual.']);
        if(empty($state['token'])){
            $data=app(DiscogsReview::class)->search($offer,false,$state['search_step'],$options['artist']??null);
            if($data['fallback']){$state['search_step']=$data['next_step'];return $this->save($item,$state);}
            if(!$data['candidates'])return $this->finish($item,$offer,['status'=>'not_found','reason'=>'Sin candidatos en el formato de la tienda; pendiente de revisión manual.']);
            $state['token']=$data['review_token'];$state['candidates']=$data['candidates'];$state['total']=$data['total'];return $this->save($item,$state);
        }
        if(!Cache::has('discogs:review:'.$state['token'])){
            unset($state['token'],$state['candidates'],$state['comparison']);$state['details']=[];
            return $this->save($item,$state);
        }
        if(empty($state['comparison']['complete'])||($state['comparison']['algorithm']??null)!==DiscogsVisualMatch::VERSION){
            $state['comparison']=app(DiscogsCoverComparison::class)->advance($offer,$state['token']);return $this->save($item,$state);
        }
        $scores=collect($state['comparison']['results'])->keyBy('release_id');$minimum=DiscogsVisualMatch::level($options);
        $candidates=array_values(array_filter($state['candidates'],fn($c)=>isset($scores[$c['id']])&&in_array($scores[$c['id']]['level']??null,$minimum==='high'?['high']:['high','low'])));
        if(count($state['details'])<count($candidates)){
            $candidate=$candidates[count($state['details'])];$state['details'][]=app(DiscogsClient::class)->get('/releases/'.(int)$candidate['id']);return $this->save($item,$state);
        }
        $evaluated=[];$qualified=[];$hint=$options['artist']??null;
        foreach($state['details'] as $release){
            $evidence=app(DiscogsMatcher::class)->evaluate($offer,$release,'automatic',$hint);
            $evidence+=['cover_match'=>$scores[$release['id']]['level']??'unknown','cover_level'=>$minimum,'artist_hint'=>$hint,'comparison_algorithm'=>DiscogsVisualMatch::VERSION];
            $row=['release'=>$release,'evidence'=>$evidence];$evaluated[]=$row;
            if($evidence['cover_match']==='high'&&$evidence['accepted']&&!$evidence['format_mismatch']&&!$evidence['edition_conflicts'])$qualified[]=$row;
        }
        $summaries=array_map(fn($c)=>array_diff_key($c,array_flip(['image','thumbnail'])),$state['candidates']);
        if(count($qualified)!==1)return $this->finish($item,$offer,['status'=>'ambiguous','reason'=>count($qualified)>1?'Varias versiones tienen parecido alto y coinciden en identidad; requiere selección manual.':'No hay una coincidencia única con identidad, formato y parecido alto de portada; requiere revisión manual.','search_candidates'=>$summaries,'evidence'=>['cover_level'=>$minimum,'comparisons'=>$state['comparison']['results']]]);
        $winner=$qualified[0];$edition=$state['total']===1&&($winner['evidence']['barcode']||$winner['evidence']['catalog_number']);
        return $this->finish($item,$offer,['status'=>'confirmed','release'=>$winner['release'],'edition_confirmed'=>$edition,'evidence'=>$winner['evidence']+['release_id'=>$winner['release']['id'],'edition_confirmed'=>$edition,'automatic_selection'=>true,'manual_review_required'=>!$edition],
            'reason'=>$offer->reviewed?'Datos Discogs identificados; se conserva la clasificación manual existente.':($edition?'Artista, álbum y edición identificados automáticamente.':'Artista y álbum identificados automáticamente; referencia seleccionada, edición exacta sin confirmar.'),'candidates'=>$evaluated]);
    }
}
