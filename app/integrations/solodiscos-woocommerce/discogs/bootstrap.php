<?php
defined('ABSPATH') || exit;
function wdi_get_current_language() { $options=get_option('dwoosync_options',[]);return ($options['plugin_language']??'es_ES')==='en_US'?'en':'es'; }
function wdi_load_textdomain($language=null) { $locale=($language?:wdi_get_current_language())==='en'?'en_US':'es_ES';load_textdomain('dwoosync',__DIR__.'/languages/dwoosync-'.$locale.'.mo'); }
function wdi_get_translation($text) { return esc_html(wdi_get_current_language()==='es'?$text:translate($text,'dwoosync')); }
wdi_load_textdomain();
require_once __DIR__.'/class-discogs-media.php';
require_once __DIR__.'/class-description-templates.php';
require_once __DIR__.'/class-product-spotify.php';
require_once __DIR__.'/includes/class-wdi-core.php';
new WDI_Core();
SoloDiscos_Product_Spotify::init();
