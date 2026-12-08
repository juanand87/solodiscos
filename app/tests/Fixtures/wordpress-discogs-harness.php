<?php
// Isolated WordPress/WooCommerce contract harness; no network, SMTP or store mutations.
define('ABSPATH',__DIR__.'/fake-wp/');define('DAY_IN_SECONDS',86400);define('MINUTE_IN_SECONDS',60);define('WP_DEBUG',false);
class WooCommerce {}
class WP_Error {public function __construct(public $code='',public $message=''){} public function get_error_message(){return $this->message;}}
class WP_Json_Exit extends Error {public function __construct(public $data,public $success){}}
class WP_Redirect_Exit extends Error {}
$options=[];$transients=[];$hooks=[];$http=[];$queue=[];$meta=[];$posts=[7=>['post_title'=>'Old','post_content'=>'Old description','price'=>29990,'stock'=>5]];$permissions=[];$scheduled=[];
function add_action($name,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$name][]=$cb;}
function add_filter($name,$cb,$priority=10,$args=1){add_action($name,$cb,$priority,$args);}
function add_shortcode($name,$cb){}
function register_deactivation_hook($file,$cb){}
function current_user_can($cap,...$args){return $GLOBALS['permissions'][$cap]??true;}
function get_option($name,$default=false){return $GLOBALS['options'][$name]??$default;}
function add_option($name,$value,...$args){if(isset($GLOBALS['options'][$name]))return false;$GLOBALS['options'][$name]=$value;return true;}
function update_option($name,$value,...$args){$GLOBALS['options'][$name]=$value;}
function delete_option($name){unset($GLOBALS['options'][$name]);}
function get_transient($key){return $GLOBALS['transients'][$key]??false;}
function set_transient($key,$value,$ttl){$GLOBALS['transients'][$key]=$value;}
function wp_cache_delete(...$args){}
function wp_generate_uuid4(){return 'c10c20aa-1111-4444-8888-123456789abc';}
function wp_json_encode($data){return json_encode($data);}
function sanitize_text_field($text){return trim(strip_tags($text));}
function wp_unslash($value){return $value;}
function absint($value){return abs((int)$value);}
function is_wp_error($value){return $value instanceof WP_Error;}
function wp_remote_retrieve_response_code($r){return $r['status'];}
function wp_remote_retrieve_body($r){return $r['body'];}
function wp_remote_retrieve_header($r,$key){return $r['headers'][$key]??'';}
function wp_remote_get($url,$args=[]){$GLOBALS['http'][]=[$url,$args];return array_shift($GLOBALS['queue'])??throw new RuntimeException('Unexpected HTTP request '.$url);}
function wp_remote_post($url,$args=[]){return wp_remote_get($url,$args);}
function wp_safe_remote_get($url,$args=[]){return wp_remote_get($url,$args);}
function as_has_scheduled_action(...$args){return false;}
function as_schedule_single_action(...$args){$GLOBALS['scheduled'][]=$args;}
function wp_next_scheduled(...$args){return false;}
function wp_schedule_single_event(...$args){}
function wp_clear_scheduled_hook(...$args){}
function plugin_dir_path($file){return str_replace('\\','/',dirname($file)).'/';}
function plugin_dir_url($file){return 'https://shop.example/plugins/';}
function load_textdomain(...$args){}
function translate($text,$domain){return $GLOBALS['translations'][$text]??$text;}
function esc_html($text){return htmlspecialchars($text,ENT_QUOTES);}
function esc_attr($text){return htmlspecialchars((string)$text,ENT_QUOTES);}
function esc_url($text){return $text;}
function esc_url_raw($text){return $text;}
function esc_js($text){return addslashes($text);}
function wp_kses_post($text){return $text;}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function check_ajax_referer($action,$field){if(($_POST[$field]??'')!==$action)throw new Error('Invalid nonce');}
function check_admin_referer($action){check_ajax_referer($action,'_wpnonce');}
function wp_safe_redirect($url){throw new WP_Redirect_Exit($url);}
function wp_die($message){throw new Error($message);}
function wp_send_json_error($data,$status=400){throw new WP_Json_Exit($data,false);}
function wp_send_json_success($data){throw new WP_Json_Exit($data,true);}
function get_post_type($id=null){return 'product';}
function wp_update_post($data,$error=false){$GLOBALS['posts'][$data['ID']]=array_merge($GLOBALS['posts'][$data['ID']],$data);return $data['ID'];}
function update_post_meta($id,$name,$value){$GLOBALS['meta'][$id][$name]=$value;}
function get_post_meta($id,$name,$single=false){return $GLOBALS['meta'][$id][$name]??'';}
function wp_get_attachment_thumb_url($id){return 'https://shop.example/image.jpg';}
function wp_set_post_terms($id,$terms,...$args){return $terms;}
function wp_enqueue_style(...$args){}
function wp_enqueue_script(...$args){}
function wp_localize_script($handle,$name,$values){$GLOBALS['localized'][$name]=$values;}
function wp_create_nonce($name){return $name;}
function wp_nonce_field($name,$field='_wpnonce'){echo '<input type="hidden" name="'.esc_attr($field).'" value="'.esc_attr($name).'">';}
function wp_verify_nonce($nonce,$action){return $nonce===$action;}
function get_the_ID(){return 7;}
function get_the_title($id){return $GLOBALS['posts'][$id]['post_title']??'';}
function checked($actual,$expected=true,$echo=true){$value=(string)$actual===(string)$expected?'checked="checked"':'';if($echo)echo $value;return $value;}
function selected($actual,$expected=true,$echo=true){$value=(string)$actual===(string)$expected?'selected="selected"':'';if($echo)echo $value;return $value;}
function number_format_i18n($number){return number_format($number);}
function get_terms($args){return [];}
function wp_editor($content,$id,$settings=[]){echo '<textarea id="'.esc_attr($id).'">'.esc_html($content).'</textarea>';}
function settings_fields($name){wp_nonce_field($name);}
function submit_button(){echo '<button>Guardar</button>';}
function do_shortcode($content){return str_replace('[discogsync_spotify]','<iframe title="Spotify"></iframe>',$content);}
function admin_url($path){return 'https://shop.example/wp-admin/'.$path;}
function is_admin(){return $GLOBALS['admin_context']??true;}
function is_product(){return true;}
function get_posts($args){return [];}
class FakeWpdb {
    public $options='wp_options';
    public function prepare($sql,...$args){return [$sql,$args];}
    public function query($prepared){$key=$prepared[1][0];$GLOBALS['options'][$key]=($GLOBALS['options'][$key]??0)+1;return 1;}
    public function esc_like($str){return $str;}
    public function get_results($query){$out=[];foreach($GLOBALS['options'] as $key=>$value)if(str_starts_with($key,'sd_discogs_calls_'))$out[]=(object)['option_name'=>$key,'option_value'=>$value];return $out;}
    public function get_var($query){return get_option($query[1][0],0);}
}
$wpdb=new FakeWpdb;
function expect($yes,$message){if(!$yes)throw new RuntimeException($message);}
function response($data,$status=200,$headers=[]){return ['status'=>$status,'body'=>json_encode($data),'headers'=>$headers];}
function capture($cb){try{$cb();}catch(WP_Json_Exit $exit){return $exit;}throw new RuntimeException('Expected JSON exit');}
$base=dirname(__DIR__,2).'/integrations/solodiscos-woocommerce/';
require $base.'solodiscos-woocommerce.php';
foreach($hooks['plugins_loaded'] as $cb)$cb();
expect(!class_exists('WDI_Core',false),'Disabled module must not load legacy code');
update_option('solodiscos_discogs_enabled','1');update_option('solodiscos_discogs_token','private-discogs-token');
update_option('active_plugins',['dwoosync/woocommerce-discogs-importer.php']);
SoloDiscos_Discogs_Module::init();expect(!class_exists('WDI_Core',false),'Old plugin detected before its classes load');
update_option('active_plugins',[]);
update_option('dwoosync_options',['plugin_language'=>'en_US','short_desc_template'=>'Keep this template']);
SoloDiscos_Discogs_Module::init();
expect(class_exists('WDI_Admin'),'Enabled module loads original editor');
expect(wdi_get_current_language()==='es','Spanish replaces legacy default English');
expect(get_option('dwoosync_options')['short_desc_template']==='Keep this template','Language upgrade preserves templates');
$GLOBALS['translations']['¡Importación Exitosa!']='Import Successful!';
expect(wdi_get_translation('¡Importación Exitosa!')==='¡Importación Exitosa!','Spanish overrides an English WordPress locale');
$day=gmdate('Y-m-d');$counter='sd_discogs_calls_'.$day;
$release=['id'=>123,'title'=>'On Stage','artists'=>[['name'=>'Rainbow']],'images'=>[],'formats'=>[['name'=>'Vinyl']],'labels'=>[['name'=>'Polydor']],'tracklist'=>[['position'=>'A1','title'=>'Intro','duration'=>'2:30']],'country'=>'UK','year'=>1977,'genres'=>['Rock'],'styles'=>['Hard Rock']];
$queue[]=response($release);$data=SoloDiscos_Discogs_API::release(123);expect($data['title']==='On Stage','Direct release');
expect($http[0][0]==='https://api.discogs.com/releases/123','Discogs goes direct');expect($http[0][1]['headers']['Authorization']==='Discogs token=private-discogs-token','Personal token auth');
SoloDiscos_Discogs_API::release(123);expect(get_option($counter)===1,'Cached response is not counted');
$queue[]=new WP_Error('offline');SoloDiscos_Discogs_API::release(124);expect(get_option($counter)===2,'Failed outbound attempt counted once');
$queue[]=response([],429,['retry-after'=>'5']);SoloDiscos_Discogs_API::release(125);SoloDiscos_Discogs_API::release(126);expect(get_option($counter)===3,'Backoff makes no extra request');unset($transients['sd_discogs_backoff']);
update_option('solodiscos_spotify_client_id','spotify-id');update_option('solodiscos_spotify_client_secret','spotify-secret');
$queue[]=response(['access_token'=>'spotify-token','expires_in'=>3600]);expect(SoloDiscos_Spotify_API::token()==='spotify-token','Spotify credentials flow');SoloDiscos_Spotify_API::token();expect(get_option($counter)===3,'Spotify not counted');
update_option('solodiscos_token',str_repeat('a',64));
$queue[]=response([],500);SoloDiscos_Discogs_Usage::report();expect(get_option($counter)===3,'Failed telemetry preserves counts');
$queue[]=response(['unexpected'=>'proxy page']);SoloDiscos_Discogs_Usage::report();expect(!get_option('sd_discogs_ack_'.$day),'Invalid receipt is not acknowledged');
$queue[]=response(['received'=>true]);SoloDiscos_Discogs_Usage::report();expect(get_option('sd_discogs_ack_'.$day)===3,'Successful telemetry records highwater mark');
$report=end($http);$payload=json_decode($report[1]['body'],true);expect(array_keys($payload)===['installation_id','day','total'],'Only totals are sent');expect(!str_contains($report[1]['body'],'private-discogs-token')&&!str_contains($report[1]['body'],'spotify-secret'),'No credentials in telemetry');
$before=count($http);SoloDiscos_Discogs_Usage::report();expect(count($http)===$before,'Acknowledged totals not resent');
$admin=new WDI_Admin('dwoosync','1.3.0');$admin->enqueue_admin_assets('post.php');expect(isset($GLOBALS['localized']['wdi_secure_ajax']['search_categories_nonce']),'Original JS nonce objects present');
expect($GLOBALS['localized']['wdi_admin_ajax']['import_success_label']==='¡Importación Exitosa!','Modal labels are Spanish');
ob_start();SoloDiscos_Discogs_Module::settings();$settings=ob_get_clean();
expect(str_contains($settings,'Token personal de Discogs')&&str_contains($settings,'Spotify Client Secret'),'Credential settings available');
expect(!str_contains($settings,'private-discogs-token')&&!str_contains($settings,'spotify-secret'),'Saved secrets not rendered');
expect(!str_contains($settings,'Borrar credencial guardada')&&!str_contains($settings,'Peticiones enviadas hoy'),'Unwanted controls removed');
ob_start();$admin->display_settings_page();$templates=ob_get_clean();expect(str_contains($templates,'Descripción corta')&&str_contains($templates,'Categorías de vinilo'),'Original template and category controls render');
update_option('dwoosync_options',['image_import_mode'=>'select','short_desc_template'=>'[artist] — [title]','long_desc_template'=>'[tracklist]']);
$_POST=['nonce'=>'wdi_seguridad_total','post_id'=>7,'release_id'=>123];
$permissions['edit_post']=false;$exit=capture(fn()=>$admin->import_discogs_release_callback());expect(!$exit->success,'Cannot edit another product');unset($permissions['edit_post']);
$exit=capture(fn()=>$admin->import_discogs_release_callback());expect($exit->success,'Original import succeeds');expect($posts[7]['post_title']==='Rainbow - On Stage','Original title mapping retained');expect(str_contains($posts[7]['post_content'],'Intro'),'Original track template retained');expect($posts[7]['price']===29990&&$posts[7]['stock']===5,'Import does not modify price or stock');expect(get_post_meta(7,'_solodiscos_discogs_release_id',true)===123,'Release ID retained');
$rich=array_replace($release,['country'=>'Europe','formats'=>[['name'=>'Vinyl','qty'=>'2','descriptions'=>['LP','Reissue','Remastered']]],'labels'=>[['name'=>'Atlantic','catno'=>'ABC-2009']],
    'identifiers'=>[['type'=>'Barcode','value'=>'1234567890123']],'extraartists'=>[['name'=>'Producer','role'=>'Producer']],'companies'=>[['name'=>'Company','entity_type_name'=>'Distributed By']],
    'tracklist'=>[['title'=>'Intro','duration'=>'2:30'],['title'=>'Finale','duration'=>'3:15']]]);
