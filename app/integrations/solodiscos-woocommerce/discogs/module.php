<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/class-discogs-usage.php';
require_once __DIR__.'/class-discogs-api.php';
require_once __DIR__.'/class-spotify-api.php';

class SoloDiscos_Discogs_Module {
    const MASK='********';
    public static function init() {
        SoloDiscos_Discogs_Usage::init();
        add_action('admin_post_solodiscos_discogs_settings',[__CLASS__,'save']);
        add_filter('woocommerce_short_description',[__CLASS__,'short_description'],11);
        if (!get_option('solodiscos_discogs_enabled')) {
            add_shortcode('discogsync_spotify',function(){return '';});
            return;
        }
        $active=(array)get_option('active_plugins',[]);
        if (function_exists('get_site_option')) { $active=array_merge($active,array_keys((array)get_site_option('active_sitewide_plugins',[]))); }
        $legacy_active=false;
        foreach($active as $file) { if (preg_match('~(?:^|/)(?:woocommerce-discogs-importer|discogs-sync)\.php$~',$file)) { $legacy_active=true; } }
        if ($legacy_active || class_exists('WDI_Core') || function_exists('wdi_get_translation')) {
            add_action('admin_notices',function(){echo '<div class="notice notice-error"><p>SoloDiscos: desactiva el plugin DWooSync anterior para usar el módulo integrado sin duplicar importaciones.</p></div>';});return;
        }
        // Start the integrated module in Spanish, even when the previous DWooSync saved English.
        // Later explicit language selections remain available and are never reset again.
        if (!get_option('solodiscos_discogs_language_initialized')) {
            $options=(array)get_option('dwoosync_options',[]);
            $options['plugin_language']='es_ES';update_option('dwoosync_options',$options,false);
            add_option('solodiscos_discogs_language_initialized','1','','no');
        }
        require_once __DIR__.'/bootstrap.php';
    }
    public static function save() {
        if (!current_user_can('manage_options')) { wp_die('Sin acceso.'); }
        check_admin_referer('solodiscos_discogs_settings');
        $updates=['solodiscos_discogs_enabled'=>empty($_POST['enabled'])?'0':'1'];$removals=[];
        foreach (['discogs_token','spotify_client_id','spotify_client_secret'] as $name) {
            if (!array_key_exists($name,$_POST)) { continue; }
            if (!is_string($_POST[$name])) { wp_die('Credencial inválida.'); }
            $value=trim(wp_unslash($_POST[$name]));
            if ($value===self::MASK) { continue; }
            if ($value==='') { $removals[]='solodiscos_'.$name; }
            else {
                if (strlen($value)>512 || preg_match('/[^\x21-\x7E]/',$value)) { wp_die('Credencial inválida. No debe contener espacios ni saltos de línea.'); }
                $updates['solodiscos_'.$name]=$value;
            }
        }
        foreach($removals as $name) { delete_option($name); }
        foreach($updates as $name=>$value) { update_option($name,$value,false); }
        wp_safe_redirect(admin_url('admin.php?page=solodiscos#sd-discogs'));exit;
    }
    public static function settings() {
        if (!current_user_can('manage_options')) { return; }
        include __DIR__.'/settings.php';
    }
    public static function short_description($content) {
        return preg_replace_callback('/\[discogsync_spotify\b[^\]]*\]/i',function($match){return do_shortcode($match[0]);},$content);
    }
}
