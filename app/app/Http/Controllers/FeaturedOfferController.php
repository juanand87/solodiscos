<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use Illuminate\Http\Request;

class FeaturedOfferController extends Controller
{
    public function index(Request $request)
    {
        $search = trim($request->validate(['q'=>'nullable|string|max:150'])['q'] ?? '');
        $pinned = Offer::where('featured_pin', true)->with(['album','store'])->orderBy('id')->get();
        $visibleIds = $pinned->isEmpty() ? [] : Offer::available()->whereKey($pinned->modelKeys())->pluck('id')->all();
        $candidates = Offer::available()->viniloteca()->where('featured_pin', false)->with('album');
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $candidates->where(function ($query) use ($pattern) {
                $query->where('title','like',$pattern)->orWhereHas('album', function ($album) use ($pattern) {
                    $album->where('artist','like',$pattern)->orWhere('title','like',$pattern);
                });
            });
        }
        $offers = $candidates->orderBy('title')->orderBy('id')->paginate(20)->withQueryString();

        return view('admin-featured-offers', compact('pinned','visibleIds','offers','search'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['offer_id'=>'required|integer']);
        $offer = Offer::available()->viniloteca()->findOrFail($data['offer_id']);
        $offer->update(['featured_pin'=>true]);

        return back()->with('status','Disco fijado en Destacados para comparar.');
    }

    public function destroy(Offer $offer)
    {
        $offer->update(['featured_pin'=>false]);

        return back()->with('status','Disco retirado de la selección fija.');
    }
}
