<?php

namespace App\Services;

class CatalogNames
{
    public const ARTIST_ALIASES = [
        'Los Prisioneros' => ['Prisioneros','Prisioneros Los'],
        'Red Hot Chili Peppers' => ['The Red Hot Chili Peppers','Red Hot Chilli Peppers','The Red Hot Chilli Peppers'],
    ];

    public static function artist(string $name): string
    {
        $name = self::clean($name);
        $name = preg_replace('/^(?:\[(?:vinilos?|vinyl|cd|lp|dvd)\]|(?:vinilos?|vinyl|cd|lp|dvd))\s*[:–-]?\s+(?=\S)/iu','',$name);
        $name = preg_replace('/^(.+?),\s*(the|los|las|el|la|les|le)\s*$/iu','$2 $1',$name);
        static $names = [];
        if (!$names) {
            foreach (self::ARTIST_ALIASES as $canonical=>$aliases) {
                foreach ([$canonical,...$aliases] as $alias) $names[mb_strtolower($alias)] = $canonical;
            }
        }
        return $names[mb_strtolower($name)] ?? $name;
    }

    public static function album(string $title): string
    {
        $original = self::clean($title);
        $title = preg_replace('/^\[(?:cd|vinilo|vinyl|lp)\]\s*(?=\S)/iu','',$original);
        $format = '(?:(?:[1-9]\d*\s*)?(?:cds?|lps?|vinilos?|vinyl)(?:\s+(?:simple|doble|triple))?)';
        $edition = '(?:(?:(?:1(?:era|ra|[.ºª°])?|2(?:da|[.ºª°])?|primera|segunda)\s+)?(?:ed\.|edici[oó]n)(?:\s+(?:limitada|especial))?)';
        $condition = '(?:usad[oa]|nuev[oa]|sellad[oa]|used|sealed)';
        $title = preg_replace('/\s*[;:|–—-]+\s*$/u','',$title);
        do {
            $before = $title;
            // Outside brackets, single adjectives and edition abbreviations need a separator.
            $title = preg_replace('/\s*[\[(]\s*(?:'.$format.'|'.$edition.'|'.$condition.'|simple|doble|triple)\s*[\])]\s*$/iu','',$title);
            $title = preg_replace('/(?:\s*[;:|–—-]+\s*|\s+)(?:'.$format.'|'.$edition.')\s*$/iu','',$title);
            $title = preg_replace('/\s*[;:|–—-]+\s*(?:'.$condition.'|simple|doble|1era|2da)\s*$/iu','',$title);
            $title = preg_replace('/(?:\s+|\s*[;:|–—-]+\s*)(?:'.$format.'|'.$edition.')\s+'.$condition.'\s*$/iu','',$title);
            $title = trim(preg_replace('/\s*[;:|–—-]+\s*$/u','',$title));
        } while ($before!==$title);
        return $title!=='' ? $title : $original;
    }

    private static function clean(string $value): string
    {
        $value = html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8');
        return trim(preg_replace('/\s+/u',' ',preg_replace('/\p{Cf}/u','',$value)));
    }
}
