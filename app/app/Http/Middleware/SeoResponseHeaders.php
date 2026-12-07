<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class SeoResponseHeaders {
    public function handle(Request $request,Closure $next){
        $response=$next($request);
        if($request->is('avisos/*'))$response->headers->set('X-Robots-Tag','noindex, nofollow');
        if($request->is('admin','admin/*','tiendas','tiendas/*','api/v1/woocommerce/*','api/v1/mobile/*','login','ir/*','up','novedades/baja/*','opiniones/invitacion')||$response->getStatusCode()>=400)$response->headers->set('X-Robots-Tag','noindex, nofollow');
        return $response;
    }
}
