<?php
namespace App\Services;

use App\Models\{Album,Offer,Store};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;

class CatalogDiscovery {
    private ?array $artistIndex=null;
    private function rawArtistKey(string $name): string {return substr(app(ProductNormalizer::class)->key($name,'__artist__'),0,16);}
    public function artistKey(string $name): string {return $this->rawArtistKey(CatalogNames::artist($name));}
    public function artistByKey(string $key): ?array
    {
        $artists = $this->artists();
        if (isset($artists[$key])) return $artists[$key];
        foreach ($artists as $artist) {
            if (in_array($key,$artist['legacy_keys'],true)) return $artist;
        }
        return null;
    }
    public function artistPath(string $name): string {return '/artistas/'.$this->artistKey($name).'/'.(Str::slug(CatalogNames::artist($name))?:'artista');}
    public function storePath(Store|\stdClass $store): string {return '/tiendas-de-discos/'.$store->id.'/'.(Str::slug($store->name)?:'tienda');}
    public function artists(): array {
        if($this->artistIndex!==null)return $this->artistIndex;
        $packed=Cache::remember('seo:discovery:artists:v3',300,function(){
            $published=Offer::available()->select('album_id','format')->groupBy('album_id','format');
            $rows=AlbumArtists::directory($published->toBase())->get();
            $artists=[];
            foreach($rows as $row){
                $name=CatalogNames::artist($row->artist);if($name==='')continue;$key=$this->artistKey($name);
                if(!isset($artists[$key]))$artists[$key]=['name'=>$name,'key'=>$key,'path'=>$this->artistPath($name),'aliases'=>[],'count'=>0,'legacy_keys'=>[],'search_names'=>[]];
                $artists[$key]['aliases'][]=$row->artist;$artists[$key]['count']+=(int)$row->albums;
                $artists[$key]['legacy_keys'][]=$this->rawArtistKey($row->artist);
            }
            foreach ($artists as &$artist) {
                $artist['search_names']=array_unique([$artist['name'],...$artist['aliases'],...(CatalogNames::ARTIST_ALIASES[$artist['name']]??[])]);
                foreach ($artist['search_names'] as $alias) $artist['legacy_keys'][]=$this->rawArtistKey($alias);
                $artist['legacy_keys']=array_values(array_unique($artist['legacy_keys']));
            }
            unset($artist);
            foreach (Album::whereNotNull('original_artist')->whereColumn('artist','!=','original_artist')
                ->distinct()->get(['artist','original_artist']) as $row) {
                $key=$this->artistKey($row->artist);
                if (!isset($artists[$key])) continue;
                $artists[$key]['legacy_keys'][]=$this->rawArtistKey($row->original_artist);
                $artists[$key]['search_names'][]=$row->original_artist;
            }
            foreach (Album::whereNotNull('merged_into_album_id')->whereNotNull('artist')->distinct()->pluck('artist') as $oldName) {
                $key=$this->artistKey($oldName);
                if (!isset($artists[$key])) continue;
                $artists[$key]['legacy_keys'][]=$this->rawArtistKey($oldName);
                $artists[$key]['search_names'][]=$oldName;
            }
            uasort($artists,fn ($a,$b)=>strnatcasecmp(Str::ascii($a['name']),Str::ascii($b['name'])));
            // Keep the shared database-cache value below small hosting packet limits.
            return base64_encode(gzencode(json_encode($artists,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR),6));
        });
        return $this->artistIndex=json_decode(gzdecode(base64_decode($packed,true)),true,512,JSON_THROW_ON_ERROR);
    }
    public function stores(bool $onlyAvailable=true){
        $query=Store::where('active',true)->select(['id','name','url','logo_url']);
        if($onlyAvailable)$query->whereIn('id',Offer::available()->select('store_id')->distinct());
        $stores=$query->orderBy('name')->get();
        if(!$onlyAvailable){
            $counts=Offer::available()->whereIn('store_id',$stores->modelKeys())->select('store_id','format')->selectRaw('COUNT(DISTINCT album_id) as total')->groupBy('store_id','format')->get()->groupBy('store_id');
            foreach($stores as $store){$formats=($counts->get($store->id)??collect())->pluck('total','format');$store->setAttribute('cd_count',(int)($formats['cd']??0));$store->setAttribute('vinyl_count',(int)($formats['vinyl']??0));$store->setAttribute('publication_count',$store->cd_count+$store->vinyl_count);$store->setAttribute('has_publications',$store->publication_count>0);}
        }
        return $stores;
    }
    public function related(Album $album,string $format,?array $names=null){
        $names ??= AlbumArtists::names([$album->id])[$album->id] ?? [$album->artist];
        $aliases = [];
        foreach ($names as $name) {
            $profile=$this->artists()[$this->artistKey($name)]??null;
            array_push($aliases,...($profile['aliases']??[$name]));
        }
        $rows=Offer::available()->where('album_id','!=',$album->id)->where('format',$format)
            ->whereIn('album_id',AlbumArtists::idsFor($aliases))
            ->select('album_id','format')->groupBy('album_id','format')->orderBy('album_id')->limit(4)->get();
        $rows->load(['album.offers'=>fn($q)=>$q->available()->where('format',$format)->with('store')]);
        app(InitialPriceDiscounts::class)->attach($rows->flatMap(fn($p)=>$p->album->offers)->unique('id')->values());
        return $rows;
    }
    public function storeSummary(Store $store):array {
        $published=Offer::available()->where('store_id',$store->id)->select('album_id','format')->groupBy('album_id','format');
        $counts=DB::query()->fromSub($published->toBase(),'published')->select('format')->selectRaw('COUNT(*) as total')->groupBy('format')->pluck('total','format');
        return ['total'=>(int)($counts['cd']??0)+(int)($counts['vinyl']??0),'cd'=>(int)($counts['cd']??0),'vinyl'=>(int)($counts['vinyl']??0)];
    }
    public function publications(Request $r,?array $artists=null,?int $store=null,int $size=25){
        $filter=function($q)use($r,$artists,$store){
            $q->available();if($store)$q->where('store_id',$store);
            if($artists)$q->whereIn('album_id',AlbumArtists::idsFor($artists));
            if($r->filled('format'))$q->where('format',$r->input('format'));
            if($r->filled('condition'))$q->where('condition',$r->input('condition'));
        };
        $query=Offer::select('album_id','format');$filter($query);
        if ($r->filled('q')) AlbumArtists::search($query,$r->input('q'));
        $query->groupBy('album_id','format');
        $sort=$r->input('sort',$store!==null?'recent':'title');
        if($sort==='recent')$query->orderByRaw('MAX(offers.created_at) DESC')->orderByRaw('MAX(offers.id) DESC');
        elseif($sort==='price_asc')$query->orderByRaw('MIN(offers.price) ASC');
        elseif($sort==='price_desc')$query->orderByRaw('MIN(offers.price) DESC');
        elseif($sort==='artist')$query->orderBy(Album::select('artist')->whereColumn('albums.id','offers.album_id')->limit(1));
        $page=$query->orderBy(Album::select('title')->whereColumn('albums.id','offers.album_id')->limit(1))->orderBy('album_id')->orderBy('format')->paginate($size)->withQueryString();
        // Keep store membership/prices in the result query; load public competitors for the comparison count.
        $page->load(['album.offers'=>function($q)use($r){
            $q->available()->with('store');
            if($r->filled('format'))$q->where('format',$r->input('format'));
            if($r->filled('condition'))$q->where('condition',$r->input('condition'));
        }]);
        app(InitialPriceDiscounts::class)->attach($page->getCollection()->flatMap(fn($p)=>$p->album->offers)->unique('id')->values());
        $credits=AlbumArtists::names($page->pluck('album_id')->all());
        foreach ($page as $publication) {
            $publication->artistCredits=$credits[$publication->album_id]??null;
        }
        return $page;
    }
}
