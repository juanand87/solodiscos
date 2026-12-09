<?php
namespace App\Http\Controllers;

use App\Models\Offer;
use App\Services\InitialPriceDiscounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NoveltiesController extends Controller {
    public function index(Request $request,InitialPriceDiscounts $discounts) {
        $filters=$request->validate([
            'q'=>'nullable|string|max:150','format'=>['nullable',Rule::in(['cd','vinyl'])],
            'condition'=>['nullable',Rule::in(['new','used','unknown'])],
            'page'=>'nullable|integer|min:1|max:100000',
        ]);
        // All recorded returns, including reconstructed history; no arbitrary date cutoff.
        $returns=DB::table('offer_events')->where('type','restocked')
            ->where('previous_availability','out_of_stock')->where('availability','in_stock')
            ->where('occurred_at','<=',now())->select('offer_id')->selectRaw('MAX(occurred_at) as returned_at')->groupBy('offer_id');
        $filter=function($query)use($filters){
            $query->available();
            foreach(['format','condition'] as $field)if(!empty($filters[$field]))$query->where('offers.'.$field,$filters[$field]);
        };
        $query=Offer::query();$filter($query);
        $query->joinSub($returns,'returns',fn($join)=>$join->on('returns.offer_id','=','offers.id'))
            ->select('offers.album_id','offers.format')->selectRaw('MAX(returns.returned_at) as returned_at')
            ->groupBy('offers.album_id','offers.format');
        if(!empty($filters['q']))$query->whereHas('album',fn($album)=>$album->where(fn($q)=>$q->where('artist','like','%'.$filters['q'].'%')->orWhere('title','like','%'.$filters['q'].'%')));
        $publications=$query->orderByDesc('returned_at')->orderBy('offers.album_id')->orderBy('offers.format')->paginate(25)->withQueryString();
        abort_if((int)$request->input('page',1)>1&&$publications->isEmpty(),404);
        $publications->load(['album.offers'=>function($query)use($filter){$filter($query);$query->with('store');}]);
        $discounts->attach($publications->getCollection()->flatMap(fn($publication)=>$publication->album->offers)->unique('id')->values());
        return view('novelties',compact('publications','filters'));
    }
}
