<?php
namespace App\Services;
use App\Models\ApiIntegration;
use Illuminate\Support\Facades\{Cache,DB,Http};
class DiscogsClient {
    public function get(string $path,array $query=[],bool $test=false,bool $fresh=false):array {
        if(!preg_match('~^/(?:database/search|(?:artists|releases|masters)/[1-9][0-9]*|oauth/identity)$~D',$path))throw new \RuntimeException('Ruta de Discogs no permitida.');
        $setting=ApiIntegration::discogs();
        if(!$setting->secret || (!$test&&!$setting->enabled))throw new \RuntimeException('Configura y activa Discogs en Integraciones.');
        $key='discogs:response:v3:'.hash('sha256',$path.'|'.http_build_query($query));
        if(!$test && !$fresh && ($cached=Cache::get($key))!==null)return $cached;
        DB::transaction(function()use($setting){
            $current=ApiIntegration::whereKey($setting->id)->lockForUpdate()->firstOrFail();
            if($current->next_request_at?->isFuture())throw new DiscogsWait(max(1,(int)ceil(now()->diffInSeconds($current->next_request_at))), 'Pausa para respetar el límite de Discogs.');
            $rate=max(1,min(60,(int)($current->options['requests_per_minute']??15)));
            $current->update(['next_request_at'=>now()->addSeconds((int)ceil(60/$rate)),'requests'=>$current->requests+1]);
        });
        $response=Http::baseUrl('https://api.discogs.com')->withHeaders(['Authorization'=>'Discogs token='.$setting->secret,'Accept'=>'application/json'])
            ->withUserAgent('SoloDiscos/1.0 +https://www.solodiscos.cl/contacto')->connectTimeout(8)->timeout(20)->withOptions(['allow_redirects'=>false])->get($path,$query);
        if($response->status()===429 || $response->serverError()) {
            $seconds=max(60,min(3600,(int)($response->header('Retry-After')?:120)));
            $this->pause($setting,$seconds);throw new DiscogsWait($seconds,'Discogs solicitó una pausa o está temporalmente indisponible.');
        }
        if(in_array($response->status(),[401,403])) {
            $setting->update(['enabled'=>false,'connection_status'=>'Credencial rechazada o acceso no autorizado.']);
            throw new \RuntimeException('Discogs rechazó el acceso; la integración quedó desactivada.');
        }
        $response->throw();$data=$response->json();
        if(!is_array($data))throw new \RuntimeException('Discogs no devolvió JSON válido.');
        // Release responses may include marketplace prices/community fields by default.
        // Keep only database identification metadata, including in the temporary cache.
        if(str_starts_with($path,'/releases/')) {
            $fields=['id','title','artists','master_id','formats','year','country','labels','identifiers','genres','styles'];
            if($fresh)$fields[]='tracklist';
            $data=array_intersect_key($data,array_flip($fields));
        }
        if(str_starts_with($path,'/artists/'))$data=array_intersect_key($data,array_flip(['id','profile']));
        if(str_starts_with($path,'/masters/') && $fresh)$data=array_intersect_key($data,array_flip(['id','year','genres','styles','tracklist','artists']));
        if($path==='/database/search')$data=['pagination'=>$data['pagination']??[], 'results'=>array_map(fn($result)=>array_intersect_key($result,array_flip(['id','title','type','format','country','year','catno','label','master_id','barcode','genre','style','thumb','cover_image'])),$data['results']??[])];
        $limit=$response->header('X-Discogs-Ratelimit');$remaining=$response->header('X-Discogs-Ratelimit-Remaining');
        if(is_numeric($remaining) && (int)$remaining<=2)$this->pause($setting,60);
        elseif(is_numeric($limit) && (int)$limit>0)$this->pause($setting,(int)ceil(60/min((int)$limit,max(1,(int)($setting->options['requests_per_minute']??15)))));
        // API response cache is temporary, shared across stores and never indefinite.
        if(!$test && !$fresh)Cache::put($key,$data,now()->addHours(6));
        return $data;
    }
    private function pause(ApiIntegration $setting,int $seconds):void {
        ApiIntegration::whereKey($setting->id)->update(['next_request_at'=>now()->addSeconds($seconds)]);
    }
}
