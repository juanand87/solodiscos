<?php
namespace App\Services;
use App\Models\Offer;
use Illuminate\Support\Str;
class DiscogsMatcher {
    private const FORMAT_PREFIX='(?:v?vinilos?|vinyl|\d*\s*cds?|\d*\s*lps?|blu[ -]?ray)';
    public function text(string $value):string {
        $value=html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8');
        return trim(preg_replace('/[^a-z0-9]+/',' ',strtolower(Str::ascii($value))));
    }
    public function artistName(string $value):string {
        $value=$this->withoutFormatLabels($this->cleanArtistMarkers($value));
        return trim(preg_replace('/\s+\(\d+\)$/','',$value));
    }
    public function withoutFormatLabels(string $value): string {
        $format=self::FORMAT_PREFIX;
        $value=preg_replace('~^\s*(?:\[?'.$format.'\]?(?:\s*[:|–—-]\s*|\s+))+~iu','',$value);
        $value=preg_replace('~(?:\s*(?:[:|–—]|\s-)\s*'.$format.'\s*|\s*[\[(]'.$format.'[\])]\s*)$~iu','',$value);
        return trim($value);
    }
    public function cleanArtistMarkers(string $value):string {
        return trim(preg_replace('/\s+/u',' ',str_replace('*','',html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'))));
    }
    public function title(string $value):string {
        $value=preg_replace('/\s*[\[(]\s*(?:RSD|Record Store Day)(?:\s+(?:Black Friday|(?:19|20)\d{2}))*\s*[\])]\s*$/iu','',$value);
        $value=$this->withoutFormatLabels(app(ProductNormalizer::class)->albumTitle($value));
        $value=preg_replace('/\s*(?:[;|,]|\s+[-–—])\s*(?:single\s*)?(?:7|10|12)\s*(?:["″“”]|in(?:ch(?:es)?)?|pulgadas?)\s*(?:single)?\s*$/iu','',$value);
        $value=preg_replace('/\s*[\[(]\s*(?:\d+(?:st|nd|rd|th|[º°o])?\s*(?:anniversary|aniversario)(?:\s+(?:edition|edici[oó]n))?|(?:edici[oó]n\s+)?\d+\s+aniversario|(?:(?:19|20)\d{2}\s+)?(?:remaster(?:ed|izado)?|reedici[oó]n|reissue)(?:\s+(?:19|20)\d{2})?)\s*[\])]\s*$/iu','',$value);
        $value=preg_replace('/\s*\[(?:19|20)\d{2}\](?:\s*Ed\.?\s*[A-Z. ]+)?\s*$/iu','',$value);
        return trim($value);
    }
    public function leadCredit(string $credit): string {
        return trim(preg_split('/\s+(?:featuring|feat\.?|ft\.?)\s+/iu',$credit,2)[0]);
    }
    private function similarity(string $a,string $b):float {
        $a=$this->text($a);$b=$this->text($b);if(!$a||!$b)return 0;
        if($a===$b)return 1;
        // A volume/part number is identity, not an edition decoration.
        preg_match_all('/\b\d+\b/',$a,$an);preg_match_all('/\b\d+\b/',$b,$bn);
        if($an[0]!==$bn[0])return 0;
        return 1-levenshtein(substr($a,0,250),substr($b,0,250))/max(strlen($a),strlen($b));
    }
    public function identifiers(Offer $offer):array {
        $source=$offer->source_metadata??[];$barcodes=[];
        foreach(app(ProductIdentifiers::class)->extract($source,$offer->description??'') as $identifier) {
            if(!empty($identifier['gtin']))$barcodes[$identifier['gtin']]=preg_replace('/[\s-]+/','',$identifier['value']);
        }
        $number=trim((string)($source['catalog_number']??''));
        if ($number==='') {
            foreach (['serial_number','serial','serie','catno'] as $field) {
                if (!is_scalar($source[$field]??null)) continue;
                $serial=trim((string)$source[$field]);
                if ($serial==='') continue;
                $code=app(ProductIdentifiers::class)->gtin($serial);
                if ($code) $barcodes[$code]=preg_replace('/[\s-]+/','',$serial);
                else $number=$serial;
                break;
            }
        }
        return ['barcodes'=>$barcodes,'catalog_number'=>$number];
    }
    public function albumTitleRank(string $source,string $candidate):int {
        $normalize=fn($value)=>preg_replace('/^(?:a|an|the) /','',$this->albumMatchText($value));
        $left=$normalize($source);
        $right=$normalize($candidate);
        if($left===''||$right==='')return 0;
        if($left===$right)return 2;
        $words=explode(' ',$left);
        $other=explode(' ',$right);
        if(count($words)!==count($other))return 0;
        $changes=0;
        foreach($words as $i=>$word){
            if($word===$other[$i])continue;
            if(min(strlen($word),strlen($other[$i]))<5||!ctype_alpha($word.$other[$i])||levenshtein($word,$other[$i])!==1)return 0;
            $changes++;
        }
        return $changes===1?1:0;
    }
    public function albumMatchText(string $title):string {
        return preg_replace('/^live in /','live at ',$this->text($this->title($title)));
    }
    public function query(Offer $offer):array {
        $ids=$this->identifiers($offer);
        if($ids['barcodes'])return array_filter(['type'=>'release','barcode'=>array_values($ids['barcodes'])[0],'format'=>$this->searchFormat($offer),'per_page'=>5]);
        return $this->textQuery($offer);
    }
    public function searchFormat(Offer $offer):?string {
        return ['cd'=>'CD','vinyl'=>'Vinyl'][$offer->format]??null;
    }
    public function textQuery(Offer $offer):array {
        $identity=$this->expected($offer);
        return array_filter(['type'=>'release','artist'=>$this->leadCredit($identity['artist']),'release_title'=>$identity['title'],'format'=>$this->searchFormat($offer),'per_page'=>5]);
    }
    public function searchQueries(Offer $offer,?string $artistHint=null):array {
        $queries=[];$primary=$this->query($offer);$structured=$this->textQuery($offer);
        if($artistHint)$structured['artist']=$this->artistName($artistHint);
        if(!empty($primary['barcode']))$queries[]=$primary;
        if(!empty($structured['artist'])&&!empty($structured['release_title']))$queries[]=$structured;
        // A retailer may split a release title into the artist field. Free text
        // recovers candidates without trusting that artist/title boundary.
        $combined=$this->text($this->artistName($this->title($offer->title)));
        $simplified=trim(preg_replace('/\s+[mdclxvi]{4,}$/i','',$combined));
        foreach(array_unique([$combined,$simplified]) as $text)if($text!=='')$queries[]=array_filter(['type'=>'release','q'=>$text,'format'=>$this->searchFormat($offer),'per_page'=>5]);
        $unique=[];foreach($queries as $query)$unique[json_encode($query)]=$query;
        return array_values($unique);
    }
    // Strip store-only suffixes before the generic parser drops the medium
    // (e.g. "Apple Red Vinyl" would otherwise leave "Apple Red" in the title).
    private function withoutEditionSuffix(string $value): string
    {
        $value=trim($value);
        $medium='(?:[1-9]\d*\s*x?\s*)?(?:lps?|cds?|vinilos?|vinyl)';
        $anniversary='\d{1,3}(?:st|nd|rd|th|[º°o])?\s*(?:anniversary|aniversario)(?:\s+(?:edition|edición))?';
        $weight='[1-9]\d{1,2}\s*(?:g|gr|grams?|gramos?)\.?';
        $color='(?:(?:apple|opaque|transparent|translucent|clear|solid|coloreado|color)\s+)?(?:yellow|red|blue|green|black|white|pink|orange|purple|silver|gold|clear|amarillo|rojo|azul|verde|negro|blanco|transparente)';
        $remaster='remaster(?:ed|izado)?(?:\s+(?:19|20)\d{2})?';
        $detail="(?:$anniversary|$weight|$medium|$color|$remaster)";
        $suffix="(?:$anniversary|$weight|$color\s+$medium|$medium\s+$color|$weight\s+$medium)";
        do {
            $before=$value;
            $value=preg_replace("~\s*[\[(]\s*$detail(?:[\s,;/+-]+$detail)*\s*[\])]\s*$~iu",'',$value);
            $value=preg_replace("~\s+$suffix$~iu",'',$value);
            $value=preg_replace('~\s+\[(?:19|20)[0-9?]{2}\]\s+Ed\.?\s*(?:USA|UK|EU|JP|Chile)\s+\[NyS\]$~iu','',$value);
            $value=trim($value);
            // Keep the last part when the entire album title looks like an edition.
            if ($value==='' || preg_match('~(?:\s[-–—/]|[|:])$~u',$value)) return $before;
        } while ($before!==$value);
        return $value;
    }

    public function expected(Offer $offer):array {
        $source=$offer->source_metadata??[];
        $title=$this->withoutEditionSuffix($offer->title);
        if (is_string($source['album']??null)) $source['album']=$this->withoutEditionSuffix($source['album']);
        $parsed=app(ProductNormalizer::class)->parse($title,'','unknown',$source,$offer->description??'');
        $storeTitle=$this->artistName($title);
        $artist=$this->artistName((string)($parsed['artist']?:$offer->album?->artist??''));
        if (!$parsed['artist'] && $artist!=='' && !isset($source['album']) &&
            preg_match('~^'.preg_quote($artist,'~').'\s+(.+)$~iu',$storeTitle,$parts)) {
            return ['artist'=>$artist,'title'=>$this->title($parts[1])];
        }
        $formatAsArtist=preg_match('~^\[?'.self::FORMAT_PREFIX.'\]?$~iu',$artist);
        if (($artist==='' || $formatAsArtist) && $storeTitle!==$offer->title) {
            $parts=preg_split('~\s+[-–—/|]\s+|\s*:\s*~u',$storeTitle,2);
            if(count($parts)===2 && trim($parts[0])!=='' && trim($parts[1])!==''){
                return ['artist'=>trim($parts[0]),'title'=>$this->title($parts[1])];
            }
        }
        if (preg_match('~^(.+?)\s+(?:the\s+)?best\s+of\s*/\s*(.+)$~iu',$storeTitle,$parts)) {
            return ['artist'=>trim($parts[1]),'title'=>$this->title($parts[2])];
        }
        if(!$offer->album && preg_match('/^\s*(?:vinilo|vinyl|cd|lp)\s+([^:]+?)\s+:\s+(.+)$/iu',$title,$parts)){
            return ['artist'=>$this->artistName($parts[1]),'title'=>$this->title($parts[2])];
        }
        return ['artist'=>$this->artistName((string)($parsed['artist']?:$offer->album?->artist??'')),'title'=>$this->title((string)($parsed['album']?:$offer->album?->title??$offer->title))];
    }
    public function compilationTitle(string $title,string $artist): string {
        $credit=preg_quote($this->text($artist),'~');
        if($credit==='')return $title;
        return preg_replace('~\s+(?:the )?best of '.$credit.'$~','',$this->text($title));
    }
    public function evaluate(Offer $offer,array $release,string $method,?string $artistHint=null):array {
        $expected=$this->expected($offer);$artists=$release['artists']??[];$sourceArtist=$expected['artist'];$sourceArtistScore=0;$hintRecovery=false;
        if($artistHint)$expected['artist']=$this->artistName($artistHint);
        $artistScore=0;
        foreach($artists as $artist){$artistScore=max($artistScore,$this->similarity($expected['artist'],$this->artistName($artist['name']??'')));$sourceArtistScore=max($sourceArtistScore,$this->similarity($sourceArtist,$this->artistName($artist['name']??'')));}
        $releaseTitle=$this->title($release['title']??'');
        $titleScore=max($this->similarity($expected['title'],$releaseTitle),
            $this->similarity($expected['title'],$this->compilationTitle($releaseTitle,$expected['artist'])));
        $lead=$this->leadCredit($sourceArtist);
        if($titleScore===1.0 && $lead!==$sourceArtist && $lead!==''){
            foreach($artists as $credit){
                $name=$this->artistName($credit['name']??'');
                if($this->text($name)===$this->text($lead)){
                    $sourceArtistScore=1.0;
                    if($this->text($this->leadCredit($expected['artist']))===$this->text($lead))$artistScore=1.0;
                }
            }
        }
        if($artistHint){
            $prefix=$this->text($expected['artist']);$full=$this->text($this->artistName($this->title($offer->title)));$candidate=$this->text($this->title($release['title']??''));
            if($prefix!==''&&str_starts_with($full,$prefix.' ')){
                $full=trim(substr($full,strlen($prefix)));if(str_starts_with($candidate,$prefix.' '))$candidate=trim(substr($candidate,strlen($prefix)));
                $fullScore=$this->similarity($full,$candidate);$hintRecovery=$fullScore===1.0;$titleScore=max($titleScore,$fullScore);
            }
        }
        if($artistHint&&$sourceArtistScore<.90&&!$hintRecovery)$artistScore=0;
        $ids=$this->identifiers($offer);$barcode=false;$catalog=false;
        foreach($release['identifiers']??[] as $identifier)if(strtolower($identifier['type']??'')==='barcode') {
            $gtin=app(ProductIdentifiers::class)->gtin((string)($identifier['value']??''));
            if($gtin&&isset($ids['barcodes'][$gtin]))$barcode=true;
        }
        foreach($release['labels']??[] as $label)if($ids['catalog_number']!=='' && $this->text($label['catno']??'')===$this->text($ids['catalog_number']))$catalog=true;
        $formats=array_map(fn($f)=>strtolower($f['name']??''),$release['formats']??[]);
        $format=in_array('vinyl',$formats)?'vinyl':(in_array('cd',$formats)?'cd':'unknown');
        $formatMismatch=$format!=='unknown'&&$format!==$offer->format;
        $source=$offer->source_metadata??[];$conflicts=[];
        if($formatMismatch)$conflicts[]='Formato distinto del informado por la tienda';
        if($ids['catalog_number']!==''&&!$catalog)$conflicts[]='Referencia de catálogo distinta';
        $editionYear=$source['edition_year']??$source['release_year']??null;
        if(is_numeric($editionYear)&&!empty($release['year'])&&(int)$editionYear!==(int)$release['year'])$conflicts[]='Año de edición distinto';
        $country=$source['edition_country']??$source['release_country']??'';
        $countries=['cl'=>'chile','us'=>'us','usa'=>'us','united states'=>'us','uk'=>'uk','gb'=>'uk','united kingdom'=>'uk','ar'=>'argentina','jp'=>'japan','de'=>'germany','eu'=>'europe'];
        $countryKey=$this->text((string)$country);$releaseCountry=$this->text($release['country']??'');
        if($countryKey!==''&&$releaseCountry!==''&&($countries[$countryKey]??$countryKey)!==($countries[$releaseCountry]??$releaseCountry))$conflicts[]='País de edición distinto';
        $label=trim((string)($source['label']??''));
        if($label!==''&&!collect($release['labels']??[])->contains(fn($l)=>$this->text($l['name']??'')===$this->text($label)))$conflicts[]='Sello distinto';
        $strong=$barcode||$catalog;
        $accepted=$artistScore>=.90 && $titleScore>=.90 && ($strong || ($artistScore===1.0 && $titleScore===1.0));
        // A missing artist can only be recovered through an exact validated identifier
        // and near-exact album title, never by accepting the first text search result.
        if(!$expected['artist'] && $barcode && $titleScore>=.95)$accepted=true;
        return ['accepted'=>$accepted,'artist_score'=>round($artistScore,3),'title_score'=>round($titleScore,3),'barcode'=>$barcode,'catalog_number'=>$catalog,
            'format_mismatch'=>$formatMismatch,'discogs_format'=>$format,'edition_conflicts'=>$conflicts,'method'=>$method,'score'=>($strong?100:0)+50*$artistScore+50*$titleScore];
    }
    public function decide(Offer $offer,array $releases,string $method,int $total,bool $discScan=false):array {
        $evaluated=[];
        foreach($releases as $release) {
            if(empty($release['id'])||empty($release['title'])||empty($release['artists']))continue;
            $evidence=$this->evaluate($offer,$release,$method);
            if ($discScan && $evidence['title_score']===1.0 && count($release['artists'])===1) {
                // Verify an alternate credit without ever persisting the retailer's spelling.
                $artist=$release['artists'][0];
                $source=$this->text($this->expected($offer)['artist']);
                $official=$this->text($this->artistName($artist['name']??''));
                $alias=$this->text($artist['anv']??'');
                $sameJoin=preg_replace('/\band\b/','n',$source)===$official && str_contains($official,' n ');
                if ($source!=='' && ($alias===$source || $sameJoin)) {
                    $evidence['accepted']=true;
                    $evidence['artist_score']=1.0;
                    $evidence['score']=($evidence['barcode']||$evidence['catalog_number']?100:0)+100;
                }
            }
            $evaluated[]=['release'=>$release,'evidence'=>$evidence];
        }
        $accepted=array_values(array_filter($evaluated,fn($r)=>$r['evidence']['accepted']));
        usort($accepted,fn($a,$b)=>$b['evidence']['score']<=>$a['evidence']['score']);
        if(!$accepted)return ['status'=>$releases?'ambiguous':'not_found','reason'=>$releases?'Los candidatos no coinciden de forma suficiente con los datos de la tienda.':'No se encontraron candidatos.','candidates'=>$evaluated];
        $winner=$accepted[0];$master=(int)($winner['release']['master_id']??0);
        $sameWork=count($accepted)===count($evaluated)&&$master>0&&collect($accepted)->every(fn($r)=>(int)($r['release']['master_id']??0)===$master);
        // A barcode may identify several countries/pressings. Never call an edition
        // exact if other candidates have not been examined or the identifier is absent.
        $edition=$total===1&&count($accepted)===1&&($winner['evidence']['barcode']||$winner['evidence']['catalog_number'])&&!$winner['evidence']['edition_conflicts'];
        if(count($accepted)>1&&!$sameWork)return ['status'=>'ambiguous','reason'=>'Hay coincidencias de obras diferentes; se mantiene la identidad original.','candidates'=>$evaluated];
        if($total>count($releases))return ['status'=>'ambiguous','reason'=>'Hay más candidatos que los contrastados; no se fuerza una asociación.','candidates'=>$evaluated];
        return ['status'=>'confirmed','edition_confirmed'=>$edition,'release'=>$winner['release'],'evidence'=>$winner['evidence']+['release_id'=>$winner['release']['id'],'edition_confirmed'=>$edition],'reason'=>$edition?'Artista, álbum y edición identificados.':'Artista y álbum identificados; edición pendiente.','candidates'=>$evaluated];
    }
}
