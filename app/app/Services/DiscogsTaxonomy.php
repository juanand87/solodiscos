<?php
namespace App\Services;
use App\Models\Offer;
use Illuminate\Support\Facades\DB;

class DiscogsTaxonomy {
    public const VERSION=1;
    private function titleKey(string $value,string $artist):string {
        $matcher=app(DiscogsMatcher::class);$value=preg_replace('/\s*\(\d+(?:st|nd|rd|th) anniversary(?: edition)?\)\s*$/iu','',$value);
        $key=$matcher->text($matcher->title($value));$prefix=$matcher->text($artist);
        if($prefix!==''&&str_starts_with($key,$prefix.' '))$key=trim(substr($key,strlen($prefix)));
        return preg_replace('/^the\s+/','',$key);
    }
    public function missing(string $status='unmatched_album'):array {
        return ['version'=>self::VERSION,'status'=>$status,'genres'=>[],'styles'=>[],'release_ids'=>[],
            'reason'=>'Artista conservado; género y estilo pendientes: no se confirmó una referencia del mismo álbum.'];
    }
    public function classify(Offer $offer,array $releases,int $artistId,string $artistName):array {
        if($artistId<=0)return $this->missing();
        $matcher=app(DiscogsMatcher::class);$expected=$matcher->expected($offer);
        $keys=array_values(array_filter(array_unique(array_map(fn($title)=>$this->titleKey((string)$title,$artistName),[$offer->album?->title,$expected['title'],$offer->title]))));
        $matched=[];$masters=[];
        foreach($releases as $release){
            if(!collect($release['artists']??[])->contains(fn($a)=>(int)($a['id']??0)===$artistId))continue;
            if(!collect($release['formats']??[])->contains(fn($f)=>($f['name']??'')===$matcher->searchFormat($offer)))continue;
            $releaseTitle=$this->titleKey($release['title']??'',$artistName);
            if(!in_array($releaseTitle,$keys,true) && !in_array($matcher->compilationTitle($releaseTitle,$artistName),$keys,true)){
                $nearTitle=collect($keys)->contains(fn($key)=>$matcher->albumTitleRank($key,$releaseTitle)>0);
                if(!$nearTitle||!$matcher->evaluate($offer,$release,'barcode')['barcode'])continue;
            }
            if(!empty($release['master_id']))$masters[(int)$release['master_id']]=true;
            $matched[(int)$release['id']]=$release;
        }
        if(!$matched)return $this->missing();
        if(count($masters)>1){$result=$this->missing('ambiguous_album');$result['reason']='Artista conservado; las referencias coinciden en título pero pertenecen a obras distintas. Género y estilo pendientes.';return $result;}
        $genres=[];$styles=[];
        foreach($matched as $release)foreach(['genres','styles'] as $field)foreach((array)($release[$field]??[]) as $value){
            if(!is_string($value))continue;$value=trim($value);if($value===''||mb_strlen($value)>150)continue;
            if($field==='genres')$genres[$matcher->text($value)]=$value;else $styles[$matcher->text($value)]=$value;
        }
        $status=$genres&&$styles?'classified':($genres||$styles?'partial':'not_provided');
        return ['version'=>self::VERSION,'status'=>$status,'genres'=>array_values($genres),'styles'=>array_values($styles),'release_ids'=>array_keys($matched),
            'reason'=>$status==='classified'?'Género y estilo guardados desde referencias del mismo álbum.':($status==='partial'?'Clasificación parcial: Discogs no informa todos los datos en las referencias del álbum.':'Discogs no informa género ni estilo en las referencias del álbum.')];
    }
    public function save(Offer $offer,array $taxonomy):void {
        DB::table('offers')->where('id',$offer->id)->update(['discogs_genres'=>json_encode($taxonomy['genres']??[]),'discogs_styles'=>json_encode($taxonomy['styles']??[]),
            'discogs_taxonomy_status'=>$taxonomy['status'],'discogs_taxonomy_checked_at'=>now()]);
    }
}
