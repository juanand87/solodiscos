<?php
namespace App\Services;
use App\Models\{Offer,ApiIntegration,DiscogsRun};
use Illuminate\Support\Facades\DB;

class DiscogsArtistRuns {
    public function pending() {
        return Offer::whereNull('excluded_reason')->whereIn('format',['cd','vinyl'])->whereNotExists(fn($q)=>$q->selectRaw('1')->from('discogs_identifications')->whereColumn('offer_id','offers.id')->whereIn('status',['confirmed','reverted']));
    }
    public function matching(string $artist) {
        $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],trim($artist)).'%';
        return $this->pending()->where(fn($q)=>$q->whereRaw("offers.title LIKE ? ESCAPE '!'",[$pattern])->orWhereHas('album',fn($a)=>$a->whereRaw("artist LIKE ? ESCAPE '!'",[$pattern])));
    }
    public function manual() {
        return Offer::whereNull('excluded_reason')->whereIn('format',['cd','vinyl'])->whereIn('id',DB::table('discogs_identifications')->where(fn($q)=>$q->whereIn('status',['ambiguous','not_found','error','changed'])->orWhere(fn($q)=>$q->where('status','confirmed')->where('evidence->manual_review_required',true)))->select('offer_id'));
    }
    public function start(string $artist,int|string $minimum):DiscogsRun {
        return DB::transaction(function()use($artist,$minimum){
            $setting=ApiIntegration::where('provider','discogs')->lockForUpdate()->firstOrFail();
            if(DiscogsRun::where('mode','artist')->whereIn('status',['running','paused'])->exists())throw new \RuntimeException('Ya hay un análisis por artista activo o pausado. Continúalo o finalízalo antes de iniciar otro.');
            $level=is_int($minimum)?DiscogsVisualMatch::level(['cover_min'=>$minimum]):$minimum;
            $setting->update(['options'=>array_merge($setting->options??[],['automatic_cover_level'=>$level],is_int($minimum)?['automatic_cover_min'=>$minimum]:[])]);
            $run=DiscogsRun::create(['mode'=>'artist','status'=>'running','duration_days'=>0,'started_at'=>now(),'options'=>['artist'=>trim($artist),'cover_level'=>$level], 'message'=>'Análisis por artista preparado; solo se procesarán los productos de esta selección.']);
            DB::table('discogs_run_items')->insertUsing(['run_id','offer_id','status'],$this->matching($artist)->selectRaw('? as run_id, offers.id, ? as status',[$run->id,'pending'])->toBase());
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
            $level=$setting->options['automatic_cover_level']??DiscogsVisualMatch::level(['cover_min'=>$setting->options['automatic_cover_min']??85]);
            $run=DiscogsRun::where('mode','incoming')->where('status','running')->where('options->cover_level',$level)->orderBy('id')->lockForUpdate()->first();
            $run??=DiscogsRun::create(['mode'=>'incoming','status'=>'running','duration_days'=>0,'started_at'=>now(),'options'=>['cover_level'=>$level],'message'=>'Productos nuevos pendientes del trabajador de Discogs.']);
            DB::table('discogs_run_items')->insertUsing(['run_id','offer_id','status'],$query->selectRaw('? as run_id, offers.id, ? as status',[$run->id,'pending'])->toBase());
            $run->update(['total'=>DB::table('discogs_run_items')->where('run_id',$run->id)->count()]);
        });
    }
}
