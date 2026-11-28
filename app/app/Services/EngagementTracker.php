<?php
namespace App\Services;
use App\Models\{Album,Offer};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Cache,DB,Log};

class EngagementTracker {
    private function trace(?Offer $offer,string $status,?\Throwable $error=null): void {
        if(!$offer)return;
        try {
            $context=['store_id'=>$offer->store_id,'offer_id'=>$offer->id,'status'=>$status];
            if($error){
                $context['error_class']=get_class($error);
                $context['error_code']=$error->getCode();
                // Driver diagnostics omit the SQL bindings (which contain the encrypted IP).
                $context['reason']=$error instanceof \Illuminate\Database\QueryException
                    ?mb_substr((string)($error->errorInfo[2]??'Database error'),0,300)
                    :'Capture failed';
                Log::warning('Outbound click capture failed',$context);
            }elseif(Cache::get('clicks:diagnostic-until',0)>now()->timestamp){
                Log::info('Outbound click diagnostic',$context);
            }
        }catch(\Throwable $ignored){/* Diagnostics must not interrupt the redirect. */}
    }
    private function exclusionReason(Request $r): ?string {
        if(Auth::guard('web')->check())return 'excluded_authenticated_admin';
        if(Auth::guard('store')->check())return 'excluded_authenticated_store';
        $agent=(string)$r->userAgent();
        if(!$agent || preg_match('/bot|crawler|spider|headless|slurp|preview|facebookexternalhit|uptime|monitor|curl|wget/i',$agent))return 'excluded_bot_or_missing_agent';
        return preg_match('/prefetch|prerender/i',implode(' ',[$r->header('Purpose',''),$r->header('Sec-Purpose',''),$r->header('X-Moz','')]))?'excluded_prefetch':null;
    }
    private function record(Request $r,string $identity,int $seconds,array $rows,?Offer $clickedOffer=null): void {
        try{
            if($reason=$this->exclusionReason($r)){$this->trace($clickedOffer,$reason);return;}
            if(!$r->hasSession()){$this->trace($clickedOffer,'excluded_missing_session');return;}
            if(!Cache::add('engagement:'.$identity.':'.hash_hmac('sha256',$r->session()->getId(),config('app.key')),1,$seconds)){$this->trace($clickedOffer,'excluded_repeat_within_60_seconds');return;}
            // Aggregate counters retain no IP. Individual click details use a separate retention policy.
            $budget='engagement-budget:'.hash_hmac('sha256',(string)$r->ip(),config('app.key'));
            Cache::add($budget,0,60);if(Cache::increment($budget)>120){$this->trace($clickedOffer,'excluded_rate_limit');return;}
            // Details must survive an independent failure in the aggregate counters.
            if($clickedOffer)try{
                app(ClickDetails::class)->record($r,$clickedOffer);
                $this->trace($clickedOffer,'detail_saved');
            }catch(\Throwable $e){$this->trace($clickedOffer,'detail_failed',$e);}
            DB::transaction(function()use($rows){foreach($rows as $row){
                $row+=['day'=>now()->toDateString(),'store_id'=>null,'offer_id'=>null];
                $key=hash('sha256',implode('|',[$row['day'],$row['kind'],$row['album_id'],$row['format'],$row['store_id']??0,$row['offer_id']??0]));
                DB::table('engagement_days')->insertOrIgnore($row+['metric_key'=>$key,'total'=>0]);
                DB::table('engagement_days')->where('metric_key',$key)->increment('total');
            }});
        }catch(\Throwable $e){
            $this->trace($clickedOffer,'counter_or_cache_failed',$e);
            // Measurement must never interrupt browsing, including during a partial deployment.
        }
    }
    public function album(Request $r,Album $album,string $format): void {
        $rows=[['kind'=>'album_view','album_id'=>$album->id,'format'=>$format]];
        foreach($album->offers->unique('store_id') as $offer)$rows[]=['kind'=>'product_view','album_id'=>$album->id,'format'=>$format,'store_id'=>$offer->store_id,'offer_id'=>$offer->id];
        $this->record($r,'view:'.$album->id.':'.$format,1800,$rows);
    }
    public function click(Request $r,Offer $offer): void {
        $this->record($r,'click:'.$offer->id,60,[['kind'=>'click','album_id'=>$offer->album_id,'format'=>$offer->format,'store_id'=>$offer->store_id,'offer_id'=>$offer->id]],$offer);
    }
}
