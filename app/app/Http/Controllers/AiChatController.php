<?php
namespace App\Http\Controllers;
use App\Models\AiChatSetting;
use App\Services\AiDiscSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class AiChatController extends Controller {
    public function ask(Request $r,AiDiscSearch $search){
        $data=$r->validate(['message'=>'required_without:choice|nullable|string|max:600','choice'=>'nullable|integer|min:0|max:4','reset'=>'sometimes|boolean']);
        try{
            if($r->boolean('reset')||$r->session()->get('disc_chat.expires',0)<time())$r->session()->forget('disc_chat');
            $previous=$r->boolean('reset')?[]:$r->session()->get('disc_chat.filters',[]);
            if($r->session()->get('disc_chat.expires',0)<time())$previous=[];
            if($previous&&$r->session()->get('disc_chat.needs_artist'))$previous['_clarification']='artist';
            $pending=$r->session()->get('disc_chat.choices',[]);
            if(!$r->filled('choice')&&$pending){
                $typed=mb_strtolower(trim($data['message']??''));
                foreach($pending as $index=>$option)if($typed===mb_strtolower($option['label'])||$typed===(string)($index+1)){$data['choice']=$index;$r->merge(['choice'=>$index]);break;}
            }
            if($r->filled('choice')){
                if(!$search->ready())throw new \App\Services\AiChatUnavailable('El asistente no está disponible. Puedes usar el buscador del catálogo.');
                $pending=$r->session()->get('disc_chat.choices',[]);if(!isset($pending[$data['choice']]))return response()->json(['message'=>'Esa opción ya no está disponible. Cuéntame otra vez qué disco buscas.'],422);
                $intent=$pending[$data['choice']]['filters'];
            }else $intent=$search->interpret($data['message'],$previous);
            if(($previous['_clarification']??null)==='artist'&&!empty($intent['artist'])&&empty($intent['album']))$intent['album']=$previous['album'];
            // Resolve known title aliases before conservative spelling suggestions.
            $results=$search->results($intent);$corrections=[];
            if(!$results){
                $resolved=app(\App\Services\DiscSearchSpelling::class)->resolve($intent);$intent=$resolved['filters'];$corrections=$resolved['corrections'];
                if($resolved['choices']){
                    $r->session()->put(['disc_chat.filters'=>$intent,'disc_chat.choices'=>$resolved['choices'],'disc_chat.expires'=>time()+1800]);
                    return response()->json(['message'=>$resolved['question'],'filters'=>$intent,'results'=>[],'choices'=>array_map(fn($i,$c)=>['id'=>$i,'label'=>$c['label']],array_keys($resolved['choices']),$resolved['choices'])]);
                }
                $results=$search->results($intent);
            }
            $r->session()->forget('disc_chat.choices');
            $r->session()->put(['disc_chat.filters'=>$intent,'disc_chat.expires'=>time()+1800]);
            if(empty($intent['artist'])&&!empty($intent['album'])&&count(array_unique(array_map(fn($result)=>mb_strtolower($result['artist']),$results)))>1){
                $r->session()->put('disc_chat.needs_artist',true);
                return response()->json(['message'=>'Hay discos llamados «'.$intent['album'].'» de distintos artistas. ¿De qué artista lo buscas?','filters'=>$intent,'results'=>[],'choices'=>[]]);
            }
            $r->session()->forget('disc_chat.needs_artist');
            $message=$results?'¡Encontré opciones para ti! Te muestro los mejores precios registrados.':((!$intent['artist']&&!$intent['album'])?'¡Hola! Cuéntame qué artista o álbum buscas. También puedes decirme si prefieres CD o vinilo.':'No encontré coincidencias con esos filtros. ¿Probamos otro formato o buscamos solo por artista?');
            if($corrections&&$results)$message.=' Interpreté: '.implode('; ',$corrections).'.';
            return response()->json(['message'=>$message,'filters'=>$intent,'results'=>$results,'choices'=>[]]);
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
