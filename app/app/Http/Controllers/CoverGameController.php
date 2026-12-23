<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Services\AlbumUrl;
use Illuminate\Support\Facades\Cache;

class CoverGameController extends Controller
{
    public function index()
    {
        $ids = Cache::remember('games:cover-pool:v1', 300, function () {
            return Offer::available()->whereNotNull('image')->where('image','!=','')
                ->selectRaw('MIN(id) AS cover_id')->groupBy('album_id')
                ->orderByRaw('COUNT(DISTINCT store_id) DESC')->limit(100)->pluck('cover_id')->all();
        });

        $records = Offer::available()->whereIn('id',$ids)
            ->with('album:id,artist,title,slug')->get(['id','album_id','image','format'])
            ->filter(fn ($offer) => $offer->album && filter_var($offer->image,FILTER_VALIDATE_URL)
                && in_array(parse_url($offer->image,PHP_URL_SCHEME),['https','http'],true)
                && !preg_match('/placeholder|no[-_]?image|no[-_]?cover|default[-_]?cover/i',$offer->image))
            ->unique('image')->unique(fn ($offer) => mb_strtolower($offer->album->artist.'|'.$offer->album->title))
            ->shuffle()->values()->map(fn ($offer) => [
                'artist'=>$offer->album->artist,
                'title'=>$offer->album->title,
                'image'=>$offer->image,
                'url'=>AlbumUrl::route([$offer->album,$offer->format]),
            ]);

        return view('games.covers',compact('records'));
    }
}
