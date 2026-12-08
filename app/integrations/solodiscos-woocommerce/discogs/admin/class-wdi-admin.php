<?php
/**
 * La funcionalidad del plugin específica del área de administración.
 *
 * @since      1.0.0
 * @package    Discogs_Importer
 * @subpackage Discogs_Importer/admin
 * @author     Tu Nombre Aquí <email@example.com>
 */

// Cargar configuración de API

// Cargar clase de seguimiento de uso

class WDI_Admin {

    /**
     * El ID de este plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    El ID de este plugin.
     */
    private $plugin_name;

    /**
     * La versión de este plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    La versión actual de este plugin.
     */
    private $version;
    
    /**
     * Instancia del tracker de uso
     *
     * @since    1.0.0
     * @access   private
     * @var      WDI_Usage_Tracker    $usage_tracker    Tracker de uso de suscripciones.
     */
    private $usage_tracker;

    /**
     * Opciones anteriores para comparar cambios.
     *
     * @since    1.0.0
     * @access   protected
     * @var      array    $old_options    Las opciones anteriores.
     */
    protected $old_options;

    /**
     * Inicializa la clase y establece sus propiedades.
     *
     * @since    1.0.0
     * @param      string    $plugin_name       El nombre del plugin.
     * @param      string    $version    La versión del plugin.
     */
    public function __construct( $plugin_name, $version ) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
        
        // Inicializar idioma actual basado en opciones guardadas
        $this->init_current_language();
        
        // Registrar shortcode de Spotify
        add_shortcode( 'discogsync_spotify', array( $this, 'discogsync_spotify_shortcode' ) );
        
        // Hook para cambiar el nombre de la pestaña de descripción
        add_filter( 'woocommerce_product_tabs', array( $this, 'rename_description_tab' ) );
        
        // Hook para prueba de licencia
        
        // Hook para prueba de API de Discogs
        add_action( 'wp_ajax_test_discogs_api_connection', array( $this, 'test_discogs_api_connection_callback' ) );
        
        // Hook para prueba de conexión de la API
        
        // Hook para cambio de idioma
        add_action( 'wp_ajax_wdi_change_language', array( $this, 'ajax_save_language_change' ) );
        
        // Hook para agregar imágenes a la galería
        add_action( 'wp_ajax_wdi_add_images_to_gallery', array( $this, 'add_images_to_gallery_callback' ) );
        
        // Hook para obtener detalles de disco de Discogs
        add_action( 'wp_ajax_get_discogs_details', array( $this, 'get_discogs_details_callback' ) );
        
        // Hook para importar disco desde modal de detalle
        add_action( 'wp_ajax_import_discogs_release', array( $this, 'import_discogs_release_callback' ) );
        
