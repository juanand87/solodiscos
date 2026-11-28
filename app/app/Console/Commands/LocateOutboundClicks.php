<?php

namespace App\Console\Commands;

use App\Models\OutboundClick;
use App\Services\ClickGeolocation;
use Illuminate\Console\Command;

class LocateOutboundClicks extends Command
{
    protected $signature='clicks:locate';
    protected $description='Completa ubicaciones aproximadas de clics conservados, sin crear clics nuevos';

    public function handle(ClickGeolocation $locator): int
    {
        if(!is_readable(config('geolocation.database'))){
            $this->error('Ejecuta primero php artisan geoip:update para instalar la base local.');
            return self::FAILURE;
        }
        $updated=0;$failed=0;
        OutboundClick::whereNull('location_checked_at')->where('clicked_at','>=',now()->subDays(30))
            ->chunkById(200,function($clicks)use($locator,&$updated,&$failed){
                foreach($clicks as $click){
                    try{
                        $location=$locator->lookup($click->ip);
                        if($location!==null){$click->update($location);$updated++;}else{$failed++;}
                    }catch(\Throwable $error){$failed++;}
                }
            });
        $this->info('Clics revisados: '.$updated.'. Sin procesar: '.$failed.'. No se crearon visitas nuevas.');
        return $failed?self::FAILURE:self::SUCCESS;
    }
}
