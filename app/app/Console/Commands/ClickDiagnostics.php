<?php

namespace App\Console\Commands;

use App\Models\{OutboundClick,Store};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache,Schema};

class ClickDiagnostics extends Command
{
    protected $signature='clicks:diagnose {--store= : Nombre exacto o ID de tienda} {--watch : Registrar decisiones de captura durante diez minutos}';
    protected $description='Comprueba el historial de clics sin crear visitas ni mostrar IP';

    public function handle(): int
    {
        $this->line('Hora del servidor: '.now()->format('Y-m-d H:i:s').' '.config('app.timezone'));
        $this->line('Caché: '.config('cache.default').' | Sesión: '.config('session.driver'));
        if($this->option('watch')){
            Cache::put('clicks:diagnostic-until',now()->addMinutes(10)->timestamp,600);
            $this->info('Diagnóstico activo diez minutos: storage/logs/laravel.log. No registra IP ni identidad.');
        }
        if(!Schema::hasTable('outbound_clicks')){
            $this->error('Falta outbound_clicks en la conexión actual.');
            return self::FAILURE;
        }
        $query=OutboundClick::query();
        if($value=$this->option('store')){
            $store=ctype_digit($value)?Store::find($value):Store::whereRaw('LOWER(name) = ?',[mb_strtolower($value)])->first();
            if(!$store){$this->error('Tienda no encontrada.');return self::FAILURE;}
            $query->where('store_id',$store->id);
            $this->line('Tienda: '.$store->name.' (#'.$store->id.')');
        }
        $this->line('Detalles guardados: '.(clone $query)->count());
        $this->line('Detalles últimos 30 días: '.(clone $query)->where('clicked_at','>=',now()->subDays(30))->count());
        $this->line('Detalles de hoy: '.(clone $query)->whereDate('clicked_at',now()->toDateString())->count());
        $this->line('Último clic: '.((clone $query)->max('clicked_at')??'Sin registros'));
        $this->line('Contadores generales: '.(Schema::hasTable('engagement_days')?'tabla presente':'tabla ausente'));
        return self::SUCCESS;
    }
}