$before=count($http);
$template='[artist]|[title]|[format]|[format_details]|[quantity]|[country]|[catalog_number]|[barcode]|[track_count]|[duration]|[credits]|[companies]|[master_id]';
$rendered=SoloDiscos_Description_Templates::render($template,$rich,'short',[]);
expect(str_contains($rendered,'Vinilo|LP, Reedición, Remasterizado|2|Europa|ABC-2009|1234567890123|2|5:45'),'Expanded fields and Spanish values');
expect(!str_contains($rendered,'[master_id]'),'Missing values do not leave placeholders');
expect(count($http)===$before,'Rendering extra fields makes no API requests');
$template='[artist][discogsync_spotify][discogsync_spotify]';
$short=SoloDiscos_Description_Templates::render($template,$rich,'short',['spotify_in_short'=>'0','spotify_in_long'=>'1']);
$long=SoloDiscos_Description_Templates::render($template,$rich,'long',['spotify_in_short'=>'0','spotify_in_long'=>'1']);
expect(!str_contains($short,'[discogsync_spotify]')&&substr_count($long,'[discogsync_spotify]')===1,'Spotify is independently controlled without duplicates');
expect(str_contains(SoloDiscos_Discogs_Module::short_description($long),'<iframe'),'Short description renders Spotify instead of raw shortcode');
expect(SoloDiscos_Description_Templates::spotify('short',[],$template),'Existing Spotify template is preserved before explicit choice');
update_option('dwoosync_options',['image_import_mode'=>'select','short_desc_template'=>'[artist][discogsync_spotify]','long_desc_template'=>'[title]','spotify_in_short'=>'0','spotify_in_long'=>'1']);
$exit=capture(fn()=>$admin->import_discogs_release_callback());expect($exit->success,'Configured description import succeeds');
expect(!str_contains($posts[7]['post_excerpt'],'[discogsync_spotify]')&&substr_count($posts[7]['post_content'],'[discogsync_spotify]')===1,'Import saves Spotify only in the selected description');
ob_start();SoloDiscos_Description_Templates::editor('short');$editor=ob_get_clean();
expect(str_contains($editor,'data-field="[barcode]"')&&str_contains($editor,'spotify_in_short'),'Field buttons and independent Spotify control are visible');
$albumId='4q3ewBCX7sLwd24euuV69X';
expect(SoloDiscos_Product_Spotify::album_id('https://open.spotify.com/intl-es/album/'.$albumId.'?si=example')===$albumId,'Localized Spotify album link accepted');
expect(SoloDiscos_Product_Spotify::album_id('https://evil.example/album/'.$albumId)===''&&SoloDiscos_Product_Spotify::album_id('https://open.spotify.com/track/'.$albumId)==='','Non-album and untrusted links rejected');
$_POST=['sd_spotify_nonce'=>'bad','sd_spotify'=>['mode'=>'long','album_id'=>$albumId]];
SoloDiscos_Product_Spotify::save(7);expect(!get_post_meta(7,SoloDiscos_Product_Spotify::META,true),'Save requires nonce');
$_POST['sd_spotify_nonce']='sd_product_spotify';$permissions['edit_post']=false;
SoloDiscos_Product_Spotify::save(7);expect(!get_post_meta(7,SoloDiscos_Product_Spotify::META,true),'Save requires product permissions');unset($permissions['edit_post']);
SoloDiscos_Product_Spotify::save(7);expect(SoloDiscos_Product_Spotify::settings(7)['album_id']===$albumId,'Manual selection persisted separately');
$before=count($http);$GLOBALS['admin_context']=false;
$content='<p>Album description</p>[discogsync_spotify][discogsync_spotify]';
$output=SoloDiscos_Product_Spotify::long_description($content);
expect(substr_count($output,'<iframe')===1&&str_contains($output,$albumId)&&!str_contains($output,'[discogsync_spotify]'),'Selected album renders once without placeholders');
expect(!str_contains(SoloDiscos_Product_Spotify::short_description($content),'spotify'),'Moving player to long description removes old short placeholder');
expect(str_contains($admin->discogsync_spotify_shortcode([]),$albumId)&&count($http)===$before,'Manual shortcode avoids Spotify API calls');
update_post_meta(7,SoloDiscos_Product_Spotify::META,['mode'=>'both','album_id'=>$albumId]);
expect(substr_count(SoloDiscos_Product_Spotify::short_description($content),'<iframe')===1&&substr_count(SoloDiscos_Product_Spotify::long_description($content),'<iframe')===1,'Both descriptions receive exactly one player');
$_POST=['sd_spotify_nonce'=>'sd_product_spotify','sd_spotify'=>['mode'=>'hidden','album_id'=>'<script>bad</script>']];SoloDiscos_Product_Spotify::save(7);
expect(SoloDiscos_Product_Spotify::settings(7)===['mode'=>'both','album_id'=>$albumId],'Invalid selection cannot replace saved settings');
update_post_meta(7,SoloDiscos_Product_Spotify::META,['mode'=>'hidden','album_id'=>$albumId]);
expect($admin->discogsync_spotify_shortcode([])===''&&!str_contains(SoloDiscos_Product_Spotify::long_description($content),'spotify'),'Hidden player overrides templates');
$GLOBALS['admin_context']=true;
expect(SoloDiscos_Product_Spotify::long_description($content)===$content,'Admin editing leaves original description untouched');
ob_start();SoloDiscos_Product_Spotify::box((object)['ID'=>7,'post_title'=>'Rainbow - On Stage']);$box=ob_get_clean();
expect(str_contains($box,'sd_spotify_nonce')&&str_contains($box,'Buscar otro álbum')&&str_contains($box,'Ocultar en este producto'),'Product editor exposes preview, search and visibility');
$_POST=['nonce'=>'sd_product_spotify','product_id'=>7,'query'=>'Rainbow On Stage'];$permissions['edit_post']=false;
$exit=capture(fn()=>SoloDiscos_Product_Spotify::ajax());expect(!$exit->success&&count($http)===$before,'Search cannot access another product');unset($permissions['edit_post']);
$queue[]=response(['albums'=>['items'=>[['id'=>$albumId,'name'=>'On Stage','artists'=>[['name'=>'Rainbow']],'release_date'=>'1977']]]]);
$exit=capture(fn()=>SoloDiscos_Product_Spotify::ajax());expect($exit->success&&$exit->data['albums'][0]['id']===$albumId,'Album search returns selectable metadata');
expect(str_contains(end($http)[0],'market=CL')&&get_post_meta(7,SoloDiscos_Product_Spotify::META,true)['mode']==='hidden','Preview search uses market and does not save');
$_POST=['nonce'=>'wdi_seguridad_total','post_id'=>7,'release_id'=>123];
$exit=capture(fn()=>$admin->import_discogs_release_callback());expect($exit->success&&SoloDiscos_Product_Spotify::settings(7)===['mode'=>'hidden','album_id'=>$albumId],'Discogs reimport preserves manual album and visibility');
$_POST=['sd_spotify_nonce'=>'sd_product_spotify','sd_spotify'=>['mode'=>'default','album_id'=>'']];SoloDiscos_Product_Spotify::save(7);
expect(SoloDiscos_Product_Spotify::settings(7)===['mode'=>'default','album_id'=>''],'Can restore automatic matching and template placement');
expect(SoloDiscos_Discogs_Media::download('http://127.0.0.1/secret') instanceof WP_Error,'Untrusted image URL blocked');
$before=count($http);update_option('solodiscos_discogs_enabled','0');SoloDiscos_Discogs_API::release(123);expect(count($http)===$before,'Disabled transport never calls Discogs');expect(isset($hooks['woocommerce_after_order_object_save']),'Sales remain enabled');
$_POST=['_wpnonce'=>'solodiscos_discogs_settings','enabled'=>1,'discogs_token'=>SoloDiscos_Discogs_Module::MASK,'spotify_client_secret'=>SoloDiscos_Discogs_Module::MASK];
try{SoloDiscos_Discogs_Module::save();}catch(WP_Redirect_Exit $exit){}
expect(get_option('solodiscos_discogs_token')==='private-discogs-token'&&get_option('solodiscos_spotify_client_secret')==='spotify-secret','Untouched masked fields preserve credentials');
$_POST=['_wpnonce'=>'solodiscos_discogs_settings','discogs_token'=>''];
try{SoloDiscos_Discogs_Module::save();}catch(WP_Redirect_Exit $exit){}
expect(!get_option('solodiscos_discogs_enabled')&&!get_option('solodiscos_discogs_token'),'Disable and clear are independent of sales');
echo "PASS: direct requests, cache, usage retries, Spotify, permissions and preserved import\n";
