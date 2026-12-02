<?php
namespace App\Services;

use App\Models\Offer;
use Illuminate\Support\Facades\{Cache,Http};
use Illuminate\Validation\ValidationException;

class DiscogsCoverComparison {
    private function fingerprint(?string $url):array {
        if(!$url)return ['status'=>'unavailable','reason'=>'Sin imagen disponible.'];
        $key='discogs:cover-hash:'.DiscogsVisualMatch::VERSION.':'.hash('sha256',$url);
        if($cached=Cache::get($key))return $cached;
        try {
            $parts=parse_url($url);
            if(!$parts||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])||preg_match('/[\x00-\x20]/',$url))throw new \RuntimeException('URL de portada inválida.');
            $base=($parts['scheme']??'').'://'.$parts['host'].(isset($parts['port'])?':'.$parts['port']:'');
            $ips=app(StoreClient::class)->validateUrl($base);$ip=$ips[0];$address=str_contains($ip,':')?'['.$ip.']':$ip;
            $port=$parts['port']??(($parts['scheme']??'')==='https'?443:80);
            $max=5*1024*1024;
            $response=Http::withHeaders(['Accept'=>'image/jpeg,image/png,image/webp'])->withUserAgent('SoloDiscos/1.0 +https://www.solodiscos.cl/contacto')
                ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false,'curl'=>[CURLOPT_RESOLVE=>[$parts['host'].':'.$port.':'.$address]],
                    'progress'=>function($total,$downloaded)use($max){if($downloaded>$max)throw new \RuntimeException('Imagen demasiado grande.');}])->get($url);
            if(!$response->successful()||strlen($response->body())>$max)throw new \RuntimeException('Portada no disponible para comparar.');
            $data=app(PerceptualHash::class)->fromBytes($response->body());
            try{$value=['status'=>'ready','hash'=>$data['phash'],'colors'=>app(DiscogsVisualMatch::class)->colors($data['image'])];}finally{imagedestroy($data['image']);}
        }catch(\Throwable $e){$value=['status'=>'unavailable','reason'=>'No se pudo obtener una huella visual de esta portada.'];}
        Cache::put($key,$value,now()->addMinutes($value['status']==='ready'?360:15));
        return $value;
    }
    public function advance(Offer $offer,string $token):array {
        $key='discogs:review:'.$token;$snapshot=Cache::get($key);
        if(!$snapshot||$snapshot['offer_id']!==$offer->id)throw ValidationException::withMessages(['review'=>'La búsqueda venció. Analiza nuevamente este disco.']);
        if($snapshot['fingerprint']!==app(CatalogIdentity::class)->fingerprint($offer)||($snapshot['store_image']??null)!==$offer->image)throw ValidationException::withMessages(['review'=>'La publicación o su portada cambió. Analiza nuevamente este disco.']);
        $comparison=($snapshot['comparison']['algorithm']??null)===DiscogsVisualMatch::VERSION?$snapshot['comparison']:['results'=>[],'algorithm'=>DiscogsVisualMatch::VERSION];
        // Each browser request downloads at most one image, with a 15 second
        // timeout. Only hashes are cached; images are never written to disk.
        if(!isset($comparison['source']))$comparison['source']=$this->fingerprint($snapshot['store_image']??null);
        elseif($comparison['source']['status']==='ready')foreach($snapshot['candidates'] as $candidate){
            $id=(string)$candidate['id'];if(isset($comparison['results'][$id]))continue;
            $hash=$this->fingerprint($candidate['image']??$candidate['thumbnail']??null);
            $match=$hash['status']==='ready'?app(DiscogsVisualMatch::class)->compare($comparison['source'],$hash):['level'=>'unknown','label'=>DiscogsVisualMatch::LABELS['unknown']];
            $comparison['results'][$id]=['release_id'=>(int)$id,'status'=>$hash['status']]+$match;break;
        }
        $snapshot['comparison']=$comparison;Cache::put($key,$snapshot,now()->addHours(6));
        return ['complete'=>$comparison['source']['status']!=='ready'||count($comparison['results'])>=count($snapshot['candidates']),
            'source_status'=>$comparison['source']['status'],'results'=>array_values($comparison['results']),'algorithm'=>DiscogsVisualMatch::VERSION];
    }
}
