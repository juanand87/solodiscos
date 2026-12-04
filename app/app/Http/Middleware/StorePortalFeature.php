<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class StorePortalFeature {
    public function handle(Request $request,Closure $next){
        $store=Auth::guard('store')->user()?->store;
        abort_unless($store,403);
        abort_if($request->routeIs('portal.plan*') && !config('store-portal.show_agreement'),404);
        if($request->routeIs('portal.integration*','portal.correction','portal.correction.submit'))abort_unless($store->isAssociated(),403,'Esta función requiere ingresar al Programa de Tiendas Asociadas.');
        if($request->routeIs('portal.plan*','portal.corrections'))abort_if($store->portalState()==='free',404);
        return $next($request);
    }
}
