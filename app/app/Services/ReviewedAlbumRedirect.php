<?php
namespace App\Services;
use App\Models\{Album,CoverMatch,Offer};
class ReviewedAlbumRedirect {
    /** @return \Illuminate\Database\Eloquent\Collection<int, Album> */
    public function sources(Album $album): \Illuminate\Database\Eloquent\Collection
    {
        $matches = CoverMatch::where('status','accepted')
            ->where(fn ($query) => $query->where('left_album_id',$album->id)->orWhere('right_album_id',$album->id))
            ->get(['format','changes']);
        $sourceIds = Album::where('merged_into_album_id',$album->id)->pluck('id')->all();
        foreach ($matches as $match) {
            $changes = collect($match->changes ?? [])->where('target_album_id',$album->id);
            if ($changes->isEmpty()) continue;

            $movedOffers = $album->offers()->discoverable()->where('format',$match->format)
                ->whereIn('id',$changes->pluck('offer_id'))->pluck('id');
            foreach ($changes->whereIn('offer_id',$movedOffers) as $change) {
                $sourceIds[] = $change['previous_album_id'];
            }
        }

        return Album::whereKey(array_unique($sourceIds))->get();
    }

    public function target(Album $album,?string $format):?array {
        if ($album->merged_into_album_id && $destination=Album::find($album->merged_into_album_id)) {
            $formats=$destination->offers()->discoverable()->distinct()->pluck('format');
            if ($format===null) $format=$formats->contains('vinyl')?'vinyl':$formats->first();
            if ($formats->contains($format)) return [$destination,$format];
            return null;
        }
        $matches=CoverMatch::where('status','accepted')->where(fn($q)=>$q->where('left_album_id',$album->id)->orWhere('right_album_id',$album->id));
        if($format)$matches->where('format',$format);
        $targets=[];
        foreach($matches->get(['format','changes']) as $match)foreach($match->changes??[] as $change){
            if((int)($change['previous_album_id']??0)!==$album->id)continue;
            $offer=Offer::discoverable()->whereKey($change['offer_id']??0)->where('album_id',$change['target_album_id']??0)->where('format',$match->format)->with('album')->first();
            if($offer)$targets[$offer->album_id.':'.$offer->format]=[$offer->album,$offer->format];
        }
        // Keep old indexed URLs useful after a verified automatic identity association.
        if(\Illuminate\Support\Facades\Schema::hasTable('discogs_identifications')) {
            $identifications=\Illuminate\Support\Facades\DB::table('discogs_identifications')->where('original_album_id',$album->id)->where('status','confirmed')->whereNotNull('resolved_album_id')->where('resolved_album_id','!=',$album->id)->get(['offer_id','resolved_album_id']);
            foreach($identifications as $identification) {
                $query=Offer::discoverable()->whereKey($identification->offer_id)->where('album_id',$identification->resolved_album_id)->with('album');
                if($format)$query->where('format',$format);
                if($offer=$query->first())$targets[$offer->album_id.':'.$offer->format]=[$offer->album,$offer->format];
            }
        }
        // No speculative redirects, no redirects after undo, and no ambiguous destinations.
        return count($targets)===1?reset($targets):null;
    }
}
