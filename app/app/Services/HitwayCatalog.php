<?php

namespace App\Services;

final class HitwayCatalog
{
    // The importer persists the index of the current collection between jobs.
    public const COLLECTIONS = [
        'longplay' => ['vinyl', 'new'],
        '12-maxi-singles-nuevo' => ['vinyl', 'new'],
        'vinilo-de-epoca-long-play' => ['vinyl', 'used'],
        'vinilo-de-epoca-12-maxi-singles' => ['vinyl', 'used'],
        'vinilo-de-epoca-7-singles' => ['vinyl', 'used'],
        'cd' => ['cd', 'new'],
        'cd-usado' => ['cd', 'used'],
        'cd-single-usado' => ['cd', 'used'],
    ];

    public static function source(string $slug): array
    {
        [$format, $condition] = self::COLLECTIONS[$slug];
        return [
            'collection' => $slug,
            'categories' => [$slug],
            'declared_primary_format' => $format,
            'declared_format_evidence' => "Colección de Hitway · $slug",
            'hitway_condition' => $condition,
        ];
    }

    public static function accepts(array $product, array $variant, string $slug): bool
    {
        $labels = implode(' ', [$product['product_type'] ?? '', $variant['title'] ?? '']);
        $title = $product['title'] ?? '';
        if (preg_match('/\b(?:dvd|blu[ -]?ray|ca[sz]s?ett?es?|libros?|books?|accesorios?)\b/iu', $labels)
            || preg_match('/(?:^|\|)\s*(?:dvd|blu[ -]?ray|ca[sz]s?ett?es?|libros?|accesorios?)\b/iu', $title)) {
            return false;
        }
        $suffix = str_contains($title, '|') ? substr($title, strrpos($title, '|') + 1) : '';
        $other = self::COLLECTIONS[$slug][0] === 'cd' ? 'vinilos?|vinyls?|\d*lp' : '\d*cds?';
        return !preg_match('/\b(?:'.$other.')\b/iu', $labels.' '.$suffix);
    }

    public static function title(string $title): string
    {
        return preg_replace('/\s*\|\s*(?:vinilos?|vinyl|cd|(?:7|12)\s*[\'"’″”]+)(?:\s+(?:maxi|singles?|usad[oa]s?|nuev[oa]s?))*\s*$/iu', '', $title);
    }
}
