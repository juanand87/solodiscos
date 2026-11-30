<?php
namespace App\Http\Controllers;
use App\Models\AiChatSetting;
use App\Services\AiDiscSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class AiChatController extends Controller {
    public function ask(Request $r,AiDiscSearch $search){
        $data=$r->validate(['message'=>'required|string|max:600','reset'=>'sometimes|boolean']);
        try{
            $previous=$r->boolean('reset')?[]:$r->session()->get('disc_chat.filters',[]);
            if($r->session()->get('disc_chat.expires',0)<time())$previous=[];
            $intent=$search->interpret($data['message'],$previous);$results=$search->results($intent);
            $r->session()->put(['disc_chat.filters'=>$intent,'disc_chat.expires'=>time()+1800]);
            return response()->json(['message'=>$results?'Estas son las opciones más baratas registradas para tu búsqueda.':((!$intent['artist']&&!$intent['album'])?'Dime qué artista o álbum buscas y si prefieres CD o vinilo.':'No encontré discos disponibles con esos filtros. Prueba con otro nombre, formato o presupuesto.'),'filters'=>$intent,'results'=>$results]);
        }catch(\Throwable $e){return response()->json(['message'=>$e instanceof \App\Services\AiChatUnavailable?$e->getMessage():'No pude completar la búsqueda. Prueba otra vez o usa el catálogo.'],503);}
    }
    public function settings(){
        $settings=AiChatSetting::firstOrCreate(['id'=>1],['enabled'=>false,'monthly_budget_cents'=>1000,'daily_limit'=>100]);
        $usage=DB::table('ai_chat_usage')->where('day','>=',now()->startOfMonth()->toDateString())->selectRaw('SUM(requests) as requests, SUM(cost_micro) as cost_micro')->first();
        return view('admin-chatbot',compact('settings','usage'));
    }
    public function save(Request $r){
        $data=$r->validate(['enabled'=>'required|boolean','api_key'=>'nullable|string|min:20|max:500|regex:/^sk-[A-Za-z0-9_\-]+$/','monthly_budget'=>'required|numeric|min:1|max:1000','daily_limit'=>'required|integer|min:1|max:10000','remove_key'=>'sometimes|boolean']);
        $settings=AiChatSetting::firstOrCreate(['id'=>1],['enabled'=>false,'monthly_budget_cents'=>1000,'daily_limit'=>100]);
        if($r->boolean('remove_key'))$settings->api_key=null;elseif(!empty($data['api_key']))$settings->api_key=$data['api_key'];
        if($r->boolean('enabled')&&!$settings->api_key)return back()->withErrors(['api_key'=>'Agrega una clave API antes de activar el asistente.']);
        $settings->fill(['enabled'=>$r->boolean('enabled'),'monthly_budget_cents'=>(int)round($data['monthly_budget']*100),'daily_limit'=>$data['daily_limit']])->save();
        return back()->with('status','Configuración del chatbot guardada.');
    }
}
