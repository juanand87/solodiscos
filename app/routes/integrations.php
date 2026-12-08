<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\StoreIntegrationController;
Route::prefix('v1/mobile')->middleware('throttle:90,1')->group(function(){
    $controller=\App\Http\Controllers\MobileApiController::class;
    Route::get('/config',[$controller,'config']);
    Route::get('/catalog',[$controller,'catalog']);
    Route::get('/stores',[$controller,'stores']);
    Route::get('/discounts',[$controller,'discounts']);
    Route::post('/chat',[$controller,'chat'])->middleware('throttle:10,1');
    Route::get('/albums/{album}/{format}',[$controller,'album'])->whereNumber('album')->where('format','cd|vinyl');
});
Route::middleware([\App\Http\Middleware\StoreIntegrationAccess::class,'throttle:store-integration'])->prefix('v1/woocommerce')->group(function(){
    Route::post('/discogs-usage',\App\Http\Controllers\StoreDiscogsUsageController::class);
    Route::post('/orders',[StoreIntegrationController::class,'orders']);
    Route::post('/orders/withdraw',[StoreIntegrationController::class,'withdraw']);
    Route::get('/summary',[StoreIntegrationController::class,'summary']);
    Route::get('/dashboard',[StoreIntegrationController::class,'dashboard']);
    Route::get('/attributed-orders',[StoreIntegrationController::class,'attributedOrders']);
});
