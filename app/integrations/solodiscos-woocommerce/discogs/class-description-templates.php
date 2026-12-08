<?php
defined('ABSPATH') || exit;

class SoloDiscos_Description_Templates {
    public static function fields() {
        return ['artist'=>'Artista','artists'=>'Todos los artistas','title'=>'Álbum','format'=>'Formato','format_details'=>'Edición y presentación',
            'quantity'=>'Cantidad de discos','year'=>'Año','released'=>'Fecha de publicación','country'=>'País','label'=>'Sello',
            'catalog_number'=>'Número de catálogo','barcode'=>'Código de barras','genre'=>'Géneros','style'=>'Estilos','tracklist'=>'Lista de canciones',
            'track_count'=>'Cantidad de canciones','duration'=>'Duración total','credits'=>'Créditos','companies'=>'Compañías','notes'=>'Notas',
            'identifiers'=>'Identificadores','release_id'=>'ID de edición Discogs','master_id'=>'ID del álbum maestro','discogs_url'=>'URL de Discogs','discogs_link'=>'Enlace a Discogs'];
    }
    public static function defaults($scope) {
        return $scope==='short'?'<p><strong>Artista:</strong> [artist]<br><strong>Álbum:</strong> [title]<br><strong>Formato:</strong> [format]<br><strong>Año:</strong> [year]<br><strong>País:</strong> [country]</p>'
            :'<h3>Lista de canciones</h3>[tracklist]<p><strong>Sello:</strong> [label]<br><strong>Número de catálogo:</strong> [catalog_number]</p>';
    }
    public static function spotify($scope,$options,$template) {
        $key='spotify_in_'.$scope;
        return array_key_exists($key,$options)?(string)$options[$key]==='1':strpos($template,'[discogsync_spotify')!==false;
    }
    public static function editor($scope) {
        $options=(array)get_option('dwoosync_options',[]);$key=$scope.'_desc_template';
        $template=$options[$key]??self::defaults($scope);$id='wdi_'.$key;
        echo '<p>Elige qué información importar en esta descripción. Puedes insertar campos, cambiar su orden y editar los títulos.</p><div class="sd-template-fields">';
        foreach(self::fields() as $token=>$label){echo '<button type="button" class="button sd-template-field" data-editor="'.esc_attr($id).'" data-field="'.esc_attr('['.$token.']').'" style="margin:0 5px 7px 0">'.esc_html($label).'</button>';}
        echo '</div>';
        wp_editor($template,$id,['textarea_name'=>'dwoosync_options['.$key.']','media_buttons'=>false,'textarea_rows'=>$scope==='short'?8:12,'quicktags'=>true]);
        echo '<p><input type="hidden" name="dwoosync_options[spotify_in_'.$scope.']" value="0"><label><input type="checkbox" name="dwoosync_options[spotify_in_'.$scope.']" value="1" '.checked(self::spotify($scope,$options,$template),true,false).'> Mostrar Spotify en esta descripción</label></p><p class="description">Si lo activas, se añade el reproductor una sola vez. Si no hay una coincidencia, se ofrece un enlace a Spotify. Los campos sin datos quedan vacíos. Los cambios se aplican en las próximas importaciones.</p>';
    }
    private static function text($value) {return esc_html(is_scalar($value)?(string)$value:'');}
    private static function names($items,$key='name') {
        return implode(', ',array_unique(array_filter(array_map(function($row)use($key){return self::text(is_array($row)?($row[$key]??''):$row);},is_array($items)?$items:[]))));
    }
    public static function render($template,$data,$scope,$options) {
        $spanish=wdi_get_current_language()==='es';
        $formats=[];$details=[];$quantity=0;
        foreach($data['formats']??[] as $row){
            $name=$row['name']??'';$formats[]=$spanish?(['Vinyl'=>'Vinilo','Cassette'=>'Casete','Box Set'=>'Caja recopilatoria'][$name]??$name):$name;
            foreach($row['descriptions']??[] as $item)$details[]=$spanish?(['Album'=>'Álbum','Reissue'=>'Reedición','Remastered'=>'Remasterizado','Stereo'=>'Estéreo','Mono'=>'Mono','Limited Edition'=>'Edición limitada','LP'=>'LP','Single'=>'Sencillo'][$item]??$item):$item;
            if(!empty($row['text']))$details[]=$row['text'];
            $quantity+=(int)($row['qty']??0);
        }
        $country=$data['country']??'';
        if($spanish)$country=['Europe'=>'Europa','UK'=>'Reino Unido','US'=>'Estados Unidos','USA'=>'Estados Unidos','Germany'=>'Alemania','France'=>'Francia','Japan'=>'Japón','Italy'=>'Italia','Spain'=>'España','Netherlands'=>'Países Bajos','Canada'=>'Canadá','Sweden'=>'Suecia','Worldwide'=>'Internacional'][$country]??$country;
        $barcodes=[];$identifiers=[];
        foreach($data['identifiers']??[] as $row){
            if(strcasecmp($row['type']??'','Barcode')===0)$barcodes[]=$row['value']??'';
            if(!empty($row['value']))$identifiers[]=($row['type']??'').': '.$row['value'];
        }
        $tracks=[];$seconds=0;$complete=true;$tracklist='';
        foreach($data['tracklist']??[] as $row){
            if(($row['type_']??'track')==='heading'){$tracklist.='<li><strong>'.self::text($row['title']??'').'</strong></li>';continue;}
            $tracks[]=$row;$duration=$row['duration']??'';
            if(preg_match('/^(?:[0-9]+:)?[0-9]+:[0-5][0-9]$/D',$duration)){$s=0;foreach(explode(':',$duration) as $part)$s=$s*60+(int)$part;$seconds+=$s;}else{$complete=false;}
            $tracklist.='<li>'.self::text($row['position']??'').(($row['position']??'')?' · ':'').self::text($row['title']??'').($duration?' ('.self::text($duration).')':'').'</li>';
        }
        $credits=[];foreach($data['extraartists']??[] as $row)$credits[]=($row['name']??'').(!empty($row['role'])?' — '.$row['role']:'');
        $companies=[];foreach($data['companies']??[] as $row)$companies[]=($row['name']??'').(!empty($row['entity_type_name'])?' — '.$row['entity_type_name']:'');
        $url=!empty($data['id'])?'https://www.discogs.com/release/'.absint($data['id']):'';
        $values=[
            'artist'=>self::text($data['artists'][0]['name']??''),'artists'=>self::names($data['artists']??[]),
            'title'=>self::text($data['title']??''),'format'=>self::names(array_unique($formats)),'format_details'=>self::names(array_unique($details)),
            'quantity'=>$quantity?(string)$quantity:'','year'=>self::text($data['year']??''),'released'=>self::text($data['released_formatted']??$data['released']??''),
            'country'=>self::text($country),'label'=>self::names($data['labels']??[]),'catalog_number'=>self::names($data['labels']??[],'catno'),
            'barcode'=>self::names($barcodes),'genre'=>self::names($data['genres']??[]),'style'=>self::names($data['styles']??[]),
            'tracklist'=>$tracklist?'<ol>'.$tracklist.'</ol>':'','track_count'=>$tracks?(string)count($tracks):'',
            'duration'=>$tracks&&$complete?floor($seconds/60).':'.str_pad((string)($seconds%60),2,'0',STR_PAD_LEFT):'',
            'credits'=>self::names($credits),'companies'=>self::names($companies),'notes'=>self::text($data['notes']??''),
            'identifiers'=>self::names($identifiers),'release_id'=>self::text($data['id']??''),'master_id'=>self::text($data['master_id']??''),
            'discogs_url'=>self::text($url),'discogs_link'=>$url?'<a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">Ver edición en Discogs</a>':'',
        ];
        $values['album']=$values['title'];$values['catno']=$values['catalog_number'];
        $tokens=[];foreach($values as $key=>$value)$tokens['['.$key.']']=$value;
        $output=strtr($template,$tokens);
        $show=self::spotify($scope,$options,$template);$seen=false;
        $output=preg_replace_callback('/\[discogsync_spotify\b[^\]]*\]/i',function($match)use($show,&$seen){if(!$show||$seen)return '';$seen=true;return $match[0];},$output);
        if($show&&!$seen)$output.="\n<p>[discogsync_spotify]</p>";
        return nl2br($output);
    }
}
