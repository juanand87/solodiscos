<?php

namespace App\Services;

use Illuminate\Support\Str;

final class KindOfBlueCatalog
{
    public const COLLECTIONS = [
        'lp' => ['vinyl', null],
        'cds-nuevos' => ['cd', 'new'],
        'cds-reacondicionados' => ['cd', 'used'],
    ];

    public static function source(string $slug, array $product, array $variant): ?array
    {
        [$format, $condition] = self::COLLECTIONS[$slug];
        $type = $product['product_type'] ?? '';
        $title = $variant['title'] ?? '';
        $labels = Str::lower(Str::ascii("$type $title"));
        $other = $format === 'cd' ? 'vinilos?|vinyls?|[0-9]*lp' : '[0-9]*cds?';
        if (preg_match('/\b(?:dvd|vhs|blu[ -]?ray|cas[es]tt?es?|libros?|books?|accesorios?|equipos?|'.$other.')\b/', $labels)) {
            return null;
        }
        $source = [
            'collection' => $slug,
            'categories' => [$slug],
            'declared_primary_format' => $format,
            'declared_format_evidence' => "Colección de Kind of Blue · $slug",
        ];
        if ($condition === null) {
            $tags = implode(' ', (array) ($product['tags'] ?? []));
            $metadata = preg_replace('/\breacondicionad[oa]s?\b/iu', 'usado', "$type $title $tags");
            $description = preg_replace('/\breacondicionad[oa]s?\b/iu', 'usado', $product['body_html'] ?? '');
            $condition = app(ProductNormalizer::class)->parse($product['title'] ?? '', $metadata, 'unknown', [], $description)['condition'];
        }
        return $condition === 'unknown' ? null : $source + ['kindofblue_condition' => $condition];
    }
}
