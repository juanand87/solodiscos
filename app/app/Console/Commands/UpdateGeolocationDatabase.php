<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{File,Http};
use MaxMind\Db\Reader;

class UpdateGeolocationDatabase extends Command
{
    protected $signature='geoip:update';
    protected $description='Descarga y valida DB-IP City Lite para consultar ubicaciones localmente';

    public function handle(): int
    {
        $target=config('geolocation.database');
        File::ensureDirectoryExists(dirname($target),0750);
        $temporary=$target.'.'.bin2hex(random_bytes(6));
        $gzip=$temporary.'.gz';
        try {
            foreach([now()->format('Y-m'),now()->subMonthNoOverflow()->format('Y-m')] as $month){
                $this->line('Descargando DB-IP City Lite '.$month.'…');
                $response=Http::connectTimeout(15)->timeout(300)->withOptions([
                    'sink'=>$gzip,
                    'progress'=>function($total,$downloaded){
                        if($total>256*1024*1024 || $downloaded>256*1024*1024)throw new \RuntimeException('La descarga supera el tamaño esperado.');
                    },
                ])->get('https://download.db-ip.com/free/dbip-city-lite-'.$month.'.mmdb.gz');
                if($response->status()!==404)break;
            }
            $response->throw();
            $input=gzopen($gzip,'rb');$output=fopen($temporary,'wb');
            if(!$input || !$output)throw new \RuntimeException('No se puede abrir la base temporal.');
            try {$size=stream_copy_to_stream($input,$output,512*1024*1024+1);}finally{gzclose($input);fclose($output);}
            if(!$size || $size>512*1024*1024)throw new \RuntimeException('Tamaño de base inválido.');
            $reader=new Reader($temporary);
            try {
                if(!str_contains(strtolower($reader->metadata()->databaseType),'city'))throw new \RuntimeException('La base descargada no contiene ciudades.');
                $reader->get('8.8.8.8');
            }finally{$reader->close();}
            if(!rename($temporary,$target))throw new \RuntimeException('No se pudo instalar la base validada.');
            $this->info('Base local instalada. Fuente: DB-IP City Lite (CC BY 4.0).');
            return $this->call('clicks:locate');
        }catch(\Throwable $error){
            $this->error('No se actualizó la base; la versión anterior se conserva. '.$error->getMessage());
            return self::FAILURE;
        }finally{
            File::delete([$gzip,$temporary]);
        }
    }
}
