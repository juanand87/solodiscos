<?php
namespace App\Services;
use App\Models\Store;
class StoreSocialLinks {
    public const NETWORKS=['instagram'=>'Instagram','facebook'=>'Facebook','tiktok'=>'TikTok','youtube'=>'YouTube'];
    private const HOSTS=['instagram'=>['instagram.com','www.instagram.com'],'facebook'=>['facebook.com','www.facebook.com','m.facebook.com'],'tiktok'=>['tiktok.com','www.tiktok.com'],'youtube'=>['youtube.com','www.youtube.com','m.youtube.com','youtu.be']];
    public function valid(string $network,string $url):bool {
        $p=parse_url($url);
        return $p!==false&&($p['scheme']??'')==='https'&&in_array(strtolower($p['host']??''),self::HOSTS[$network]??[],true)&&!isset($p['user'])&&!isset($p['pass'])&&!isset($p['port']);
    }
    public function rules():array {
        $rules=[];
        foreach(self::NETWORKS as $network=>$label)$rules[$network.'_url']=['nullable','url:https','max:2000',function($attribute,$value,$fail)use($network,$label){if(!$this->valid($network,$value))$fail('Usa un enlace HTTPS de '.$label.'.');}];
        return $rules;
    }
    public function links(Store $store):array {
        $links=[];foreach(self::NETWORKS as $network=>$label){$url=$store->{$network.'_url'};if($url&&$this->valid($network,$url))$links[$network]=['label'=>$label,'url'=>$url];}return $links;
    }
}
