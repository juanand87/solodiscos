<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Services\{MerchantXmlCatalog, StoreDuplicates};
use Illuminate\Database\Seeder;

class MonophoneSeeder extends Seeder
{
    public function run(): void
    {
        $url = 'https://monophone.cl';
        if (app(StoreDuplicates::class)->find($url)) {
            $this->command?->info('Monophone ya está registrada. Se conservó la configuración de la tienda.');
            return;
        }
        Store::create([
            'name'=>'Monophone', 'url'=>$url, 'platform'=>'merchant_xml',
            'merchant_feed_url'=>MerchantXmlCatalog::MONOPHONE, 'currency'=>'CLP',
            'interval_hours'=>6, 'default_condition'=>'unknown', 'active'=>true,
        ]);
    }
}
