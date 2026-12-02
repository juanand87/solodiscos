<?php
namespace App\Http\Middleware;

use App\Services\WebTraffic;
use Closure;
use Illuminate\Http\Request;

class MeasureWebTraffic
{
    public function handle(Request $request, Closure $next) {
        $response=$next($request);
        // Failed requests, redirects, suggestions, APIs and private pages are not visits.
        if($request->isMethod('GET') && $response->getStatusCode()===200
            && str_contains($response->headers->get('Content-Type',''),'text/html')
            && $request->routeIs('catalog','album','artists.index','artists.show','public-stores.index','public-stores.show','discounts','discounts.history','rankings','rankings.sample','rankings.statistics','policies.show','feedback.index','contact')) {
            app(WebTraffic::class)->record($request,$response);
        }
        return $response;
    }
}
