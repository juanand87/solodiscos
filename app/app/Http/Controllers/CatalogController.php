<?php
namespace App\Http\Controllers;
use App\Models\{Album,Offer,Store};
use Illuminate\Http\Request;
class CatalogController extends Controller {
    public function index(Request $r) {
        $settings=$r->validate(['per_page'=>'nullable|integer|in:25,50,100,250','page'=>'nullable|integer|min:1|max:100000']);
        $perPage=(int)($settings['per_page']??25);
        $filter=function($q) use($r) {
            $q->available();
            if (in_array($r->format,['cd','vinyl'])) $q->where('format',$r->format);
            if (in_array($r->condition,['new','used','unknown'])) $q->where('condition',$r->condition);
        };
        $query=Offer::select('album_id','format'); $filter($query);
        if ($r->filled('q')) $query->whereHas('album',fn($q)=>$q->where(fn($q)=>$q->where('title','like','%'.$r->string('q').'%')->orWhere('artist','like','%'.$r->string('q').'%')));
        $query->groupBy('album_id','format');
        if ($r->input('sort','stores')==='stores') $query->orderByRaw('COUNT(DISTINCT store_id) DESC');
        elseif ($r->sort==='recent') $query->orderByRaw('MAX(updated_at) DESC');
        $publications=$query->orderBy(Album::select('artist')->whereColumn('albums.id','offers.album_id')->limit(1))->orderBy('album_id')->orderBy('format')->paginate($perPage)->withQueryString();
        abort_if((int)$r->input('page',1)>1&&$publications->isEmpty(),404);
        $publications->load(['album.offers'=>function($q)use($filter){$q->with('store');$filter($q);}]);
        app(\App\Services\InitialPriceDiscounts::class)->attach($publications->getCollection()->flatMap(fn($publication)=>$publication->album->offers)->unique('id')->values());
        $landing=!$r->filled('q')&&!$r->filled('format')&&!$r->filled('condition')&&(int)$r->input('page',1)===1;
        $partnerStores=$landing?Store::where('active',true)->whereIn('id',Offer::available()->select('store_id')->distinct())->orderBy('name')->get(['id','name','logo_url']):collect();
        // Only the landing banner uses this one cover; do not sort the whole catalogue by polling time.
        $bannerCovers=$landing?Offer::available()->where('format','cd')->whereNotNull('image')->orderByDesc('id')->limit(1)->get(['image','title']):collect();
        $featuredPublications=collect();
        if($landing){
            $featuredPublications=Offer::available()->whereNotNull('image')->select('album_id','format')->groupBy('album_id','format')
                ->orderByRaw('COUNT(DISTINCT store_id) DESC')->orderBy('album_id')->orderBy('format')->limit(10)->get();
            $featuredPublications->load(['album.offers'=>fn($q)=>$q->available()->with('store')]);
            app(\App\Services\InitialPriceDiscounts::class)->attach($featuredPublications->flatMap(fn($p)=>$p->album->offers)->unique('id')->values());
        }
        return view('catalog',compact('publications','partnerStores','bannerCovers','perPage','featuredPublications'));
    }
    public function legacy(Request $r,Album $legacyAlbum,?string $format=null) {
        return $this->show($r,$legacyAlbum,$format,true);
    }
    public function show(Request $r,Album $album,?string $format=null,bool $legacy=false) {
        $format=$format==='vinilo'?'vinyl':$format;
        $filters=$r->validate(['condition'=>'nullable|in:new,used,unknown','currency'=>'nullable|in:CLP','comparison'=>'nullable|boolean','return_to'=>'nullable|string|max:4096']);
        $return=$filters['return_to']??'';
        $backUrl=preg_match('~^(?:/|/artistas/[a-f0-9]{16}/[a-z0-9-]+|/tiendas-de-discos/[1-9][0-9]*/[a-z0-9-]+)(?:\?[^\r\n#]*)?(?:#catalogo)?$~D',$return)?$return:route('catalog').'#catalogo';
        $filter=function($q)use($filters){
            $q->available();
            if(!empty($filters['condition']))$q->where('condition',$filters['condition']);
            if(!empty($filters['currency']))$q->where('currency',$filters['currency']);
            if(!empty($filters['comparison']))$q->where('checked_at','>=',now()->subHours(\App\Services\PriceHistory::MAX_GAP_HOURS));
        };
        $formats=$album->offers()->discoverable()->distinct()->orderBy('format')->pluck('format');
        if($formats->isEmpty()||($format&&!$formats->contains($format))){
            if($target=app(\App\Services\ReviewedAlbumRedirect::class)->target($album,$format))return redirect()->to(\App\Services\SeoMetadata::url(\App\Services\AlbumUrl::path($target[0],$target[1]),$r->query()),301);
        }
        abort_if($formats->isEmpty(),404);
        if (!$format)$format=$formats->contains('vinyl')?'vinyl':$formats->first();
        abort_unless($formats->contains($format),404);
        $path=\App\Services\AlbumUrl::path($album,$format);
        if($legacy || '/'.$r->path()!==$path)return redirect()->to(\App\Services\SeoMetadata::url($path,$r->query()),301);
        $cover=$album->offers()->discoverable()->where('format',$format)->whereNotNull('image')->orderByDesc('checked_at')->value('image');
        $album->load(['offers'=>function($q)use($filter,$format){$filter($q);$q->where('format',$format)->with('store')->orderBy('price');}]);
        app(\App\Services\InitialPriceDiscounts::class)->attach($album->offers);
        app(\App\Services\EngagementTracker::class)->album($r,$album,$format);
        $discovery=app(\App\Services\CatalogDiscovery::class);$artistProfile=$discovery->artists()[$discovery->artistKey($album->artist)]??null;
        $artistPath=$artistProfile['path']??route('catalog',['q'=>$album->artist],false);$relatedAlbums=$discovery->related($album,$format);
        return view('album',compact('album','format','formats','backUrl','artistPath','relatedAlbums','cover'));
    }
}
