<?php
namespace App\Http\Controllers;
use App\Models\{Offer,DiscogsRun,ApiIntegration};
use App\Services\{DiscogsArtistRuns,DiscogsEnrichment};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DiscogsReviewController extends Controller {
    public function index(Request $request,DiscogsArtistRuns $service) {
        $filters=$request->validate(['q'=>'nullable|string|max:150','status'=>'nullable|in:pending,manual,confirmed','per_page'=>'nullable|integer|in:25,50,100']);
        $query=Offer::with(['store','album'])->whereNull('excluded_reason')->whereIn('format',['cd','vinyl']);$status=$filters['status']??'pending';
        if($status==='pending')$query=$service->pending()->with(['store','album']);
        elseif($status==='manual')$query=$service->manual()->with(['store','album']);
        else $query->whereIn('id',DB::table('discogs_identifications')->where('status','confirmed')->select('offer_id'));
        if($request->filled('q'))$query->where('title','like','%'.$filters['q'].'%');
        $offers=$query->orderBy('id')->paginate((int)($filters['per_page']??25))->withQueryString();
        $matches=DB::table('discogs_identifications')->whereIn('offer_id',$offers->modelKeys())->get()->keyBy('offer_id');
        return view('discogs.index',compact('offers','matches','filters','status'));
    }
    public function artist(Request $request,DiscogsArtistRuns $service) {
        $data=$request->validate(['artist'=>'nullable|string|min:2|max:100']);$artist=trim($data['artist']??'');
        $count=$artist!==''?$service->matching($artist)->count():null;$integration=ApiIntegration::discogs();
        $run=DiscogsRun::where('mode','artist')->whereIn('status',['running','paused'])->latest('id')->first();
        return view('discogs.artist',compact('artist','count','integration','run'));
    }
    public function startArtist(Request $request,DiscogsArtistRuns $service,DiscogsEnrichment $enrichment) {
        $data=$request->validate(['artist'=>'required|string|min:2|max:100','cover_min'=>'required_without:cover_level|integer|min:0|max:100','cover_level'=>'required_without:cover_min|in:high,low']);
        $setting=ApiIntegration::discogs();
        if(!$setting->enabled||!$setting->secret||!($setting->options['usage_authorized']??false))return response()->json(['message'=>'Configura y activa Discogs en Integraciones antes de procesar.'],422);
        try{return response()->json($enrichment->directState($service->start(trim($data['artist']),$data['cover_level']??(int)$data['cover_min'])))->header('Cache-Control','no-store, private');}
        catch(\RuntimeException $e){return response()->json(['message'=>$e->getMessage()],422);}
    }
    public function logs() {
        $runs=DiscogsRun::latest('id')->paginate(25);return view('discogs.logs',compact('runs'));
    }
    public function run(DiscogsRun $run) {
        $items=DB::table('discogs_run_items as i')->leftJoin('offers as o','o.id','=','i.offer_id')->leftJoin('stores as s','s.id','=','o.store_id')->where('i.run_id',$run->id)
            ->select('i.*','o.title','o.format','s.name as store_name')->orderBy('i.id')->paginate(50);
        return view('discogs.run',compact('run','items'));
    }
}
