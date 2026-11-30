<?php
namespace App\Jobs;
use App\Models\StoreVisibilityNotice;
use App\Mail\StoreVisibilityChanged;
use App\Services\{PortalMail,StoreVisibilityNotices};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\{DB,Mail};
class SendStoreVisibilityNotice implements ShouldQueue {
    use Queueable;
    public int $tries=1;
    public int $timeout=60;
    public function __construct(public int $noticeId){}
    public function handle(PortalMail $smtp):void {
        $notice=DB::transaction(function(){
            $notice=StoreVisibilityNotice::whereKey($this->noticeId)->lockForUpdate()->first();
            if(!$notice||!in_array($notice->status,['pending','failed'])||!$notice->recipient)return null;
            $store=$notice->store;
            if(!$store->active||!$store->isLimited()||$store->visibilityPercent()!==$notice->visibility_percent||StoreVisibilityNotice::where('store_id',$store->id)->where('id','>',$notice->id)->exists()){
                $notice->update(['status'=>'cancelled','last_error'=>'El estado de visibilidad cambió; no se envió un aviso desactualizado.']);return null;
            }
            $recipient=app(StoreVisibilityNotices::class)->recipient($store);
            if(!$recipient){$notice->update(['recipient'=>null,'status'=>'pending']);return null;}
            $notice->recipient=$recipient;
            $notice->update(['status'=>'sending','attempts'=>$notice->attempts+1,'last_error'=>null]);return $notice;
        });
        if(!$notice)return;
        try {
            $smtp->configure();Mail::mailer('store_portal')->to($notice->recipient)->send(new StoreVisibilityChanged($notice));
            $notice->update(['status'=>'sent','sent_at'=>now(),'last_error'=>null]);
        } catch(\Throwable $e) {
            $notice->update(['status'=>'failed','last_error'=>'No se pudo confirmar el envío. Revisa la configuración SMTP antes de reintentar.']);
        }
    }
    public function failed(?\Throwable $e):void {
        StoreVisibilityNotice::whereKey($this->noticeId)->where('status','sending')->update(['status'=>'failed','last_error'=>'El trabajador se interrumpió durante el envío; comprueba la recepción antes de reintentar.']);
    }
}
