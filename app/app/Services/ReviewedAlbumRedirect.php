<?php
namespace App\Services;
use App\Models\{Album,CoverMatch,Offer};
class ReviewedAlbumRedirect {
    public function target(Album $album,?string $format):?array {
        $matches=CoverMatch::where('status','accepted')->where(fn($q)=>$q->where('left_album_id',$album->id)->orWhere('right_album_id',$album->id));
        if($format)$matches->where('format',$format);
        $targets=[];
        foreach($matches->get(['format','changes']) as $match)foreach($match->changes??[] as $change){
            if((int)($change['previous_album_id']??0)!==$album->id)continue;
            $offer=Offer::discoverable()->whereKey($change['offer_id']??0)->where('album_id',$change['target_album_id']??0)->where('format',$match->format)->with('album')->first();
            if($offer)$targets[$offer->album_id.':'.$offer->format]=[$offer->album,$offer->format];
        }
        // No speculative redirects, no redirects after undo, and no ambiguous destinations.
        return count($targets)===1?reset($targets):null;
    }
}
