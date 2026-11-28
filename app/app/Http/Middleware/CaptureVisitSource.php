<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class CaptureVisitSource {
    public static function path(?string $url): ?string {
        if(!$url)return null;
        $parts=parse_url($url);
        if($parts===false)return null;
        return mb_substr($parts['path']??'/',0,1000);
    }
    public static function label(mixed $value): ?string {
        if(!is_string($value))return null;
        return preg_match('/^[a-zA-Z0-9_. -]{1,80}$/D',$value)?$value:null;
    }
    public function handle(Request $r,Closure $next){
        if($r->isMethod('GET') && $r->routeIs('catalog','album','discounts','rankings','rankings.*','artists.*','public-stores.*') && $r->hasSession()){
            $previous=$r->session()->get('outbound_source');
            $refHost=strtolower((string)parse_url($r->header('referer',''),PHP_URL_HOST));
            $external=$refHost && !in_array(preg_replace('/^www\./','',$refHost),[preg_replace('/^www\./','',strtolower($r->getHost())),preg_replace('/^www\./','',strtolower((string)parse_url(config('app.url'),PHP_URL_HOST)))],true);
            $utm=self::label($r->query('utm_source'));
            if(!$previous || ($previous['expires']??0)<now()->timestamp || $external || $utm){
                $r->session()->put('outbound_source',['source'=>$utm?:($external?$refHost:'Directo / no informado'),'landing_path'=>self::path($r->url()),
                    'campaign'=>self::label($r->query('utm_campaign')),'medium'=>self::label($r->query('utm_medium')),'expires'=>now()->addMinutes(30)->timestamp]);
            }
        }
        return $next($r);
    }
}
