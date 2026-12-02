<?php
namespace App\Services;

class DiscogsVisualMatch {
    public const VERSION='discogs-phash-color-v2';
    public const LABELS=['high'=>'Parecido alto','low'=>'Parecido bajo · revisar','none'=>'Sin coincidencia visual','unknown'=>'Sin comparación disponible'];
    public function colors($image):array {
        $sample=imagecreatetruecolor(32,32);imagefill($sample,0,0,imagecolorallocate($sample,255,255,255));
        imagecopyresampled($sample,$image,0,0,0,0,32,32,imagesx($image),imagesy($image));$histogram=array_fill(0,64,0);
        for($y=0;$y<32;$y++)for($x=0;$x<32;$x++){$rgb=imagecolorat($sample,$x,$y);$bin=((($rgb>>16)&255)>>6)*16+((($rgb>>8)&255)>>6)*4+(($rgb&255)>>6);$histogram[$bin]++;}
        imagedestroy($sample);return array_map(fn($count)=>$count/1024,$histogram);
    }
    public function compare(array $source,array $candidate):array {
        $distance=app(PerceptualHash::class)->distance($source['hash'],$candidate['hash']);$overlap=0;
        foreach($source['colors'] as $bin=>$value)$overlap+=min($value,$candidate['colors'][$bin]??0);
        // Conservative heuristic bands, not a probability or a visual percentage.
        // Colour is a veto: matching grey-scale outlines alone are insufficient.
        $level=$distance<=8&&$overlap>=.75?'high':(($distance<=18&&$overlap>=.55)||($distance<=26&&$overlap>=.85)?'low':'none');
        return ['level'=>$level,'label'=>self::LABELS[$level],'distance'=>$distance,'color_overlap'=>round($overlap,4),'algorithm'=>self::VERSION];
    }
    public static function level(array $options):string {
        if(in_array($options['cover_level']??null,['high','low']))return $options['cover_level'];
        return isset($options['cover_min'])&&(int)$options['cover_min']<80?'low':'high';
    }
}
