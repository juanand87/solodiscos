<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{AdminController,CatalogController,CoverController};
Route::post('/visita/confirmar', [\App\Services\WebTraffic::class, 'confirm'])->name('traffic.confirm');
Route::get('/{category?}',[CatalogController::class,'index'])->where('category','vinilos|cds|vinilos/(?:baratos|usados|ofertas|musica-chilena)')->name('catalog');
Route::get('/juegos',[\App\Http\Controllers\CoverGameController::class,'index'])->name('games.covers');
Route::get('/juegos/trivia',[\App\Http\Controllers\TriviaController::class,'index'])->name('games.trivia');
Route::post('/juegos/trivia/pregunta',[\App\Http\Controllers\TriviaController::class,'question'])
    ->middleware('throttle:20,1,trivia-question:')->name('games.trivia.question');
Route::post('/juegos/trivia/respuesta',[\App\Http\Controllers\TriviaController::class,'answer'])
    ->middleware('throttle:20,1,trivia-answer:')->name('games.trivia.answer');
Route::prefix('juegos')->controller(\App\Http\Controllers\CoverGameController::class)->group(function () {
    Route::post('/iniciar','start')->middleware('throttle:10,1,game-start:')->block(90,90)->name('games.start');
    Route::post('/pregunta','question')->middleware('throttle:30,1,game-question:')->block(90,90)->name('games.question');
    Route::post('/tiempo','begin')->middleware('throttle:30,1,game-time:')->block(90,90)->name('games.begin');
    Route::post('/respuesta','answer')->middleware('throttle:30,1,game-answer:')->block(90,90)->name('games.answer');
    Route::post('/cuenta','account')->middleware('throttle:5,1,game-account:')->block(90,90)->name('games.account');
    Route::post('/salir','logout')->block(90,90)->name('games.logout');
});
Route::get('/novedades',[\App\Http\Controllers\NoveltiesController::class,'index'])->name('novelties');
Route::post('/discos/{album}/aviso/{format}',[\App\Http\Controllers\AvailabilityAlertController::class,'subscribe'])->whereNumber('album')->where('format','cd|vinyl')->middleware('throttle:availability-subscribe')->name('availability.subscribe');
Route::match(['get','post'],'/avisos/confirmar/{alert}',[\App\Http\Controllers\AvailabilityAlertController::class,'manage'])->whereNumber('alert')->middleware(['signed','throttle:availability-manage'])->name('availability.confirm');
Route::match(['get','post'],'/avisos/cancelar/{alert}',[\App\Http\Controllers\AvailabilityAlertController::class,'manage'])->whereNumber('alert')->middleware(['signed','throttle:availability-manage'])->name('availability.cancel');
Route::post('/discos/{album}/valoracion',[CatalogController::class,'rate'])->whereNumber('album')->middleware('throttle:20,1')->name('albums.rate');
Route::get('/buscar/artistas', \App\Http\Controllers\ArtistSuggestionController::class)->middleware('throttle:90,1')->name('search.artists');
Route::post('/asistente/buscar',[\App\Http\Controllers\AiChatController::class,'ask'])->middleware('throttle:10,1')->name('chat.ask');
Route::get('/logos/tiendas/{filename}',\App\Http\Controllers\StoreLogoController::class)->where('filename','[a-f0-9]{32}\\.png')->name('stores.logo.asset');
Route::get('/opiniones',[\App\Http\Controllers\FeedbackController::class,'index'])->name('feedback.index');
Route::get('/opiniones/invitacion',[\App\Http\Controllers\FeedbackController::class,'invitation'])->middleware('throttle:60,1')->name('feedback.invitation');
Route::post('/opiniones',[\App\Http\Controllers\FeedbackController::class,'submit'])->middleware('throttle:5,10')->name('feedback.submit');
Route::post('/opiniones/no-gracias',[\App\Http\Controllers\FeedbackController::class,'dismiss'])->middleware('throttle:20,1')->name('feedback.dismiss');
Route::match(['get','post'],'/novedades/baja/{subscriber}',function(\Illuminate\Http\Request $request,\App\Models\NewsletterSubscriber $subscriber){
    $controller=app(\App\Http\Controllers\FeedbackController::class);
    return $request->isMethod('post')?$controller->unsubscribe($subscriber):$controller->unsubscribeForm($subscriber);
})->middleware(['signed','throttle:20,1'])->whereNumber('subscriber')->name('newsletter.unsubscribe');
Route::get('/contacto',[\App\Http\Controllers\ContactController::class,'show'])->name('contact');
Route::post('/contacto',[\App\Http\Controllers\ContactController::class,'send'])->middleware('throttle:public-contact')->name('contact.send');
Route::get('/artistas',[\App\Http\Controllers\DiscoveryController::class,'artists'])->name('artists.index');
Route::get('/artistas/{key}/{slug?}',[\App\Http\Controllers\DiscoveryController::class,'artist'])->where('key','[a-f0-9]{16}')->name('artists.show');
Route::get('/tiendas-de-discos',[\App\Http\Controllers\DiscoveryController::class,'stores'])->name('public-stores.index');
Route::get('/tiendas-de-discos/{store}/{slug?}',[\App\Http\Controllers\DiscoveryController::class,'store'])->whereNumber('store')->name('public-stores.show');
Route::get('/sitemap.xml',[\App\Http\Controllers\SitemapController::class,'index'])->name('sitemap');
Route::get('/sitemap-paginas.xml',[\App\Http\Controllers\SitemapController::class,'pages'])->name('sitemap.pages');
Route::get('/sitemap-discos-{page}.xml',[\App\Http\Controllers\SitemapController::class,'albums'])->where('page','[1-9][0-9]{0,3}')->name('sitemap.albums');
Route::get('/sitemap-artistas-{page}.xml',[\App\Http\Controllers\SitemapController::class,'artists'])->where('page','[1-9][0-9]{0,3}')->name('sitemap.artists');
Route::get('/sitemap-tiendas.xml',[\App\Http\Controllers\SitemapController::class,'stores'])->name('sitemap.stores');
Route::get('/ir/{offer}',\App\Http\Controllers\OfferVisitController::class)->whereNumber('offer')->name('offers.visit');
Route::get('/descuentos',[\App\Http\Controllers\DiscountController::class,'index'])->name('discounts');
Route::get('/descuentos/{offer}',[\App\Http\Controllers\DiscountController::class,'history'])->whereNumber('offer')->name('discounts.history');
Route::get('/politicas/{policy}',function(string $policy){
    $pages=config('policies.pages');
    abort_unless(isset($pages[$policy]),404);
    return view('policies.show',['policy'=>$pages[$policy],'slug'=>$policy]);
})->where('policy','compras|transparencia|privacidad|seguridad|tiendas')->name('policies.show');
Route::get('/rankings',[\App\Http\Controllers\RankingController::class,'index'])->name('rankings');
Route::get('/rankings/estadisticas',[\App\Http\Controllers\RankingController::class,'index'])->name('rankings.statistics');
Route::get('/rankings/{store}/comparados/{condition}',[\App\Http\Controllers\RankingController::class,'sample'])->where('condition','new|used|all')->name('rankings.sample');
Route::get('/album/{legacyAlbum}/{format?}',[CatalogController::class,'legacy'])->whereNumber('legacyAlbum')->where('format','cd|vinyl|vinilo')->name('album.legacy');
Route::get('/album/{album:slug}/{format?}',[CatalogController::class,'show'])->where('album','[a-z0-9-]+')->where('format','cd|vinilo|vinyl')->name('album');
Route::get('/discos/{album:slug}/informacion/{kind}',[\App\Http\Controllers\DiscogsTextController::class,'show'])
    ->whereIn('kind',['artista','disco'])->name('albums.info');
