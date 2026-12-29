<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Services\{CoverScanner,DiscogsEnrichment};
use Illuminate\Support\Facades\Cache;
class DiscogsWork extends Command {
    protected $signature='discogs:work {--seconds=45 : Presupuesto del ciclo; termina la consulta activa antes de salir}';
    protected $description='Avanza el análisis automático de Discogs, con límite global y pausas guardadas';
    public function handle(DiscogsEnrichment $service):int {
        $seconds=filter_var($this->option('seconds'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);
        if($seconds===false){$this->error('seconds debe estar entre 1 y 50.');return self::FAILURE;}
        $file=fopen(storage_path('framework/discogs-worker.lock'),'c');
        if(!$file){$this->error('No se pudo abrir el bloqueo del proceso.');return self::FAILURE;}
        if(!flock($file,LOCK_EX|LOCK_NB)){fclose($file);$this->line('Ya hay un proceso de Discogs activo.');return self::SUCCESS;}
        try {
            // Cover batches also arrive through the shared queue, outside their cron minute.
            $count = Cache::lock(CoverScanner::WORK_LOCK,120)->get(fn () => $service->tick($seconds));
            if ($count === false) {
                $this->line('Comparación de portadas activa. Discogs continuará en el próximo ciclo.');
                return self::SUCCESS;
            }
            $this->info('Ciclo de Discogs terminado: '.$count.' publicaciones finalizadas. Las pausas y consultas pendientes se conservan.');
            return self::SUCCESS;
        }
        finally {flock($file,LOCK_UN);fclose($file);}
    }
}
