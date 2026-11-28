<?php
namespace App\Http\Controllers;
use App\Mail\ContactMessage;
use App\Services\PortalMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
class ContactController extends Controller {
    public function show(){return response()->view('contact',['topics'=>config('contact.topics')])->header('Cache-Control','no-store, private');}
    public function send(Request $request,PortalMail $mail){
        $data=$request->validate([
            'name'=>['required','string','max:100','not_regex:/[\r\n]/'],
            'email'=>'required|email:rfc|max:254','topic'=>['required',Rule::in(array_keys(config('contact.topics')))],
            'message'=>'required|string|min:10|max:6000','privacy'=>'accepted','website'=>'prohibited',
        ]);
        try{
            $mail->configure();
            Mail::mailer('store_portal')->to(config('contact.recipient'))->send(new ContactMessage($data['name'],$data['email'],config('contact.topics.'.$data['topic']),$data['message']));
        }catch(\Throwable $exception){
            // Never expose SMTP credentials, transport errors or message contents in logs.
            return back()->withInput($request->only('name','email','topic','message'))->withErrors(['contact'=>'No pudimos enviar tu mensaje. Inténtalo de nuevo o escríbenos directamente a '.config('contact.recipient').'.']);
        }
        return redirect()->route('contact')->with('status','Tu mensaje fue enviado a SoloDiscos. Te responderemos al correo que indicaste.');
    }
}