Route::post('/discos/{album:slug}/informacion/{kind}',[\App\Http\Controllers\DiscogsTextController::class,'requestText'])
    ->whereIn('kind',['artista','disco'])->middleware('throttle:12,1,discogs-info:')->name('albums.info.request');
Route::get('/login',[AdminController::class,'login'])->name('login')->middleware('guest:web');
Route::post('/login',[AdminController::class,'authenticate'])->middleware('guest:web');
foreach (['customer'=>'juegos','admin'=>'admin'] as $account=>$prefix) {
    Route::prefix($prefix)->name($account.'.password.')->controller(\App\Http\Controllers\AccountPasswordController::class)->group(function () use ($account) {
        Route::get('/recuperar','form')->defaults('account',$account)->name('request');
        Route::post('/recuperar','send')->defaults('account',$account)->middleware('throttle:3,1,'.$account.'-password-email:')->name('email');
        Route::get('/recuperar/{token}','form')->defaults('account',$account)->name('reset');
        Route::post('/restablecer','reset')->defaults('account',$account)->middleware('throttle:5,1,'.$account.'-password-reset:')->name('update');
    });
}
Route::prefix('tiendas')->name('portal.')->group(function(){
    $auth=\App\Http\Controllers\StorePortalAuthController::class;
    $portal=\App\Http\Controllers\StorePortalController::class;
    Route::get('/ingresar',fn()=>app($auth)->form())->name('login');
    Route::post('/ingresar',[$auth,'login'])->name('login.submit');
    Route::get('/registro',fn()=>app($auth)->form('register'))->name('register');
    Route::post('/registro',[$auth,'register'])->middleware('throttle:portal-register')->name('register.submit');
    Route::get('/recuperar',[$auth,'forgot'])->name('password.request');
    Route::post('/recuperar',[$auth,'sendReset'])->middleware('throttle:portal-password-email')->name('password.email');
    Route::get('/recuperar/{token}',[$auth,'resetForm'])->name('password.reset');
    Route::post('/restablecer',[$auth,'reset'])->middleware('throttle:portal-password-reset')->name('password.update');
    Route::middleware(\App\Http\Middleware\StorePortalAccess::class.':no')->group(function()use($auth){
        Route::get('/verificar',[$auth,'verification'])->name('verification');
        Route::post('/verificar',[$auth,'resend'])->middleware('throttle:portal-resend')->name('resend');
        Route::get('/verificar/{id}/{hash}',[$auth,'verify'])->middleware(['signed','throttle:portal-verify'])->name('verify');
    });
    Route::post('/salir',[$auth,'logout'])->middleware('throttle:portal-logout')->name('logout');
    Route::middleware([\App\Http\Middleware\StorePortalAccess::class,\App\Http\Middleware\StorePortalFeature::class])->group(function()use($portal){
        Route::get('/',[$portal,'dashboard'])->name('dashboard');
        Route::get('/integracion',[\App\Http\Controllers\StoreIntegrationController::class,'index'])->name('integration');
        Route::post('/integracion/clave',[\App\Http\Controllers\StoreIntegrationController::class,'rotate'])->middleware('throttle:portal-integration-key')->name('integration.rotate');
        Route::delete('/integracion/clave',[\App\Http\Controllers\StoreIntegrationController::class,'revoke'])->name('integration.revoke');
        Route::get('/integracion/plugin',[\App\Http\Controllers\StoreIntegrationController::class,'download'])->name('integration.download');
        Route::get('/catalogo',[$portal,'catalog'])->name('catalog');
        Route::get('/estadisticas',[$portal,'statistics'])->name('statistics');
        Route::get('/estadisticas/clics',\App\Http\Controllers\ClickDetailsController::class)->name('statistics.clicks');
        Route::get('/estadisticas/discos/{album}/{format}',\App\Http\Controllers\EngagementDetailController::class)->whereNumber('album')->where('format','cd|vinyl')->name('statistics.disc');
        Route::get('/mayoristas',[\App\Http\Controllers\WholesalerController::class,'index'])->name('wholesalers');
        Route::get('/precios',[$portal,'prices'])->name('prices');
        Route::get('/plan',[\App\Http\Controllers\PartnerPlanController::class,'show'])->name('plan');
        Route::post('/plan/firmar',[\App\Http\Controllers\PartnerPlanController::class,'sign'])->middleware('throttle:portal-plan-sign')->name('plan.sign');
        Route::get('/plan/comprobantes/{signature}',[\App\Http\Controllers\PartnerPlanController::class,'receipt'])->whereNumber('signature')->name('plan.receipt');
        Route::get('/plan/plugin',[\App\Http\Controllers\StoreIntegrationController::class,'download'])->name('plan.plugin');
        Route::post('/plan/solicitar',[\App\Http\Controllers\PartnerPlanController::class,'request'])->middleware('throttle:portal-plan-request')->name('plan.request');
        Route::post('/plan/terminar',[\App\Http\Controllers\PartnerPlanController::class,'terminate'])->name('plan.terminate');
        Route::get('/solicitudes',[$portal,'corrections'])->name('corrections');
        Route::get('/catalogo/{offer}/corregir',[$portal,'correctionForm'])->whereNumber('offer')->name('correction');
        Route::post('/catalogo/{offer}/corregir',[$portal,'requestCorrection'])->whereNumber('offer')->middleware('throttle:portal-correction')->name('correction.submit');
    });
});
Route::middleware('auth:web')->prefix('admin')->group(function() {
    Route::get('/de-regreso',[\App\Http\Controllers\BackInStockController::class,'index'])->name('admin.back-in-stock');
    Route::get('/de-regreso/{album}/{format}',[\App\Http\Controllers\BackInStockController::class,'review'])->whereNumber('album')->where('format','cd|vinyl')->name('admin.back-in-stock.review');
    Route::post('/de-regreso/{album}/{format}',[\App\Http\Controllers\BackInStockController::class,'send'])->whereNumber('album')->where('format','cd|vinyl')->middleware('throttle:availability-admin-send')->name('admin.back-in-stock.send');
    Route::get('/mayoristas',[\App\Http\Controllers\WholesalerController::class,'index'])->name('admin.wholesalers');
    Route::get('/mayoristas/crear',[\App\Http\Controllers\WholesalerController::class,'form'])->name('admin.wholesalers.create');
    Route::post('/mayoristas',[\App\Http\Controllers\WholesalerController::class,'save'])->name('admin.wholesalers.store');
    Route::get('/mayoristas/{wholesaler}/editar',[\App\Http\Controllers\WholesalerController::class,'form'])->name('admin.wholesalers.edit');
    Route::put('/mayoristas/{wholesaler}',[\App\Http\Controllers\WholesalerController::class,'save'])->name('admin.wholesalers.update');
    $integrations=\App\Http\Controllers\IntegrationController::class;
    $discogsReview=\App\Http\Controllers\DiscogsReviewController::class;
    Route::get('/publicaciones/revision-discogs',[$discogsReview,'index'])->name('admin.discogs.index');
    Route::get('/publicaciones/revision-discogs/artista',[$discogsReview,'artist'])->name('admin.discogs.artist');
    Route::post('/publicaciones/revision-discogs/artista',[$discogsReview,'startArtist'])->middleware('throttle:10,1')->name('admin.discogs.artist.start');
    Route::get('/publicaciones/revision-discogs/registro',[$discogsReview,'logs'])->name('admin.discogs.logs');
    Route::get('/publicaciones/revision-discogs/registro/{run}',[$discogsReview,'run'])->name('admin.discogs.run');
    Route::get('/publicaciones/revision-discogs/publicaciones/{offer}',[$integrations,'show'])->name('admin.discogs.offer');
    Route::get('/integraciones',[$integrations,'index'])->name('admin.integrations');
    Route::get('/integraciones/estado',[$integrations,'status'])->name('admin.integrations.status');
    Route::put('/integraciones/discogs',[$integrations,'save'])->name('admin.integrations.save');
    Route::post('/integraciones/discogs/probar',[$integrations,'test'])->middleware('throttle:3,1')->name('admin.integrations.test');
    Route::post('/integraciones/discogs/iniciar',[$integrations,'start'])->middleware('throttle:5,1')->name('admin.integrations.start');
    Route::post('/integraciones/discogs/directo',[$integrations,'startDirect'])->middleware('throttle:10,1')->name('admin.integrations.direct.start');
    Route::get('/integraciones/discogs/directo/{run}',[$integrations,'directStatus'])->name('admin.integrations.direct.status');
    Route::post('/integraciones/discogs/directo/{run}/avanzar',[$integrations,'directStep'])->middleware('throttle:90,1')->name('admin.integrations.direct.step');
    Route::post('/integraciones/discogs/recorridos/{run}/{action}',[$integrations,'control'])->where('action','pause|resume|stop')->name('admin.integrations.control');
    Route::get('/integraciones/discogs/publicaciones/{offer}',[$integrations,'show'])->name('admin.integrations.show');
    Route::post('/integraciones/discogs/publicaciones/{offer}/buscar',[$integrations,'searchReview'])->middleware('throttle:60,1')->name('admin.integrations.review.search');
    Route::post('/integraciones/discogs/publicaciones/{offer}/seleccionar',[$integrations,'confirmReview'])->middleware('throttle:60,1')->name('admin.integrations.review.confirm');
    Route::post('/integraciones/discogs/publicaciones/{offer}/clasificar',[$integrations,'classifyReview'])->name('admin.integrations.review.classify');
    Route::post('/integraciones/discogs/publicaciones/{offer}/candidatos',[$integrations,'candidates'])->middleware('throttle:10,1')->name('admin.integrations.candidates');
    Route::post('/integraciones/discogs/publicaciones/{offer}/revertir',[$integrations,'revert'])->name('admin.integrations.revert');
    Route::get('/chatbot',[\App\Http\Controllers\AiChatController::class,'settings'])->name('admin.chatbot');
    Route::put('/chatbot',[\App\Http\Controllers\AiChatController::class,'save'])->middleware('throttle:10,1')->name('admin.chatbot.save');
    Route::get('/tiendas/{store}/avisos/{notice}',[\App\Http\Controllers\StoreVisibilityNoticeController::class,'preview'])->name('admin.visibility.preview');
    Route::post('/tiendas/{store}/avisos/{notice}/reenviar',[\App\Http\Controllers\StoreVisibilityNoticeController::class,'retry'])->middleware('throttle:3,1')->name('admin.visibility.retry');

    Route::get('/opiniones',[\App\Http\Controllers\FeedbackController::class,'admin'])->name('admin.feedback');
    Route::put('/opiniones/{feedback}',[\App\Http\Controllers\FeedbackController::class,'moderate'])->whereNumber('feedback')->name('feedback.moderate');
    Route::get('/suscriptores',[\App\Http\Controllers\FeedbackController::class,'subscribers'])->name('admin.subscribers');
    Route::get('/suscriptores/exportar',[\App\Http\Controllers\FeedbackController::class,'exportSubscribers'])->name('admin.subscribers.export');
    Route::put('/suscriptores/{subscriber}/baja',[\App\Http\Controllers\FeedbackController::class,'deactivate'])->whereNumber('subscriber')->name('admin.subscribers.deactivate');
    Route::get('/tiendas/{store}/acuerdos/{signature}',[\App\Http\Controllers\PartnerPlanController::class,'adminReceipt'])->whereNumber('signature')->name('admin.partner.receipt');
    Route::get('/ventas-integradas',[\App\Http\Controllers\StoreIntegrationController::class,'admin'])->name('admin.integration.sales');
    Route::get('/correo', [\App\Http\Controllers\PortalAdminController::class,'smtp'])->name('admin.smtp');
    Route::put('/correo', [\App\Http\Controllers\PortalAdminController::class,'saveSmtp'])->middleware('throttle:10,1')->name('admin.smtp.save');
    Route::post('/correo/prueba', [\App\Http\Controllers\PortalAdminController::class,'testSmtp'])->middleware('throttle:2,1')->name('admin.smtp.test');
    Route::get('/solicitudes-tiendas', [\App\Http\Controllers\PortalAdminController::class,'corrections'])->name('admin.corrections');
    Route::put('/solicitudes-tiendas/{correction}', [\App\Http\Controllers\PortalAdminController::class,'review'])->name('admin.corrections.review');
    Route::get('/',[AdminController::class,'index'])->name('admin');
    Route::get('/rankings',[\App\Http\Controllers\RankingController::class,'index'])->name('admin.rankings');
    Route::get('/juegos/rankings',\App\Http\Controllers\GameRankingAdminController::class)->name('admin.games.rankings');
    Route::get('/rankings/estadisticas',[\App\Http\Controllers\RankingController::class,'index'])->name('admin.rankings.statistics');
    Route::get('/rankings/{store}/comparados/{condition}',[\App\Http\Controllers\RankingController::class,'sample'])->where('condition','new|used|all')->name('admin.rankings.sample');
    Route::get('/estadisticas',[\App\Http\Controllers\StatisticsController::class,'index'])->name('statistics.index');
    Route::get('/estadisticas/clics',\App\Http\Controllers\ClickDetailsController::class)->name('statistics.clicks');
    Route::get('/estadisticas/discos/{album}/{format}',\App\Http\Controllers\EngagementDetailController::class)->whereNumber('album')->where('format','cd|vinyl')->name('statistics.disc');
    Route::get('/estadisticas/exportar',[\App\Http\Controllers\StatisticsController::class,'export'])->name('statistics.export');
    Route::get('/progreso',[AdminController::class,'progress'])->name('admin.progress');
    Route::post('/procesar-pendientes',[AdminController::class,'processQueue'])->middleware('throttle:3,1')->name('admin.queue.start');
    Route::get('/destacados',[\App\Http\Controllers\FeaturedOfferController::class,'index'])->name('admin.featured.index');
    Route::post('/destacados',[\App\Http\Controllers\FeaturedOfferController::class,'store'])->name('admin.featured.store');
    Route::delete('/destacados/{offer}',[\App\Http\Controllers\FeaturedOfferController::class,'destroy'])->name('admin.featured.destroy');
    $artistMaintenance = \App\Http\Controllers\ArtistMaintenanceController::class;
    Route::get('/artistas',[$artistMaintenance,'index'])->name('admin.artists.index');
    Route::get('/artistas/unificar',[$artistMaintenance,'unification'])->name('admin.artists.unify');
    Route::post('/artistas/unificar/recorrido/{action}',[$artistMaintenance,'unificationControl'])
        ->whereIn('action',['start','pause','batch'])->name('admin.artists.unify.control');
    Route::post('/artistas/unificar/revisar/{id}',[$artistMaintenance,'decide'])
        ->whereNumber('id')->name('admin.artists.unify.decide');
    Route::get('/artistas/biografias',[$artistMaintenance,'biographies'])->name('admin.artists.biographies');
    Route::get('/artistas/progreso/{kind}',[$artistMaintenance,'progress'])
        ->whereIn('kind',['covers','biographies'])->name('admin.artists.progress');
    Route::post('/artistas/recorrido/{kind}/{action}',[$artistMaintenance,'control'])
        ->whereIn('kind',['covers','biographies'])->whereIn('action',['start','pause','retry'])->name('admin.artists.control');
    Route::get('/portadas',[CoverController::class,'index'])->name('covers.index');
    Route::post('/portadas/comparar',[CoverController::class,'scan'])->name('covers.scan');
    Route::post('/portadas/aprobar-pagina',[CoverController::class,'acceptPage'])->name('covers.accept-page');
    Route::get('/portadas/progreso',[CoverController::class,'progress'])->name('covers.progress');
    Route::get('/portadas/imagenes/{cover}',[CoverController::class,'thumbnail'])->name('covers.thumbnail');
    Route::post('/portadas/{match}/aprobar',[CoverController::class,'accept'])->name('covers.accept');
    Route::post('/portadas/{match}/descartar',[CoverController::class,'reject'])->name('covers.reject');
    Route::post('/portadas/{match}/deshacer',[CoverController::class,'undo'])->name('covers.undo');
    Route::post('/logout',[AdminController::class,'logout'])->name('logout');
    Route::get('/tiendas/nueva',[AdminController::class,'form'])->name('stores.create');
    Route::post('/tiendas',[AdminController::class,'save'])->name('stores.store');
    Route::get('/tiendas/{store}/editar',[AdminController::class,'form'])->name('stores.edit');
    Route::put('/tiendas/{store}',[AdminController::class,'save'])->name('stores.update');
    Route::post('/tiendas/{store}/extraer',[AdminController::class,'scrape'])->name('stores.scrape');
    Route::post('/tiendas/{store}/logo',[AdminController::class,'refreshLogo'])->name('stores.logo');
    Route::get('/ofertas',[AdminController::class,'offers'])->name('offers');
    Route::get('/ofertas/{offer}/editar',[AdminController::class,'editOffer'])->name('offers.edit');
    Route::put('/ofertas/{offer}',[AdminController::class,'saveOffer'])->name('offers.update');
});
