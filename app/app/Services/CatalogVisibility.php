<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
class CatalogVisibility {
    public function apply($query,string $alias='offers') {
        // Rank the complete eligible catalogue before applying searches, pages or formats.
        // A stable ID order gives an exact quota and nested selections at different percentages.
        $ranked=DB::table('offers as visibility_offers')->join('stores as visibility_stores','visibility_stores.id','=','visibility_offers.store_id')
            ->where('visibility_stores.active',true)->where('visibility_stores.portal_limited',true)->where('visibility_stores.commercial_agreement_active',false)
            ->where('visibility_stores.catalog_visibility_percent','<',100)->whereNull('visibility_offers.excluded_reason')->whereNull('visibility_offers.missing_since')
            ->where('visibility_offers.availability','in_stock')->whereNotNull('visibility_offers.album_id')->whereIn('visibility_offers.format',['cd','vinyl'])
            ->where('visibility_offers.price','>',0)->where('visibility_offers.checked_at','>=',now()->subDays(\App\Models\Offer::PUBLICATION_FRESHNESS_DAYS))
            ->select('visibility_offers.id','visibility_stores.catalog_visibility_percent')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY visibility_offers.store_id ORDER BY visibility_offers.id) as position_in_store, COUNT(*) OVER (PARTITION BY visibility_offers.store_id) as eligible_count');
        $hidden=DB::query()->fromSub($ranked,'visibility_ranked')->whereRaw('position_in_store * 100 > eligible_count * catalog_visibility_percent')->select('id');
        return $query->whereNotIn($alias.'.id',$hidden);
    }
}
