<?php
namespace App\Services;
use DOMDocument;
use DOMXPath;
use GuzzleHttp\Psr7\{Uri,UriResolver};
use RuntimeException;
class PrestashopCatalog {
    public const URL='https://elevenstore.cl/elevenstore';
    public const LOGO=self::URL.'/img/elevenstore-logo-1520631114.jpg';
    public const COLLECTIONS=[['path'=>'/22-vinilos','name'=>'Vinilos'],['path'=>'/21-cd','name'=>'CD']];
    private ?BillboardIdentityResolver $identity=null;
    public function __construct(private StoreClient $client){}
    public function checkStore(string $base):void {if(rtrim($base,'/')!==self::URL)throw new RuntimeException('El conector PrestaShop está adaptado a https://elevenstore.cl/elevenstore.');}
    private function dom(string $html):DOMXPath {
        $dom=new DOMDocument();$old=libxml_use_internal_errors(true);try{$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET);}finally{libxml_clear_errors();libxml_use_internal_errors($old);}return new DOMXPath($dom);
    }
    private function text(DOMXPath $x,string $query,$context=null):string {return trim(preg_replace('/\s+/u',' ',html_entity_decode($x->evaluate('string('.$query.')',$context),ENT_QUOTES|ENT_HTML5,'UTF-8')));}
    private function url(string $relative,bool $product=false):string {
        $url=(string)UriResolver::resolve(new Uri(self::URL.'/'),new Uri(html_entity_decode($relative,ENT_QUOTES|ENT_HTML5,'UTF-8')));$p=parse_url($url);
        if(($p['scheme']??'')!=='https'||($p['host']??'')!=='elevenstore.cl'||isset($p['user'])||isset($p['pass'])||isset($p['port'])||!str_starts_with($p['path']??'','/elevenstore/'))throw new RuntimeException('Elevenstore entregó un enlace de origen inesperado.');
        if($product&&(isset($p['query'])||isset($p['fragment'])||!preg_match('~/(\d+)-[^/]+\.html$~D',$p['path'])))throw new RuntimeException('Enlace de producto PrestaShop inválido.');
        return $url;
    }
    private function money(string $text):int {
        if(!preg_match('/^\$\s*((?:\d{1,3}(?:\.\d{3})+)|\d+)$/D',$text,$m))throw new RuntimeException('Precio CLP de Elevenstore no reconocido; se conserva el catálogo anterior.');
        return (int)str_replace('.','',$m[1]);
    }
    public function listing(string $html,int $collection,int $page):array {
        $category=self::COLLECTIONS[$collection]??throw new RuntimeException('Categoría PrestaShop no reconocida.');
        if($page<1||$page>334)throw new RuntimeException('Página PrestaShop fuera de rango.');$x=$this->dom($html);
        $heading=$this->text($x,'//span[contains(concat(" ",normalize-space(@class)," ")," heading-counter ")]');
        if(!preg_match('/Hay\s+(\d+)\s+productos?/iu',$heading,$m)||(int)$m[1]>20000)throw new RuntimeException('No se pudo verificar el catálogo PrestaShop; no se retiran publicaciones.');$total=(int)$m[1];
        $cards=$x->query('//ul[contains(concat(" ",normalize-space(@class)," ")," product_list ")]/li[contains(concat(" ",normalize-space(@class)," ")," ajax_block_product ")]');
        $expected=min(60,max(0,$total-($page-1)*60));
        if($cards->length!==$expected||($total>0&&$expected===0))throw new RuntimeException('Página PrestaShop incompleta o repetida; no se retiran publicaciones.');
        $next=$x->query('//a[@rel="next"]');$hasNext=$page*60<$total;
        if($hasNext!==($next->length>0))throw new RuntimeException('Paginación PrestaShop incompleta.');
        foreach($next as $link){$url=$this->url($link->getAttribute('href'));parse_str(parse_url($url,PHP_URL_QUERY)??'',$query);
            if(parse_url($url,PHP_URL_PATH)!=='/elevenstore'.$category['path']||(int)($query['p']??0)!==$page+1||(int)($query['n']??0)!==60)throw new RuntimeException('Paginación PrestaShop inesperada.');}
        $products=[];$ids=[];
        foreach($cards as $card){
            $a=$x->query('.//a[contains(concat(" ",normalize-space(@class)," ")," product-name ")]',$card)->item(0);
            if(!$a)throw new RuntimeException('Producto PrestaShop sin título ni enlace.');
            $url=$this->url($a->getAttribute('href'),true);preg_match('~/(\d+)-[^/]+\.html$~',parse_url($url,PHP_URL_PATH),$id);$id=$id[1];
            if(isset($ids[$id]))throw new RuntimeException('Elevenstore repitió identificadores en la página.');$ids[$id]=true;
            $title=trim(html_entity_decode($a->getAttribute('title')?:$a->textContent,ENT_QUOTES|ENT_HTML5,'UTF-8'));
            if($title===''||(!$a->hasAttribute('title')&&str_ends_with($title,'...')))throw new RuntimeException('Título PrestaShop incompleto.');
            $stockText=$this->text($x,'.//span[contains(concat(" ",normalize-space(@class)," ")," availability ")]',$card);
            $stock=preg_match('/agotado|sin stock|out of stock/iu',$stockText)?'out_of_stock':(preg_match('/en stock|in stock/iu',$stockText)?'in_stock':'unknown');
            $image=$this->text($x,'.//a[contains(concat(" ",normalize-space(@class)," ")," product_img_link ")]//img/@src',$card);
            $description=$this->text($x,'.//p[contains(concat(" ",normalize-space(@class)," ")," product-desc ")]',$card);
            $products[]=['id'=>$id,'title'=>$title,'url'=>$url,'image'=>$image!==''?$this->url($image):null,'description'=>$description,
                'price'=>$this->money($this->text($x,'.//div[contains(concat(" ",normalize-space(@class)," ")," content_price ")]//span[contains(concat(" ",normalize-space(@class)," ")," product-price ")]',$card)),
                'currency'=>'CLP','availability'=>$stock,'metadata'=>$category['name'],'source'=>['categories'=>[$category['name']],'product_type'=>$category['name']]];
        }
        return ['products'=>$products,'total'=>$total,'has_next'=>$hasNext,'category'=>$category['name']];
    }
    public function page(string $base,int $collection,int $page,array $known=[]):array {
        $this->checkStore($base);$category=self::COLLECTIONS[$collection]??throw new RuntimeException('Categoría PrestaShop no reconocida.');
        $batch=$this->listing($this->client->html($base,$category['path'],['n'=>60,'p'=>$page]),$collection,$page);
        $ids=array_column($batch['products'],'id');sort($ids,SORT_STRING);$batch['fingerprint']=hash('sha256',implode('|',$ids));
        foreach($batch['products'] as &$product){
            // Existing sold-out offers still require a fresh quantity reading; unknown historical sold-out items are ignored by the importer.
            if($product['availability']==='out_of_stock'&&!isset($known[$product['id']]))continue;
            $path=substr(parse_url($product['url'],PHP_URL_PATH),strlen('/elevenstore'));
            $product=$this->detail($this->client->html($base,$path),$product);
            usleep((int)config('scraping.prestashop_pause_us',200000));
            $this->identity??=new BillboardIdentityResolver(app(ProductNormalizer::class),self::URL);
            $identity=$this->identity->resolve($product['title']);
            $product['source']['identity_pending']=$identity===null;
            if($identity)$product['source']+=['artist'=>$identity['artist'],'album'=>$identity['album'],'identity_evidence'=>str_replace('Billboard','Elevenstore',$identity['evidence'])];
        }unset($product);return $batch;
    }
    private function literal(string $html,string $name):?string {
        // Read only whitelisted scalar literals. Never execute supplier JavaScript.
        return preg_match('/\bvar\s+'.preg_quote($name,'/').'\s*=\s*(true|false|-?\d+)\s*;/',$html,$m)?$m[1]:null;
    }
    public function detail(string $html,array $product):array {
        $x=$this->dom($html);$id=$this->text($x,'//input[@id="product_page_product_id"]/@value');
        if($id!==$product['id'])throw new RuntimeException('La ficha PrestaShop no corresponde al producto solicitado.');
        if($this->literal($html,'productHasAttributes')==='true')throw new RuntimeException('Producto PrestaShop con variantes: requiere revisión antes de completar el recorrido.');
        $title=$this->text($x,'//h1');if($title===''||$title!==trim(preg_replace('/\s+/u',' ',$product['title'])))throw new RuntimeException('El título del producto cambió durante la extracción.');
        $currency=$this->text($x,'//meta[@itemprop="priceCurrency"]/@content');if($currency!=='CLP')throw new RuntimeException('Moneda PrestaShop distinta de CLP.');
        $image=$this->text($x,'//img[@id="bigpic"]/@src');if($image!=='')$product['image']=$this->url($image);
        $product['price']=$this->money($this->text($x,'//span[@id="our_price_display"]'));
        $description=[];foreach(['short_description_content','idTab1'] as $node){$element=$x->query('//*[@id="'.$node.'"]')->item(0);if($element){$value=app(ProductDescription::class)->fromHtml($element->ownerDocument->saveHTML($element));if($value!=='')$description[]=$value;}}
        $product['description']=implode("\n",$description)?:$product['description'];
        $quantity=$this->text($x,'//span[@id="quantityAvailable"]');$reported=$quantity!==''&&$this->literal($html,'quantitiesDisplayAllowed')!=='false'?app(StockQuantities::class)->integer($quantity):null;
        $schema=basename($this->text($x,'//link[@itemprop="availability"]/@href'));
        $available=$this->literal($html,'productAvailableForOrder');$backorder=$this->literal($html,'allowBuyWhenOutOfStock')==='true';
        if($available==='false'){$stock='unknown';$reported=null;}
        elseif($reported!==null)$stock=$reported>0?'in_stock':($backorder?'backorder':'out_of_stock');
        else $stock=match($schema){'InStock'=>'in_stock','OutOfStock','SoldOut'=>'out_of_stock','BackOrder'=>'backorder','PreOrder'=>'preorder',default=>'unknown'};
        $product['availability']=$stock;$product['source']['reported_stock_quantity']=$reported;
        $product['source']['sku']=$this->text($x,'//*[@itemprop="sku"]');
        if(preg_match('/\b(?:UPC|EAN|GTIN)\s*[:#]?\s*(\d{8,14})(?!\d)/iu',$product['description'],$m))$product['source']['barcode']=$m[1];
        $condition=$this->text($x,'//*[@id="product_condition"]');if($condition!=='')$product['metadata'].=' '.$condition;
        return $product;
    }
    public function availability(string $base,string $url,string $id):?string {
        $this->checkStore($base);$url=$this->url($url,true);$path=substr(parse_url($url,PHP_URL_PATH),strlen('/elevenstore'));
        $html=$this->client->html($base,$path,[],false);$x=$this->dom($html);
        $p=['id'=>$id,'title'=>$this->text($x,'//h1'),'description'=>'','metadata'=>'','source'=>[]];
        return $this->detail($html,$p)['availability'];
    }
}
