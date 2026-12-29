<?php

namespace App\Console\Commands;

use App\Services\BigStoreCatalog;
use Illuminate\Console\Command;

class CheckBigStore extends Command
{
    protected $signature = 'bigstore:check';
    protected $description = 'Verifica dos páginas y una muestra de stock por formato, sin importar ofertas';

    public function handle(BigStoreCatalog $catalog): int
    {
        $rows = [];
        foreach (array_values(BigStoreCatalog::COLLECTIONS) as $collection=>$format) {
            $first = $catalog->listing($collection,1);
            $sample = $catalog->detail($first['products'][0],$format);
            $secondCount = 'Sin página siguiente';
            if ($first['has_next']) {
                $second = $catalog->listing($collection,2);
                if (array_intersect(array_column($first['products'],'id'),array_column($second['products'],'id'))) {
                    $this->error("BigStore repitió productos entre las dos primeras páginas de $format.");
                    return self::FAILURE;
                }
                $secondCount = count($second['products']);
            }
            $rows[] = [$format,count($first['products']),$secondCount,$sample['id'],$sample['price'],$sample['availability']];
        }
        $this->table(['Formato','Página 1','Página 2','ID de muestra','Precio CLP','Stock'],$rows);
        return self::SUCCESS;
    }
}
