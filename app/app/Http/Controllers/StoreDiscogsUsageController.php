<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class StoreDiscogsUsageController extends Controller {
    public function __invoke(Request $request){
        $data=$request->validate(['installation_id'=>'required|uuid','day'=>'required|date_format:Y-m-d|before_or_equal:'.now('UTC')->toDateString(),'total'=>'required|integer|min:0|max:1000000000']);
        $identity=['store_id'=>$request->attributes->get('integration_store')->id,'installation_id'=>$data['installation_id'],'day'=>$data['day']];
        DB::transaction(function()use($identity,$data){
            DB::table('store_discogs_usage')->insertOrIgnore($identity+['total'=>0,'created_at'=>now(),'updated_at'=>now()]);
            $row=DB::table('store_discogs_usage')->where($identity)->lockForUpdate()->first();
            if($data['total']>$row->total)DB::table('store_discogs_usage')->where('id',$row->id)->update(['total'=>$data['total'],'updated_at'=>now()]);
        });
        return response()->json(['received'=>true]);
    }
}
