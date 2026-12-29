<?php

namespace App\Console\Commands;

use App\Jobs\TranslateDiscogsText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache,Process};

class BenchmarkArgos extends Command
{
    protected $signature = 'argos:benchmark';
    protected $description = 'Compara tiempo, CPU y memoria de Argos en el modo actual y con int8';

    public function handle(): int
    {
        $python = config('services.argos.python');
        if (blank($python) || !is_executable('/usr/bin/time') || !is_executable('/usr/bin/timeout') || config('cache.default')==='array') {
            $this->error('Se requiere Argos configurado, GNU time, timeout y el mismo caché compartido que usa la web.');
            return self::FAILURE;
        }

        $lock = Cache::lock(TranslateDiscogsText::ARGOS_LOCK,150);
        if (!$lock->get()) {
            $this->error('Hay una traducción en curso. Ejecuta el diagnóstico cuando termine.');
            return self::FAILURE;
        }

        $sample = 'The band formed in the early 1990s and started playing in small venues. Their first album combined acoustic arrangements with electronic instruments. The musicians returned to the studio after a tour to record a collection of songs written on the road. Several years later, the original lineup reunited for a series of concerts. The live recordings show how the arrangements changed as the group developed a different sound.';
        $rows = [];
        $exit = self::SUCCESS;
        try {
            foreach (['Actual','int8'] as $mode) {
                $env = TranslateDiscogsText::ARGOS_ENV + ['LC_ALL'=>'C'];
                $command = ['/usr/bin/timeout','--kill-after=3s','55s','/usr/bin/time','-f',
                    'ARGOS_BENCH %e %U %S %M',$python,base_path('scripts/translate_argos.py')];
                if ($mode==='int8') {
                    $env['ARGOS_COMPUTE_TYPE'] = 'int8';
                    $command[] = '--require-int8';
                }
                try {
                    $result = Process::env($env)->input($sample)->timeout(62)->run($command);
                    if ($result->exitCode()===124) {
                        $this->error($mode.' superó los 55 segundos.');
                        $exit = self::FAILURE;
                        continue;
                    }
                    if (!$result->successful() || !preg_match('/^ARGOS_BENCH ([\d.]+) ([\d.]+) ([\d.]+) (\d+)$/m',$result->errorOutput(),$match)) {
                        $this->error($mode.' · '.trim($result->errorOutput()));
                        $exit = self::FAILURE;
                        continue;
                    }
                    $rows[] = [$mode,$match[1],round((float)$match[2]+(float)$match[3],2),round((int)$match[4]/1024,1)];
                    $this->line($mode.' · '.trim($result->output()));
                } catch (\Illuminate\Process\Exceptions\ProcessTimedOutException) {
                    $this->error($mode.' superó los 55 segundos.');
                    $exit = self::FAILURE;
                }
            }
        } finally {
            $lock->release();
        }
        $this->table(['Modo','Duración (s)','CPU (s)','Pico RSS (MiB)'],$rows);
        return $exit;
    }
}
