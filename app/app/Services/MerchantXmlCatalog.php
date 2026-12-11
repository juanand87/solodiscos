<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;
use XMLReader;

final class MerchantXmlCatalog
{
    public const MONOPHONE = 'https://monophone.cl/feed/productos.xml';
    private const GOOGLE = 'http://base.google.com/ns/1.0';

    public static function endpoint(string $url): array
    {
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^(https?://[a-z0-9.-]+(?::(?:80|443))?)(/[^#]*)?$~iD', $url, $m)
            || str_contains($url, '\\')) {
            throw new RuntimeException('Indica una URL pública del XML sin credenciales ni fragmentos.');
        }
        return [$m[1], $m[2] ?? '/'];
    }

    public function parse(string $xml, string $storeUrl, string $currency): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader();
        $products = $ids = [];
        try {
            if (trim($xml) === '' || !$reader->XML($xml, null, LIBXML_NONET)) {
                throw new RuntimeException('El catálogo XML está vacío o dañado.');
            }
            $root = null;
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new RuntimeException('El catálogo XML no admite DTD.');
                }
                if ($reader->nodeType !== XMLReader::ELEMENT) continue;
                if ($reader->depth === 0) $root = $reader->localName;
                if (!(($root === 'rss' && $reader->depth === 2 && $reader->localName === 'item')
                    || ($root === 'feed' && $reader->depth === 1 && $reader->localName === 'entry'))) continue;

                // Read only direct children. A nested shipping price is not the product price.
                $node = $reader->expand();
                if (!$node) throw new RuntimeException('Ficha XML incompleta.');
                $fields = [];
                foreach ($node->childNodes as $child) {
                    if (!$child instanceof \DOMElement) continue;
                    $key = $child->localName;
                    if ($child->namespaceURI === self::GOOGLE) {
                        $fields[$key] ??= trim($child->textContent);
                    } elseif (in_array($key, ['title','description','link','id','summary'], true)) {
                        if ($key === 'link' && !in_array($child->getAttribute('rel'), ['', 'alternate'], true)) continue;
                        $fields['base_'.$key] ??= trim($child->getAttribute('href') ?: $child->textContent);
                    }
                }
                $product = $this->product($fields, $storeUrl, $currency);
                if (!$product) continue;
                $id = $product['id'];
                if (isset($ids[$id])) throw new RuntimeException("Identificador repetido en el XML: $id.");
                $ids[$id] = true;
                $products[] = $product;
            }
            if (libxml_get_errors()) throw new RuntimeException('XML dañado o incompleto. Se conserva el catálogo anterior.');
            if (!$products) throw new RuntimeException('No se encontraron vinilos o CDs nuevos o usados en el XML. Se conserva el catálogo anterior.');
            return $products;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function product(array $f, string $storeUrl, string $currency): ?array
    {
        $type = $f['product_type'] ?? '';
        $category = Str::lower(Str::ascii($type ?: ($f['google_product_category'] ?? '')));
        $condition = strtolower($f['condition'] ?? '');
        if (!in_array($condition, ['new','used'], true)
            || preg_match('/\b(?:dvd|vhs|blu[ -]?ray|cassettes?|casetes?|libros?|books?|accesorios?|accessories|fundas?|tocadiscos|tornamesas?)\b/', $category)) return null;
        $cd = preg_match('/\b(?:cds?|compact discs?)\b/', $category);
        $vinyl = preg_match('/\b(?:vinilos?|vinyls?|lps?)\b/', $category);
        if ($cd === $vinyl) return null;
        $id = $f['id'] ?? $f['base_id'] ?? '';
        $title = $f['title'] ?? $f['base_title'] ?? '';
        $url = $f['link'] ?? $f['base_link'] ?? '';
        $host = static fn ($link) => preg_replace('/^www\./', '', strtolower(parse_url($link, PHP_URL_HOST) ?? ''));
        if ($id === '' || mb_strlen($id)>255 || $title === '' || mb_strlen($title)>1000
            || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url) || $host($url) !== $host($storeUrl)) {
            throw new RuntimeException("Ficha XML sin ID, título o enlace válido de la tienda: $id.");
        }
        $availability = match (str_replace(' ', '_', strtolower($f['availability'] ?? ''))) {
            'in_stock' => 'in_stock',
            'out_of_stock' => 'out_of_stock',
            'backorder','preorder' => 'preorder',
            default => throw new RuntimeException("Disponibilidad XML desconocida en $id."),
        };
        $price = $this->price($f['price'] ?? '', $currency, $id);
        if (!empty($f['sale_price']) && $this->saleActive($f['sale_price_effective_date'] ?? '')) {
            $price = min($price, $this->price($f['sale_price'], $currency, $id));
        }
        return [
            'id'=>$id, 'title'=>$title, 'url'=>$url, 'image'=>$f['image_link'] ?? null,
            'description'=>$f['description'] ?? $f['base_description'] ?? $f['base_summary'] ?? '',
            'price'=>$price, 'availability'=>$availability, 'currency'=>$currency, 'metadata'=>$type,
            'source'=>[
                'product_type'=>$type, 'categories'=>array_map('trim', explode('>', $type)),
                'declared_primary_format'=>$cd ? 'cd' : 'vinyl', 'declared_format_evidence'=>'Categoría del XML de Google Merchant Center',
                'merchant_condition'=>$condition, 'barcode'=>$f['gtin'] ?? null,
                'catalog_number'=>$f['mpn'] ?? null, 'brand'=>$f['brand'] ?? null,
            ],
        ];
    }

    private function price(string $value, string $currency, string $id): string
    {
        if (!preg_match('/^(\d+(?:\.\d{1,2})?)\s+([A-Z]{3})$/', $value, $m) || $m[2] !== $currency || (float)$m[1] <= 0) {
            throw new RuntimeException("Precio XML inválido o moneda distinta de $currency en $id.");
        }
        return $m[1];
    }

    private function saleActive(string $range): bool
    {
        if ($range === '') return true;
        $dates = explode('/', $range);
        if (count($dates) !== 2 || !$dates[0] || !$dates[1]) return false;
        $now = now()->getTimestamp();
        $start = strtotime($dates[0]);
        $end = strtotime($dates[1]);
        return $start !== false && $end !== false && $start <= $now && $now < $end;
    }
}
