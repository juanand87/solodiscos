<?php
namespace App\Services;
use App\Models\{Offer,ApiIntegration,DiscogsRun};
use Illuminate\Support\Facades\DB;

class DiscogsArtistRuns {
    public function pending(bool $includeConfirmed=false) {
        $query=Offer::whereNull('excluded_reason')->whereIn('format',['cd','vinyl']);
        $query->where(function($q)use($includeConfirmed){
            $q->whereNotExists(fn($d)=>$d->selectRaw('1')->from('discogs_identifications')->whereColumn('offer_id','offers.id')->whereIn('status',['confirmed','reverted']));
            if($includeConfirmed)$q->orWhere(fn($o)=>$o->whereNull('discogs_taxonomy_checked_at')->whereExists(fn($d)=>$d->selectRaw('1')->from('discogs_identifications')->whereColumn('offer_id','offers.id')->where('status','confirmed')));
        });return $query;
    }
    public function matching(string $artist,bool $includeConfirmed=false) {
        $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],trim($artist)).'%';
        return $this->pending($includeConfirmed)->where(fn($q)=>$q->whereRaw("offers.title LIKE ? ESCAPE '!'",[$pattern])->orWhereHas('album',fn($a)=>$a->whereRaw("artist LIKE ? ESCAPE '!'",[$pattern])));
    }
    public function manual() {
        return Offer::whereNull('excluded_reason')->whereIn('format',['cd','vinyl'])->whereIn('id',DB::table('discogs_identifications')->whereIn('status',['ambiguous','not_found','error','changed'])->select('offer_id'));
    }
    public function start(string $artist,int|string|null $minimum=null,bool $includeConfirmed=false):DiscogsRun {
        return DB::transaction(function()use($artist,$includeConfirmed){
            $setting=ApiIntegration::where('provider','discogs')->lockForUpdate()->firstOrFail();
            if(DiscogsRun::where('mode','artist')->whereIn('status',['running','paused'])->exists())throw new \RuntimeException('Ya hay un análisis por artista activo o pausado. Continúalo o finalízalo antes de iniciar otro.');
            $run=DiscogsRun::create(['mode'=>'artist','status'=>'running','duration_days'=>0,'started_at'=>now(),'options'=>['artist'=>trim($artist),'scope'=>'artist_taxonomy','include_confirmed'=>$includeConfirmed], 'message'=>'Clasificación de artista, género y estilo preparada; sin portadas ni selección de edición.']);
            DB::table('discogs_run_items')->insertUsing(['run_id','offer_id','status'],$this->matching($artist,$includeConfirmed)->selectRaw('? as run_id, offers.id, ? as status',[$run->id,'pending'])->toBase());
            $run->update(['total'=>DB::table('discogs_run_items')->where('run_id',$run->id)->count()]);
            if(!$run->total)$run->update(['status'=>'completed','finished_at'=>now(),'message'=>'No hay productos sin confirmar para este artista.']);
            return $run;
        });
    }
    public function enqueue(array $ids):void {
        if(!$ids)return;
        DB::transaction(function()use($ids){
            $setting=ApiIntegration::where('provider','discogs')->lockForUpdate()->first();
            if(!$setting?->secret)return;
            $query=$this->pending()->whereIn('offers.id',$ids)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('discogs_run_items')->whereColumn('offer_id','offers.id'));
            if(!(clone $query)->exists())return;
            $run=DiscogsRun::where('mode','incoming')->where('status','running')->where('options->scope','artist_taxonomy')->orderBy('id')->lockForUpdate()->first();
            $run??=DiscogsRun::create(['mode'=>'incoming','status'=>'running','duration_days'=>0,'started_at'=>now(),'options'=>['scope'=>'artist_taxonomy'],'message'=>'Productos nuevos pendientes de artista, género y estilo.']);
            DB::table('discogs_run_items')->insertUsing(['run_id','offer_id','status'],$query->selectRaw('? as run_id, offers.id, ? as status',[$run->id,'pending'])->toBase());
            $run->update(['total'=>DB::table('discogs_run_items')->where('run_id',$run->id)->count()]);
        });
    }
}
