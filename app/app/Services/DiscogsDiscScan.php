<?php

namespace App\Services;

use App\Models\Offer;
use Illuminate\Support\Facades\DB;

class DiscogsDiscScan
{
    public function __construct(
        private DiscogsClient $client,
        private DiscogsMatcher $matcher,
        private CatalogIdentity $identity,
    ) {}

    public function eligible(string $filter)
    {
        $query=Offer::whereNull('excluded_reason')->where('reviewed',false)
            ->whereIn('format',['cd','vinyl','unknown'])
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('album_artist_links')->whereColumn('album_id','offers.album_id'))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('discogs_identifications as prior')
                ->whereColumn('prior.offer_id','offers.id')->where(fn($q)=>$q
                    ->whereIn('prior.status',['reverted','changed'])
                    ->orWhereNotNull('prior.catalog_album_id')));
        if ($filter!=='') {
            $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$filter).'%';
            $query->where(fn($q)=>$q->whereRaw("offers.title LIKE ? ESCAPE '!'",[$pattern])
                ->orWhereHas('album',fn($a)=>$a->whereRaw("artist LIKE ? ESCAPE '!'",[$pattern])));
        }
        return $query;
    }

    private function searches(Offer $offer): array
    {
        $ids=$this->matcher->identifiers($offer);
        $base=array_filter(['type'=>'release','format'=>$this->matcher->searchFormat($offer),'per_page'=>5]);
        $queries=[];
        foreach ($ids['barcodes'] as $barcode) $queries[]=$base+['barcode'=>$barcode];
        if ($ids['catalog_number']!=='') $queries[]=$base+['catno'=>$ids['catalog_number']];
        $text=$this->matcher->textQuery($offer);
        if (!empty($text['artist']) && !empty($text['release_title'])) {
            $queries[]=$text;
            $variant=preg_replace("~(?:\\s+(?:and|&|n['’]?)\\s+|/n\\s+)~iu"," N' ",$text['artist']);
            if ($variant!==$text['artist']) $queries[]=array_replace($text,['artist'=>$variant]);
            // A common title can have hundreds of pressings. Only a unique master
            // can establish the work without choosing an arbitrary edition.
            $queries[]=['type'=>'master','artist'=>$variant,'release_title'=>$text['release_title'],'per_page'=>5];
        }
        return $queries;
    }

    // Each step makes at most one request. The existing worker handles pauses and retries.
    public function advance(object $item, DiscogsEnrichment $worker): bool
    {
        $offer=Offer::with('album')->find($item->offer_id);
        if (!$offer || !$this->eligible('')->whereKey($item->offer_id)->exists()) {
            $worker->completeItem($item);
            return true;
        }
        $state=$item->progress ? json_decode($item->progress,true) : [];
        $state+=['index'=>0,'fingerprint'=>$this->identity->fingerprint($offer),'album_id'=>$offer->album_id];
        $queries=$this->searches($offer);
        $query=$queries[$state['index']]??null;
        if (!$query || $state['fingerprint']!==$this->identity->fingerprint($offer) || $state['album_id']!==$offer->album_id) {
            return $this->finish($item,$offer,$worker,$state);
        }

        $master=$query['type']==='master' || isset($state['candidate_master']);
        $method=isset($query['barcode'])?'barcode':(isset($query['catno'])?'catalog_number':'text');
        if (!isset($state['ids'])) {
            $data=$this->client->get('/database/search',$query);
            $results=$data['results']??[];
            $total=max(count($results),(int)($data['pagination']['items']??0));
            $ids=array_values(array_unique(array_filter(array_map('intval',array_column($results,'id')),fn($id)=>$id>0)));
            // The first page can suggest a master, never an exact pressing.
            // Fetch the work separately and validate it against the store's artist and title.
            $multipleEditions=count($ids)>1 && count($ids)===count($results);
            // A short identifier search still needs the release details to check the barcode or catalog number.
            if (!$master && $offer->format!=='unknown' && $multipleEditions && ($method==='text' || count($ids)===5)) {
                $masters=array_unique(array_map(fn($r)=>(int)($r['master_id']??0),$results));
                if (count($masters)===1 && $masters[0]>0) {
                    $state['suggestions']=$worker->searchCandidates($results);
                    $state['candidate_master']=true;
                    $ids=[$masters[0]];
                    $total=1;
                }
            }
            if (!$ids || $total>5 || ($master && $total!==1)) {
                if ($results && !$master) $state['suggestions']=$worker->searchCandidates($results);
                // Continue to the master search when there are no releases in this format.
                if (!$ids && $results) return $this->finish($item,$offer,$worker,$state);
                return $this->next($item,$offer,$worker,$state,$queries);
            }
            $state+=['ids'=>$ids,'details'=>[],'total'=>$total];
            $worker->saveProgress($item,$state);
            return false;
        }

        $id=$state['ids'][count($state['details'])];
        $record=$this->client->get(($master?'/masters/':'/releases/').$id);
        if ((int)($record['id']??0)!==$id) throw new \RuntimeException('Referencia de Discogs inesperada.');
        $detail=array_intersect_key($record,array_flip(['id','title','artists','master_id','formats','year','country','labels','identifiers','genres','styles']));
        if ($master) $detail['master_id']=$id;
        $state['details'][]=$detail;
        if (count($state['details'])<count($state['ids'])) {
            $worker->saveProgress($item,$state);
            return false;
        }
        $decision=$this->match($offer,$state['details'],$master?'text':$method,$state['total'],$master);
        if (isset($state['candidate_master']) && $decision['status']!=='confirmed') {
            return $this->next($item,$offer,$worker,$state,$queries);
        }
        if ($decision['status']==='confirmed') return $this->finish($item,$offer,$worker,$state,$decision);
        if (!$master) $state['unresolved']=$decision;
        // An unresolved text search must not be forced into a different work.
        return $method==='text' ? $this->finish($item,$offer,$worker,$state)
            : $this->next($item,$offer,$worker,$state,$queries);
    }

    private function next(object $item,Offer $offer,DiscogsEnrichment $worker,array $state,array $queries): bool
    {
        unset($state['candidate_master'],$state['ids'],$state['details'],$state['total']);
        $state['index']++;
        if (!isset($queries[$state['index']])) return $this->finish($item,$offer,$worker,$state);
        $worker->saveProgress($item,$state);
        return false;
    }

    private function match(Offer $offer,array $details,string $method,int $total,bool $master): array
    {
        $decision=$this->matcher->decide($offer,$details,$method,$total,true);
        if ($decision['status']!=='confirmed') return $decision;
        $release=$decision['release'];
        $evidence=$decision['evidence'];
        $format=$evidence['discogs_format'];
        $media=collect($release['formats']??[])->pluck('name')->map(fn($name)=>strtolower($name))->unique();
        $invalid=collect($release['artists'])->contains(fn($artist)=>empty($artist['id']) || blank($artist['name']??null));
        $identifier=match($method) {
            'barcode'=>$evidence['barcode'],
            'catalog_number'=>$evidence['catalog_number'],
            default=>true,
        };
        if (!$identifier || $invalid || $total!==count($details) ||
            (!$master && ($media->count()!==1 || $format==='unknown' || ($offer->format!=='unknown' && $format!==$offer->format))) ||
            ($offer->format==='unknown' && $method==='text')) {
            return ['status'=>'ambiguous','reason'=>'Identidad, serie o formato sin verificar. Se conserva la ficha original.',
                'candidates'=>$decision['candidates']];
        }
        $artist=implode(' / ',array_map(fn($a)=>$this->matcher->artistName($a['name']),$release['artists']));
        $title=$this->matcher->title($release['title']);
        if ($offer->format==='unknown' && $total===1 && $method!=='text') {
            // Recheck edition conflicts using the only validated medium.
            $typed=clone $offer;
            $typed->format=$format;
            $proof=$this->matcher->decide($typed,$details,$method,$total,true);
            if (!($proof['edition_confirmed']??false)) {
                return ['status'=>'ambiguous','reason'=>'Se necesita confirmar el formato antes de cambiar la ficha.','candidates'=>$decision['candidates']];
            }
            $decision=$proof;
        } elseif ($offer->format==='unknown') {
            return ['status'=>'ambiguous','reason'=>'Falta identificar el formato de la edición.','candidates'=>$decision['candidates']];
        }
        if ($master) {
            $format=$offer->format;
            $decision['work_only']=true;
            $decision['edition_confirmed']=false;
            $decision['evidence']['discogs_format']=$format;
            unset($decision['evidence']['release_id']);
            $decision['search_candidates']=[];
        }
        $decision['disc_scan']=true;
        $decision['evidence']+=['artist_name'=>$artist,'album_title'=>$title,'master_id'=>$release['master_id']??null];
        $decision['reason']=mb_substr($artist.' · '.$title.' · '.strtoupper($format),0,220)
            .($decision['edition_confirmed']?' · Edición confirmada.':' · Solo obra, edición pendiente.');
        return $decision;
    }

    private function finish(object $item,Offer $offer,DiscogsEnrichment $worker,array $state,?array $decision=null): bool
    {
        return DB::transaction(function () use ($item,$offer,$worker,$state,$decision) {
            $fresh=Offer::whereKey($offer->id)->lockForUpdate()->first();
            if (!$fresh || !$this->eligible('')->whereKey($fresh->id)->exists()) {
                $worker->completeItem($item);
                return true;
            }
            $previous=DB::table('discogs_identifications')->where('offer_id',$fresh->id)->lockForUpdate()->first();
            $prior=json_decode($previous?->evidence??'{}',true);
            if (($prior['manual_selection']??false) || ($previous?->status==='confirmed' && !($prior['artist_only']??false))) {
                $worker->completeItem($item);
                return true;
            }
            $decision ??= $state['unresolved'] ?? (isset($state['suggestions'])
                ? ['status'=>'ambiguous','reason'=>'Varias ediciones posibles. Requiere revisión.','search_candidates'=>$state['suggestions']]
                : ['status'=>'not_found','reason'=>'Sin coincidencia fiable por serie ni por artista y álbum.']);
            if ($state['fingerprint']!==$this->identity->fingerprint($fresh) || $fresh->album_id!==$state['album_id']) {
                $decision=['status'=>'changed','reason'=>'La tienda modificó el disco durante el análisis.'];
            }
            $priorArtist=(int)($prior['artist_discogs_id']??0);
            if ($decision['status']==='confirmed' && $previous?->status==='confirmed' && ($prior['artist_only']??false) && $priorArtist>0 &&
                !in_array($priorArtist,array_map('intval',array_column($decision['release']['artists'],'id')),true)) {
                $decision=['status'=>'ambiguous','reason'=>'El crédito del disco difiere del artista identificado anteriormente. Requiere revisión.'];
            }
            $original=$fresh->album_id;
            if ($decision['status']==='confirmed') {
                $decision['evidence']['source_format']=$fresh->format;
                $fresh->load('album');
                $decision['original_identity']=['title'=>$fresh->title,'format'=>$fresh->format,
                    'artist'=>$fresh->album?->artist,'album'=>$fresh->album?->title];
                $decision['mapping']=$this->identity->confirm($fresh,$decision);
                $fresh->refresh();
            }
            $worker->finish($item,$fresh,$decision,$original,true,$decision['status']==='confirmed');
            return true;
        },3);
    }
}
