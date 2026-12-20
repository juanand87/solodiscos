<?php

namespace App\Console\Commands;

use App\Services\ArtistMaintenance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ProcessArtists extends Command
{
    protected $signature = 'artists:process {kind : covers o biographies}';
    protected $description = 'Avanza el recorrido programado de portadas o biografías';

    public function handle(ArtistMaintenance $maintenance): int
    {
        $kind = $this->argument('kind');
        if (!in_array($kind,['covers','biographies'],true)) {
            $this->error('Elige covers o biographies.');
            return self::FAILURE;
        }

        Cache::lock('artist-maintenance:'.$kind,240)->get(fn () => $maintenance->tick($kind));

        return self::SUCCESS;
    }
}
