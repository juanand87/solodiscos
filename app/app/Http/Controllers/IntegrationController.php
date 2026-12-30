<?php
namespace App\Http\Controllers;
use App\Models\{ApiIntegration,DiscogsRun,Offer};
use App\Services\{DiscogsClient,DiscogsEnrichment,DiscogsWait};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB};

class IntegrationController extends Controller {
    public function index(Request $r) {
        $filters=$r->validate(['q'=>'nullable|string|max:150','status'=>'nullable|in:pending,confirmed,ambiguous,not_found,error,changed,reverted,skipped','per_page'=>'nullable|integer|in:25,50,100']);
        $integration=ApiIntegration::discogs();$run=DiscogsRun::whereIn('mode',['catalogue','selection'])->latest('id')->first();
        $query=Offer::with(['album','store'])->whereNull('excluded_reason')->whereIn('format',['cd','vinyl','unknown']);
        if($r->filled('q'))$query->where('title','like','%'.$r->input('q').'%');
        if(($filters['status']??'')==='pending')$query->whereNotExists(fn($q)=>$q->selectRaw('1')->from('discogs_identifications')->whereColumn('offer_id','offers.id'));
        elseif($r->filled('status'))$query->whereIn('id',DB::table('discogs_identifications')->where('status',$filters['status'])->select('offer_id'));
        $offers=$query->orderBy('id')->paginate((int)($filters['per_page']??25))->withQueryString();
        $matches=DB::table('discogs_identifications')->whereIn('offer_id',$offers->modelKeys())->get()->keyBy('offer_id');
        $counts=DB::table('discogs_identifications')->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total','status');
        return view('integrations.index',compact('integration','run','offers','matches','counts','filters'));
    }
    public function save(Request $r) {
        $data=$r->validate(['enabled'=>'required|boolean','token'=>'nullable|string|min:10|max:500|regex:/^[A-Za-z0-9_\-]+$/','remove_token'=>'sometimes|boolean','requests_per_minute'=>'required|integer|min:1|max:30','usage_authorized'=>'required|boolean']);
        $integration=ApiIntegration::discogs();
        if($r->boolean('remove_token'))$integration->secret=null;elseif(!empty($data['token']))$integration->secret=$data['token'];
        if($r->boolean('enabled')&&(!$integration->secret||!$r->boolean('usage_authorized')))return back()->withErrors(['enabled'=>'Para activar, configura el token y confirma que cuentas con autorización para este uso de la API.']);
        $integration->fill(['enabled'=>$r->boolean('enabled'),'options'=>array_merge($integration->options??[],['requests_per_minute'=>$data['requests_per_minute'],'usage_authorized'=>$r->boolean('usage_authorized')])])->save();
        return back()->with('status','Configuración de Discogs guardada. El token no se muestra ni se incluye en el código.');
    }
    public function test() {
        try {app(DiscogsClient::class)->get('/oauth/identity',[],true);ApiIntegration::discogs()->update(['tested_at'=>now(),'connection_status'=>'ok']);return back()->with('status','Conexión con Discogs verificada.');}
        catch(DiscogsWait $e){return back()->withErrors(['discogs'=>$e->getMessage().' Intenta después de '.$e->seconds.' segundos.']);}
        catch(\Throwable $e){ApiIntegration::discogs()->update(['tested_at'=>now(),'connection_status'=>'error']);return back()->withErrors(['discogs'=>'No se pudo verificar Discogs. Revisa el token, la autorización y la conexión del servidor.']);}
    }
    public function start(Request $r,DiscogsEnrichment $service) {
        $filtered=$r->boolean('disc_scan') && $r->filled('artist_filter');
        $data=$r->validate(['disc_scan'=>'nullable|boolean','artist_filter'=>'nullable|string|max:150','mode'=>'required|in:catalogue,selection','ids'=>'required_if:mode,selection|array|max:100','ids.*'=>'integer|distinct|exists:offers,id','duration_days'=>$filtered?'exclude':'required_if:mode,catalogue|integer|min:1|max:90']);
        $setting=ApiIntegration::discogs();
        if(!$setting->enabled||!$setting->secret||!($setting->options['usage_authorized']??false))return back()->withErrors(['discogs'=>'Configura y activa Discogs antes de iniciar el análisis.']);
        try {$run=$service->start($data['mode']==='selection'?$data['ids']:null,(int)($data['duration_days']??30),$r->boolean('disc_scan'),trim((string)($data['artist_filter']??'')));return back()->with('status','Recorrido '.$run->id.' preparado: '.$run->total.' publicaciones. El proceso programado continuará automáticamente.');}
        catch(\RuntimeException $e){return back()->withErrors(['discogs'=>$e->getMessage()]);}
    }
    public function startDirect(Request $r,DiscogsEnrichment $service) {
        $data=$r->validate(['ids'=>'required|array|min:1|max:100','ids.*'=>'integer|distinct|exists:offers,id']);
        $setting=ApiIntegration::discogs();
        if(!$setting->enabled||!$setting->secret||!($setting->options['usage_authorized']??false))return response()->json(['message'=>'Configura y activa Discogs antes de analizar.'],422);
        return response()->json($service->directState($service->startDirect($data['ids'])))->header('Cache-Control','no-store, private');
    }
    public function directStatus(DiscogsRun $run,DiscogsEnrichment $service) {
        abort_unless(in_array($run->mode,['manual','artist']),404);
        return response()->json($service->directState($run))->header('Cache-Control','no-store, private');
    }
    public function directStep(DiscogsRun $run,DiscogsEnrichment $service) {
        abort_unless(in_array($run->mode,['manual','artist']),404);
        $file=fopen(storage_path('framework/discogs-worker.lock'),'c');
        if(!$file)return response()->json(['message'=>'No se pudo abrir el bloqueo del proceso.'],503);
        if(!flock($file,LOCK_EX|LOCK_NB)){fclose($file);return response()->json($service->directState($run)+['busy'=>true])->header('Cache-Control','no-store, private');}
        try{return response()->json($service->advanceDirect($run))->header('Cache-Control','no-store, private');}
        finally{flock($file,LOCK_UN);fclose($file);}
    }
    public function control(Request $r,DiscogsRun $run,string $action) {
        DB::transaction(function()use($run,$action){
            $run=DiscogsRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            if($action==='pause'&&$run->status==='running')$run->update(['status'=>'paused','paused_at'=>now(),'message'=>'Pausado por administración; la consulta en curso puede terminar.']);
            if($action==='resume'&&$run->status==='paused')$run->update(['status'=>'running','paused_seconds'=>$run->paused_seconds+max(0,(int)$run->paused_at->diffInSeconds(now())),'paused_at'=>null,'message'=>'Recorrido reanudado.']);
            if($action==='stop'&&in_array($run->status,['running','paused']))$run->update(['status'=>'cancelled','finished_at'=>now(),'message'=>'Recorrido finalizado por administración. Las identificaciones terminadas se conservan.']);
        });
        if($r->expectsJson())return response()->json(['status'=>$run->fresh()->status])->header('Cache-Control','no-store, private');
        return back()->with('status','Estado del recorrido actualizado.');
    }
    public function status() {
        $run=DiscogsRun::whereIn('mode',['catalogue','selection'])->latest('id')->first();
        return response()->json(['run'=>$run?->only(['id','status','total','processed','message','heartbeat_at']),'requests'=>ApiIntegration::discogs()->requests])->header('Cache-Control','no-store, private');
    }
    public function show(Offer $offer) {
        $offer->load(['album','store']);$match=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();
        $work=$match?->catalog_album_id?DB::table('catalog_albums')->find($match->catalog_album_id):null;
        $edition=$match?->catalog_edition_id?DB::table('catalog_editions')->find($match->catalog_edition_id):null;
        $candidates=$match?json_decode($match->candidates??'[]',true):[];
        $integration=ApiIntegration::discogs();
        $nextQuery=request()->input('queue')==='manual'?app(\App\Services\DiscogsArtistRuns::class)->manual():app(\App\Services\DiscogsArtistRuns::class)->pending();
        $nextOfferId=request()->routeIs('admin.discogs.offer')?$nextQuery->where('offers.id','>',$offer->id)->orderBy('offers.id')->value('offers.id'):null;
        return view('integrations.show',compact('offer','match','work','edition','candidates','integration','nextOfferId'));
    }
    public function candidates(Offer $offer,DiscogsEnrichment $service) {
        $match=DB::table('discogs_identifications')->where('offer_id',$offer->id)->first();
        abort_unless($match&&$match->status==='ambiguous',404);
        if(json_decode($match->candidates??'[]',true))return back()->with('status','Los candidatos ya están disponibles abajo.');
        $setting=ApiIntegration::discogs();
        if(!$setting->enabled||!$setting->secret||!($setting->options['usage_authorized']??false))return back()->withErrors(['discogs'=>'Configura y activa Discogs para recuperar los candidatos.']);
        $file=fopen(storage_path('framework/discogs-worker.lock'),'c');
        if(!$file)return back()->withErrors(['discogs'=>'No se pudo abrir el bloqueo del proceso.']);
        if(!flock($file,LOCK_EX|LOCK_NB)){fclose($file);return back()->withErrors(['discogs'=>'Hay otra consulta de Discogs en curso. Intenta nuevamente en unos segundos.']);}
        try {
            $offer->load('album');
            $data=app(DiscogsClient::class)->get('/database/search',app(\App\Services\DiscogsMatcher::class)->query($offer));
            $candidates=$service->searchCandidates($data['results']??[]);
            $evidence=json_decode($match->evidence??'[]',true)?:[];
            $evidence['search_total']=(int)($data['pagination']['items']??count($candidates));$evidence['displayed']=count($candidates);$evidence['details_checked']=false;
            DB::table('discogs_identifications')->where('id',$match->id)->where('status','ambiguous')->update(['candidates'=>json_encode($candidates),'evidence'=>json_encode($evidence),'updated_at'=>now()]);
            return back()->with('status',$candidates?'Candidatos recuperados. Revisa la lista debajo del resultado.':'La consulta actual no devolvió candidatos. Se conserva la identificación anterior.');
        }catch(DiscogsWait $e){return back()->withErrors(['discogs'=>$e->getMessage().' Intenta después de '.$e->seconds.' segundos.']);}
        catch(\Throwable $e){return back()->withErrors(['discogs'=>'No se pudieron recuperar los candidatos. Revisa la conexión de Discogs; el catálogo no se modificó.']);}
        finally{flock($file,LOCK_UN);fclose($file);}
    }
    private function reviewAction(callable $action) {
        $setting=ApiIntegration::discogs();
        if(!$setting->enabled||!$setting->secret||!($setting->options['usage_authorized']??false))return response()->json(['message'=>'Configura y activa Discogs antes de buscar.'],422);
        $file=fopen(storage_path('framework/discogs-worker.lock'),'c');
        if(!$file)return response()->json(['message'=>'No se pudo abrir el bloqueo del proceso.'],503);
        if(!flock($file,LOCK_EX|LOCK_NB)){fclose($file);return response()->json(['message'=>'Otra consulta está terminando. La búsqueda continuará en unos segundos.','retry_after'=>3],429);}
        try{return response()->json($action())->header('Cache-Control','no-store, private');}
        catch(DiscogsWait $e){return response()->json(['message'=>$e->getMessage(),'retry_after'=>$e->seconds],429)->header('Retry-After',(string)$e->seconds);}
        catch(\Illuminate\Validation\ValidationException $e){throw $e;}
        catch(\Throwable $e){report($e);return response()->json(['message'=>'No se pudo consultar Discogs. El catálogo se conserva. Revisa la conexión e intenta nuevamente.'],502);}
        finally{flock($file,LOCK_UN);fclose($file);}
    }
    public function searchReview(Request $request,Offer $offer,\App\Services\DiscogsReview $review) {
        $data=$request->validate(['fallback'=>'sometimes|boolean','search_step'=>'sometimes|integer|min:0|max:5','query'=>'sometimes|required|string|min:2|max:200']);
        return $this->reviewAction(function()use($request,$offer,$review,$data){
            if(isset($data['query']))return $review->search($offer,step:(int)($data['search_step']??0),manualQuery:$data['query']);
            $categories=app(\App\Services\DiscCategory::class);
            if($classified=$categories->review($offer))return $classified;
            $result=$review->search($offer,$request->boolean('fallback'),(int)$request->input('search_step',0),albumReview:true);
            if(!$result['candidates']&&!$result['fallback'])return $categories->review($offer,fallback:true)??$result;
            return $result;
        });
    }
    public function classifyReview(Request $request,Offer $offer,\App\Services\DiscCategory $categories) {
        $data=$request->validate(['category'=>'required|in:Varios,OST']);
        $categories->review($offer,$data['category']);
        return back()->with('status','Clasificación guardada como '.$data['category'].'.');
    }
    public function confirmReview(Request $request,Offer $offer,\App\Services\DiscogsReview $review) {
        $data=$request->validate(['review_token'=>'required|string|size:40','release_id'=>'required|integer|min:1']);
        return $this->reviewAction(fn()=>$review->confirm($offer,$data['review_token'],(int)$data['release_id'],(int)$request->user()->id,$request->boolean('automatic')));
    }
    public function revert(Offer $offer) {
        DB::transaction(function()use($offer){
            $offer=Offer::whereKey($offer->id)->lockForUpdate()->firstOrFail();
            $match=DB::table('discogs_identifications')->where('offer_id',$offer->id)->where('status','confirmed')->first();
            if(!$match)return;
            $artistOnly=(bool)(json_decode($match->evidence??'[]',true)['artist_only']??false);
            if((!$offer->reviewed||$artistOnly)&&$offer->album_id===$match->resolved_album_id) {
                $values=['album_id'=>$match->original_album_id];
                $evidence=json_decode($match->evidence??'{}',true);
                if (!$offer->reviewed && ($evidence['source_format']??null)==='unknown' &&
                    $offer->format===($evidence['discogs_format']??null)) {
                    $values['format']='unknown';
                }
                $offer->update($values);
            }
            DB::table('offers')->where('id',$offer->id)->update(['catalog_identity_id'=>null]);
            DB::table('discogs_identifications')->where('id',$match->id)->update(['status'=>'reverted','reason'=>'Asociación revertida por administración. No se volverá a procesar automáticamente.','updated_at'=>now()]);
            Cache::forget('seo:discovery:artists:v3');
        });
        return back()->with('status','Asociación revertida. Se conservan los datos de origen y el historial.');
    }
}
