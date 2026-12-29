<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class VinylSections
{
    public const LIMIT_CLP = 20000;
    public const PAGES = [
        'vinilos/baratos' => ['Baratos', 'Vinilos baratos en Chile', 'Compara vinilos de hasta $20.000 en tiendas chilenas. Los precios se muestran sin despacho y pueden variar según la edición y el estado del disco.'],
        'vinilos/usados' => ['Usados', 'Vinilos usados en Chile', 'Explora vinilos identificados como usados. Antes de comprar, revisa por separado el estado del disco y el de la carátula en cada tienda.'],
        'vinilos/ofertas' => ['Ofertas', 'Vinilos en oferta en Chile', 'Descubre vinilos cuyo precio bajó frente al primero que registramos en la misma tienda. El porcentaje indica esa diferencia, no el mínimo histórico.'],
        'vinilos/musica-chilena' => ['Música chilena', 'Música chilena en vinilo', 'Explora una selección de artistas de Chile, desde Violeta Parra hasta Los Bunkers. Compara ediciones y precios de sus discos en vinilo.'],
    ];

    // Applied both to the album selection and to the offers shown on its card.
    public static function apply($query, string $path): void
    {
        $query->where('format','vinyl')->where('currency','CLP')->where('price','>',0);
        match ($path) {
            'vinilos/baratos' => $query->where('price','<=',self::LIMIT_CLP),
            'vinilos/usados' => $query->where('condition','used'),
            'vinilos/ofertas' => $query->where('price','<',DB::table('offer_observations as p')
                ->select('p.price')->whereColumn('p.offer_id','offers.id')
                ->whereColumn('p.currency','offers.currency')->where('p.price','>',0)
                ->whereColumn('p.created_at','<=','offers.checked_at')
                ->orderBy('p.created_at')->orderBy('p.id')->limit(1)),
            'vinilos/musica-chilena' => $query->whereIn('album_id',DB::table('albums')->select('id')
                ->whereIn(DB::raw('LOWER(artist)'),array_map('mb_strtolower',config('chilean_artists')))),
        };
    }
}
