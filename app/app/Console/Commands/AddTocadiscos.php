<?php
namespace App\Console\Commands;
use App\Models\Store;
use App\Services\{ScrapeDispatcher,StoreDuplicates};
use Illuminate\Console\Command;
class AddTocadiscos extends Command {
    protected $signature='stores:add-tocadiscos {--scrape : Encola la extracción de Tocadiscos}';
    protected $description='Registra Tocadiscos con su paginación WooCommerce compatible, sin duplicar la tienda';
    public function handle(StoreDuplicates $duplicates,ScrapeDispatcher $dispatcher):int {
        $existing=$duplicates->find('https://tocadiscos.cl');$store=$existing?Store::findOrFail($existing->id):null;
        if($store&&$store->platform!=='woocommerce'){
            $this->error('Tocadiscos ya existe con otra plataforma. Revisa su configuración antes de modificarla.');return self::FAILURE;
        }
        if($store&&rtrim($store->url,'/')!=='https://tocadiscos.cl'&&$store->offers()->exists()){
            $this->error('Tocadiscos ya tiene publicaciones con otra URL. Revisa el dominio antes de modificarlo.');return self::FAILURE;
        }
        $logo='https://tocadiscos.cl/wp-content/uploads/2023/10/logotoca-600x119.png';
        if(!$store)$store=Store::create(['name'=>'Tocadiscos','url'=>'https://tocadiscos.cl','platform'=>'woocommerce','currency'=>'CLP','default_condition'=>'unknown','interval_hours'=>48,'active'=>true,'logo_url'=>$logo,'logo_checked_at'=>now()]);
        else $store->update(['url'=>'https://tocadiscos.cl']+(!$store->logo_url?['logo_url'=>$logo,'logo_checked_at'=>now()]:[]));
        $this->info('Tocadiscos registrada: ID '.$store->id.'.');
        if($this->option('scrape'))$this->line($dispatcher->dispatch($store)?'Extracción en cola. Continuará automáticamente por lotes.':'La tienda está pausada o ya tiene una extracción pendiente.');
        return self::SUCCESS;
    }
}
