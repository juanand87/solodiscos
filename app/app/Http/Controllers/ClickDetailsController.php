<?php
namespace App\Http\Controllers;
use App\Models\{OutboundClick,Store};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class ClickDetailsController extends Controller {
    public function __invoke(Request $r){
        $portal=$r->routeIs('portal.*');
        $filters=$r->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','store_id'=>'nullable|integer|exists:stores,id','format'=>'nullable|in:cd,vinyl','offer_id'=>'nullable|integer|min:1']);
        $filters['from']=$filters['from']??now()->subDays(29)->toDateString();$filters['to']=$filters['to']??now()->toDateString();
        if($portal)$filters['store_id']=Auth::guard('store')->user()->store_id;
        $query=OutboundClick::query()->where('clicked_at','>=',now()->subDays(30))->whereBetween('clicked_at',[$filters['from'].' 00:00:00',$filters['to'].' 23:59:59']);
        foreach(['store_id','format','offer_id'] as $field)if(!empty($filters[$field]))$query->where($field,$filters[$field]);
        if($portal)$query->select(['id','store_id','offer_id','product_title','format','clicked_at','masked_ip','source','landing_path','page_path','campaign','medium','device','browser','os','city','region','country']);
        $clicks=$query->orderByDesc('clicked_at')->orderByDesc('id')->paginate(30)->appends($filters);
        $stores=$portal?collect():Store::orderBy('name')->get(['id','name']);
        $store=$portal?Auth::guard('store')->user()->store:null;
        return response()->view($portal?'portal.click-details':'click-details',compact('portal','filters','clicks','stores','store'))->header('Cache-Control','no-store, private');
    }
}
