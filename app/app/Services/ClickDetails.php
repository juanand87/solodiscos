<?php
namespace App\Services;
use App\Models\{Offer,OutboundClick};
use App\Http\Middleware\CaptureVisitSource;
use Illuminate\Http\Request;
class ClickDetails {
    public static function mask(?string $ip): ?string {
        if(!filter_var($ip,FILTER_VALIDATE_IP))return null;
        if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))return preg_replace('/\.[0-9]+$/','.*',$ip);
        return implode(':',array_slice(str_split(bin2hex(inet_pton($ip)),4),0,3)).'::/48';
    }
    public function record(Request $r,Offer $offer): void {
        $source=$r->session()->get('outbound_source',[]);
        if(($source['expires']??0)<now()->timestamp)$source=[];
        $ua=strtolower((string)$r->userAgent());
        $browser=match(true){str_contains($ua,'edg')=>'Edge',str_contains($ua,'opr/')=>'Opera',str_contains($ua,'firefox')||str_contains($ua,'fxios')=>'Firefox',str_contains($ua,'chrome')||str_contains($ua,'crios')=>'Chrome',str_contains($ua,'safari')=>'Safari',default=>'Otro / desconocido'};
        $os=match(true){str_contains($ua,'android')=>'Android',preg_match('/iphone|ipad|ipod/',$ua)===1=>'iOS / iPadOS',str_contains($ua,'windows')=>'Windows',str_contains($ua,'mac os')=>'macOS',str_contains($ua,'linux')=>'Linux',default=>'Otro / desconocido'};
        $ref=$r->header('referer');$refHost=strtolower((string)parse_url($ref??'',PHP_URL_HOST));
        $own=preg_replace('/^www\./','',strtolower((string)parse_url(config('app.url'),PHP_URL_HOST)));
        $page=$refHost && preg_replace('/^www\./','',$refHost)===$own?CaptureVisitSource::path($ref):null;
        $ip=filter_var($r->ip(),FILTER_VALIDATE_IP)?$r->ip():null;
        $location=app(ClickGeolocation::class)->lookup($ip)??[];
        OutboundClick::create(['store_id'=>$offer->store_id,'offer_id'=>$offer->id,'product_title'=>mb_substr($offer->title,0,255),'format'=>$offer->format,'clicked_at'=>now(),
            'ip'=>$ip,'masked_ip'=>self::mask($ip),'source'=>$source['source']??'Directo / no informado','landing_path'=>$source['landing_path']??null,
            'page_path'=>$page,'campaign'=>$source['campaign']??null,'medium'=>$source['medium']??null,
            'device'=>preg_match('/ipad|tablet/',$ua)?'Tablet':(preg_match('/mobile|iphone|android/',$ua)?'Móvil':'Escritorio'),'browser'=>$browser,'os'=>$os]
            +ClickEvidence::measure($r,$offer->id,!$source && !$page)+$location);
    }
}
