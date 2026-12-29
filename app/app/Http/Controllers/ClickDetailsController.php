<?php
namespace App\Http\Controllers;
use App\Models\{OutboundClick,Store};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
class ClickDetailsController extends Controller {
    public function __invoke(Request $r){
        $portal=$r->routeIs('portal.*');
        $filters=$r->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','store_id'=>'nullable|integer|exists:stores,id','format'=>'nullable|in:cd,vinyl','offer_id'=>'nullable|integer|min:1']);
        $filters['from']=$filters['from']??now()->subDays(29)->toDateString();$filters['to']=$filters['to']??now()->toDateString();
        if($portal)$filters['store_id']=Auth::guard('store')->user()->store_id;
        $filters += $r->validate(['quality'=>['nullable',Rule::in(array_keys(OutboundClick::QUALITY_LABELS))]]);
        $query=OutboundClick::forReport($filters);
        $hasVisibleTime=OutboundClick::hasVisibleTimeColumns();
        $breakdown=OutboundClick::breakdown($filters,$hasVisibleTime);
        $quality=$filters['quality']??null;
        if ($quality && $hasVisibleTime) $query->where('quality',$quality);
        if($portal)$query->select(['id','store_id','offer_id','product_title','format','clicked_at','masked_ip','source','landing_path','page_path','campaign','medium','device','browser','os','city','region','country']);
        if ($portal && $hasVisibleTime) $query->addSelect('visible_ms','quality');
        // Reuse the breakdown for pagination instead of another COUNT over the same period.
        $total=$quality ? $breakdown[$quality]['total'] : array_sum(array_column($breakdown,'total'));
        $clicks=$query->orderByDesc('clicked_at')->orderByDesc('id')->paginate(30,total:$total)->appends($filters);
        $stores=$portal?collect():Store::orderBy('name')->get(['id','name']);
        $store=$portal?Auth::guard('store')->user()->store:null;
        return response()->view($portal?'portal.click-details':'click-details',compact('portal','filters','clicks','stores','store','breakdown'))->header('Cache-Control','no-store, private');
    }
}
