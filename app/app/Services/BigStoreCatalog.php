<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use RuntimeException;

class BigStoreCatalog
{
    public const URL = 'https://www.bigstore.cl';
    public const COLLECTIONS = ['vinilo'=>'Vinilo', 'cd-audio'=>'CD-Audio'];

    public function __construct(private StoreClient $client) {}

    public function listing(int $collection, int $page): array
    {
        $format = array_keys(self::COLLECTIONS)[$collection];
        $query = ['tpl'=>'filtro', 'formato'=>$format, 'pagina'=>$page];
        $xpath = $this->xpath($this->client->html(self::URL, '/index.cgi/musica/', $query));
        $current = $this->text($xpath, '//span[@class="current"]');
        $cards = $xpath->query('//div[@class="caja-productos"]');
        if (!$cards->length || $current !== (string)$page) {
            throw new RuntimeException("No se pudo verificar la página $page de BigStore ($format).");
        }

        $products = [];
        foreach ($cards as $card) {
            $path = $this->path($this->text($xpath, './/h4/a/@href', $card));
            $id = $this->text($xpath, './/form/input[@name="p"]/@value', $card);
            if (!ctype_digit($id) || isset($products[$id])) {
                throw new RuntimeException('BigStore devolvió una ficha sin identificador válido o repetida.');
            }
            $products[$id] = ['id'=>$id,'url'=>self::URL.$path];
        }

        $hasNext = false;
        foreach ($xpath->query('//span[@class="current"]/ancestor::ul[1]//a[@href]') as $link) {
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY) ?? '', $params);
            if (($params['formato'] ?? null)===$format && ($params['pagina'] ?? null)===(string)($page+1)) {
                $hasNext = true;
                break;
            }
        }
        return ['products'=>array_values($products),'category'=>self::COLLECTIONS[$format],'has_next'=>$hasNext];
    }

    public function page(string $base, int $collection, int $page): array
    {
        if ($base!==self::URL) throw new RuntimeException('El conector BigStore requiere '.self::URL.'.');
        $listing = $this->listing($collection, $page);
        $paths = array_map(fn ($product) => $this->path($product['url']), $listing['products']);
        foreach ($this->client->productPages(self::URL, $paths) as $index=>$html) {
            $product = $listing['products'][$index];
            $listing['products'][$index] = $this->parseDetail($html, $product, $listing['category']);
        }
        return $listing;
    }

    public function detail(array $product, ?string $category = null): array
    {
        return $this->parseDetail($this->client->html(self::URL,$this->path($product['url'])), $product, $category);
    }

    private function parseDetail(string $html, array $product, ?string $category): array
    {
        $xpath = $this->xpath($html);
        $heading = '//h3[@class="titulo-producto"]';
        $format = $this->text($xpath, "$heading/span");
        $artist = $this->text($xpath, '//div[@class="interiorproducto-der"]//li[starts-with(normalize-space(.),"Artista:")]/a');
        $title = $this->text($xpath, "$heading/text()[1]");
        $album = $artist && str_starts_with($title,$artist.':') ? trim(substr($title,strlen($artist)+1)) : $title;
        $price = $this->text($xpath, '//ul[contains(@class,"producto-precio")]/li/strong');
        $id = $this->text($xpath, '//div[@class="interiorproducto-der"]//form/input[@name="p"]/@value');
        if (!$album || !in_array($format,self::COLLECTIONS,true) || ($category && $format!==$category)
            || ($id && $id!==$product['id']) || !preg_match('/^\$\s*[\d.]+$/D',$price)) {
            throw new RuntimeException('Ficha BigStore incompatible o incompleta: '.$product['url']);
        }
        $image = $this->text($xpath, '//div[@class="interiorproducto-iz"]//img/@src');
        $purchaseText = implode(' ', array_map(
            fn ($node) => trim($node->nodeValue),
            iterator_to_array($xpath->query('//div[@class="interiorproducto-der"]//text()'))
        ));
        $availability = $this->availabilityText($title.' '.$purchaseText);
        if (in_array($availability,['unknown','in_stock'],true)) {
            $availability = app(StockAvailabilityVerifier::class)->fromProductSchema($html,$product['url']) ?? $availability;
        }

        return $product + ['title'=>$title,'metadata'=>$format,'description'=>'',
            'price'=>(int)preg_replace('/\D/','',$price),'currency'=>'CLP','availability'=>$availability,
            'image'=>str_starts_with($image,'/medios/') ? self::URL.$image : null,
            'source'=>['artist'=>$artist,'album'=>$album,'product_type'=>$format,'categories'=>[$format]]];
    }

    private function availabilityText(string $text): string
    {
        return match (true) {
            (bool)preg_match('/\b(?:sin stock|agotad[oa]|sin existencias)\b/iu',$text) => 'out_of_stock',
            (bool)preg_match('/\b(?:preventa|pre[- ]?order)\b/iu',$text) => 'preorder',
            (bool)preg_match('/\b(?:por encargo|a pedido|sujeto a disponibilidad)\b/iu',$text) => 'backorder',
            (bool)preg_match('/\b(?:en stock|stock disponible|disponible para entrega inmediata)\b/iu',$text) => 'in_stock',
            default => 'unknown',
        };
    }

    private function path(string $url): string
    {
        $path = str_starts_with($url,self::URL.'/') ? substr($url,strlen(self::URL)) : $url;
        if (!preg_match('~^/index\.cgi/musica/[a-zA-Z0-9%_-]+\.html$~D',$path)) {
            throw new RuntimeException('Enlace de producto BigStore inválido.');
        }
        return $path;
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return new DOMXPath($dom);
    }

    private function text(DOMXPath $xpath, string $expression, ?\DOMNode $context = null): string
    {
        return trim($xpath->evaluate("normalize-space($expression)",$context));
    }
}
