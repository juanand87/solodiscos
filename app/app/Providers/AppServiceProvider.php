<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach(['availability-subscribe'=>[3,10],'availability-manage'=>[20,1],'availability-admin-send'=>[6,1]] as $name=>[$attempts,$minutes]){
            \Illuminate\Support\Facades\RateLimiter::for($name,fn(\Illuminate\Http\Request $r)=>
                \Illuminate\Cache\RateLimiting\Limit::perMinutes($minutes,$attempts)->by($r->user('web')?'admin:'.$r->user('web')->id:'ip:'.$r->ip()));
        }
        \Illuminate\Support\Facades\RateLimiter::for('public-contact',fn(\Illuminate\Http\Request $request)=>
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10,3)->by(hash('sha256',(string)$request->ip())));
        // Named limits isolate each portal action instead of sharing the generic IP counter.
        foreach(['portal-plan-sign'=>[5,1],'portal-plan-request'=>[5,1],'portal-register'=>[5,60],'portal-password-email'=>[3,1],'portal-password-reset'=>[5,1],
            'portal-resend'=>[2,1],'portal-verify'=>[6,1],'portal-logout'=>[10,1],'portal-correction'=>[10,1],'portal-integration-key'=>[5,1]] as $name=>[$attempts,$minutes]){
            \Illuminate\Support\Facades\RateLimiter::for($name,fn(\Illuminate\Http\Request $request)=>
                \Illuminate\Cache\RateLimiting\Limit::perMinutes($minutes,$attempts)
                    ->by($request->user('store')?'account:'.$request->user('store')->id:'ip:'.$request->ip()));
        }
        \Illuminate\Support\Facades\RateLimiter::for('store-integration',fn(\Illuminate\Http\Request $request)=>
            \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by($request->bearerToken() ? 'token:'.hash('sha256',$request->bearerToken()) : 'ip:'.$request->ip()));
    }
}
