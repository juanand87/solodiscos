<?php
defined('ABSPATH') || exit;
class SoloDiscos_Discogs_Media {
    public static function existing($product,$url) {
        $ids=get_posts(['post_type'=>'attachment','post_status'=>'inherit','post_parent'=>$product,'meta_key'=>'_solodiscos_source_url','meta_value'=>$url,'fields'=>'ids','posts_per_page'=>1]);
        return $ids ? (int)$ids[0] : 0;
    }
    public static function download($url) {
        $host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));
        if (wp_parse_url($url,PHP_URL_SCHEME)!=='https' || !in_array($host,['i.discogs.com','img.discogs.com','images.discogs.com'],true)) {
            return new WP_Error('sd_image_host','Solo se admiten imágenes HTTPS de Discogs.');
        }
        $response=wp_safe_remote_get($url,['timeout'=>20,'redirection'=>0,'limit_response_size'=>5*1024*1024+1]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) { return new WP_Error('sd_image_download','No se pudo descargar la imagen.'); }
        $body=wp_remote_retrieve_body($response);
        if (strlen($body)>5*1024*1024) { return new WP_Error('sd_image_size','La imagen supera 5 MB.'); }
        $info=@getimagesizefromstring($body);
        if (!$info || !in_array($info['mime'],['image/jpeg','image/png','image/webp'],true) || $info[0]*$info[1]>16000000) { return new WP_Error('sd_image_type','Imagen no admitida.'); }
        $tmp=wp_tempnam($url);
        if (!$tmp || file_put_contents($tmp,$body)===false) { return new WP_Error('sd_image_write','No se pudo guardar la imagen.'); }
        return $tmp;
    }
}
