<?php
defined('ABSPATH') || exit;
class SoloDiscos_Spotify_API {
    public static function token() {
        $id=get_option('solodiscos_spotify_client_id');$secret=get_option('solodiscos_spotify_client_secret');
        if (!$id || !$secret) { return false; }
        $key='sd_spotify_'.hash('sha256',$id.$secret);
        if ($cached=get_transient($key)) { return $cached; }
        $response=wp_remote_post('https://accounts.spotify.com/api/token',[
            'timeout'=>15,'redirection'=>0,'headers'=>['Authorization'=>'Basic '.base64_encode($id.':'.$secret)],'body'=>['grant_type'=>'client_credentials'],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) { return false; }
        $data=json_decode(wp_remote_retrieve_body($response),true);
        if (empty($data['access_token'])) { return false; }
        set_transient($key,$data['access_token'],max(1,min(3500,(int)($data['expires_in']??3600)-60)));
        return $data['access_token'];
    }
    public static function get($path,$token,$query=[]) {
        if (!preg_match('~^/(search|albums/[a-zA-Z0-9]+/tracks)$~D',$path)) { return false; }
        $key='sd_spotify_data_'.hash('sha256',$path.wp_json_encode($query));
        if ($cached=get_transient($key)) { return $cached; }
        $response=wp_remote_get('https://api.spotify.com/v1'.$path.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986),[
            'timeout'=>15,'redirection'=>0,'headers'=>['Authorization'=>'Bearer '.$token],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) { return false; }
        $data=json_decode(wp_remote_retrieve_body($response),true);
        if (!is_array($data)) { return false; }
        set_transient($key,$data,3600);return $data;
    }
}
