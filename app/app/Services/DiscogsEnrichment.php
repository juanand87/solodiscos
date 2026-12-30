<?php
namespace App\Services;
use App\Models\{Offer,DiscogsRun,ApiIntegration};
use Illuminate\Support\Facades\{DB,Cache};

class DiscogsEnrichment {
    public function eligible() {
        return Offer::whereNull('excluded_reason')->whereIn('format',['cd','vinyl','unknown'])->whereNotExists(fn($q)=>$q->selectRaw('1')->from('discogs_identifications')->whereColumn('offer_id','offers.id'));
    }
    public function start(?array $ids=null,int $days=30,bool $discs=false,string $artistFilter=''):DiscogsRun {
        $artistFilter=$discs ? trim($artistFilter) : '';
        if ($ids!==null || $artistFilter!=='') $days=0;
        return DB::transaction(function()use($ids,$days,$discs,$artistFilter){
            ApiIntegration::where('provider','discogs')->lockForUpdate()->firstOrFail();
            if(DiscogsRun::whereIn('mode',['catalogue','selection'])->whereIn('status',['running','paused'])->exists())throw new \RuntimeException('Ya existe un recorrido activo o pausado. Continúalo o finalízalo antes de crear otro.');
            $run=DiscogsRun::create(['options'=>['disc_scan'=>$discs,'artist_filter'=>$artistFilter],'status'=>'running','mode'=>$ids===null?'catalogue':'selection','duration_days'=>$days,'started_at'=>now(),'message'=>'Recorrido preparado; esperando al proceso de identificación.']);
            $query=$discs ? app(DiscogsDiscScan::class)->eligible($artistFilter) : $this->eligible();
            if($ids!==null)$query->whereIn('offers.id',$ids);
            // Snapshot directly in SQL: no 110,000-model collection in PHP memory.
            DB::table('discogs_run_items')->insertUsing(['run_id','offer_id','status'],$query->selectRaw('? as run_id, offers.id, ? as status',[$run->id,'pending'])->toBase());
            $run->update(['total'=>DB::table('discogs_run_items')->where('run_id',$run->id)->count()]);
            if(!$run->total)$run->update(['status'=>'completed','finished_at'=>now(),'message'=>'No hay publicaciones pendientes de identificar.']);
            return $run;
        });
    }
    public function tick(int $seconds=40):int {
        $deadline=microtime(true)+$seconds;$processed=0;
        while(microtime(true)<$deadline) {
            $setting=ApiIntegration::discogs();if(!$setting->enabled)break;
            $run=DiscogsRun::whereIn('mode',['artist','incoming','selection','catalogue'])
                ->where('status','running')
                ->orderByRaw("CASE mode WHEN 'artist' THEN 0 WHEN 'incoming' THEN 1 ELSE 2 END")
                ->orderBy('id')->first();
            if(!$run)break;
            // Filtered runs created before the change can still have a 30-day target.
            $artistScan=($run->options['disc_scan']??false) && filled($run->options['artist_filter']??null);
            if($run->mode==='catalogue' && !$artistScan) {
                $elapsed=max(0,now()->timestamp-$run->started_at->timestamp-$run->paused_seconds);
                $due=min($run->total,1+(int)floor($run->total*$elapsed/max(1,$run->duration_days*86400)));
                if($run->processed>=$due){$run->update(['message'=>'Pausa programada para distribuir el recorrido en '.$run->duration_days.' días.']);break;}
            }
            $item=DB::table('discogs_run_items')->where('run_id',$run->id)->where('status','pending')->orderBy('id')->first();
            if(!$item){$run->update(['status'=>'completed','finished_at'=>now(),'message'=>'Recorrido completado. Los casos ambiguos conservan su información original.']);break;}
            $next=max($setting->next_request_at?->timestamp??0,$item->next_attempt_at?\Carbon\Carbon::parse($item->next_attempt_at)->timestamp:0);
            $wait=$next-now()->timestamp;
            if($wait>0){if($wait>5 || microtime(true)+$wait>=$deadline)break;sleep($wait);continue;}
            $run->update(['heartbeat_at'=>now(),'message'=>'Identificando publicación '.$item->offer_id.' · '.$run->processed.' de '.$run->total.' terminadas.']);
            try {if($this->step($item))$processed++;}
            catch(DiscogsWait $e) {
                DB::table('discogs_run_items')->where('id',$item->id)->update(['next_attempt_at'=>now()->addSeconds($e->seconds)]);
                $run->update(['message'=>$e->getMessage()]);break;
            }catch(\Throwable $e) {
                $attempts=$item->attempts+1;
                if($attempts>=5){$offer=Offer::find($item->offer_id);if($offer)$this->finish($item,$offer,['status'=>'error','reason'=>'Se agotaron cinco reintentos. Se conserva la publicación original.']);else $this->completeItem($item);$processed++;}
                else DB::table('discogs_run_items')->where('id',$item->id)->update(['attempts'=>$attempts,'next_attempt_at'=>now()->addSeconds(min(3600,60*2**($attempts-1)))]);
                $run->update(['message'=>'Consulta interrumpida. Se guardó el avance y se reintentará con pausa.']);break;
            }
        }
        return $processed;
    }
    public function startDirect(array $ids):DiscogsRun {
        return DB::transaction(function()use($ids){
            ApiIntegration::where('provider','discogs')->lockForUpdate()->firstOrFail();
            $run=DiscogsRun::create(['mode'=>'manual','status'=>'running','duration_days'=>0,'started_at'=>now(),'message'=>'Preparado para procesar únicamente la selección desde esta pantalla.']);
            $query=$this->eligible()->whereIn('offers.id',$ids);
            DB::table('discogs_run_items')->insertUsing(['run_id','offer_id','status'],$query->selectRaw('? as run_id, offers.id, ? as status',[$run->id,'pending'])->toBase());
            $run->update(['total'=>DB::table('discogs_run_items')->where('run_id',$run->id)->count()]);
            if(!$run->total)$run->update(['status'=>'completed','finished_at'=>now(),'message'=>'La selección ya está procesada o no tiene publicaciones aptas.']);
            return $run;
        });
    }
    public function directState(DiscogsRun $run):array {
        $run->refresh();
        $item=DB::table('discogs_run_items')->where('run_id',$run->id)->where('status','pending')->orderBy('id')->first();
        $setting=ApiIntegration::discogs();
        $next=max($setting->next_request_at?->timestamp??0,$item?->next_attempt_at?\Carbon\Carbon::parse($item->next_attempt_at)->timestamp:0);
        return ['id'=>$run->id,'status'=>$run->status,'total'=>$run->total,'processed'=>$run->processed,'message'=>$run->message,
            'retry_after'=>max(1,$next-now()->timestamp),'enabled'=>(bool)$setting->enabled,'current_offer_id'=>$item?->offer_id,
            'results'=>DB::table('discogs_run_items as i')->join('discogs_identifications as d','d.offer_id','=','i.offer_id')->where('i.run_id',$run->id)->where('i.status','done')->select('d.offer_id','d.status','d.reason')->orderByDesc('i.id')->limit(100)->get()->all()];
    }
    public function advanceDirect(DiscogsRun $run):array {
        $run->refresh();
        if(!in_array($run->mode,['manual','artist']))throw new \RuntimeException('Este recorrido no es una selección manual.');
        $state=$this->directState($run);
        if($run->status!=='running'||!$state['enabled']||$state['retry_after']>1)return $state;
        $item=DB::table('discogs_run_items')->where('run_id',$run->id)->where('status','pending')->orderBy('id')->first();
        if(!$item){$run->update(['status'=>'completed','finished_at'=>now(),'message'=>'Selección completada.']);return $this->directState($run);}
        $run->update(['heartbeat_at'=>now(),'message'=>'Analizando publicación '.$item->offer_id.' · '.$run->processed.' de '.$run->total.' terminadas.']);
        // One persisted stage per HTTP request, at most one external call. Never
        // drain the background queue or sleep through rate limits in a web request.
        try {$this->step($item);}
        catch(DiscogsWait $e){DB::table('discogs_run_items')->where('id',$item->id)->update(['next_attempt_at'=>now()->addSeconds($e->seconds)]);$run->update(['message'=>$e->getMessage()]);}
        catch(\Throwable $e){
            $attempts=$item->attempts+1;
            if($attempts>=5){$offer=Offer::find($item->offer_id);if($offer)$this->finish($item,$offer,['status'=>'error','reason'=>'Se agotaron cinco reintentos; se conserva la identidad original.']);else $this->completeItem($item);}
            else DB::table('discogs_run_items')->where('id',$item->id)->update(['attempts'=>$attempts,'next_attempt_at'=>now()->addSeconds(min(3600,60*2**($attempts-1)))]);
            DiscogsRun::whereKey($run->id)->update(['message'=>'Consulta interrumpida. El avance se conserva para reintentar con pausa.']);
        }
        return $this->directState($run);
    }
    public function lookupKey(Offer $offer):string {
        $matcher=app(DiscogsMatcher::class);$expected=$matcher->expected($offer);
        $ids=$matcher->identifiers($offer);$barcodes=array_keys($ids['barcodes']);sort($barcodes);
        return hash('sha256',json_encode([$matcher->text($expected['artist']),$matcher->text($expected['title']),$offer->format,$barcodes,$matcher->text($ids['catalog_number'])],JSON_UNESCAPED_UNICODE));
    }
    private function step(object $item):bool {
        $run=DiscogsRun::findOrFail($item->run_id);
        if(in_array($run->mode,['artist','incoming']))return app(DiscogsArtistProcessor::class)->advance($item,$run);
        if($run->options['disc_scan']??false)return app(DiscogsDiscScan::class)->advance($item,$this);
        $offer=Offer::with('album')->find($item->offer_id);
        if(!$offer){$this->completeItem($item);return true;}
        if(DB::table('discogs_identifications')->where('offer_id',$offer->id)->exists()){$this->completeItem($item);return true;}
        $matcher=app(DiscogsMatcher::class);$identity=app(CatalogIdentity::class);
        if($offer->excluded_reason || !in_array($offer->format,['cd','vinyl','unknown'])){$this->finish($item,$offer,['status'=>'skipped','reason'=>'La publicación dejó de ser apta para identificación musical.']);return true;}
        $progress=$item->progress?json_decode($item->progress,true):[];
        if(!$progress) {
            $ids=$matcher->identifiers($offer);
            if($ids['barcodes']||$ids['catalog_number']) {
                $known=DB::table('discogs_identifications')->where('lookup_key',$this->lookupKey($offer))->where('status','confirmed')->whereNotNull('catalog_album_id')->first();
                if($known) {
                    DB::transaction(function()use($known,$offer,$item){
                        $publicId=DB::table('catalog_albums')->where('id',$known->catalog_album_id)->value('public_album_id');
                        $original=$offer->album_id;$mapping=['catalog_album_id'=>$known->catalog_album_id,'catalog_edition_id'=>$known->catalog_edition_id,'resolved_album_id'=>$offer->reviewed?$offer->album_id:$publicId];
                        if(!$offer->reviewed && $mapping['resolved_album_id'])$offer->update(['album_id'=>$mapping['resolved_album_id']]);
                        $this->finish($item,$offer,['status'=>'confirmed','reason'=>'Identificación local reutilizada: mismos identificadores, artista, álbum y formato.','evidence'=>json_decode($known->evidence??'{}',true),'mapping'=>$mapping],$original);
                    });return true;
                }
            }
            $progress=['fingerprint'=>$identity->fingerprint($offer),'query'=>$matcher->query($offer),'details'=>[]];
            if(empty($progress['query']['artist'])&&empty($progress['query']['barcode'])&&empty($progress['query']['catno'])){$this->finish($item,$offer,['status'=>'ambiguous','reason'=>'Sin artista ni identificador fiable; se conserva la identidad local.']);return true;}
        }
        if($progress['fingerprint']!==$identity->fingerprint($offer)){$this->finish($item,$offer,['status'=>'changed','reason'=>'La tienda modificó la identidad durante el análisis.']);return true;}
        if(!isset($progress['ids'])) {
            if($matcher->searchFormat($offer))$progress['query']['format']=$matcher->searchFormat($offer);
            $data=app(DiscogsClient::class)->get('/database/search',$progress['query']);
            $results=$data['results']??[];
            if(!$results) {
                $queries=$matcher->searchQueries($offer);$index=array_search($progress['query'],$queries,true);
                $next=($index===false?0:$index)+1;
                if(isset($queries[$next])){$progress['query']=$queries[$next];$progress['fallback']=true;$this->saveProgress($item,$progress);return false;}
            }
            $progress['total']=(int)($data['pagination']['items']??count($results));
            $progress['ids']=array_values(array_filter(array_unique(array_map('intval',array_column(array_slice($results,0,5),'id'))),fn($id)=>$id>0));
            $progress['method']=isset($progress['query']['barcode'])?'barcode':(isset($progress['query']['catno'])?'catalog_number':'text');
            $this->saveProgress($item,$progress);
            if(!$progress['ids']){$this->finish($item,$offer,['status'=>'not_found','reason'=>'No se encontraron coincidencias en Discogs.']);return true;}
            if($progress['total']>5){$candidates=$this->searchCandidates($results);$this->finish($item,$offer,['status'=>'ambiguous','reason'=>'Discogs encontró '.$progress['total'].' candidatos. Se muestran hasta cinco sin confirmar una edición ni modificar el catálogo.','evidence'=>['search_total'=>$progress['total'],'displayed'=>count($candidates),'details_checked'=>false],'search_candidates'=>$candidates]);return true;}
            return false;
        }
        if(count($progress['details'])<count($progress['ids'])) {
            $id=$progress['ids'][count($progress['details'])];$detail=app(DiscogsClient::class)->get('/releases/'.$id);
            // Do not persist marketplace information, user data, images or price suggestions.
            $progress['details'][]=array_intersect_key($detail,array_flip(['id','title','artists','master_id','formats','year','country','labels','identifiers','genres','styles']));
            $this->saveProgress($item,$progress);return false;
        }
        $decision=$matcher->decide($offer,$progress['details'],$progress['method'],$progress['total']);
        DB::transaction(function()use($decision,$offer,$item){
            $original=$offer->album_id;
            if($decision['status']==='confirmed')$decision['mapping']=app(CatalogIdentity::class)->confirm($offer,$decision);
            $this->finish($item,$offer,$decision,$original);
        });return true;
    }
    public function saveProgress(object $item,array $progress):void {
        DB::table('discogs_run_items')->where('id',$item->id)->update(['progress'=>json_encode($progress,JSON_INVALID_UTF8_SUBSTITUTE),'next_attempt_at'=>null]);
    }
    public function searchCandidates(array $results):array {
        $candidates=[];
        foreach(array_slice($results,0,5) as $result) {
            $id=(int)($result['id']??0);if($id<1)continue;
            $candidates[]=['id'=>$id,'title'=>(string)($result['title']??'Sin título'),'master_id'=>$result['master_id']??null,
                'format'=>$result['format']??[],'year'=>$result['year']??null,'country'=>$result['country']??null,
                'catalog_number'=>$result['catno']??null,'labels'=>$result['label']??[],'genres'=>(array)($result['genre']??[]),'styles'=>(array)($result['style']??[]),
                'barcodes'=>array_values(array_unique(array_filter(array_map(fn($code)=>trim((string)$code),(array)($result['barcode']??[])),fn($code)=>app(ProductIdentifiers::class)->gtin($code)!==null))),'search_only'=>true];
        }
        return $candidates;
    }
    public function finish(object $item,Offer $offer,array $decision,int|null|false $original=false,bool $replaceUnresolved=false,bool $replaceClassification=false):void {
        $candidates=$decision['search_candidates']??array_map(fn($r)=>['id'=>$r['release']['id'],'title'=>$r['release']['title'],'master_id'=>$r['release']['master_id']??null,'evidence'=>$r['evidence']],$decision['candidates']??[]);
        $previous=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();
        $values=($decision['mapping']??[])+[
            'offer_id'=>$offer->id,'original_album_id'=>$original===false?$offer->album_id:$original,'fingerprint'=>app(CatalogIdentity::class)->fingerprint($offer),'lookup_key'=>$this->lookupKey($offer),'status'=>$decision['status'],
            'reason'=>mb_substr($decision['reason'],0,1000),'evidence'=>json_encode($decision['evidence']??[]),'candidates'=>json_encode($candidates),
            'original_identity'=>json_encode($decision['original_identity']??['title'=>$offer->title,'format'=>$offer->format,'artist'=>$offer->album?->artist,'album'=>$offer->album?->title]),'processed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ];
        if($previous?->status==='confirmed'&&($decision['taxonomy_only_update']??false)){
            DB::table('discogs_identifications')->where('id',$previous->id)->update(['evidence'=>$values['evidence'],'reason'=>$values['reason'],'processed_at'=>now(),'updated_at'=>now()]);
        }elseif($previous&&($replaceClassification||($replaceUnresolved&&!in_array($previous->status,['confirmed','reverted'])))){
            $values['original_album_id']=$previous->original_album_id;$values['original_identity']=$previous->original_identity;$values['created_at']=$previous->created_at;
            DB::table('discogs_identifications')->where('id',$previous->id)->update($values);
        }else DB::table('discogs_identifications')->insertOrIgnore($values);
        DB::table('discogs_run_items')->where('id',$item->id)->update(['result'=>json_encode(['album_title'=>$decision['evidence']['album_title']??null,'format'=>$decision['evidence']['discogs_format']??null,'status'=>$decision['status'],'reason'=>$decision['reason'],'master_id'=>$decision['evidence']['master_id']??null,'release_id'=>(($decision['artist_only']??false)||($decision['work_only']??false))?null:($decision['release']['id']??null),'artist_only'=>$decision['artist_only']??false,'artist_id'=>$decision['evidence']['artist_discogs_id']??null,'artist_name'=>$decision['evidence']['artist_name']??null,'visual_level'=>$decision['evidence']['cover_match']??null,'edition_confirmed'=>$decision['edition_confirmed']??false,'manual_review_required'=>$decision['evidence']['manual_review_required']??false,'taxonomy'=>$decision['taxonomy']??null]),'finished_at'=>now()]);
        if($decision['status']==='confirmed')DB::table('offers')->where('id',$offer->id)->update(['catalog_identity_id'=>DB::table('discogs_identifications')->where('offer_id',$offer->id)->value('id')]);
        $this->completeItem($item);
    }
    public function completeItem(object $item):void {
        DB::transaction(function()use($item){
            $run=DiscogsRun::whereKey($item->run_id)->lockForUpdate()->first();
            if(!$run)return;
            if(DB::table('discogs_run_items')->where('id',$item->id)->where('status','pending')->update(['status'=>'done','progress'=>null,'next_attempt_at'=>null,'finished_at'=>now()])){$run->increment('processed');$run->refresh();}
            if($run->status!=='cancelled'&&$run->processed>=$run->total)$run->update(['status'=>'completed','finished_at'=>now(),'message'=>'Recorrido completado.']);
        });
    }
}
