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
    public function search(Offer $offer,bool $fallback=false,int $step=0,?string $artistHint=null):array {
        $offer->load('album');$matcher=app(DiscogsMatcher::class);
        if(!$matcher->searchFormat($offer))throw ValidationException::withMessages(['format'=>'Primero indica CD o vinilo en la publicación de la tienda.']);
        $queries=$matcher->searchQueries($offer,$artistHint);$step=$fallback?1:$step;$query=$queries[$step]??null;
        if(!$query)throw ValidationException::withMessages(['identity'=>'No hay otra variante de búsqueda. Revisa el artista y el título.']);
        $data=app(DiscogsClient::class)->get('/database/search',$query);
        $candidates=[];
        foreach(array_slice($data['results']??[],0,5) as $result) {
            if(!empty($result['type'])&&$result['type']!=='release')continue;
            if(!in_array($matcher->searchFormat($offer),(array)($result['format']??[]),true))continue;
            $summary=app(DiscogsEnrichment::class)->searchCandidates([$result])[0]??null;if(!$summary)continue;
            $summary['image']=$this->image($result['cover_image']??null)??$this->image($result['thumb']??null);
            $summary['thumbnail']=$this->image($result['thumb']??null)??$summary['image'];$candidates[]=$summary;
        }
        $token=Str::random(40);$identity=app(CatalogIdentity::class);
        Cache::put('discogs:review:'.$token,['offer_id'=>$offer->id,'fingerprint'=>$identity->fingerprint($offer),'store_image'=>$offer->image,'candidates'=>$candidates,'total'=>(int)($data['pagination']['items']??count($candidates))],now()->addHours(6));
        return ['review_token'=>$token,'candidates'=>$candidates,'total'=>(int)($data['pagination']['items']??count($candidates)),
            'fallback'=>!$candidates&&isset($queries[$step+1]),'next_step'=>!$candidates&&isset($queries[$step+1])?$step+1:null,
            'format'=>$matcher->searchFormat($offer),'method'=>isset($query['barcode'])?'barcode':(isset($query['q'])?'general':'text')];
    }
    public function confirm(Offer $offer,string $token,int $releaseId,int $userId):array {
        $snapshot=Cache::get('discogs:review:'.$token);$identity=app(CatalogIdentity::class);$matcher=app(DiscogsMatcher::class);
        if(!$snapshot||$snapshot['offer_id']!==$offer->id||!collect($snapshot['candidates'])->contains(fn($c)=>(int)$c['id']===$releaseId))throw ValidationException::withMessages(['candidate'=>'La selección venció o no corresponde a los candidatos mostrados. Busca nuevamente.']);
        if($snapshot['fingerprint']!==$identity->fingerprint($offer))throw ValidationException::withMessages(['offer'=>'La publicación cambió. Busca nuevamente antes de seleccionar.']);
        $release=app(DiscogsClient::class)->get('/releases/'.$releaseId);
        $format=$matcher->searchFormat($offer);
        if(!$format||!collect($release['formats']??[])->contains(fn($f)=>($f['name']??'')===$format)||(int)($release['id']??0)!==$releaseId||empty($release['artists'])||empty($release['title']))throw ValidationException::withMessages(['candidate'=>'La edición no coincide con el formato de la tienda o está incompleta. Elige otro candidato.']);
        DB::transaction(function()use($offer,$snapshot,$release,$releaseId,$identity,$matcher,$userId){
            $offer=Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();$offer->load('album');
            if($snapshot['fingerprint']!==$identity->fingerprint($offer))throw ValidationException::withMessages(['offer'=>'La publicación cambió durante la consulta. Busca nuevamente.']);
            $previous=DB::table('discogs_identifications')->where('offer_id',$offer->id)->lockForUpdate()->first();
            $original=$previous?$previous->original_album_id:$offer->album_id;
            $originalIdentity=$previous?->original_identity??json_encode(['title'=>$offer->title,'format'=>$offer->format,'artist'=>$offer->album?->artist,'album'=>$offer->album?->title]);
            $evidence=$matcher->evaluate($offer,$release,'manual');
            $evidence['discogs_format']=$offer->format;$evidence['manual_selection']=true;$evidence['selected_by']=$userId;$evidence['selected_at']=now()->toIso8601String();$evidence['release_id']=$releaseId;
            // Choosing a reference confirms artist/album, not an exact pressing
            // when the store has not provided enough edition identifiers.
            $edition=$snapshot['total']===1&&($evidence['barcode']||$evidence['catalog_number'])&&!$evidence['edition_conflicts'];
            $evidence['edition_confirmed']=$edition;
            $mapping=$identity->confirm($offer,['release'=>$release,'evidence'=>$evidence,'edition_confirmed'=>$edition]);
            DB::table('discogs_identifications')->updateOrInsert(['offer_id'=>$offer->id],$mapping+[
                'original_album_id'=>$original,'fingerprint'=>$snapshot['fingerprint'],'lookup_key'=>app(DiscogsEnrichment::class)->lookupKey($offer),'status'=>'confirmed',
                'reason'=>$edition?'Identificación seleccionada por administración. Edición respaldada por identificador.':'Artista y álbum seleccionados por administración; edición exacta sin confirmar.',
                'evidence'=>json_encode($evidence),'candidates'=>json_encode(array_map(fn($c)=>array_diff_key($c,array_flip(['image','thumbnail'])),$snapshot['candidates'])),
                'original_identity'=>$originalIdentity,'processed_at'=>now(),'created_at'=>$previous?->created_at??now(),'updated_at'=>now(),
            ]);
            $offer->update(['catalog_identity_id'=>DB::table('discogs_identifications')->where('offer_id',$offer->id)->value('id')]);
            $run=\App\Models\DiscogsRun::create(['mode'=>'single','status'=>'completed','duration_days'=>0,'total'=>1,'processed'=>1,'started_at'=>now(),'finished_at'=>now(),'options'=>['selected_by'=>$userId],'message'=>'Identificación elegida en revisión individual.']);
            DB::table('discogs_run_items')->insert(['run_id'=>$run->id,'offer_id'=>$offer->id,'status'=>'done','attempts'=>0,'finished_at'=>now(),'result'=>json_encode(['status'=>'confirmed','reason'=>'Selección manual de administración.','release_id'=>$releaseId,'edition_confirmed'=>$edition])]);
        });
        Cache::forget('discogs:review:'.$token);
        return ['message'=>'Identificación guardada. Precio, stock y formato siguen siendo los de la tienda.'];
    }
}
