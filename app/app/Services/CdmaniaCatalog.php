<?php
namespace App\Services;
use RuntimeException;
class CdmaniaCatalog {
    public const URL='https://cdmania.cl';
    public const API='https://clownfish-app-x3a5k.ondigitalocean.app';
    public const VENDOR='daf050f3-67b0-4c9c-95aa-be4030a3f8c2';
    public const LOGO='https://mundobeat.nyc3.digitaloceanspaces.com/vendors/daf050f3-67b0-4c9c-95aa-be4030a3f8c2/f6c17859-c4f5-43b1-aff2-14de331e6841.png';
    public function __construct(private StoreClient $client) {}
    private function checkStore(string $base):void {
        $parts=parse_url($base);
        if(!in_array(strtolower($parts['host']??''),['cdmania.cl','www.cdmania.cl'],true)||!in_array($parts['scheme']??'',['http','https'],true)||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['query'])||isset($parts['fragment'])||!in_array($parts['path']??'',['','/'],true))throw new RuntimeException('El conector CDManía solo admite el dominio cdmania.cl.');
    }
    public function page(string $base,int $page):array {
        $this->checkStore($base);
        if($page<1||$page>200)throw new RuntimeException('Página CDManía fuera de rango.');
        $offset=($page-1)*100;
        $data=$this->fetch('/api/products',['vendorId'=>self::VENDOR,'limit'=>100,'offset'=>$offset]);
        $products=$data['products']??null;$total=$data['total']??null;
        if(!is_array($products)||!array_is_list($products)||!is_int($total)||$total<0||$total>20000||($data['offset']??null)!==$offset||($data['limit']??null)!==100||count($products)>100)throw new RuntimeException('Respuesta de catálogo CDManía incompleta o con paginación inesperada.');
        if(count($products)!==min(100,max(0,$total-$offset)))throw new RuntimeException('CDManía entregó una página incompleta; se conservan las publicaciones ausentes.');
        $normalized=[];$ids=[];
        foreach($products as $product){
            if(!is_array($product))throw new RuntimeException('Producto CDManía inválido.');
            $mapped=$this->product($product);
            if(isset($ids[$mapped['id']]))throw new RuntimeException('CDManía repitió identificadores en una página; recorrido detenido.');
            $ids[$mapped['id']]=true;$normalized[]=$mapped;
        }
        // Never retain the original API response: vendor relations contain fields unrelated to the catalogue.
        return ['products'=>$normalized,'total'=>$total,'has_next'=>$offset+count($products)<$total];
    }
    public function product(array $p):array {
        $vendor=$p['vendor']['id']??$p['vendorId']??null;
        if($vendor!==self::VENDOR)throw new RuntimeException('La API devolvió un producto que no corresponde a CDManía.');
        $id=$this->text($p['id']??null,80);$slug=$this->text($p['slug']??null,250);$title=$this->text($p['title']??null,500);
        if(!preg_match('/^[a-f0-9-]{36}$/D',$id)||!preg_match('/^[a-z0-9][a-z0-9-]*$/D',$slug)||$title===''||!is_string($p['status']??null))throw new RuntimeException('Producto CDManía sin identificador, enlace, título o estado válido.');
        $categories=$this->names($p['categories']??[]);$formats=$this->names($p['formats']??[]);$genres=$this->names($p['genres']??[]);
        $format=$this->text($p['format']??null,200);$type=$this->text($p['type']??null,100);
        $condition=match($p['condition']??null){'new'=>'Nuevo','used'=>'Usado',default=>''};
        $quantity=app(StockQuantities::class)->integer($p['stock']??null);
        $active=$p['status']==='active'&&empty($p['deletedAt']);
        $availability=!$active?'out_of_stock':($quantity!==null?($quantity>0?'in_stock':'out_of_stock'):(!array_key_exists('stock',$p)||$p['stock']===null?'in_stock':'unknown'));
        $sale=$p['salePrice']??null;$price=is_numeric($sale)&&(float)$sale>0?$sale:($p['price']??null);
        $description=implode("\n\n",array_filter([$this->text($p['shortDescription']??null,20000),$this->text($p['description']??null,60000),!empty($p['tracklist'])?'TRACKLIST' ."\n".$this->text($p['tracklist'],20000):'', $this->text($p['technicalSpecs']??null,20000)]));
        $barcode=$this->text($p['barcode']??null,100);
        if($barcode===''&&preg_match('/(?:c[oó]digo de barras|barcode|EAN|UPC)\s*:\s*([0-9][0-9 -]{6,30})/iu',$description,$match))$barcode=trim($match[1]);
        $source=['product_type'=>$type!==''?$type:$format,'categories'=>array_values(array_unique(array_merge($categories,$formats))),
            'category_slugs'=>$this->names($p['categories']??[],'slug'),'tags'=>$genres,'attributes'=>array_filter(['Formato: '.$format,$condition?'Estado: '.$condition:'']),
            'sku'=>$this->text($p['sku']??null,150),'barcode'=>$barcode,'catalog_number'=>$this->text($p['catalogNumber']??null,150),
            'reported_stock_quantity'=>$active?$quantity:0,'artist'=>$this->text($p['artist']??null,255),'album'=>$this->text($p['album']??null,500),
            'label'=>$this->text($p['label']??null,255),'year'=>$this->text($p['year']??null,10),'country'=>$this->text($p['country']??null,100),
            'origin_platform'=>'cdmania','reported_price'=>$price];
        if(!$source['artist']||!$source['album'])unset($source['artist'],$source['album']);
        $declared=(new ProductClassifier)->classify($format)['format'];
        if(in_array($declared,['cd','vinyl'],true))$source+=['declared_primary_format'=>$declared,'declared_format_evidence'=>'Campo Formato de CDManía: '.$format];
        elseif(preg_match('/\b(cassette|dvd|blu[ -]?ray)\b/i',$format))$source['catalog_exclusion']='Formato fuera del catálogo de CDs y vinilos: '.$format.'.';
        $image=null;foreach($p['images']??[] as $candidate)if(is_string($candidate)&&filter_var($candidate,FILTER_VALIDATE_URL)&&in_array(parse_url($candidate,PHP_URL_SCHEME),['http','https'],true)){$image=$candidate;break;}
        return ['id'=>$id,'title'=>$title,'url'=>self::URL.'/productos/'.$slug,'image'=>$image,'price'=>$price,'currency'=>'CLP','availability'=>$availability,
            'metadata'=>implode(' ',array_filter(['Formato: '.$format,$type,$condition?'Estado: '.$condition:''])),'description'=>$description,'source'=>$source];
    }
    public function availability(string $base,string $id):?string {
        $this->checkStore($base);if(!preg_match('/^[a-f0-9-]{36}$/D',$id))return null;
        $product=$this->fetch('/api/products/'.$id,[],false);
        if(($product['id']??null)!==$id)return null;
        return $this->product($product)['availability'];
    }
    private function text(mixed $value,int $limit):string{return is_scalar($value)?mb_substr(trim((string)$value),0,$limit):'';}
    private function fetch(string $path,array $query=[],bool $retry=true):array {
        try{return $this->client->get(self::API,$path,$query,$retry);}
        catch(\Throwable){throw new RuntimeException('No se pudo consultar la API pública de CDManía. Se conserva el progreso; reintenta más tarde.');}
    }
    private function names(mixed $values,string $field='name'):array {
        if(!is_array($values))return [];$names=[];
        foreach($values as $value){$name=$this->text(is_array($value)?($value[$field]??null):$value,200);if($name!=='')$names[]=$name;}
        return array_values(array_unique($names));
    }
}
