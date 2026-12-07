<?php
namespace App\Console\Commands;
use App\Models\{AvailabilityAlert,Offer};
use App\Mail\AvailabilityMessage;
use App\Services\PortalMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache,Mail};
class SendAvailabilityAlerts extends Command {
    protected $signature='availability:send';
    protected $description='Envía avisos confirmados cuando vuelve a haber ofertas públicas vigentes';
    public function handle(PortalMail $mail): int {
        if(!$mail->ready()){$this->warn('SMTP deshabilitado; avisos conservados para reintentar.');return self::SUCCESS;}
        $mail->configure();$sent=0;$failed=0;
        AvailabilityAlert::whereNotNull('confirmed_at')->whereNull('notified_at')->whereNull('cancelled_at')->chunkById(100,function($alerts)use(&$sent,&$failed){
            foreach($alerts as $alert){
                $lock=Cache::lock('availability:send:'.$alert->id,120);if(!$lock->get())continue;
                try{
                    $alert->refresh();
                    if($alert->cancelled_at || $alert->notified_at)continue;
                    if(!Offer::available()->where('album_id',$alert->album_id)->where('format',$alert->format)->exists())continue;
                    Mail::mailer('store_portal')->to($alert->email)->send(new AvailabilityMessage($alert));
                    $alert->update(['notified_at'=>now()]);$sent++;
                }catch(\Throwable $error){$failed++;}finally{$lock->release();}
            }
        });
        // Unconfirmed/cancelled/completed subscriptions are not retained indefinitely.
        AvailabilityAlert::where(fn($q)=>$q->where('notified_at','<',now()->subDays(30))->orWhere('cancelled_at','<',now()->subDays(30))->orWhere(fn($q)=>$q->whereNull('confirmed_at')->where('created_at','<',now()->subDays(7))))->delete();
        $this->info('Avisos enviados: '.$sent.'. Reintentos pendientes: '.$failed.'.');return $failed?self::FAILURE:self::SUCCESS;
    }
}
