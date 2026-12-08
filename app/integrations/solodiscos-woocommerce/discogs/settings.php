<?php defined('ABSPATH') || exit; ?>
<section class="sd-card" id="sd-discogs" style="margin-top:24px"><h2>Discogs y Spotify</h2>
<p>Importa información de Discogs al producto con tu token personal. Sin licencias ni cuotas de SoloDiscos. La captura de ventas sigue funcionando independientemente.</p>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<input type="hidden" name="action" value="solodiscos_discogs_settings"><?php wp_nonce_field('solodiscos_discogs_settings'); ?>
<p><label><input type="checkbox" name="enabled" value="1" <?php checked(get_option('solodiscos_discogs_enabled'),'1'); ?>> Activar integración con Discogs</label></p>
<?php foreach (['discogs_token'=>'Token personal de Discogs','spotify_client_id'=>'Spotify Client ID','spotify_client_secret'=>'Spotify Client Secret'] as $key=>$label): ?>
<p><label><?php echo esc_html($label); ?><br><input type="password" name="<?php echo esc_attr($key); ?>" value="" autocomplete="new-password" class="regular-text" placeholder="<?php echo get_option('solodiscos_'.$key)?'Guardado. Deja vacío para conservarlo.':'Introduce tu credencial'; ?>"></label><br><label><input type="checkbox" name="clear_<?php echo esc_attr($key); ?>" value="1"> Borrar credencial guardada</label></p>
<?php endforeach; ?>
<p>Las credenciales se guardan en WordPress y no se envían a SoloDiscos. Spotify requiere una aplicación propia y los permisos que habilite Spotify para esa aplicación.</p>
<button class="sd-primary" type="submit">Guardar Discogs y Spotify</button>
</form>
<?php if(get_option('solodiscos_discogs_enabled')): ?><p><a href="<?php echo esc_url(admin_url('admin.php?page=dwoosync')); ?>">Plantillas, categorías y opciones de importación →</a></p><?php endif; ?>
<p>SoloDiscos recibe cantidades diarias de peticiones a Discogs. Las respuestas de caché, Spotify y las importaciones no suman consultas. Si falta la conexión de SoloDiscos, el conteo queda pendiente en tu tienda.</p>
<?php global $wpdb; $today=(int)$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'sd_discogs_calls_'.gmdate('Y-m-d'))); ?>
<p><strong>Peticiones enviadas hoy (UTC): <?php echo esc_html(number_format_i18n($today)); ?></strong></p>
</section>
