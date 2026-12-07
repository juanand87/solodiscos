<?php
namespace App\Http\Controllers;
use App\Models\{Album,AvailabilityAlert,NewsletterSubscriber};
use App\Mail\AvailabilityMessage;
use App\Services\{AlbumUrl,PortalMail};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,Mail};
class AvailabilityAlertController extends Controller {
    public function subscribe(Request $r,Album $album,string $format,PortalMail $mail){
        $data=$r->validate(['email'=>'required|email:rfc|max:254','privacy'=>'accepted','website'=>'prohibited','newsletter'=>'sometimes|boolean']);
        abort_unless($album->offers()->discoverable()->where('format',$format)->exists(),404);
        $email=mb_strtolower(trim($data['email']));$hash=hash('sha256',$email);
        $url=AlbumUrl::route([$album,$format]);
        $lock=Cache::lock('availability:subscribe:'.$album->id.':'.$format.':'.$hash,30);
        if(!$lock->get())return redirect($url)->with('availability_status','Revisa tu correo para confirmar el aviso.');
        try{
            $alert=AvailabilityAlert::firstOrCreate(['album_id'=>$album->id,'format'=>$format,'email_hash'=>$hash],['email'=>$email,'consented_at'=>now()]);
            // Optional marketing consent is independent of the availability notice.
            // It is activated only when the email owner confirms the request.
            if($r->boolean('newsletter'))$alert->update(['newsletter_requested_at'=>now()]);
            else $alert->update(['newsletter_requested_at'=>null]);
            if(!$alert->confirmed_at || $alert->cancelled_at || $alert->notified_at || $r->boolean('newsletter')){
                $mail->configure();
                Mail::mailer('store_portal')->to($email)->send(new AvailabilityMessage($alert,true));
            }
        }catch(\Throwable $error){return redirect($url)->withErrors(['availability'=>'No pudimos enviar el correo. Inténtalo nuevamente en unos minutos.']);}
        finally{$lock->release();}
        return redirect($url)->with('availability_status','Revisa tu correo y confirma que quieres recibir este aviso.');
    }
    public function manage(Request $r,AvailabilityAlert $alert){
        $cancel=$r->routeIs('availability.cancel');
        if($r->isMethod('post')){
            if($cancel)$alert->update(['cancelled_at'=>now()]);
            else {
                if(!$alert->confirmed_at || $alert->cancelled_at || $alert->notified_at)$alert->update(['confirmed_at'=>now(),'cancelled_at'=>null,'notified_at'=>null,'consented_at'=>now()]);
                if($alert->newsletter_requested_at){
                    NewsletterSubscriber::updateOrCreate(['email_hash'=>$alert->email_hash],['email'=>$alert->email,'consented_at'=>$alert->newsletter_requested_at,'consent_version'=>'2026-12-07-availability','unsubscribed_at'=>null]);
                    $alert->update(['newsletter_requested_at'=>null]);
                }
            }
            return back()->with('availability_status',$cancel?'Aviso cancelado.':'¡Listo! Te avisaremos cuando esté nuevamente disponible.');
        }
        return response()->view('availability-manage',compact('alert','cancel'))->header('Cache-Control','no-store, private');
    }
}
