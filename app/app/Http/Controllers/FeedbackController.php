<?php
namespace App\Http\Controllers;
use App\Models\CommunityFeedback;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
class FeedbackController extends Controller {
    public function index(){
        return view('feedback.index',['opinions'=>CommunityFeedback::where('status','approved')->latest()->paginate(20)]);
    }
    public function invitation(Request $request){
        return response()->json(['eligible'=>!$request->cookie('sd_feedback_done')&&!Auth::guard('web')->check()&&!Auth::guard('store')->check(),'csrf'=>csrf_token()])->header('Cache-Control','no-store, private');
    }
    public function submit(Request $request){
        if($request->cookie('sd_feedback_done'))return $this->done();
        $data=$request->validate(['subscription_only'=>'sometimes|boolean','rating'=>'exclude_if:subscription_only,1|required|integer|between:1,5','comment'=>'exclude_if:subscription_only,1|required|string|min:5|max:2000','subscribe'=>'required_if:subscription_only,1|boolean','email'=>'exclude_unless:subscribe,1|required|email:rfc|max:254','publish'=>'exclude_if:subscription_only,1|accepted','website'=>'prohibited']);
        if($request->boolean('subscription_only')&&!$request->boolean('subscribe'))return response()->json(['message'=>'Confirma la suscripción a novedades.'],422);
        DB::transaction(function()use($request,$data){
            if(!$request->boolean('subscription_only'))CommunityFeedback::firstOrCreate(['response_hash'=>hash('sha256',$request->session()->getId())],['rating'=>$data['rating'],'comment'=>trim($data['comment']),'status'=>'pending']);
            if($request->boolean('subscribe')){
                $email=mb_strtolower(trim($data['email']));
                NewsletterSubscriber::updateOrCreate(['email_hash'=>hash('sha256',$email)],['email'=>$email,'consented_at'=>now(),'consent_version'=>'2026-11-28','unsubscribed_at'=>null]);
            }
        });
        return $this->done();
    }
    public function dismiss(){return $this->done();}
    private function done(){return response()->json(['message'=>'Gracias. No volveremos a solicitar tu opinión en este navegador.'])->cookie('sd_feedback_done','1',60*24*365*5,null,null,request()->isSecure(),true,false,'lax');}
    public function admin(){return response()->view('feedback.admin',['opinions'=>CommunityFeedback::orderByRaw("case when status = 'pending' then 0 else 1 end")->latest()->paginate(30)])->header('Cache-Control','no-store, private');}
    public function moderate(Request $request,CommunityFeedback $feedback){
        $data=$request->validate(['status'=>'required|in:approved,hidden']);$feedback->update($data);
        return back()->with('status','Opinión actualizada.');
    }
    public function subscribers(Request $request){
        $request->validate(['status'=>'nullable|in:active,inactive']);
        $query=NewsletterSubscriber::query();
        if($request->input('status','active')==='inactive')$query->whereNotNull('unsubscribed_at');else $query->whereNull('unsubscribed_at');
        return response()->view('feedback.subscribers',['subscribers'=>$query->latest()->paginate(50)->withQueryString()])->header('Cache-Control','no-store, private');
    }
    public function exportSubscribers(){
        return response()->streamDownload(function(){
            $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Correo','Suscrito desde'],',','"','');
            foreach(NewsletterSubscriber::whereNull('unsubscribed_at')->orderBy('id')->cursor() as $subscriber){
                $email=$subscriber->email;if(preg_match('/^[=+\-@\t\r]/',$email))$email="'".$email;
                fputcsv($out,[$email,$subscriber->consented_at->toIso8601String()],',','"','');
            }fclose($out);
        },'suscriptores-activos.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store, private']);
    }
    public function unsubscribeForm(NewsletterSubscriber $subscriber){return response()->view('feedback.unsubscribe',['subscriber'=>$subscriber])->header('Cache-Control','no-store, private');}
    public function unsubscribe(NewsletterSubscriber $subscriber){$subscriber->update(['unsubscribed_at'=>now()]);return back()->with('status','Tu suscripción fue cancelada.');}
    public function deactivate(NewsletterSubscriber $subscriber){$subscriber->update(['unsubscribed_at'=>now()]);return back()->with('status','Suscripción desactivada.');}
}
