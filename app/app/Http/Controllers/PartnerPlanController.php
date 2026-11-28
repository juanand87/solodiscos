<?php
namespace App\Http\Controllers;
use App\Models\{Store,PartnerAgreementSignature};
use App\Services\{StorePartnerAccess,PartnerAgreement,PriceHistory};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};

class PartnerPlanController extends Controller {
    public function show(Request $request,StorePartnerAccess $access,PartnerAgreement $agreement){
        $store=Auth::guard('store')->user()->store;$snapshot=$agreement->snapshot();$hash=$agreement->hash($snapshot);
        $nonce=bin2hex(random_bytes(32));
        $request->session()->put('partner-signing.'.$store->id,['nonce'=>$nonce,'hash'=>$hash,'expires'=>now()->addMinutes(30)->timestamp]);
        return view('portal.plan',compact('store','nonce')+['plan'=>$snapshot['plan'],'partnerAccess'=>$access->status($store),'pluginHash'=>$snapshot['plugin_hash'],
            'acceptance'=>$snapshot['acceptance'],'signatures'=>PartnerAgreementSignature::where('store_id',$store->id)->latest('id')->get()]);
    }
    public function sign(Request $request,PartnerAgreement $agreement){
        $account=Auth::guard('store')->user();
        if($account->store->isAssociated())return redirect()->route('portal.plan')->with('status','La tienda ya está asociada. No se creó otra firma.');
        $data=$request->validate(['representative_name'=>'required|string|min:5|max:255','business_name'=>'required|string|min:3|max:255',
            'representative_rut'=>['required','string',new \App\Rules\ChileanRut], 'business_rut'=>['required','string',new \App\Rules\ChileanRut],
            'password'=>'required|current_password:store','acceptance'=>'accepted','authority'=>'accepted','nonce'=>'required|string|size:64']);
        $snapshot=$agreement->snapshot();$hash=$agreement->hash($snapshot);$challenge=$request->session()->get('partner-signing.'.$account->store_id);
        if(!$challenge || $challenge['expires']<now()->timestamp || !hash_equals($challenge['nonce'],$data['nonce']) || !hash_equals($challenge['hash'],$hash)){
            throw \Illuminate\Validation\ValidationException::withMessages(['nonce'=>'El acuerdo cambió o la sesión de firma venció. Abre nuevamente Plan y acuerdo y revisa el documento.']);
        }
        DB::transaction(function()use($account,$data,$snapshot,$hash){
            $store=Store::whereKey($account->store_id)->lockForUpdate()->firstOrFail();
            if($store->isAssociated())return;
            abort_unless($store->isLimited(),403);
            $signedAt=now();
            $record=['store_id'=>$store->id,'store_account_id'=>$account->id,'representative_name'=>$data['representative_name'],
                'representative_rut'=>\App\Rules\ChileanRut::normalize($data['representative_rut']),'business_name'=>$data['business_name'],
                'business_rut'=>\App\Rules\ChileanRut::normalize($data['business_rut']),'email'=>$account->email,'version'=>$snapshot['plan']['version'],
                'agreement_snapshot'=>$snapshot,'agreement_hash'=>$hash,'nonce_hash'=>hash('sha256',$data['nonce']),'signed_at'=>$signedAt];
            $record['receipt_hash']=hash('sha256',json_encode($record,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            $signature=PartnerAgreementSignature::create($record);
            $store->update(['commercial_agreement_active'=>true,'commercial_agreement_signed_at'=>$signedAt->toDateString(),
                'commercial_agreement_reference'=>'Firma simple del portal #'.$signature->id,'commercial_agreement_version'=>$snapshot['plan']['version'],
                'commercial_agreement_plugin_sha256'=>$snapshot['plugin_hash'],'commercial_agreement_activated_at'=>$signedAt,'commercial_agreement_activated_by'=>null,
                'commercial_agreement_terminated_at'=>null,'commercial_agreement_terminated_by'=>null]);
            DB::afterCommit(fn()=>PriceHistory::invalidate());
        });
        $request->session()->forget('partner-signing.'.$account->store_id);
        return redirect()->route('portal.plan')->with('status','Firma registrada. Tu tienda ya está asociada: se restauró el 100% de visibilidad y se habilitaron solicitudes e integración.');
    }
    public function receipt(Request $request,int $signature){
        $signature=PartnerAgreementSignature::where('store_id',Auth::guard('store')->user()->store_id)->findOrFail($signature);
        $response=response()->view('portal.agreement-receipt',compact('signature'));
        if($request->boolean('download'))$response->header('Content-Disposition','attachment; filename="acuerdo-solodiscos-'.$signature->id.'.html"');
        return $response->header('Cache-Control','no-store, private')->header('X-Content-Type-Options','nosniff');
    }
    public function adminReceipt(Store $store,int $signature){
        $signature=PartnerAgreementSignature::where('store_id',$store->id)->findOrFail($signature);
        return response()->view('portal.agreement-receipt',compact('signature'))->header('Cache-Control','no-store, private');
    }
    public function request(Request $request){
        $account=Auth::guard('store')->user();
        $account->store->update(['partner_plan_requested_at'=>now(),'partner_plan_requested_by'=>$account->id,'partner_plan_requested_version'=>config('partner-plan.version')]);
        return redirect()->route('portal.plan')->with('status','Solicitud de formalización registrada. No activa el acuerdo, no equivale a una firma y no inicia cobros.');
    }
    public function terminate(Request $request){
        $request->validate(['confirm_termination'=>'accepted']);$account=Auth::guard('store')->user();
        DB::transaction(function()use($account){
            $store=Store::whereKey($account->store_id)->lockForUpdate()->firstOrFail();
            $store->update(['commercial_agreement_active'=>false,'portal_limited'=>true,'commercial_agreement_terminated_at'=>now(),'commercial_agreement_terminated_by'=>$account->id]);
            DB::table('store_integrations')->where('store_id',$store->id)->update(['token_hash'=>null,'connected_token_hash'=>null,'updated_at'=>now()]);
            DB::afterCommit(fn()=>PriceHistory::invalidate());
        });
        return redirect()->route('portal.plan')->with('status','Término registrado. El acceso completo quedó desactivado y la clave fue revocada. Puedes desactivar el plugin en WordPress.');
    }
}
