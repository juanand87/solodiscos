<?php
defined('ABSPATH') || exit;

class SoloDiscos_Product_Spotify {
    const META = '_solodiscos_spotify';
    const NONCE = 'sd_product_spotify';
    const PATTERN = '/\[discogsync_spotify\b[^\]]*\]/i';

    public static function init() {
        add_action('add_meta_boxes_product', [__CLASS__, 'register']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('woocommerce_process_product_meta', [__CLASS__, 'save']);
        add_action('wp_ajax_sd_product_spotify', [__CLASS__, 'ajax']);
        add_filter('woocommerce_short_description', [__CLASS__, 'short_description'], 8);
        add_filter('the_content', [__CLASS__, 'long_description'], 8);
    }

    public static function settings($id) {
        $value = (array) get_post_meta($id, self::META, true);
        $mode = $value['mode'] ?? 'default';
        return [
            'mode' => in_array($mode, ['default', 'short', 'long', 'both', 'hidden'], true) ? $mode : 'default',
            'album_id' => self::album_id($value['album_id'] ?? ''),
        ];
    }

    public static function album_id($input) {
        if (!is_string($input)) { return ''; }
        $input = trim($input);
        if (preg_match('/^[a-zA-Z0-9]{22}$/D', $input)) { return $input; }
        if (preg_match('~^spotify:album:([a-zA-Z0-9]{22})$~D', $input, $m)) { return $m[1]; }
        if (preg_match('~^https://open\.spotify\.com/(?:intl-[a-zA-Z-]+/)?album/([a-zA-Z0-9]{22})(?:\?[^\s]*)?/?$~D', $input, $m)) { return $m[1]; }
        return '';
    }

    public static function register() {
        add_meta_box('sd-product-spotify', 'Spotify · SoloDiscos', [__CLASS__, 'box'], 'product', 'normal', 'default');
    }

    public static function box($post) {
        $settings = self::settings($post->ID);
        wp_nonce_field(self::NONCE, 'sd_spotify_nonce');
        echo '<div id="sd-spotify-product" data-product="'.absint($post->ID).'">';
        echo '<p><label for="sd-spotify-mode"><strong>Mostrar reproductor</strong></label> <select id="sd-spotify-mode" name="sd_spotify[mode]">';
        foreach (['default'=>'Según las plantillas generales', 'short'=>'En la descripción corta', 'long'=>'En la descripción larga', 'both'=>'En ambas descripciones', 'hidden'=>'Ocultar en este producto'] as $key=>$label) {
            echo '<option value="'.esc_attr($key).'" '.selected($settings['mode'], $key, false).'>'.esc_html($label).'</option>';
        }
        echo '</select></p><input type="hidden" id="sd-spotify-album" name="sd_spotify[album_id]" value="'.esc_attr($settings['album_id']).'">';
        echo '<p id="sd-spotify-selection"></p><div id="sd-spotify-preview"></div>';
        echo '<p><button type="button" class="button" id="sd-spotify-auto">Usar coincidencia automática</button></p>';
        echo '<hr><p><label for="sd-spotify-query"><strong>Buscar otro álbum</strong></label></p>';
        echo '<p class="sd-spotify-row"><input type="search" id="sd-spotify-query" placeholder="Artista y álbum" value="'.esc_attr($post->post_title).'"> <button type="button" class="button" id="sd-spotify-search">Buscar en Spotify</button></p>';
        echo '<div id="sd-spotify-results"></div><p><label for="sd-spotify-link"><strong>O pega el enlace del álbum</strong></label></p>';
        echo '<p class="sd-spotify-row"><input type="text" inputmode="url" id="sd-spotify-link" placeholder="https://open.spotify.com/album/…"> <button type="button" class="button" id="sd-spotify-use-link">Ver este álbum</button></p>';
        echo '<p id="sd-spotify-status" role="status" aria-live="polite"></p><p class="description">La vista previa permite revisar el álbum aunque esté oculto. Guarda o actualiza el producto para aplicar los cambios. La selección manual se conserva al importar de nuevo desde Discogs.</p></div>';
    }

    public static function assets($hook) {
        if (!in_array($hook, ['post.php', 'post-new.php'], true) || get_post_type() !== 'product') { return; }
        wp_enqueue_script('sd-product-spotify', plugin_dir_url(__FILE__).'admin/js/product-spotify.js', ['jquery'], SoloDiscos_WooCommerce::VERSION, true);
        wp_localize_script('sd-product-spotify', 'sdProductSpotify', ['url'=>admin_url('admin-ajax.php'), 'nonce'=>wp_create_nonce(self::NONCE)]);
        wp_enqueue_style('sd-product-spotify', plugin_dir_url(__FILE__).'admin/css/product-spotify.css', [], SoloDiscos_WooCommerce::VERSION);
    }

    public static function save($id) {
        if (!isset($_POST['sd_spotify_nonce'], $_POST['sd_spotify']) || !is_string($_POST['sd_spotify_nonce']) || !wp_verify_nonce($_POST['sd_spotify_nonce'], self::NONCE)
            || !current_user_can('edit_post', $id) || get_post_type($id) !== 'product' || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) { return; }
        $input = wp_unslash($_POST['sd_spotify']);
        if (!is_array($input) || !in_array($input['mode'] ?? '', ['default', 'short', 'long', 'both', 'hidden'], true)) { return; }
        $album = self::album_id($input['album_id'] ?? '');
        // Invalid submitted IDs must not erase a previously selected album.
        if (!empty($input['album_id']) && !$album) { return; }
        update_post_meta($id, self::META, ['mode'=>$input['mode'], 'album_id'=>$album]);
    }

    public static function query($title) {
        foreach (['/^(.+?)\s*[–—]\s*(.+)$/u', '/^(.+?)\s*-\s*(.+)$/', '/^(.+?)\s*:\s*(.+)$/', '/^(.+?)\s*\|\s*(.+)$/'] as $pattern) {
            if (preg_match($pattern, $title, $match)) { $title = trim($match[1]).' '.trim($match[2]); break; }
        }
        foreach (['Vinilo', 'Vinyl', 'CD', 'Cassette', 'Cassette Tape', 'LP', 'EP', 'Single', '7"', '12"', '10"', 'Album', 'Álbum', 'Record', 'Disco'] as $term) {
            $title = preg_replace('/\b'.preg_quote($term, '/').'\b/i', '', $title);
        }
        return trim(preg_replace('/\s+/', ' ', $title));
    }

    public static function ajax() {
        check_ajax_referer(self::NONCE, 'nonce');
        $id = absint($_POST['product_id'] ?? 0);
        if (!$id || get_post_type($id) !== 'product' || !current_user_can('edit_post', $id)) { wp_send_json_error(['message'=>'No puedes editar este producto.'], 403); }
        $input = $_POST['query'] ?? '';
        if (!is_string($input)) { wp_send_json_error(['message'=>'Escribe el artista y el álbum.'], 400); }
        $query = self::query(sanitize_text_field(wp_unslash($input)));
        if (!$query || strlen($query) > 250) { wp_send_json_error(['message'=>'Escribe una búsqueda de hasta 250 caracteres.'], 400); }
        $token = SoloDiscos_Spotify_API::token();
        if (!$token) { wp_send_json_error(['message'=>'Revisa Spotify Client ID y Client Secret en WooCommerce → SoloDiscos. También puedes pegar el enlace del álbum.'], 400); }
        $data = SoloDiscos_Spotify_API::get('/search', $token, ['q'=>$query, 'type'=>'album', 'market'=>'CL', 'limit'=>5]);
        if ($data === false) { wp_send_json_error(['message'=>'Spotify no respondió a la búsqueda. Inténtalo de nuevo o pega el enlace del álbum.'], 502); }
        $albums = [];
        foreach ($data['albums']['items'] ?? [] as $album) {
            $album_id = self::album_id($album['id'] ?? '');
            if (!$album_id) { continue; }
            $artists = array_map(function($artist) { return sanitize_text_field($artist['name'] ?? ''); }, $album['artists'] ?? []);
            $image = '';
            foreach ($album['images'] ?? [] as $cover) {
                $url = $cover['url'] ?? '';
                if (is_string($url) && wp_parse_url($url, PHP_URL_SCHEME) === 'https') {
                    $image = esc_url_raw($url);
                    // Spotify returns images from largest to smallest; use a thumbnail when available.
                    if ((int) ($cover['width'] ?? 0) <= 160 && (int) ($cover['width'] ?? 0) >= 64) { break; }
                }
            }
            $albums[] = ['id'=>$album_id, 'name'=>sanitize_text_field($album['name'] ?? ''), 'artists'=>implode(', ', $artists), 'date'=>sanitize_text_field($album['release_date'] ?? ''), 'image'=>$image];
        }
        wp_send_json_success(['albums'=>$albums]);
    }

    public static function embed($id) {
        $id = self::album_id($id);
        if (!$id) { return ''; }
        $options = (array) get_option('dwoosync_options', []);
        $compact = ($options['spotify_design'] ?? 'standard') === 'compact';
        return '<iframe title="Spotify" loading="lazy" src="https://open.spotify.com/embed/album/'.esc_attr($id).'" width="100%" height="'.($compact ? 173 : 352).'" frameborder="0" allow="encrypted-media; fullscreen; picture-in-picture" style="border-radius:12px;max-width:100%"></iframe>';
    }

    public static function short_description($content) { return self::description($content, 'short'); }
    public static function long_description($content) { return self::description($content, 'long'); }

    public static function description($content, $scope) {
        if (is_admin() || !is_product() || get_post_type(get_the_ID()) !== 'product') { return $content; }
        $settings = self::settings(get_the_ID());
        if ($settings['mode'] === 'default') { return $content; }
        $content = preg_replace(self::PATTERN, '', $content);
        if ($settings['mode'] === 'both' || $settings['mode'] === $scope) {
            $content .= "\n".($settings['album_id'] ? self::embed($settings['album_id']) : '[discogsync_spotify]');
        }
        return $content;
    }
}
