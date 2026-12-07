<?php
namespace App\Services;
use App\Models\{AvailabilityAlert,Offer};
use App\Mail\AvailabilityMessage;
use Illuminate\Support\Facades\{Cache,Mail};
class AvailabilityReminderSender {
    public function send(?int $albumId=null,?string $format=null,int $limit=1000): array {
        $mail=app(PortalMail::class);
        if(!$mail->ready())throw new \RuntimeException('Habilita Correo SMTP antes de enviar recordatorios.');
        $mail->configure();$sent=0;$failed=0;
        $alerts=AvailabilityAlert::whereNotNull('confirmed_at')->whereNull('notified_at')->whereNull('cancelled_at')
            ->when($albumId,fn($q)=>$q->where('album_id',$albumId))->when($format,fn($q)=>$q->where('format',$format))->orderBy('id')->limit($limit)->get();
        foreach($alerts as $alert){
            $lock=Cache::lock('availability:send:'.$alert->id,120);if(!$lock->get())continue;
            try{
                $alert->refresh();
                if(!$alert->confirmed_at || $alert->cancelled_at || $alert->notified_at)continue;
                if(!Offer::available()->where('album_id',$alert->album_id)->where('format',$alert->format)->exists())continue;
                Mail::mailer('store_portal')->to($alert->email)->send(new AvailabilityMessage($alert));
                $alert->update(['notified_at'=>now()]);$sent++;
            }catch(\Throwable $error){$failed++;}finally{$lock->release();}
        }
        return compact('sent','failed');
    }
}