        // Hook para inyectar créditos dinámicamente en usuarios free
    }
    
    /**
     * Helper para logs de debug que solo aparecen cuando WP_DEBUG está activo
     * Evita warnings de WordPress.org sobre código de desarrollo en producción
     * 
     * @since 1.0.0
     * @param string $message El mensaje de debug
     */
    private function debug_log($message) { /* Imported credentials and request data are never logged. */ }

    /**
     * Helper para formatear datos complejos para logs de debug
     * Usa wp_json_encode() en lugar de print_r() para evitar warnings de WordPress.org
     * 
     * @since 1.0.0
     * @param mixed $data Los datos a formatear
     * @return string Datos formateados como JSON
     */
    private function format_debug_data($data) {
        if (is_array($data) || is_object($data)) {
            return wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }
        return (string) $data;
    }
    
    /**
     * Inicializar idioma actual basado en opciones guardadas
     */
    private function init_current_language() {
        global $wdi_current_language;
        
        $options = get_option( $this->plugin_name . '_options' );
        $saved_language = isset( $options['plugin_language'] ) ? $options['plugin_language'] : 'es_ES';
        
        // Convertir formato WordPress a nuestro formato
        $wdi_current_language = ($saved_language === 'en_US') ? 'en' : 'es';
    }

    /**
     * Registra los menús para el área de administración.
     *
     * @since    1.0.0
     */
    public function add_admin_menu() {
        add_submenu_page(
            'woocommerce', // Slug del menú padre (WooCommerce)
            wdi_get_translation( 'SoloDiscos · Discogs' ), // Título de la página
            wdi_get_translation( 'SoloDiscos · Discogs' ), // Título del menú
            'manage_options', // Capacidad requerida
            $this->plugin_name, // Slug del menú
            array( $this, 'display_settings_page' ) // Función para mostrar el contenido
        );
    }

    /**
     * Muestra la página de ajustes del plugin.
     *
     * @since    1.0.0
     */
    public function display_settings_page() {
        if (!current_user_can('manage_options')) { return; }
        echo '<div class="wrap"><h1>SoloDiscos · Discogs y Spotify</h1><p>La conexión y las credenciales se configuran en WooCommerce → SoloDiscos. Conservamos tus plantillas y categorías anteriores.</p><form action="options.php" method="post">';
        settings_fields('dwoosync_options');
        $fields=[
            'render_short_desc_template_field'=>'Descripción corta','render_long_desc_template_field'=>'Descripción larga',
            'render_prepend_format_field'=>'Formato en el título','render_import_styles_as_tags_field'=>'Estilos como etiquetas',
            'render_image_import_mode_field'=>'Importación de imágenes','render_show_publish_button_field'=>'Botón publicar',
            'render_show_price_field'=>'Precio en el editor','render_rename_description_tab_field'=>'Nombre de la pestaña de descripción','render_vinyl_categories_field'=>'Categorías de vinilo',
            'render_cd_categories_field'=>'Categorías de CD','render_cassette_categories_field'=>'Categorías de cassette',
            'render_spotify_design_field'=>'Diseño de Spotify','render_spotify_width_field'=>'Ancho de Spotify',
            'render_spotify_height_field'=>'Alto de Spotify','render_plugin_language_field'=>'Idioma',
        ];
        echo '<table class="form-table">';foreach($fields as $method=>$label){echo '<tr><th>'.esc_html($label).'</th><td>';$this->$method();echo '</td></tr>';}
        echo '</table>';submit_button();echo '</form></div>';
    }

    /**
     * Registra las secciones y campos de ajustes.
     *
     * @since    1.0.0
     */
    public function register_settings() {
        register_setting('dwoosync_options','dwoosync_options',[$this,'sanitize_options']);
    }


    /**
     * Renderiza el campo para la API Key.
     */


    /**
     * Renderiza el campo para la API Secret.
     */


    /**
     * Renderiza el campo para la URL de la API.
     */


    /**
     * Renderiza el campo para la clave de licencia.
     */


    /**
     * Renderiza el campo para mostrar la fecha de renovación.
     */



    /**
     * Renderiza el campo para la plantilla de Descripción Corta.
     */
    public function render_short_desc_template_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $content = isset( $options['short_desc_template'] ) ? $options['short_desc_template'] : "Artist: [artist]\nTitle: [title]\nGenre: [genre]\nStyle: [style]\nFormat: [format] ([year])\nCountry: [country]\n\n[discogsync_spotify]";
        
        wp_editor( $content, 'wdi_short_desc_template', array(
            'textarea_name' => $this->plugin_name . '_options[short_desc_template]',
            'media_buttons' => false,
            'textarea_rows' => 5,
            'teeny'         => true,
            'quicktags'     => false
        ) );
    }

    /**
     * Renderiza el campo para la plantilla de Descripción Larga.
     */
    public function render_long_desc_template_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $content = isset( $options['long_desc_template'] ) ? $options['long_desc_template'] : "Songs\n\n[tracklist]";
        
        wp_editor( $content, 'wdi_long_desc_template', array(
            'textarea_name' => $this->plugin_name . '_options[long_desc_template]',
            'media_buttons' => true,
            'textarea_rows' => 10
        ) );
    }

    // --- INICIO: Función para renderizar el nuevo campo ---
    /**
     * Renderiza el campo para la opción de anteponer el formato.
     */
    public function render_prepend_format_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $checked = isset( $options['prepend_format_to_title'] ) && $options['prepend_format_to_title'] === '1';
        echo '<label><input type="checkbox" name="' . esc_attr($this->plugin_name) . '_options[prepend_format_to_title]" value="1"' . checked( $checked, true, false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Anteponer el formato (ej. "Vinilo") al título del producto al importar.' )) . '</label>';
    }
    // --- FIN: Función para renderizar el nuevo campo ---

    // --- INICIO: Función para renderizar el campo de estilos como etiquetas ---
    public function render_import_styles_as_tags_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $checked = isset( $options['import_styles_as_tags'] ) && $options['import_styles_as_tags'] === '1';
        echo '<label><input type="checkbox" name="' . esc_attr($this->plugin_name) . '_options[import_styles_as_tags]" value="1"' . checked( $checked, true, false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Importar los "Estilos" de Discogs como etiquetas de producto en WooCommerce.' )) . '</label>';
    }
    // --- FIN: Función para renderizar el campo de estilos como etiquetas ---

    public function render_show_publish_button_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $checked = isset( $options['show_publish_button'] ) && $options['show_publish_button'] === '1';
        echo '<label><input type="checkbox" name="' . esc_attr($this->plugin_name) . '_options[show_publish_button]" value="1"' . checked( $checked, true, false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Mostrar el botón "Publicar" junto al de "Buscar".' )) . '</label>';
    }
    public function render_show_price_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $checked = isset( $options['show_price_field'] ) && $options['show_price_field'] === '1';
        echo '<label><input type="checkbox" name="' . esc_attr($this->plugin_name) . '_options[show_price_field]" value="1"' . checked( $checked, true, false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Mostrar un campo para introducir el precio rápidamente.' )) . '</label>';
    }
    
    public function render_image_import_mode_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $current_mode = isset( $options['image_import_mode'] ) ? $options['image_import_mode'] : 'all';
        
        echo '<fieldset>';
        echo '<label style="display: block; margin-bottom: 10px;">';
        echo '<input type="radio" name="' . esc_attr($this->plugin_name) . '_options[image_import_mode]" value="all"' . checked( $current_mode, 'all', false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Cargar todas las imágenes (modo actual)' )) . '</label>';
        
        echo '<label style="display: block;">';
        echo '<input type="radio" name="' . esc_attr($this->plugin_name) . '_options[image_import_mode]" value="select"' . checked( $current_mode, 'select', false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Seleccionar imágenes al importar discos' )) . '</label>';
        echo '</fieldset>';
        
        echo '<p class="description" style="margin-top: 10px;">';
        echo esc_html(wdi_get_translation( 'En modo "Seleccionar", después de importar se abrirá una ventana para elegir qué imágenes agregar a la galería.' ));
        echo '</p>';
    }
    
    public function render_rename_description_tab_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $checked = isset( $options['rename_description_tab'] ) && $options['rename_description_tab'] === '1';
        echo '<label><input type="checkbox" name="' . esc_attr($this->plugin_name) . '_options[rename_description_tab]" value="1"' . checked( $checked, true, false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Cambiar el nombre de la pestaña "Descripción" por "Listado de Canciones" en las páginas de producto.' )) . '</label>';
    }
    // --- FIN: Funciones para renderizar la nueva sección ---

    // --- INICIO: Función para traducir formatos ---
    /**
     * Traduce los nombres de formatos de Discogs.
     * @param string $format El nombre del formato en inglés.
     * @return string El nombre del formato traducido.
     */
    private function translate_format_name($format) {
        $translations = array(
            'Vinyl'    => 'Vinilo',
            'CD'       => 'CD',
            'Cassette' => 'Cassette',
        );
        return isset($translations[$format]) ? $translations[$format] : ucfirst($format);
    }
    // --- FIN: Función para traducir formatos ---

    /**
     * Sanitiza los valores de las opciones antes de guardarlos.
     *
     * @param array $input Contiene los valores de las opciones a sanitizar.
     * @return array Array sanitizado.
     */
    public function sanitize_options( $input ) {
        $this->debug_log('[Discogs Options Debug] Input recibido: ' . $this->format_debug_data($input));
        
        // Guardar opciones anteriores para comparar
        $this->old_options = get_option($this->plugin_name . '_options', array());
        
        $sanitized_input = array();
        // Sanitizar los campos de plantilla permitiendo HTML
        if ( isset( $input['short_desc_template'] ) ) {
            $sanitized_input['short_desc_template'] = wp_kses_post( $input['short_desc_template'] );
            $this->debug_log('[Discogs Options Debug] Plantilla corta guardada: ' . $sanitized_input['short_desc_template']);
        }
        if ( isset( $input['long_desc_template'] ) ) {
            $sanitized_input['long_desc_template'] = wp_kses_post( $input['long_desc_template'] );
            $this->debug_log('[Discogs Options Debug] Plantilla larga guardada: ' . $sanitized_input['long_desc_template']);
        }
        
        // Sanitizar campos de la API (movidos de api_options)
        
        // --- INICIO: Sanitizar el nuevo campo ---
        $sanitized_input['prepend_format_to_title'] = ( isset( $input['prepend_format_to_title'] ) && '1' === $input['prepend_format_to_title'] ) ? '1' : '0';
        $sanitized_input['import_styles_as_tags'] = ( isset( $input['import_styles_as_tags'] ) && '1' === $input['import_styles_as_tags'] ) ? '1' : '0';
        // --- FIN: Sanitizar el nuevo campo ---
        
        // --- INICIO: Sanitizar campos de acciones rápidas ---
        $sanitized_input['show_publish_button'] = ( isset( $input['show_publish_button'] ) && '1' === $input['show_publish_button'] ) ? '1' : '0';
        $sanitized_input['show_price_field'] = ( isset( $input['show_price_field'] ) && '1' === $input['show_price_field'] ) ? '1' : '0';
        $sanitized_input['rename_description_tab'] = ( isset( $input['rename_description_tab'] ) && '1' === $input['rename_description_tab'] ) ? '1' : '0';
        // --- FIN: Sanitizar campos de acciones rápidas ---
        
        // --- INICIO: Sanitizar campos de Spotify ---
        if ( isset( $input['spotify_design'] ) ) {
            $sanitized_input['spotify_design'] = sanitize_text_field( $input['spotify_design'] );
            // Validar valores permitidos
            if ( !in_array( $sanitized_input['spotify_design'], array( 'standard', 'compact' ) ) ) {
                $sanitized_input['spotify_design'] = 'standard';
            }
        }
        if ( isset( $input['spotify_width'] ) ) {
            $sanitized_input['spotify_width'] = intval( $input['spotify_width'] );
            // Validar rango
            if ( $sanitized_input['spotify_width'] < 200 ) $sanitized_input['spotify_width'] = 200;
            if ( $sanitized_input['spotify_width'] > 800 ) $sanitized_input['spotify_width'] = 800;
        }
        if ( isset( $input['spotify_height'] ) ) {
            $sanitized_input['spotify_height'] = intval( $input['spotify_height'] );
            // Validar rango
            if ( $sanitized_input['spotify_height'] < 200 ) $sanitized_input['spotify_height'] = 200;
            if ( $sanitized_input['spotify_height'] > 600 ) $sanitized_input['spotify_height'] = 600;
        }
        // --- FIN: Sanitizar campos de Spotify ---
        
        // --- INICIO: Sanitizar campo de idioma ---
        if ( isset( $input['plugin_language'] ) ) {
            $allowed_languages = array('es_ES', 'en_US');
            $sanitized_input['plugin_language'] = in_array($input['plugin_language'], $allowed_languages) ? $input['plugin_language'] : 'es_ES';
        }
        // --- FIN: Sanitizar campo de idioma ---

        // --- INICIO: Sanitizar opciones de categorías automáticas ---
        if ( isset( $input['vinyl_categories'] ) && is_array( $input['vinyl_categories'] ) ) {
            $sanitized_input['vinyl_categories'] = array_map( 'intval', $input['vinyl_categories'] );
        }
        
        if ( isset( $input['cd_categories'] ) && is_array( $input['cd_categories'] ) ) {
            $sanitized_input['cd_categories'] = array_map( 'intval', $input['cd_categories'] );
        }
        
        if ( isset( $input['cassette_categories'] ) && is_array( $input['cassette_categories'] ) ) {
            $sanitized_input['cassette_categories'] = array_map( 'intval', $input['cassette_categories'] );
        }
        // --- FIN: Sanitizar opciones de categorías automáticas ---

        // --- INICIO: Sanitizar modo de importación de imágenes ---
        if ( isset( $input['image_import_mode'] ) ) {
            $allowed_modes = array('all', 'select');
            $sanitized_input['image_import_mode'] = in_array($input['image_import_mode'], $allowed_modes) ? $input['image_import_mode'] : 'all';
        }
        // --- FIN: Sanitizar modo de importación de imágenes ---

        if (defined('WP_DEBUG') && WP_DEBUG) {
            $this->debug_log('[Discogs Options Debug] Output sanitizado: ' . $this->format_debug_data($sanitized_input));
        }
        
        // --- INICIO: Recargar idioma si cambió ---
        if (isset($input['plugin_language']) && isset($sanitized_input['plugin_language'])) {
            $old_language = isset($this->old_options['plugin_language']) ? $this->old_options['plugin_language'] : 'es_ES';
            $new_language = $sanitized_input['plugin_language'];
            
            if ($old_language !== $new_language) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    $this->debug_log('[Discogs Language Debug] Idioma cambiado de ' . $old_language . ' a ' . $new_language);
                }
                
                // Recargar el idioma inmediatamente usando la función actualizada
                add_action('shutdown', function() use ($new_language) {
                    // Convertir formato WordPress a formato interno
                    $internal_language = ($new_language === 'en_US') ? 'en' : 'es';
                    
                    // Usar la nueva función de carga de textdomain
                    $loaded = wdi_load_textdomain($internal_language);
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        $this->debug_log('[Discogs Language Debug] Idioma recargado: ' . $new_language . ' - ' . ($loaded ? 'SÍ' : 'NO'));
                    }
                }, 1);
                
                // Forzar recarga de opciones desde la base de datos
                wp_cache_delete($this->plugin_name . '_options', 'options');
            }
        }
        // --- FIN: Recargar idioma si cambió ---
        
        return $sanitized_input;
    }

    /**
     * Sanitiza las opciones de la API.
     *
     * @since    1.0.0
     * @param    array    $input    Las opciones de entrada.
     * @return   array    Las opciones sanitizadas.
     */


    /**
     * Añade la meta box en la página de edición de productos de WooCommerce.
     *
     * @since    1.0.0
     */
    public function add_product_meta_box( $post_type ) {
        // Solo añadir la meta box para el tipo de post 'product'
        if ( 'product' === $post_type ) {
            add_meta_box(
                'wdi_discogs_importer_meta_box', // ID
                '<span style="display: flex; align-items: center; gap: 4px;"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" fill="#333" stroke="#333" stroke-width="1"/><circle cx="12" cy="12" r="3" fill="#fff"/><circle cx="12" cy="12" r="1" fill="#333"/></svg><span>' . wdi_get_translation( 'SoloDiscos · Discogs' ) . '</span></span>', // Título con icono de vinilo
                array( $this, 'render_product_meta_box' ), // Función que renderiza el contenido
                'product', // Pantalla donde se mostrará ('product' para WooCommerce)
                'side', // Contexto (side, normal, advanced)
                'high' // Prioridad (high, core, default, low)
            );
        }
    }

    /**
     * Renderiza el contenido de la meta box del producto.
     *
     * @since    1.0.0
     */
    public function render_product_meta_box() {
        // Usamos un nonce para seguridad
        wp_nonce_field( $this->plugin_name . '_meta_box_nonce', $this->plugin_name . '_nonce' );
        $options = get_option( $this->plugin_name . '_options' );
        ?>

        <div id="dwoosync-wrapper">
            <p>
                <label for="discogs_release_id"><?php echo esc_html(wdi_get_translation( 'ID de Lanzamiento, Catálogo o Matriz:' )); ?></label>
                <input type="text" id="discogs_release_id" name="discogs_release_id" class="widefat" placeholder="<?php echo esc_html(wdi_get_translation( 'Ej: R_157861' )); ?>" />
            </p>
            <div id="discogs-format-filter">
                <label><input type="radio" name="discogs_format" value="Vinyl" checked="checked"> <?php echo esc_html(wdi_get_translation( 'Vinilo' )); ?></label>
                <label style="margin-left: 10px;"><input type="radio" name="discogs_format" value="CD"> <?php echo esc_html(wdi_get_translation( 'CD' )); ?></label>
                <label style="margin-left: 10px;"><input type="radio" name="discogs_format" value="Cassette"> <?php echo esc_html(wdi_get_translation( 'Cassette' )); ?></label>
            </div>
            <div id="discogs-year-filter" style="margin-top: 10px;">
                <label for="discogs_year_range"><?php echo esc_html(wdi_get_translation( 'Filtrar por año (opcional):' )); ?></label>
                <select id="discogs_year_range" name="discogs_year_range" style="width: 100%; margin-top: 5px;">
                    <option value=""><?php echo esc_html(wdi_get_translation( 'Todos los años' )); ?></option>
                    <option value="2020-2024"><?php echo esc_html(wdi_get_translation( '2020-2024' )); ?></option>
                    <option value="2010-2019"><?php echo esc_html(wdi_get_translation( '2010-2019' )); ?></option>
                    <option value="2000-2009"><?php echo esc_html(wdi_get_translation( '2000-2009' )); ?></option>
                    <option value="1990-1999"><?php echo esc_html(wdi_get_translation( '1990-1999' )); ?></option>
                    <option value="1980-1989"><?php echo esc_html(wdi_get_translation( '1980-1989' )); ?></option>
                    <option value="1970-1979"><?php echo esc_html(wdi_get_translation( '1970-1979' )); ?></option>
                    <option value="1960-1969"><?php echo esc_html(wdi_get_translation( '1960-1969' )); ?></option>
                    <option value="1950-1959"><?php echo esc_html(wdi_get_translation( '1950-1959' )); ?></option>
                    <option value="-1949"><?php echo esc_html(wdi_get_translation( 'Antes de 1950' )); ?></option>
                </select>
            </div>
            
            <!-- INICIO: Campo de precio movido aquí -->
            <?php if ( isset( $options['show_price_field'] ) && $options['show_price_field'] === '1' ) : ?>
            <div style="margin-top: 15px;">
                <label for="wdi-quick-price" style="font-weight: bold;"><?php echo esc_html(wdi_get_translation( 'Precio:' )); ?></label>
                <?php 
                // Obtener precio actual del producto si existe
                global $post;
                $current_price = '';
                if ($post && $post->ID && $post->post_status !== 'auto-draft') {
                    $product = wc_get_product($post->ID);
                    if ($product) {
                        $current_price = $product->get_regular_price();
                    }
                }
                ?>
                <input type="text" id="wdi-quick-price" class="widefat" placeholder="<?php echo esc_html(wdi_get_translation( 'Ej: 19.99' )); ?>" value="<?php echo esc_attr($current_price); ?>" style="margin-top: 5px;" />
                <?php if (!empty($current_price)) : ?>
                <p style="font-size: 12px; color: #666; margin-top: 5px; margin-bottom: 0;">
                    <?php echo esc_html(wdi_get_translation( 'Precio actual del producto' )); ?>
                </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <!-- FIN: Campo de precio movido -->
            
            <p style="margin-top: 15px;">
                <button type="button" id="fetch-discogs-data" class="button button-primary"><?php echo esc_html(wdi_get_translation( 'Buscar' )); ?></button>
                <?php if ( isset( $options['show_publish_button'] ) && $options['show_publish_button'] === '1' ) : ?>
                    <?php 
                    // Función mejorada para detectar si es un producto nuevo o existente
                    $is_new_product = $this->detect_product_state();
                    $button_text = $is_new_product ? wdi_get_translation( 'Publicar' ) : wdi_get_translation( 'Actualizar' );
                    ?>
                    <button type="button" id="publish-from-importer" class="button button-primary" style="margin-left: 10px;" data-is-new="<?php echo esc_attr($is_new_product ? 'true' : 'false'); ?>"><?php echo esc_html($button_text); ?></button>
                <?php endif; ?>
                <span class="spinner"></span>
            </p>

            <!-- INICIO: Contenedores para campos rápidos (ahora vacío, pero mantenido para compatibilidad) -->
            <div id="wdi-quick-fields-wrapper" style="display: none; margin-top: 15px; border-top: 1px solid #ddd; padding-top: 15px;">
                <!-- Campo de precio movido arriba -->
            </div>
            <!-- FIN: Contenedores para campos rápidos -->
            
            <!-- INICIO: Contenedor para la previsualización de la imagen -->
            <div id="discogs-preview-wrapper" style="display: none; margin-top: 15px; text-align: center; border-top: 1px solid #ddd; padding-top: 15px;">
                <img id="discogs-preview-image" src="" alt="<?php echo esc_html(wdi_get_translation( 'Previsualización de la portada' )); ?>" style="max-width: 100%; height: auto; border: 1px solid #ddd;" />
                <p id="discogs-preview-text" style="font-size: 12px; color: #666; margin-top: 5px;"></p>
            </div>
            <!-- FIN: Contenedor para la previsualización de la imagen -->

            <!-- Estructura de la ventana modal -->
            <div id="wdi-modal-overlay" style="display: none;">
                <div id="wdi-modal-content">
                    <div id="wdi-modal-header">
                        <h2 style="display: flex; align-items: center; gap: 10px;">
                            <div style="width: 32px; height: 32px; border-radius: 50%; background: linear-gradient(45deg, #333 0%, #666 50%, #333 100%); position: relative; animation: vinyl-spin 3s linear infinite;">
                                <div style="position: absolute; top: 50%; left: 50%; width: 8px; height: 8px; background: #fff; border-radius: 50%; transform: translate(-50%, -50%);"></div>
                            </div>
                            <?php echo esc_html(wdi_get_translation( 'Resultados de Búsqueda de Discogs' )); ?>
                        </h2>
                        <button type="button" id="wdi-modal-close" class="button-link"><span class="dashicons dashicons-no-alt"></span></button>
                    </div>
                    <style>
                        @keyframes vinyl-spin { 
                            0% { transform: rotate(0deg); } 
                            100% { transform: rotate(360deg); } 
                        }
                    </style>
                    <div id="wdi-modal-body">
                        <!-- Filtro de país que se llenará dinámicamente -->
                        <div id="discogs-country-filter-wrapper" style="margin-bottom: 20px; padding: 15px; background: #f9f9f9; border-radius: 4px; border: 1px solid #ddd; display: none;">
                            <label for="discogs_country_filter" style="font-weight: bold; display: block; margin-bottom: 8px;"><?php echo esc_html(wdi_get_translation( 'Filtrar por país:' )); ?></label>
                            <select id="discogs_country_filter" name="discogs_country_filter" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 3px;" disabled>
                                <option value=""><?php echo esc_html(wdi_get_translation( 'Primero busca por ID' )); ?></option>
                            </select>
                        </div>
                        <div id="dwoosync-results"></div>
                    </div>
                </div>
            </div>

            <input type="hidden" id="discogs_gallery_to_import" name="_discogs_gallery_to_import" value="" />
            
            <!-- Créditos de Discogs en el cuadro de búsqueda -->
            <div style="text-align: center; margin-top: 15px; padding: 10px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
                <p style="margin: 0; color: #666; font-size: 12px;">
                    Data provided by <a href="https://discogs.com" target="_blank" style="color: #0073aa; text-decoration: none; font-weight: bold;">Discogs.com</a>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Carga los scripts y estilos para el área de administración.
     *
     * @since    1.0.0
     */
    public function enqueue_admin_assets($hook) {
        if (!is_admin()) { return; }
        $product=in_array($hook,['post.php','post-new.php'],true) && get_post_type()==='product';
        if (!$product && $hook!=='woocommerce_page_dwoosync') { return; }
        wp_enqueue_style('dwoosync',plugin_dir_url(__FILE__).'css/wdi-admin.css',[],SoloDiscos_WooCommerce::VERSION);
        if (!$product) { return; }
        $script_handle='wdi_admin_script';
        wp_enqueue_script($script_handle,plugin_dir_url(__FILE__).'js/wdi-admin.js',['jquery','wc-enhanced-select','suggest'],SoloDiscos_WooCommerce::VERSION,true);
        $options=get_option('dwoosync_options',[]);$plugin_language=$options['plugin_language']??'es_ES';
        wp_localize_script( $script_handle, 'wdi_admin_ajax', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'wdi_seguridad_total' ),
            'country_label' => wdi_get_translation( 'País:', 'dwoosync' ),
            'year_label' => wdi_get_translation( 'Año:', 'dwoosync' ),
            'warning_label' => wdi_get_translation( 'Advertencia:', 'dwoosync' ),
            'import_success_label' => wdi_get_translation( '¡Importación Exitosa!', 'dwoosync' ),
            'product_imported_message' => wdi_get_translation( 'El producto ha sido importado. Ahora puedes seleccionar las imágenes que deseas agregar a la galería.', 'dwoosync' ),
            'data_filled_success_label' => wdi_get_translation( '¡Datos rellenados con éxito!', 'dwoosync' ),
            'select_images_for_gallery_label' => wdi_get_translation( 'Seleccionar imágenes para la galería', 'dwoosync' ),
            'close_window_label' => wdi_get_translation( 'Cerrar ventana', 'dwoosync' ),
            'import_label' => wdi_get_translation( 'Importar', 'dwoosync' ),
            'searching_discogs_label' => wdi_get_translation( 'Buscando en Discogs...', 'dwoosync' ),
            'include_label' => wdi_get_translation( 'Incluir', 'dwoosync' ),
            'add_label' => wdi_get_translation( 'Agregar', 'dwoosync' ),
            'select_all_label' => wdi_get_translation( 'Seleccionar todas', 'dwoosync' ),
            'deselect_all_label' => wdi_get_translation( 'Deseleccionar todas', 'dwoosync' ),
            'categories_marked_automatically_label' => wdi_get_translation( 'Categorías marcadas automáticamente para', 'dwoosync' ),
            'importing_data_label' => wdi_get_translation( 'Importando datos...' ),
            'categories_marked_product_tab_label' => wdi_get_translation( 'categoría(s) marcada(s) automáticamente en la pestaña "Producto"', 'dwoosync' ),
            'results_label' => wdi_get_translation( 'Resultados', 'dwoosync' ),
            'no_results_found_label' => wdi_get_translation( 'No se encontraron resultados para este filtro.', 'dwoosync' ),
            'publish_label' => wdi_get_translation( 'Publicar', 'dwoosync' ),
            'update_label' => wdi_get_translation( 'Actualizar', 'dwoosync' ),
            'current_price_label' => wdi_get_translation( 'Precio actual del producto', 'dwoosync' ),
            'check_product_tab_label' => wdi_get_translation( 'Revisa la pestaña "Producto" para ver las categorías marcadas.', 'dwoosync' ),
            'publishing_label' => wdi_get_translation( 'Publicando...', 'dwoosync' ),
            'publish_button_not_found_label' => wdi_get_translation( 'No se pudo encontrar el botón de publicación principal.', 'dwoosync' ),
            'adding_images_to_gallery_label' => wdi_get_translation( 'Agregando imágenes a la galería...', 'dwoosync' ),
            'loading_disc_info_label' => wdi_get_translation( 'Cargando información del disco...', 'dwoosync' ),
            'plugin_language' => $plugin_language === 'en_US' ? 'en' : 'es',
            'nonce' => wp_create_nonce( 'wdi_seguridad_total' )
        ) );
        wp_localize_script($script_handle,'wdi_secure_ajax',['ajax_url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('wdi_seguridad_total'),'search_categories_nonce'=>wp_create_nonce('wdi_search_cats_nonce')]);
    }

    /**
     * El callback para nuestra petición AJAX.
     * Busca los datos en Discogs.
     *
     * @since    1.0.0
     */
    public function search_discogs_data_callback() {
        check_ajax_referer('wdi_seguridad_total','nonce');
        if (!current_user_can('edit_products')) { wp_send_json_error(['message'=>'Sin permisos.'],403); }
        $term=sanitize_text_field(wp_unslash($_POST['release_id']??''));
        $format=sanitize_text_field(wp_unslash($_POST['format']??'Vinyl'));
        $country=sanitize_text_field(wp_unslash($_POST['country']??''));
        if (!$term || strlen($term)>200) { wp_send_json_error(['message'=>'Introduce un artista, álbum o ID de Discogs.'],400); }
        if (ctype_digit($term)) {
            $release=SoloDiscos_Discogs_API::release($term);
            $data=isset($release['error'])?$release:['results'=>[['id'=>$release['id'],'title'=>($release['artists'][0]['name']??'').' - '.($release['title']??''),'thumb'=>$release['images'][0]['uri150']??'','country'=>$release['country']??'','year'=>$release['year']??'','format'=>array_column($release['formats']??[],'name'),'label'=>array_column($release['labels']??[],'name'),'catno'=>$release['labels'][0]['catno']??'']]];
        } else {
            $data=SoloDiscos_Discogs_API::search($term,['format'=>$format,'country'=>$country]);
        }
        if (isset($data['error'])) { wp_send_json_error(['message'=>$data['error']],502); }
        $results=[];$stats=[];
        foreach ($data['results']??[] as $row) {
            $results[]=['id'=>$row['id'],'title'=>$row['title']??'','thumb'=>$row['thumb']??'','catno'=>$row['catno']??'','country'=>$row['country']??'','year'=>$row['year']??'','format'=>$row['format']??[],'label'=>$row['label']??[]];
            if (!empty($row['country'])) { $stats[$row['country']]=($stats[$row['country']]??0)+1; }
        }
        $countries=[];foreach($stats as $code=>$count){$countries[]=['code'=>$code,'name'=>$this->get_country_name($code),'count'=>$count];}
        wp_send_json_success(['results'=>$results,'country_stats'=>$countries,'suggested_categories'=>$this->get_suggested_categories_for_format($format),'selected_format'=>$format]);
    }

    /**
     * El callback para la importación de un lanzamiento específico.
     *
     * @since    1.0.0
     */
    public function import_discogs_release_callback() {
        check_ajax_referer('wdi_seguridad_total','nonce');
        $post_id=absint($_POST['post_id']??0);$release_id=absint($_POST['release_id']??0);
        if (!$post_id || get_post_type($post_id)!=='product' || !current_user_can('edit_post',$post_id) || !current_user_can('upload_files')) { wp_send_json_error(['message'=>'Sin permiso para editar este producto e importar imágenes.'],403); }
        if (!$release_id) { wp_send_json_error(['message'=>'ID de Discogs inválido.'],400); }
        try {
        $release_data=SoloDiscos_Discogs_API::release($release_id);
        if (isset($release_data['error'])) { wp_send_json_error(['message'=>$release_data['error']],502); }
        $data = $release_data;

        $this->debug_log('[Discogs Import Debug] Datos recibidos de la API: ' . $this->format_debug_data($data));
        $this->debug_log('[Discogs Import Debug] Verificando imágenes en data...');
        if (isset($data['images'])) {
            $this->debug_log('[Discogs Import Debug] Imágenes encontradas: ' . count($data['images']));
            $this->debug_log('[Discogs Import Debug] Primera imagen: ' . $this->format_debug_data($data['images'][0] ?? 'ninguna'));
        } else {
            $this->debug_log('[Discogs Import Debug] NO se encontraron imágenes en data');
        }

        // --- Procesar Plantillas ---
        $options_templates = get_option( $this->plugin_name . '_options' ); // Recargar opciones por si acaso
        $short_desc_template = isset( $options_templates['short_desc_template'] ) ? $options_templates['short_desc_template'] : "<strong>Artista:</strong> [artist]\n<strong>Formato:</strong> [format] ([year])";
        $long_desc_template = isset( $options_templates['long_desc_template'] ) ? $options_templates['long_desc_template'] : "<h3>Lista de Canciones</h3>\n[tracklist]\n<hr>\n<strong>Sello:</strong> [label]\n<strong>País:</strong> [country]";

        $processed_short_desc = $this->process_description_template( $short_desc_template, $data );
        $processed_long_desc = $this->process_description_template( $long_desc_template, $data );

        $this->debug_log('[Discogs Import Debug] Descripción corta procesada: ' . $processed_short_desc);
        $this->debug_log('[Discogs Import Debug] Descripción larga procesada: ' . $processed_long_desc);

        // --- Guardar Título y Descripciones ---
        $product_title = (isset($data['artists'][0]['name']) ? $data['artists'][0]['name'] : '') . ' - ' . (isset($data['title']) ? $data['title'] : '');
        
        // --- INICIO: Lógica para anteponer el formato ---
        if ( isset( $options_templates['prepend_format_to_title'] ) && $options_templates['prepend_format_to_title'] === '1' ) {
            $format_from_api = isset($data['formats'][0]['name']) ? $data['formats'][0]['name'] : '';
            if ( ! empty( $format_from_api ) ) {
                $translated_format = $this->translate_format_name($format_from_api);
                $product_title = $translated_format . ' ' . $product_title;
            }
        }
        // --- FIN: Lógica para anteponer el formato ---

        $product_data_to_update = array(
            'ID'           => $post_id,
            'post_title'   => $product_title,
            'post_content' => $processed_long_desc, // Sin crédito aquí, se maneja en JS
            'post_excerpt' => $processed_short_desc,
        );
        
        $updated = wp_update_post( $product_data_to_update, true );
        if (is_wp_error($updated)) { wp_send_json_error(['message'=>'No se pudo guardar el producto.'],500); }

        update_post_meta($post_id,'_solodiscos_discogs_release_id',$release_id);
        // Agregar metadato con créditos de DWooSync y Discogs
        update_post_meta( $post_id, '_dwoosync_data_source', 'DWooSync - Data provided by Discogs.com' );

        // --- INICIO: Lógica para importar estilos como etiquetas ---
        $import_tags_option = isset( $options_templates['import_styles_as_tags'] ) ? $options_templates['import_styles_as_tags'] : '0';
        $this->debug_log('[Discogs Tags Debug] La opción de importar etiquetas está en: ' . $import_tags_option);

        if ( $import_tags_option === '1' ) {
            $this->debug_log('[Discogs Tags Debug] Entrando al bloque para importar etiquetas.');
            if ( ! empty( $data['styles'] ) && is_array( $data['styles'] ) ) {
                $styles_to_import = $data['styles'];
                $this->debug_log('[Discogs Tags Debug] Estilos para importar: ' . $this->format_debug_data($styles_to_import));
                
                $result = wp_set_post_terms( $post_id, $styles_to_import, 'product_tag', false ); // Cambiado a 'false' para reemplazar
                
                if ( is_wp_error( $result ) ) {
                    $this->debug_log('[Discogs Tags Debug] ERROR al guardar las etiquetas: ' . $result->get_error_message());
                } else {
                    $this->debug_log('[Discogs Tags Debug] Etiquetas guardadas con éxito. Resultado: ' . $this->format_debug_data($result));
                }
            } else {
                $this->debug_log('[Discogs Tags Debug] No se encontraron estilos en los datos de la API para este lanzamiento.');
            }
        }
        // --- FIN: Lógica para importar estilos como etiquetas ---

        // --- INICIO: Lógica para asignar categorías automáticas por formato ---
        // Verificar si el usuario seleccionó categorías específicas
        if ( isset( $_POST['selected_categories'] ) && ! empty( $_POST['selected_categories'] ) ) {
            $selected_categories = array_map( 'intval', $_POST['selected_categories'] );
            $this->debug_log('[Discogs Categories Debug] Usando categorías seleccionadas por el usuario: ' . $this->format_debug_data($selected_categories));
            $this->assign_user_selected_categories( $post_id, $selected_categories );
        } else {
            // Fallback: usar detección automática basada en formato
            $this->debug_log('[Discogs Categories Debug] No hay categorías seleccionadas, usando detección automática');
            $this->assign_automatic_categories( $post_id, $data );
        }
        // --- FIN: Lógica para asignar categorías automáticas por formato ---

        // Verificar modo de importación de imágenes
        $options_templates = get_option( $this->plugin_name . '_options' );
        $image_import_mode = isset( $options_templates['image_import_mode'] ) ? $options_templates['image_import_mode'] : 'all';

        $this->debug_log("[Discogs Import Debug] Modo de importación: $image_import_mode");
        $this->debug_log("[Discogs Import Debug] Imágenes en data: " . (isset($data['images']) ? count($data['images']) : 'no hay'));

        // --- INICIO: Lógica para importar imágenes ---
        if ( $image_import_mode === 'all' && ! empty( $data['images'] ) && is_array( $data['images'] ) ) {
            $this->debug_log("[Discogs Import Debug] Iniciando importación automática de imágenes (modo ALL)");
            
            require_once( ABSPATH . 'wp-admin/includes/media.php' );
            require_once( ABSPATH . 'wp-admin/includes/file.php' );
            require_once( ABSPATH . 'wp-admin/includes/image.php' );

            $image_urls = array_column( $data['images'], 'uri' );
            $gallery_ids = array();
            $featured_image_id = null;

            $this->debug_log("[Discogs Import Debug] URLs de imágenes extraídas: " . count($image_urls));

            foreach ( $image_urls as $index => $image_url ) {
                $this->debug_log("[Discogs Import Debug] Procesando imagen $index: $image_url");
                
                $existing=SoloDiscos_Discogs_Media::existing($post_id,$image_url);
                $tmp = $existing ? null : SoloDiscos_Discogs_Media::download($image_url);
                if ( ! is_wp_error( $tmp ) ) {
                    $file_array = array(
                        'name'     => 'discogs-image-' . $post_id . '-' . time() . '-' . $index . '.jpg',
                        'tmp_name' => $tmp
                    );
                    
                    $attachment_id = $existing ?: media_handle_sideload( $file_array, $post_id );
                if (!is_wp_error($attachment_id)) { update_post_meta($attachment_id,'_solodiscos_source_url',$image_url); }

                    if ( ! is_wp_error( $attachment_id ) ) {
                        $this->debug_log("[Discogs Import Debug] Imagen $index procesada exitosamente. ID: $attachment_id");
                        if ( $index === 0 ) { // La primera imagen es la destacada
                            set_post_thumbnail( $post_id, $attachment_id );
                            $featured_image_id = $attachment_id; // Guardar el ID
                            $this->debug_log("[Discogs Import Debug] Imagen destacada establecida: $attachment_id");
                        } else {
                            $gallery_ids[] = $attachment_id;
                            $this->debug_log("[Discogs Import Debug] Imagen agregada a galería: $attachment_id");
                        }
                    } else {
                        $this->debug_log("[Discogs Import Debug] Error procesando imagen $index: " . $attachment_id->get_error_message());
                    }
                    if ($tmp) { wp_delete_file($tmp); }
                } else {
                    $this->debug_log("[Discogs Import Debug] Error descargando imagen $index: " . $tmp->get_error_message());
                }
            }

            if ( ! empty( $gallery_ids ) ) {
                $gallery_string = implode( ',', $gallery_ids );
                update_post_meta( $post_id, '_product_image_gallery', $gallery_string );
                $this->debug_log("[Discogs Import Debug] Galería actualizada con IDs: $gallery_string");
                
                // También intentar con WooCommerce API
                if ( function_exists( 'wc_get_product' ) ) {
                    try {
                        $product = wc_get_product( $post_id );
                        if ( $product ) {
                            $product->set_gallery_image_ids( $gallery_ids );
                            $product->save();
                            $this->debug_log("[Discogs Import Debug] Galería actualizada vía WooCommerce API");
                        }
                    } catch ( Exception $e ) {
                        $this->debug_log("[Discogs Import Debug] Error actualizando con WooCommerce API: " . $e->getMessage());
                    }
                }
            } else {
                $this->debug_log("[Discogs Import Debug] No hay imágenes para la galería (solo imagen destacada)");
            }
        } else {
            $this->debug_log("[Discogs Import Debug] No se importan imágenes automáticamente - Modo: $image_import_mode, Hay imágenes: " . (!empty($data['images']) ? 'sí' : 'no'));
        }
        // --- FIN: Lógica para importar imágenes ---

        $featured_image_url = isset($featured_image_id) ? wp_get_attachment_thumb_url($featured_image_id) : '';
        
        // Obtener plan type para JavaScript
        $plan_type = 'enterprise'; // Legacy editor compatibility; all features are available.

        $formatted_data = array(
            'title'             => $product_title,
            'artist'            => isset($data['artists'][0]['name']) ? $data['artists'][0]['name'] : '',
            'images'            => isset($data['images']) ? array_column($data['images'], 'uri') : array(),
            'short_description' => $processed_short_desc,
            'long_description'  => $processed_long_desc, // Sin crédito, se maneja en JS
            'featured_image_id' => isset($featured_image_id) ? $featured_image_id : null,
            'featured_image_url'=> $featured_image_url,
            'tags'              => isset($styles_to_import) ? $styles_to_import : array(),
            'plan_type'         => $plan_type, // Agregar plan type para JavaScript
            'image_import_mode' => $image_import_mode, // Modo de importación de imágenes
            'all_images'        => isset($data['images']) ? $data['images'] : array(), // Todas las imágenes con detalles
            'gallery_ids'       => isset($gallery_ids) ? $gallery_ids : array(), // IDs de la galería procesada
            'gallery_images_data' => isset($gallery_ids) ? $this->get_gallery_images_data($gallery_ids, $featured_image_id) : array() // Datos completos para mostrar inmediatamente
        );

        wp_send_json_success( $formatted_data );
        
        } catch (Exception $e) {
            $this->debug_log('[Discogs Import Debug] Error fatal en importación: ' . $e->getMessage());
            $this->debug_log('[Discogs Import Debug] Stack trace: ' . $e->getTraceAsString());
            wp_send_json_error( array( 'message' => 'Error interno del servidor: ' . $e->getMessage() ), 500 );
        }
    }

    // --- INICIO: Nuevo callback para buscar categorías ---
    /**
     * El callback para la búsqueda de categorías de producto.
     *
     * @since    2.0.0
     */
    public function search_product_categories_callback() {
        check_ajax_referer( 'wdi_search_cats_nonce', 'nonce' ); // <-- Cambiado a 'nonce'

        if ( ! current_user_can( 'edit_products' ) ) {
            wp_send_json_error( array( 'message' => 'No tienes permisos.' ), 403 );
            return;
        }

        $search_term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
        $this->debug_log('[Discogs Category Debug] Término de búsqueda: ' . $search_term);
        $results = array();

        $args = array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'number'     => 20,
        );

        if ( ! empty( $search_term ) ) {
            $args['name__like'] = $search_term;
        }

        $terms = get_terms($args);
        $this->debug_log('[Discogs Category Debug] Argumentos para get_terms: ' . $this->format_debug_data($args));

        if ( is_wp_error( $terms ) ) {
            $this->debug_log('[Discogs Category Debug] WP_Error al obtener términos: ' . $terms->get_error_message());
        } elseif ( empty( $terms ) ) {
            $this->debug_log('[Discogs Category Debug] get_terms() no devolvió ningún resultado.');
        } else {
            $this->debug_log('[Discogs Category Debug] Términos encontrados: ' . count($terms));
            foreach ( $terms as $term ) {
                $results[] = array(
                    'id'   => $term->term_id,
                    'text' => $term->name,
                );
            }
        }

        wp_send_json( array( 'results' => $results ) );
    }
    // --- FIN: Nuevo callback para buscar categorías ---

    /**
     * Procesa una plantilla de descripción reemplazando los shortcodes con datos de Discogs.
     *
     * @param string $template La plantilla con shortcodes.
     * @param array $data Los datos de la API de Discogs para un lanzamiento.
     * @return string La plantilla procesada con los datos reales.
     */
    private function process_description_template( $template, $data ) {
        // Helper para convertir arrays a strings
        $array_to_string = function($arr, $key) {
            if (!empty($arr) && is_array($arr)) {
                return implode(', ', array_column($arr, $key));
            }
            return '';
        };

        // Reemplazos de shortcodes simples
        $replacements = array(
            '[title]'    => isset($data['title']) ? $data['title'] : '',
            '[artist]'   => isset($data['artists'][0]['name']) ? $data['artists'][0]['name'] : '',
            '[year]'     => isset($data['year']) ? $data['year'] : '',
            '[label]'    => $array_to_string(isset($data['labels']) ? $data['labels'] : [], 'name'),
            '[format]'   => $array_to_string(isset($data['formats']) ? $data['formats'] : [], 'name'),
            '[country]'  => isset($data['country']) ? $data['country'] : '',
            '[released]' => isset($data['released_formatted']) ? $data['released_formatted'] : '',
            '[genre]'    => isset($data['genres']) ? implode(', ', $data['genres']) : '',
            '[style]'    => isset($data['styles']) ? implode(', ', $data['styles']) : '',
            '[notes]'    => isset($data['notes']) ? nl2br($data['notes']) : '',
        );

        $processed_template = str_replace(array_keys($replacements), array_values($replacements), $template);

        // Reemplazo especial para el tracklist
        if (strpos($processed_template, '[tracklist]') !== false) {
            $tracklist_html = '';
            if (!empty($data['tracklist']) && is_array($data['tracklist'])) {
                $tracklist_html .= '<ol>';
                foreach ($data['tracklist'] as $track) {
                    $duration = !empty($track['duration']) ? ' (' . $track['duration'] . ')' : '';
                    $tracklist_html .= '<li>' . esc_html($track['title']) . $duration . '</li>';
                }
                $tracklist_html .= '</ol>';
            }
            $processed_template = str_replace('[tracklist]', $tracklist_html, $processed_template);
        }

        // Convertir saltos de línea a HTML para respetar el formato
        $processed_template = nl2br($processed_template);

        return $processed_template;
    }

    /**
     * Shortcode para mostrar widget de Spotify automáticamente
     * Uso: [discogsync_spotify]
     */
    public function discogsync_spotify_shortcode($atts) {
        // Tamaño estándar: 500px de ancho, alto automático
        $atts = shortcode_atts(array(
            'width' => '500'
        ), $atts);
        
        // Detectar contexto actual y extraer información del disco
        $disc_info = $this->detect_disc_info();
        
        if (!$disc_info) {
            return '<div class="discogsync-spotify-widget" style="padding: 20px; text-align: center; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
                        <p>No se pudo detectar información del disco para mostrar en Spotify.</p>
                    </div>';
        }
        
        // Buscar en Spotify
        $spotify_data = $this->search_spotify($disc_info);
        
        if (!$spotify_data) {
            return '<div class="discogsync-spotify-widget" style="padding: 20px; text-align: center; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
                        <p>Disco no encontrado en Spotify: <strong>' . esc_html($disc_info['title']) . '</strong></p>
                    </div>';
        }
        
        // Generar widget de Spotify
        return $this->generate_spotify_widget($spotify_data, $atts);
    }
    
    /**
     * Detecta información del disco basada en el contexto actual
     */
    private function detect_disc_info() {
        global $product;
        if ($product && is_a($product,'WC_Product')) { return ['title'=>$product->get_name(),'context'=>'product']; }
        $id=get_the_ID();
        if ($id && get_post_type($id)==='product') { return ['title'=>get_the_title($id),'context'=>'product']; }
        return false;
    }
    
    /**
     * Obtiene un token de acceso de Spotify
     */
    private function get_spotify_token() { return SoloDiscos_Spotify_API::token(); }
    
    /**
     * Busca álbumes en Spotify usando su API
     */
    private function search_spotify_albums($query,$token) { return SoloDiscos_Spotify_API::get('/search',$token,['q'=>$query,'type'=>'album','limit'=>5]); }
    
    /**
     * Obtiene las canciones de un álbum de Spotify
     */
    private function get_spotify_album_tracks($album_id,$token) { return SoloDiscos_Spotify_API::get('/albums/'.$album_id.'/tracks',$token,['market'=>'CL']); }

    /**
     * Busca el disco en Spotify usando su API
     */
    private function search_spotify($disc_info) {
        $title = $disc_info['title'];
        $artist = $disc_info['artist'] ?? '';
        
        // Si no tenemos artista separado, intentar extraerlo del título
        if (empty($artist)) {
            // Buscar patrones comunes de separación: "Artista – Título", "Artista - Título", "Artista: Título"
            // Usar múltiples patrones para diferentes tipos de separadores
            $patterns = array(
                '/^(.+?)\s*[–—]\s*(.+)$/u',  // Guión largo y em dash
                '/^(.+?)\s*-\s*(.+)$/',      // Guión normal
                '/^(.+?)\s*:\s*(.+)$/',      // Dos puntos
                '/^(.+?)\s*\|\s*(.+)$/'      // Barra vertical
            );
            
            $found = false;
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $title, $matches)) {
                    $artist = trim($matches[1]);
                    $title = trim($matches[2]);
                    $found = true;
                    break;
                }
            }
            
            // Si no hay separador, usar el título completo como búsqueda
            if (!$found) {
                $search_query = $title;
            }
        }
        
        // Si tenemos artista y título separados, optimizar la búsqueda
        if (!empty($artist) && !empty($title)) {
            $search_query = $artist . ' ' . $title;
        } elseif (!empty($artist)) {
            $search_query = $artist;
        } elseif (!empty($title)) {
            $search_query = $title;
        } else {
            return false;
        }
        
        // Limpiar la consulta de búsqueda
        $search_query = trim($search_query);
        
        // Remover términos de formato que no son útiles para la búsqueda en Spotify
        $format_terms = array(
            'Vinilo', 'Vinyl', 'CD', 'Cassette', 'Cassette Tape',
            'LP', 'EP', 'Single', '7"', '12"', '10"',
            'Album', 'Álbum', 'Record', 'Disco'
        );
        
        foreach ($format_terms as $term) {
            $search_query = preg_replace('/\b' . preg_quote($term, '/') . '\b/i', '', $search_query);
        }
        
        // Limpiar espacios múltiples y espacios al inicio/final
        $search_query = preg_replace('/\s+/', ' ', trim($search_query));
        
        // Si no hay consulta, retornar false
        if (empty($search_query)) {
            return false;
        }
        
        // Intentar buscar en Spotify usando la API real
        $token = $this->get_spotify_token();
        if ($token) {
            $search_results = $this->search_spotify_albums($search_query, $token);
            if ($search_results && isset($search_results['albums']['items'][0])) {
                $album = $search_results['albums']['items'][0];
                $tracks = $this->get_spotify_album_tracks($album['id'], $token);
                
                return array(
                    'title' => $title,
                    'artist' => $artist ?: 'Unknown Artist',
                    'search_query' => $search_query,
                    'spotify_album' => $album,
                    'spotify_tracks' => $tracks ? $tracks['items'] : array(),
                    'has_spotify_data' => true
                );
            }
        }
        
        // Fallback: retornar datos básicos si no se puede conectar a Spotify
        return array(
            'title' => $title,
            'artist' => $artist ?: 'Unknown Artist',
            'search_query' => $search_query,
            'has_spotify_data' => false
        );
    }
    
    /**
     * Genera el widget HTML de Spotify
     */
    public function generate_spotify_widget($spotify_data,$atts) {
        $options=get_option('dwoosync_options',[]);
        if (!empty($spotify_data['has_spotify_data']) && !empty($spotify_data['spotify_album']['id'])) {
            $id=$spotify_data['spotify_album']['id'];
            if (!preg_match('/^[a-zA-Z0-9]+$/D',$id)) { return ''; }
            $compact=($options['spotify_design']??'standard')==='compact';
            $width=$compact?max(200,min(800,(int)($options['spotify_width']??400))):'100%';
            return '<iframe title="Spotify" loading="lazy" src="https://open.spotify.com/embed/album/'.esc_attr($id).'" width="'.esc_attr($width).'" height="'.($compact?173:352).'" frameborder="0" allow="encrypted-media; fullscreen; picture-in-picture" style="border-radius:12px;max-width:100%"></iframe>';
        }
        return '<p><a href="https://open.spotify.com/search/'.rawurlencode($spotify_data['search_query']).'" target="_blank" rel="noopener noreferrer">Buscar este disco en Spotify</a></p>';
    }

    /**
     * Convierte código de país a nombre legible.
     */
    private function get_country_name( $country_code ) {
        $countries = array(
            'US' => 'Estados Unidos',
            'UK' => 'Reino Unido', 
            'DE' => 'Alemania',
            'FR' => 'Francia',
            'IT' => 'Italia',
            'ES' => 'España',
            'CA' => 'Canadá',
            'AU' => 'Australia',
            'JP' => 'Japón',
            'NL' => 'Países Bajos',
            'BE' => 'Bélgica',
            'SE' => 'Suecia',
            'NO' => 'Noruega',
            'DK' => 'Dinamarca',
            'FI' => 'Finlandia',
            'CH' => 'Suiza',
            'AT' => 'Austria',
            'PT' => 'Portugal',
            'BR' => 'Brasil',
            'MX' => 'México',
            'AR' => 'Argentina',
            'Europe' => 'Europe',
            'Germany' => 'Alemania',
            'France' => 'Francia',
            'Italy' => 'Italia',
            'Canada' => 'Canadá'
        );
        
        return isset( $countries[$country_code] ) ? $countries[$country_code] : $country_code;
    }

    /**
     * Guarda los metadatos personalizados cuando se guarda un producto.
     * Específicamente, gestiona la importación de la imagen de Discogs.
     *
     * @since    1.0.0
     * @param int $post_id El ID del post que se está guardando.
     */
    public function save_product_meta_data( $post_id ) {
        // 0. Verificar que es un producto
        if ( get_post_type( $post_id ) !== 'product' ) {
            return;
        }
        
        // 1. Verificación de seguridad (Nonce)
        if ( ! isset( $_POST[ $this->plugin_name . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $this->plugin_name . '_nonce' ] ) ), $this->plugin_name . '_meta_box_nonce' ) ) {
            return;
        }

        // 2. Comprobar si es un autoguardado
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        // 3. Comprobar permisos de usuario
        if ( ! current_user_can( 'edit_product', $post_id ) ) {
            return;
        }
        
        // 4. Comprobar si tenemos una URL de imagen para importar
        if ( isset( $_POST['_discogs_gallery_to_import'] ) && ! empty( $_POST['_discogs_gallery_to_import'] ) ) {
            
            $image_urls_str = sanitize_text_field( wp_unslash( $_POST['_discogs_gallery_to_import'] ) );
            $image_urls = array_map('esc_url_raw', explode(',', $image_urls_str));
            
            // Cargar los archivos necesarios de WordPress
            require_once( ABSPATH . 'wp-admin/includes/media.php' );
            require_once( ABSPATH . 'wp-admin/includes/file.php' );
            require_once( ABSPATH . 'wp-admin/includes/image.php' );
            
            $gallery_ids = array();
            $featured_image_id = null;
            
            foreach ( $image_urls as $index => $image_url ) {
                // Usar media_handle_sideload de forma más simple
                $existing=SoloDiscos_Discogs_Media::existing($post_id,$image_url);
                $tmp = $existing ? null : SoloDiscos_Discogs_Media::download($image_url);
                if ( is_wp_error( $tmp ) ) {
                    continue;
                }

                $file_array = array(
                    'name' => 'discogs-image-' . $index . '.jpg',
                    'tmp_name' => $tmp
                );

                $attachment_id = $existing ?: media_handle_sideload( $file_array, $post_id );
                if (!is_wp_error($attachment_id)) { update_post_meta($attachment_id,'_solodiscos_source_url',$image_url); }
                if ($tmp) { wp_delete_file($tmp); }
                
                if ( ! is_wp_error( $attachment_id ) ) {
                    if ( $index === 0 ) {
                        // Primera imagen como destacada
                        $featured_image_id = $attachment_id;
                        set_post_thumbnail( $post_id, $attachment_id );
                    } else {
                        // El resto a la galería
                        $gallery_ids[] = $attachment_id;
                    }
                }
            }

            // Usar el método directo de WooCommerce para la galería
            if ( ! empty( $gallery_ids ) && function_exists( 'wc_get_product' ) ) {
                try {
                    $product = wc_get_product( $post_id );
                    if ( $product ) {
                        // Limpiar galería existente y establecer nueva
                        $product->set_gallery_image_ids( $gallery_ids );
                        $product->save();
                    }
                } catch ( Exception $e ) {
                    // Fallback manual si WooCommerce API falla
                    update_post_meta( $post_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
                }
            }
        }
    }
    
    /**
     * Renderiza el campo para el diseño del reproductor de Spotify
     */
    public function render_spotify_design_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $design = isset( $options['spotify_design'] ) ? esc_attr( $options['spotify_design'] ) : 'standard';
        
        echo '<fieldset>';
        echo '<label><input type="radio" name="' . esc_attr($this->plugin_name) . '_options[spotify_design]" value="standard" ' . checked( $design, 'standard', false ) . '> ' . esc_html(wdi_get_translation( 'Diseño Estándar', 'dwoosync' )) . '</label><br>';
        echo '<label><input type="radio" name="' . esc_attr($this->plugin_name) . '_options[spotify_design]" value="compact" ' . checked( $design, 'compact', false ) . '> ' . esc_html(wdi_get_translation( 'Diseño Compacto', 'dwoosync' )) . '</label>';
        echo '</fieldset>';
        
        echo '<p class="description">';
        echo '<strong>' . esc_html(wdi_get_translation( 'Diseño Estándar:', 'dwoosync' )) . '</strong> ' . esc_html(wdi_get_translation( 'Bordes redondeados grandes (12px) y sombra pronunciada. Usa ancho del shortcode y alto fijo (380px).', 'dwoosync' )) . '<br>';
        echo '<strong>' . esc_html(wdi_get_translation( 'Diseño Compacto:', 'dwoosync' )) . '</strong> ' . esc_html(wdi_get_translation( 'Estilo por defecto de Spotify. Permite configurar ancho personalizado, alto fijo compacto (173px).', 'dwoosync' ));
        echo '</p>';
    }
    
    /**
     * Renderiza el campo para el ancho del reproductor de Spotify
     */
    public function render_spotify_width_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $width = isset( $options['spotify_width'] ) ? esc_attr( $options['spotify_width'] ) : '400';
        echo "<input type='number' name='" . esc_attr($this->plugin_name) . "_options[spotify_width]' value='" . esc_attr($width) . "' class='small-text' min='200' max='800'>";
        echo '<p class="description">' . esc_html(wdi_get_translation( 'Ancho del reproductor en píxeles (200-800px).', 'dwoosync' )) . '</p>';
    }
    
    /**
     * Renderiza el campo para el alto del reproductor de Spotify
     */
    public function render_spotify_height_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $height = isset( $options['spotify_height'] ) ? esc_attr( $options['spotify_height'] ) : '380';
        echo "<input type='number' name='" . esc_attr($this->plugin_name) . "_options[spotify_height]' value='" . esc_attr($height) . "' class='small-text' min='200' max='600'>";
        echo '<p class="description">' . esc_html(wdi_get_translation( 'Alto del reproductor en píxeles (200-600px).', 'dwoosync' )) . '</p>';
    }
    
    /**
     * Renderiza el campo para el tema del reproductor de Spotify
     */
    public function render_spotify_theme_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $theme = isset( $options['spotify_theme'] ) ? esc_attr( $options['spotify_theme'] ) : 'light';
        echo "<select name='" . esc_attr($this->plugin_name) . "_options[spotify_theme]'>";
        echo "<option value='light'" . selected( $theme, 'light', false ) . ">" . esc_html(wdi_get_translation( 'Claro', 'dwoosync' )) . "</option>";
        echo "<option value='dark'" . selected( $theme, 'dark', false ) . ">" . esc_html(wdi_get_translation( 'Oscuro', 'dwoosync' )) . "</option>";
        echo "</select>";
        echo '<p class="description">' . esc_html(wdi_get_translation( 'Tema visual del reproductor.', 'dwoosync' )) . '</p>';
    }
    
    /**
     * Renderiza el campo para la reproducción automática
     */
    public function render_spotify_autoplay_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $checked = isset( $options['spotify_autoplay'] ) && $options['spotify_autoplay'] === '1';
        echo '<label><input type="checkbox" name="' . esc_attr($this->plugin_name) . '_options[spotify_autoplay]" value="1"' . checked( $checked, true, false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Iniciar reproducción automáticamente al cargar el reproductor.', 'dwoosync' )) . '</label>';
    }
    
    /**
     * Renderiza el campo para el diseño compacto
     */
    public function render_spotify_compact_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $checked = isset( $options['spotify_compact'] ) && $options['spotify_compact'] === '1';
        echo '<label><input type="checkbox" name="' . esc_attr($this->plugin_name) . '_options[spotify_compact]" value="1"' . checked( $checked, true, false ) . '>';
        echo ' ' . esc_html(wdi_get_translation( 'Usar diseño compacto del reproductor (estilos optimizados).', 'dwoosync' )) . '</label>';
        echo '<p class="description">' . esc_html(wdi_get_translation( 'El diseño compacto usa los mismos campos de ancho y alto pero con estilos más eficientes (bordes más pequeños, sombra reducida). Al activar esta opción, se habilitará el campo de alto del reproductor.', 'dwoosync' )) . '</p>';
    }
    
    /**
     * Cambia el nombre de la pestaña "Descripción" por "Listado de Canciones" si está activo
     */
    public function rename_description_tab( $tabs ) {
        $options = get_option( $this->plugin_name . '_options' );
        
        if ( isset( $options['rename_description_tab'] ) && $options['rename_description_tab'] === '1' ) {
            if ( isset( $tabs['description'] ) ) {
                $tabs['description']['title'] = wdi_get_translation( 'Listado de Canciones', 'dwoosync' );
            }
        }
        
        return $tabs;
    }
    
    /**
     * Inicializar el tracking de uso para un producto
     */

    
    /**
     * Obtener subscriber_id directamente desde la base de datos (sin validar licencia)
     */

    
    /**
     * Obtener subscriber_id desde la licencia
     */

    
    /**
     * Contabilizar sincronización
     */

    
    /**
     * Obtener tipo de plan del suscriptor
     */
    private function get_subscriber_plan_type() { return 'enterprise'; /* Legacy UI compatibility, no plans or limits. */ }
    
    /**
     * Obtener límite de sincronizaciones para el plan
     */

    
    /**
     * Obtener license key de las opciones
     */

    
    /**
     * Callback para prueba de conexión de licencia
     */

    
    /**
     * Callback para prueba de conexión de API de Discogs
     */
    public function test_discogs_api_connection_callback() {
        check_ajax_referer('test_discogs_api_nonce','nonce');
        if (!current_user_can('manage_options')) { wp_send_json_error('Sin permisos.',403); }
        $result=SoloDiscos_Discogs_API::release(1);
        if(isset($result['error'])){wp_send_json_error($result['error']);}
        wp_send_json_success(['message'=>'Conexión directa con Discogs correcta.']);
    }
    
    /**
     * Callback para prueba de conexión de la API
     */

    
    /**
     * Validar licencia con dominio usando la API intermediaria
     */

    
    /**
     * Realizar búsqueda a través de nuestra API intermediaria
     */

    
    /**
     * Obtener detalles de release a través de nuestra API intermediaria
     */

    
    /**
     * Renderiza el campo para el idioma del plugin
     */
    public function render_plugin_language_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $language = isset( $options['plugin_language'] ) ? esc_attr( $options['plugin_language'] ) : 'es_ES';
        
        // Radio buttons para selección de idioma
        echo '<div style="margin-bottom: 15px;">';
        echo '<label style="margin-right: 25px; display: inline-block; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; background: #f9f9f9; cursor: pointer;" for="plugin_language_es">';
        echo '<input type="radio" name="' . esc_attr($this->plugin_name) . '_options[plugin_language]" value="es_ES" id="plugin_language_es"' . checked( $language, 'es_ES', false ) . ' style="margin-right: 8px;">';
        echo '🇪🇸 ' . esc_html(wdi_get_translation( 'Español' ));
        echo '</label>';
        echo '<label style="display: inline-block; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; background: #f9f9f9; cursor: pointer;" for="plugin_language_en">';
        echo '<input type="radio" name="' . esc_attr($this->plugin_name) . '_options[plugin_language]" value="en_US" id="plugin_language_en"' . checked( $language, 'en_US', false ) . ' style="margin-right: 8px;">';
        echo '🇺🇸 ' . esc_html(wdi_get_translation( 'English' ));
        echo '</label>';
        echo '</div>';
        
        echo '<p class="description">' . esc_html(wdi_get_translation( 'Selecciona el idioma para la interfaz del plugin.' )) . '</p>';
        
        // JavaScript para manejar el cambio de idioma con radio buttons
        echo '<style>
        .language-radio-label {
            transition: all 0.2s ease;
        }
        .language-radio-label:hover {
            background: #e8f4f8 !important;
            border-color: #0073aa !important;
        }
        .language-radio-label input[type="radio"]:checked + span {
            font-weight: bold;
        }
        </style>';
        
        echo '<script>
        jQuery(document).ready(function($) {
            // Agregar clase a los labels
            $("label[for=\'plugin_language_es\'], label[for=\'plugin_language_en\']").addClass("language-radio-label");
            
            // Manejar cambio de idioma inmediato via AJAX
            $("input[name=\'' . esc_js($this->plugin_name) . '_options[plugin_language]\']").on("change", function() {
                var selectedLanguage = $(this).val();
                var languageCode = selectedLanguage === "es_ES" ? "es" : "en";
                
                // Llamada AJAX para cambiar idioma inmediatamente
                $.post(ajaxurl, {
                    action: "wdi_change_language",
                    language: languageCode,
                    nonce: "' . esc_attr(wp_create_nonce('wdi_language_nonce')) . '"
                }, function(response) {
                    if (response.success) {
                        // El idioma se cambió exitosamente
                        console.log("Idioma cambiado a: " + languageCode);
                    }
                });
            });
        });
        </script>';
    }
    
    /**
     * Renderiza el campo para categorías de vinilo
     */
    public function render_vinyl_categories_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $vinyl_categories = isset( $options['vinyl_categories'] ) ? $options['vinyl_categories'] : array();
        
        // Obtener todas las categorías de WooCommerce
        $categories = get_terms( array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
        ) );
        
        echo '<div style="display: flex; gap: 10px; flex-wrap: wrap;">';
        
        // Primer dropdown
        echo '<select name="' . esc_attr($this->plugin_name) . '_options[vinyl_categories][0]" style="min-width: 200px;">';
        echo '<option value="">' . esc_html(wdi_get_translation( 'Seleccionar categoría 1', 'dwoosync' )) . '</option>';
        foreach ( $categories as $category ) {
            $selected = ( isset( $vinyl_categories[0] ) && $vinyl_categories[0] == $category->term_id ) ? 'selected' : '';
            echo '<option value="' . esc_attr($category->term_id) . '" ' . esc_attr($selected) . '>' . esc_html( $category->name ) . '</option>';
        }
        echo '</select>';
        
        // Segundo dropdown
        echo '<select name="' . esc_attr($this->plugin_name) . '_options[vinyl_categories][1]" style="min-width: 200px;">';
        echo '<option value="">' . esc_html(wdi_get_translation( 'Seleccionar categoría 2', 'dwoosync' )) . '</option>';
        foreach ( $categories as $category ) {
            $selected = ( isset( $vinyl_categories[1] ) && $vinyl_categories[1] == $category->term_id ) ? 'selected' : '';
            echo '<option value="' . esc_attr($category->term_id) . '" ' . esc_attr($selected) . '>' . esc_html( $category->name ) . '</option>';
        }
        echo '</select>';
        
        echo '</div>';
    }
    
    /**
     * Renderiza el campo para categorías de CD
     */
    public function render_cd_categories_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $cd_categories = isset( $options['cd_categories'] ) ? $options['cd_categories'] : array();
        
        // Obtener todas las categorías de WooCommerce
        $categories = get_terms( array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
        ) );
        
        echo '<div style="display: flex; gap: 10px; flex-wrap: wrap;">';
        
        // Primer dropdown
        echo '<select name="' . esc_attr($this->plugin_name) . '_options[cd_categories][0]" style="min-width: 200px;">';
        echo '<option value="">' . esc_html(wdi_get_translation( 'Seleccionar categoría 1', 'dwoosync' )) . '</option>';
        foreach ( $categories as $category ) {
            $selected = ( isset( $cd_categories[0] ) && $cd_categories[0] == $category->term_id ) ? 'selected' : '';
            echo '<option value="' . esc_attr($category->term_id) . '" ' . esc_attr($selected) . '>' . esc_html( $category->name ) . '</option>';
        }
        echo '</select>';
        
        // Segundo dropdown
        echo '<select name="' . esc_attr($this->plugin_name) . '_options[cd_categories][1]" style="min-width: 200px;">';
        echo '<option value="">' . esc_html(wdi_get_translation( 'Seleccionar categoría 2', 'dwoosync' )) . '</option>';
        foreach ( $categories as $category ) {
            $selected = ( isset( $cd_categories[1] ) && $cd_categories[1] == $category->term_id ) ? 'selected' : '';
            echo '<option value="' . esc_attr($category->term_id) . '" ' . esc_attr($selected) . '>' . esc_html( $category->name ) . '</option>';
        }
        echo '</select>';
        
        echo '</div>';
    }
    
    /**
     * Renderiza el campo para categorías de cassette
     */
    public function render_cassette_categories_field() {
        $options = get_option( $this->plugin_name . '_options' );
        $cassette_categories = isset( $options['cassette_categories'] ) ? $options['cassette_categories'] : array();
        
        // Obtener todas las categorías de WooCommerce
        $categories = get_terms( array(
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
        ) );
        
        echo '<div style="display: flex; gap: 10px; flex-wrap: wrap;">';
        
        // Primer dropdown
        echo '<select name="' . esc_attr($this->plugin_name) . '_options[cassette_categories][0]" style="min-width: 200px;">';
        echo '<option value="">' . esc_html(wdi_get_translation( 'Seleccionar categoría 1', 'dwoosync' )) . '</option>';
        foreach ( $categories as $category ) {
            $selected = ( isset( $cassette_categories[0] ) && $cassette_categories[0] == $category->term_id ) ? 'selected' : '';
            echo '<option value="' . esc_attr($category->term_id) . '" ' . esc_attr($selected) . '>' . esc_html( $category->name ) . '</option>';
        }
        echo '</select>';
        
        // Segundo dropdown
        echo '<select name="' . esc_attr($this->plugin_name) . '_options[cassette_categories][1]" style="min-width: 200px;">';
        echo '<option value="">' . esc_html(wdi_get_translation( 'Seleccionar categoría 2', 'dwoosync' )) . '</option>';
        foreach ( $categories as $category ) {
            $selected = ( isset( $cassette_categories[1] ) && $cassette_categories[1] == $category->term_id ) ? 'selected' : '';
            echo '<option value="' . esc_attr($category->term_id) . '" ' . esc_attr($selected) . '>' . esc_html( $category->name ) . '</option>';
        }
        echo '</select>';
        
        echo '</div>';
    }
    
    /**
     * Asigna categorías automáticamente según el formato del producto
     */
    private function assign_automatic_categories( $post_id, $discogs_data ) {
        $this->debug_log('[Discogs Categories Debug] ===== INICIO assign_automatic_categories =====');
        $this->debug_log('[Discogs Categories Debug] post_id: ' . $post_id);
        $this->debug_log('[Discogs Categories Debug] discogs_data: ' . $this->format_debug_data($discogs_data));
        
        // Obtener configuración de categorías
        $options = get_option( $this->plugin_name . '_options' );
        $this->debug_log('[Discogs Categories Debug] Opciones del plugin: ' . $this->format_debug_data($options));
        
        // Determinar el formato del producto
        $format = $this->detect_product_format( $discogs_data );
        
        if ( empty( $format ) ) {
            $this->debug_log('[Discogs Categories Debug] No se pudo detectar el formato del producto');
            return;
        }
        
        $this->debug_log('[Discogs Categories Debug] Formato detectado: ' . $format);
        
        // Obtener las categorías configuradas para este formato
        $categories_to_assign = array();
        
        switch ( strtolower( $format ) ) {
            case 'vinyl':
                $this->debug_log('[Discogs Categories Debug] Procesando formato VINYL');
                if ( isset( $options['vinyl_categories'] ) && is_array( $options['vinyl_categories'] ) ) {
                    $categories_to_assign = array_filter( $options['vinyl_categories'] );
                    $this->debug_log('[Discogs Categories Debug] Categorías de vinilo encontradas: ' . $this->format_debug_data($categories_to_assign));
                } else {
                    $this->debug_log('[Discogs Categories Debug] No se encontraron categorías de vinilo en las opciones');
                }
                break;
            case 'cd':
                $this->debug_log('[Discogs Categories Debug] Procesando formato CD');
                if ( isset( $options['cd_categories'] ) && is_array( $options['cd_categories'] ) ) {
                    $categories_to_assign = array_filter( $options['cd_categories'] );
                    $this->debug_log('[Discogs Categories Debug] Categorías de CD encontradas: ' . $this->format_debug_data($categories_to_assign));
                } else {
                    $this->debug_log('[Discogs Categories Debug] No se encontraron categorías de CD en las opciones');
                }
                break;
            case 'cassette':
                $this->debug_log('[Discogs Categories Debug] Procesando formato CASSETTE');
                if ( isset( $options['cassette_categories'] ) && is_array( $options['cassette_categories'] ) ) {
                    $categories_to_assign = array_filter( $options['cassette_categories'] );
                    $this->debug_log('[Discogs Categories Debug] Categorías de cassette encontradas: ' . $this->format_debug_data($categories_to_assign));
                } else {
                    $this->debug_log('[Discogs Categories Debug] No se encontraron categorías de cassette en las opciones');
                }
                break;
            default:
                $this->debug_log('[Discogs Categories Debug] Formato no reconocido: ' . $format);
                break;
        }
        
        if ( empty( $categories_to_assign ) ) {
            $this->debug_log('[Discogs Categories Debug] No hay categorías configuradas para el formato: ' . $format);
            return;
        }
        
        $this->debug_log('[Discogs Categories Debug] Categorías a asignar: ' . $this->format_debug_data($categories_to_assign));
        
        // Asignar las categorías al producto
        $result = wp_set_post_terms( $post_id, $categories_to_assign, 'product_cat', false );
        
        if ( is_wp_error( $result ) ) {
            $this->debug_log('[Discogs Categories Debug] ERROR al asignar categorías: ' . $result->get_error_message());
        } else {
            $this->debug_log('[Discogs Categories Debug] Categorías asignadas exitosamente: ' . $this->format_debug_data($result));
        }
        
        $this->debug_log('[Discogs Categories Debug] ===== FIN assign_automatic_categories =====');
    }
    
    /**
     * Detecta el formato del producto desde los datos de Discogs
     */
    private function detect_product_format( $discogs_data ) {
        $this->debug_log('[Discogs Format Debug] ===== INICIO detect_product_format =====');
        $this->debug_log('[Discogs Format Debug] discogs_data: ' . $this->format_debug_data($discogs_data));
        
        if ( ! isset( $discogs_data['formats'] ) || ! is_array( $discogs_data['formats'] ) ) {
            $this->debug_log('[Discogs Format Debug] No se encontraron formatos en los datos de Discogs');
            return null;
        }
        
        $this->debug_log('[Discogs Format Debug] Formatos encontrados: ' . $this->format_debug_data($discogs_data['formats']));
        
        // Tomar el primer formato disponible
        $format_data = $discogs_data['formats'][0] ?? null;
        
        if ( ! $format_data || ! isset( $format_data['name'] ) ) {
            $this->debug_log('[Discogs Format Debug] No se pudo obtener el nombre del formato');
            return null;
        }
        
        $format_name = strtolower( $format_data['name'] );
        $this->debug_log('[Discogs Format Debug] Nombre del formato (lowercase): ' . $format_name);
        
        // Mapear nombres de formatos de Discogs a nuestros formatos
        if ( strpos( $format_name, 'vinyl' ) !== false || strpos( $format_name, 'lp' ) !== false ) {
            $this->debug_log('[Discogs Format Debug] Formato detectado como VINYL');
            return 'vinyl';
        } elseif ( strpos( $format_name, 'cd' ) !== false ) {
            $this->debug_log('[Discogs Format Debug] Formato detectado como CD');
            return 'cd';
        } elseif ( strpos( $format_name, 'cassette' ) !== false || strpos( $format_name, 'tape' ) !== false ) {
            $this->debug_log('[Discogs Format Debug] Formato detectado como CASSETTE');
            return 'cassette';
        }
        
        // Fallback: devolver el formato original si no coincide con nuestros tipos
        $this->debug_log('[Discogs Format Debug] Formato no reconocido, devolviendo: ' . $format_name);
        return $format_name;
    }
    
    /**
     * Obtiene las categorías sugeridas basadas en el formato seleccionado
     */
    private function get_suggested_categories_for_format($format) {
        $this->debug_log('[Discogs Categories Debug] ===== INICIO get_suggested_categories_for_format =====');
        $this->debug_log('[Discogs Categories Debug] Formato recibido: ' . $format);
        
        // Obtener configuración de categorías
        $options = get_option($this->plugin_name . '_options');
        $this->debug_log('[Discogs Categories Debug] Opciones del plugin: ' . $this->format_debug_data($options));
        
        $suggested_categories = array();
        
        // Mapear el formato seleccionado a nuestras categorías configuradas
        switch (strtolower($format)) {
            case 'vinyl':
                if (isset($options['vinyl_categories']) && is_array($options['vinyl_categories'])) {
                    $category_ids = array_filter($options['vinyl_categories']);
                    $this->debug_log('[Discogs Categories Debug] IDs de categorías de vinilo: ' . $this->format_debug_data($category_ids));
                    
                    foreach ($category_ids as $cat_id) {
                        if (!empty($cat_id)) {
                            $term = get_term($cat_id, 'product_cat');
                            if ($term && !is_wp_error($term)) {
                                $suggested_categories[] = array(
                                    'id' => $term->term_id,
                                    'name' => $term->name,
                                    'slug' => $term->slug
                                );
                                $this->debug_log('[Discogs Categories Debug] Categoría de vinilo encontrada: ' . $term->name . ' (ID: ' . $term->term_id . ')');
                            }
                        }
                    }
                }
                break;
                
            case 'cd':
                if (isset($options['cd_categories']) && is_array($options['cd_categories'])) {
                    $category_ids = array_filter($options['cd_categories']);
                    $this->debug_log('[Discogs Categories Debug] IDs de categorías de CD: ' . $this->format_debug_data($category_ids));
                    
                    foreach ($category_ids as $cat_id) {
                        if (!empty($cat_id)) {
                            $term = get_term($cat_id, 'product_cat');
                            if ($term && !is_wp_error($term)) {
                                $suggested_categories[] = array(
                                    'id' => $term->term_id,
                                    'name' => $term->name,
                                    'slug' => $term->slug
                                );
                                $this->debug_log('[Discogs Categories Debug] Categoría de CD encontrada: ' . $term->name . ' (ID: ' . $term->term_id . ')');
                            }
                        }
                    }
                }
                break;
                
            case 'cassette':
                if (isset($options['cassette_categories']) && is_array($options['cassette_categories'])) {
                    $category_ids = array_filter($options['cassette_categories']);
                    $this->debug_log('[Discogs Categories Debug] IDs de categorías de cassette: ' . $this->format_debug_data($category_ids));
                    
                    foreach ($category_ids as $cat_id) {
                        if (!empty($cat_id)) {
                            $term = get_term($cat_id, 'product_cat');
                            if ($term && !is_wp_error($term)) {
                                $suggested_categories[] = array(
                                    'id' => $term->term_id,
                                    'name' => $term->name,
                                    'slug' => $term->slug
                                );
                                $this->debug_log('[Discogs Categories Debug] Categoría de cassette encontrada: ' . $term->name . ' (ID: ' . $term->term_id . ')');
                            }
                        }
                    }
                }
                break;
        }
        
        $this->debug_log('[Discogs Categories Debug] Categorías sugeridas finales: ' . $this->format_debug_data($suggested_categories));
        $this->debug_log('[Discogs Categories Debug] ===== FIN get_suggested_categories_for_format =====');
        
        return $suggested_categories;
    }
    
    /**
     * Asigna las categorías seleccionadas por el usuario
     */
    private function assign_user_selected_categories( $post_id, $selected_categories ) {
        $this->debug_log('[Discogs Categories Debug] ===== INICIO assign_user_selected_categories =====');
        $this->debug_log('[Discogs Categories Debug] post_id: ' . $post_id);
        $this->debug_log('[Discogs Categories Debug] selected_categories: ' . $this->format_debug_data($selected_categories));
        
        if ( empty( $selected_categories ) ) {
            $this->debug_log('[Discogs Categories Debug] No hay categorías seleccionadas');
            return;
        }
        
        // Verificar que las categorías existen
        $valid_categories = array();
        foreach ( $selected_categories as $cat_id ) {
            $term = get_term( $cat_id, 'product_cat' );
            if ( $term && ! is_wp_error( $term ) ) {
                $valid_categories[] = $cat_id;
                $this->debug_log('[Discogs Categories Debug] Categoría válida: ' . $term->name . ' (ID: ' . $cat_id . ')');
            } else {
                $this->debug_log('[Discogs Categories Debug] Categoría inválida o no encontrada: ' . $cat_id);
            }
        }
        
        if ( empty( $valid_categories ) ) {
            $this->debug_log('[Discogs Categories Debug] No hay categorías válidas para asignar');
            return;
        }
        
        // Asignar las categorías al producto
        $result = wp_set_post_terms( $post_id, $valid_categories, 'product_cat', false );
        
        if ( is_wp_error( $result ) ) {
            $this->debug_log('[Discogs Categories Debug] ERROR al asignar categorías seleccionadas: ' . $result->get_error_message());
        } else {
            $this->debug_log('[Discogs Categories Debug] Categorías seleccionadas asignadas exitosamente: ' . $this->format_debug_data($result));
        }
        
        $this->debug_log('[Discogs Categories Debug] ===== FIN assign_user_selected_categories =====');
    }
    
    /**
     * AJAX callback para guardar el cambio de idioma
     */
    public function ajax_save_language_change() {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wdi_language_nonce')) {
            wp_send_json_error('Nonce inválido');
            return;
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Sin permisos');
            return;
        }
        
        $new_language = isset($_POST['language']) ? sanitize_text_field(wp_unslash($_POST['language'])) : '';
        $allowed_languages = array('es', 'en');
        
        if (!in_array($new_language, $allowed_languages)) {
            wp_send_json_error('Idioma no válido');
            return;
        }
        
        // Actualizar variable global inmediatamente
        global $wdi_current_language;
        $wdi_current_language = $new_language;
        
        // También actualizar en las opciones de WordPress para persistencia
        $options = get_option($this->plugin_name . '_options', array());
        $options['plugin_language'] = ($new_language === 'es') ? 'es_ES' : 'en_US';
        update_option($this->plugin_name . '_options', $options);
        
        wp_send_json_success(array(
            'message' => wdi_get_translation( 'Idioma cambiado correctamente'),
            'language' => $new_language
        ));
    }
    
    /**
     * Inyecta créditos de Discogs dinámicamente para usuarios con licencia free
     * Solo en productos de WooCommerce que tengan el metadato de DWooSync
     *
     * @since    1.0.0
     * @param    string    $content    El contenido del post
     * @return   string    El contenido modificado
     */

    
    /**
     * Callback AJAX para agregar imágenes seleccionadas a la galería del producto
     *
     * @since    1.0.0
     */
    public function add_images_to_gallery_callback() {
        try {
            check_ajax_referer( 'wdi_seguridad_total', 'nonce' );

            if ( ! current_user_can( 'edit_posts' ) ) {
                wp_send_json_error( array( 'message' => 'No tienes permisos para realizar esta acción.' ), 403 );
            }

            if ( ! isset( $_POST['post_id'] ) || empty( $_POST['post_id'] ) ) {
                wp_send_json_error( array( 'message' => 'No se ha proporcionado un ID de producto.' ), 400 );
            }

            if ( ! isset( $_POST['image_urls'] ) || ! is_array( $_POST['image_urls'] ) ) {
                wp_send_json_error( array( 'message' => 'No se han proporcionado URLs de imágenes.' ), 400 );
            }

            $post_id = absint($_POST['post_id']);
            if (get_post_type($post_id)!=='product' || !current_user_can('edit_post',$post_id) || !current_user_can('upload_files')) { wp_send_json_error(['message'=>'Sin permisos sobre este producto.'],403); }
            $image_urls = array_map( 'esc_url_raw', wp_unslash( $_POST['image_urls'] ) );

            if ( empty( $image_urls ) ) {
                wp_send_json_error( array( 'message' => 'No se han seleccionado imágenes válidas.' ), 400 );
            }

            // Verificar que el post existe y es un producto
            $post = get_post( $post_id );
            if ( ! $post || $post->post_type !== 'product' ) {
                wp_send_json_error( array( 'message' => 'El producto no existe o no es válido.' ), 400 );
            }

            // Procesar las imágenes
            require_once( ABSPATH . 'wp-admin/includes/media.php' );
            require_once( ABSPATH . 'wp-admin/includes/file.php' );
            require_once( ABSPATH . 'wp-admin/includes/image.php' );

            $gallery_ids = array();
            $featured_image_id = null;
            $processed_count = 0;

            foreach ( $image_urls as $index => $image_url ) {
                try {
                    $existing=SoloDiscos_Discogs_Media::existing($post_id,$image_url);
                $tmp = $existing ? null : SoloDiscos_Discogs_Media::download($image_url);
                    if ( ! is_wp_error( $tmp ) ) {
                        $file_array = array(
                            'name'     => 'discogs-image-' . $post_id . '-' . time() . '-' . $index . '.jpg',
                            'tmp_name' => $tmp
                        );

                        $attachment_id = $existing ?: media_handle_sideload( $file_array, $post_id );
                if (!is_wp_error($attachment_id)) { update_post_meta($attachment_id,'_solodiscos_source_url',$image_url); }
                        
                        if ( ! is_wp_error( $attachment_id ) ) {
                            // Si es la primera imagen Y no hay imagen destacada, asignarla como destacada
                            if ( $index === 0 && ! has_post_thumbnail( $post_id ) ) {
                                set_post_thumbnail( $post_id, $attachment_id );
                                $featured_image_id = $attachment_id;
                            }
                            
                            // TODAS las imágenes van también a la galería
                            $gallery_ids[] = $attachment_id;
                            $processed_count++;
                        } else {
                            $this->debug_log('Error en media_handle_sideload: ' . $attachment_id->get_error_message());
                        }
                        
                        // Limpiar archivo temporal
                        if ($tmp) { wp_delete_file($tmp); }
                    } else {
                        $this->debug_log('Error descargando imagen: ' . $tmp->get_error_message());
                    }
                } catch ( Exception $e ) {
                    $this->debug_log( 'Error procesando imagen: ' . $e->getMessage() );
                }
            }

            // Actualizar galería de imágenes del producto
            if ( ! empty( $gallery_ids ) ) {
                // Obtener galería existente
                $existing_gallery = get_post_meta( $post_id, '_product_image_gallery', true );
                $existing_ids = ! empty( $existing_gallery ) ? explode( ',', $existing_gallery ) : array();
                
                // Combinar con nuevas imágenes (las nuevas van al final)
                $all_gallery_ids = array_merge( $existing_ids, $gallery_ids );
                $all_gallery_ids = array_unique( array_filter( $all_gallery_ids ) );
                
                // Actualizar galería
                $gallery_string = implode( ',', $all_gallery_ids );
                update_post_meta( $post_id, '_product_image_gallery', $gallery_string );
                
                // Log para debug
                $this->debug_log( "Galería actualizada - Post ID: $post_id, IDs: $gallery_string" );
                
                // También intentar usar la API de WooCommerce si está disponible
                if ( function_exists( 'wc_get_product' ) ) {
                    try {
                        $product = wc_get_product( $post_id );
                        if ( $product ) {
                            $current_gallery = $product->get_gallery_image_ids();
                            $updated_gallery = array_unique( array_merge( $current_gallery, $gallery_ids ) );
                            $product->set_gallery_image_ids( $updated_gallery );
                            $product->save();
                            $this->debug_log( "Galería actualizada vía WooCommerce API: " . implode(',', $updated_gallery) );
                        }
                    } catch ( Exception $e ) {
                        $this->debug_log( 'Error actualizando con WooCommerce API: ' . $e->getMessage() );
                    }
                }
            }

            if ( $processed_count > 0 ) {
                // Preparar URLs de las imágenes para mostrar en el frontend
                $image_data = array();
                foreach ( $gallery_ids as $attachment_id ) {
                    $image_data[] = array(
                        'id' => $attachment_id,
                        'url' => wp_get_attachment_url( $attachment_id ),
                        'thumb' => wp_get_attachment_image_url( $attachment_id, 'thumbnail' )
                    );
                }
                
                wp_send_json_success( array( 
                    'message' => sprintf( 'Se agregaron %d imágenes a la galería exitosamente.', $processed_count ),
                    'processed_count' => $processed_count,
                    'featured_image_id' => $featured_image_id,
                    'gallery_ids' => $gallery_ids,
                    'total_gallery_ids' => ! empty( $all_gallery_ids ) ? $all_gallery_ids : $gallery_ids,
                    'image_data' => $image_data
                ) );
            } else {
                wp_send_json_error( array( 'message' => 'No se pudieron procesar las imágenes. Verifique las URLs.' ), 500 );
            }

        } catch ( Exception $e ) {
            $this->debug_log( 'Error en add_images_to_gallery_callback: ' . $e->getMessage() );
            wp_send_json_error( array( 'message' => 'Error interno del servidor: ' . $e->getMessage() ), 500 );
        }
    }
    
    /**
     * Obtener datos completos de las imágenes de la galería para mostrar inmediatamente
     */
    private function get_gallery_images_data($gallery_ids, $featured_image_id = null) {
        $images_data = array();
        
        // Agregar imagen destacada si existe
        if ($featured_image_id) {
            $images_data[] = array(
                'id' => $featured_image_id,
                'url' => wp_get_attachment_url($featured_image_id),
                'thumb' => wp_get_attachment_image_url($featured_image_id, 'thumbnail'),
                'type' => 'featured'
            );
        }
        
        // Agregar imágenes de la galería
        foreach ($gallery_ids as $attachment_id) {
            $images_data[] = array(
                'id' => $attachment_id,
                'url' => wp_get_attachment_url($attachment_id),
                'thumb' => wp_get_attachment_image_url($attachment_id, 'thumbnail'),
                'type' => 'gallery'
            );
        }
        
        return $images_data;
    }
    
    /**
     * Callback para obtener detalles completos de un disco desde Discogs
     */
    public function get_discogs_details_callback() {
        check_ajax_referer('wdi_seguridad_total','nonce');
        if (!current_user_can('edit_products')) { wp_send_json_error(['message'=>'Sin permisos.'],403); }
        $data=SoloDiscos_Discogs_API::release(absint($_POST['release_id']??0));
        if (isset($data['error'])) { wp_send_json_error($data['error'],502); }
        // Extraer datos necesarios
        $details = array(
            'title' => isset($data['title']) ? $data['title'] : '',
            'artists' => array(),
            'genres' => isset($data['genres']) ? $data['genres'] : array(),
            'styles' => isset($data['styles']) ? $data['styles'] : array(),
            'format' => '',
            'country' => isset($data['country']) ? $data['country'] : '',
            'year' => isset($data['year']) ? $data['year'] : '',
            'images' => isset($data['images']) ? $data['images'] : array()
        );
        
        // Extraer artistas
        if (isset($data['artists']) && is_array($data['artists'])) {
            foreach ($data['artists'] as $artist) {
                $details['artists'][] = $artist['name'];
            }
        }
        
        // Extraer formato
        if (isset($data['formats']) && is_array($data['formats']) && !empty($data['formats'])) {
            $format_parts = array();
            foreach ($data['formats'] as $format) {
                if (isset($format['name'])) {
                    $format_parts[] = $format['name'];
                }
                if (isset($format['descriptions']) && is_array($format['descriptions'])) {
                    $format_parts = array_merge($format_parts, $format['descriptions']);
                }
            }
            $details['format'] = implode(', ', $format_parts);
        }
        
        $this->debug_log('[Discogs Details Debug] Detalles procesados correctamente');
        $this->debug_log('[Discogs Details Debug] Título: ' . $details['title']);
        $this->debug_log('[Discogs Details Debug] Artistas: ' . count($details['artists']));
        $this->debug_log('[Discogs Details Debug] Imágenes: ' . count($details['images']));
        
        wp_send_json_success($details);
    }
    
    /**
     * Función mejorada para detectar si es un producto nuevo o existente
     * Usa métodos seguros de WordPress sin acceso directo a $_GET
     */
    private function detect_product_state() {
        global $post, $pagenow;
        
        // Obtener el post actual usando métodos seguros de WordPress
        $current_post = get_post();
        $active_post = $post ? $post : $current_post;
        
        // 1. Si estamos en post-new.php, siempre es nuevo
        if ($pagenow === 'post-new.php') {
            return true;
        }
        
        // 2. Usar get_current_screen() para determinar el contexto de manera segura
        $current_screen = get_current_screen();
        if ($current_screen && $current_screen->action === 'add') {
            return true;
        }
        
        // 3. Si hay un post activo con ID válido y no es auto-draft
        if ($active_post && !empty($active_post->ID) && $active_post->post_status !== 'auto-draft') {
            return false;
        }
        
        // 4. Verificar usando funciones nativas de WordPress
        if (function_exists('get_the_ID')) {
            $current_post_id = get_the_ID();
            if ($current_post_id && $current_post_id > 0) {
                $post_object = get_post($current_post_id);
                if ($post_object && $post_object->post_status !== 'auto-draft') {
                    return false;
                }
            }
        }
        
        // 5. Por defecto, asumir que es nuevo
        return true;
    }
    
    
}
