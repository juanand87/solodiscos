<?php
namespace App\Console\Commands;
use App\Models\Store;
use App\Services\{CdmaniaCatalog,ScrapeDispatcher,StoreDuplicates};
use Illuminate\Console\Command;
class AddCdmania extends Command {
    protected $signature='stores:add-cdmania {--scrape : Encola una extracción de CDManía}';
    protected $description='Registra CDManía con su conector específico sin duplicar la tienda';
    public function handle(StoreDuplicates $duplicates,ScrapeDispatcher $dispatcher):int {
        $duplicate=$duplicates->find(CdmaniaCatalog::URL);$store=$duplicate?Store::findOrFail($duplicate->id):null;
        if($store&&$store->platform!=='cdmania'){
            if($store->offers()->exists()){$this->error('CDManía ya existe con otra plataforma y publicaciones. Revisa ese registro antes de modificarlo.');return self::FAILURE;}
            $store->update(['platform'=>'cdmania','url'=>CdmaniaCatalog::URL]);
        }
        if(!$store)$store=Store::create(['name'=>'CDManía','url'=>CdmaniaCatalog::URL,'platform'=>'cdmania','currency'=>'CLP','default_condition'=>'unknown','interval_hours'=>48,'active'=>true,'logo_url'=>CdmaniaCatalog::LOGO,'logo_checked_at'=>now()]);
        elseif($store->platform==='cdmania')$store->update(['url'=>CdmaniaCatalog::URL]+(!$store->logo_url?['logo_url'=>CdmaniaCatalog::LOGO,'logo_checked_at'=>now()]:[]));
        $this->info('CDManía registrada: ID '.$store->id.'. URL: '.$store->url.'.');
        if($this->option('scrape'))$this->line($dispatcher->dispatch($store)?'Extracción en cola.':'La tienda está pausada o ya tiene una extracción pendiente.');
        return self::SUCCESS;
    }
}
