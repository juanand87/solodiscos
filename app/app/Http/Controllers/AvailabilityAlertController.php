<?php
namespace App\Http\Controllers;
use App\Models\{Album,AvailabilityAlert};
use App\Mail\AvailabilityMessage;
use App\Services\{AlbumUrl,PortalMail};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,Mail};
class AvailabilityAlertController extends Controller {
    public function subscribe(Request $r,Album $album,string $format,PortalMail $mail){
        $data=$r->validate(['email'=>'required|email:rfc|max:254','privacy'=>'accepted','website'=>'prohibited']);
        abort_unless($album->offers()->discoverable()->where('format',$format)->exists(),404);
        $email=mb_strtolower(trim($data['email']));$hash=hash('sha256',$email);
        $url=AlbumUrl::route([$album,$format]);
        $lock=Cache::lock('availability:subscribe:'.$album->id.':'.$format.':'.$hash,30);
        if(!$lock->get())return redirect($url)->with('availability_status','Revisa tu correo para confirmar el aviso.');
        try{
            $alert=AvailabilityAlert::firstOrCreate(['album_id'=>$album->id,'format'=>$format,'email_hash'=>$hash],['email'=>$email,'consented_at'=>now()]);
            if(!$alert->confirmed_at || $alert->cancelled_at || $alert->notified_at){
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
            elseif(!$alert->confirmed_at || $alert->cancelled_at || $alert->notified_at)$alert->update(['confirmed_at'=>now(),'cancelled_at'=>null,'notified_at'=>null,'consented_at'=>now()]);
            return back()->with('availability_status',$cancel?'Aviso cancelado.':'¡Listo! Te avisaremos cuando esté nuevamente disponible.');
        }
        return response()->view('availability-manage',compact('alert','cancel'))->header('Cache-Control','no-store, private');
    }
}
