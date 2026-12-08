<?php
defined('ABSPATH') || exit;

/** Direct Discogs transport. Tokens never leave this WordPress installation except to Discogs. */
class SoloDiscos_Discogs_API {
    public static function request($path, $query = []) {
        if (!get_option('solodiscos_discogs_enabled')) { return ['error'=>'La integración con Discogs está desactivada.']; }
        $token = get_option('solodiscos_discogs_token', '');
        if (!$token) { return ['error'=>'Configura tu token personal de Discogs en SoloDiscos.']; }
        if (!preg_match('~^/(database/search|releases/[1-9][0-9]*|masters/[1-9][0-9]*(/versions)?|artists/[1-9][0-9]*)$~D', $path)) { return ['error'=>'Consulta no admitida.']; }
        $key = 'sd_discogs_'.hash('sha256', $token.$path.wp_json_encode($query));
        $cached = get_transient($key);
        if (is_array($cached)) { return $cached; }
        if (get_transient('sd_discogs_backoff')) { return ['error'=>'Discogs solicita una pausa. Inténtalo nuevamente en unos momentos.']; }
        $url = 'https://api.discogs.com'.$path.($query ? '?'.http_build_query($query,'','&',PHP_QUERY_RFC3986) : '');
        $response = wp_remote_get($url, ['timeout'=>20,'redirection'=>0,'headers'=>[
            'Authorization'=>'Discogs token='.$token,'User-Agent'=>'SoloDiscosWooCommerce/1.3 (+https://www.solodiscos.cl)','Accept'=>'application/json',
        ]]);
        // Counts outbound attempts, including unsuccessful responses; never cache hits or Spotify.
        SoloDiscos_Discogs_Usage::increment();
        if (is_wp_error($response)) { return ['error'=>'No pudimos conectar con Discogs. Inténtalo nuevamente.']; }
        $status = wp_remote_retrieve_response_code($response);
        if ($status === 429) {
            $delay = (int)wp_remote_retrieve_header($response,'retry-after');
            set_transient('sd_discogs_backoff',1,max(1,min(300,$delay ?: 60)));
        }
        if ($status < 200 || $status >= 300) { return ['error'=>'Discogs respondió HTTP '.(int)$status.'. Revisa tu token o inténtalo más tarde.']; }
        $data = json_decode(wp_remote_retrieve_body($response),true);
        if (!is_array($data)) { return ['error'=>'Discogs devolvió una respuesta inválida.']; }
        $data = self::clean($data);
        set_transient($key,$data,300);
        return $data;
    }
    private static function clean($value) {
        if (is_array($value)) { return array_map([__CLASS__,'clean'],$value); }
        // The preserved editor builds result cards from these values; strip imported markup.
        return is_string($value) ? sanitize_text_field($value) : $value;
    }
    public static function search($term,$filters=[]) {
        $query = ['q'=>$term,'type'=>'release','per_page'=>100];
        foreach (['format','country'] as $name) { if (!empty($filters[$name])) { $query[$name]=$filters[$name]; } }
        return self::request('/database/search',$query);
    }
    public static function release($id) { return self::request('/releases/'.absint($id)); }
}
