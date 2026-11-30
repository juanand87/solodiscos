<?php
namespace App\Console\Commands;
use App\Models\Store;
use App\Services\{PrestashopCatalog,ScrapeDispatcher,StoreDuplicates};
use Illuminate\Console\Command;
class AddElevenstore extends Command {
    protected $signature='stores:add-elevenstore {--scrape : Encola la extracción de CDs y vinilos}';
    protected $description='Registra Elevenstore con el conector público PrestaShop sin duplicar tiendas';
    public function handle(StoreDuplicates $duplicates,ScrapeDispatcher $dispatcher):int {
        $existing=$duplicates->find(PrestashopCatalog::URL);$store=$existing?Store::findOrFail($existing->id):null;
        if($store&&($store->platform!=='prestashop'||$store->url!==PrestashopCatalog::URL)){
            $this->error('Elevenstore ya existe con otra configuración. Revisa ese registro antes de modificarlo.');return self::FAILURE;
        }
        if(!$store)$store=Store::create(['name'=>'Elevenstore','url'=>PrestashopCatalog::URL,'platform'=>'prestashop','currency'=>'CLP','default_condition'=>'unknown','active'=>true,'interval_hours'=>48,'logo_url'=>PrestashopCatalog::LOGO,'logo_checked_at'=>now()]);
        $this->info('Elevenstore registrada: ID '.$store->id.'.');
        if($this->option('scrape'))$this->line($dispatcher->dispatch($store)?'Extracción en cola. Continuará automáticamente por páginas.':'La tienda está pausada o ya tiene una extracción pendiente.');
        return self::SUCCESS;
    }
}
