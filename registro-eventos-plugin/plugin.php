<?php
    // plugin.php

    /**
     * Plugin Name: Registro de Eventos de Usuario
     * Description: Plugin avanzado para WordPress que registra eventos de usuario (enví­os de formularios, clics en teléfono, WhatsApp, descargas, banners, etc.), permite gestionar etiquetas personalizadas y mide conversiones de Google Ads, Facebook, Instagram, LinkedIn, TikTok y Twitter/X, diferenciando tráfico orgánico y de pago. Compatible con Elementor.
     * Version: 1.0
     * Author: Alejandro Aragón
     */

    // Helper para detectar si WooCommerce está activo
    if (!function_exists('reu_has_woocommerce')) {
        function reu_has_woocommerce() {
            if (function_exists('WC') && WC()) {
                return true;
            }
            if (class_exists('WooCommerce')) {
                return true;
            }
            // Revisa plugins activos por si WooCommerce está activado pero aún no inicializado
            $active_plugins = (array) get_option('active_plugins', []);
            if (is_multisite()) {
                $active_plugins = array_merge(
                    $active_plugins,
                    array_keys((array) get_site_option('active_sitewide_plugins', []))
                );
            }
            foreach ($active_plugins as $plugin_file) {
                if (stripos($plugin_file, 'woocommerce.php') !== false) {
                    return true;
                }
            }
            return false;
        }
    }
    if (!defined('REU_HAS_WOOCOMMERCE')) {
        define('REU_HAS_WOOCOMMERCE', reu_has_woocommerce());
    }

    if (!function_exists('reu_admin_pages')) {
        function reu_admin_pages() {
            $pages = ['reu_dashboard', 'registro_eventos', 'registro_eventos_log', 'generador_utm'];
            if (REU_HAS_WOOCOMMERCE) {
                $pages[] = 'reu_woo_embudo';
            }
            return $pages;
        }
    }

    // 1. Incluir archivo de helpers de seguridad
    require_once plugin_dir_path(__FILE__) . 'includes/security-helpers.php';

    // 1a. Incluir archivo de setup de la base de datos (eventos)
    require_once plugin_dir_path(__FILE__) . 'includes/db-setup.php';

    // (Eliminado) Setup de IDs WooCommerce – ya no se usa

    // 1c. Incluir archivo Generador de UTM
    require_once plugin_dir_path(__FILE__) . 'includes/generador-utm.php';

    // 1d. Incluir shortcode para formularios de HubSpot
    require_once plugin_dir_path(__FILE__) . 'includes/shortcodes-hs.php';

    // 2. Hook de activaciÃ³n para CREAR/ACTUALIZAR las tablas
    register_activation_hook(__FILE__, 'reu_crear_tabla_logs');
    // (Eliminado) Activación de tabla de IDs WooCommerce – ya no se usa

    // Ensure DB schema is up to date even on updates without reactivation
    add_action('admin_init', function(){
        if (function_exists('reu_maybe_upgrade_table')) {
            reu_maybe_upgrade_table();
        }
    });
    // También en frontend (add_to_cart sucede vía AJAX/front)
    add_action('init', function(){
        if (function_exists('reu_maybe_upgrade_table')) {
            reu_maybe_upgrade_table();
        }
    });

    // 2a. Inicializar opciones por defecto (migraciÃ³n segura)
    function reu_activation_defaults() {
        // Si no existe, por defecto NO borrar datos en uninstall
        if (get_option('reu_delete_data_on_uninstall', null) === false) {
            add_option('reu_delete_data_on_uninstall', 0);
        }
        // RetenciÃ³n por defecto = 0 dÃ­as en instalaciones nuevas (no purgar hasta configurar)
        if (get_option('reu_retention_days', null) === false) {
            add_option('reu_retention_days', 0);
        }
        // Consentimiento requerido por defecto (puedes cambiarlo en ajustes)
        if (get_option('reu_require_consent', null) === false) {
            add_option('reu_require_consent', 0);
        }
        // Purga automÃ¡tica desactivada por defecto
        if (get_option('reu_purge_enabled', null) === false) {
            add_option('reu_purge_enabled', 0);
        }
    }
    register_activation_hook(__FILE__, 'reu_activation_defaults');

    // 2a-bis. Salvaguarda en carga del plugin (por si actualizaciÃ³n manual sin activar)
    add_action('plugins_loaded', function(){
        if (get_option('reu_delete_data_on_uninstall', null) === false) {
            add_option('reu_delete_data_on_uninstall', 0);
        }
        if (get_option('reu_retention_days', null) === false) {
            add_option('reu_retention_days', 0);
        }
        if (get_option('reu_require_consent', null) === false) {
            add_option('reu_require_consent', 1);
        }
        if (get_option('reu_purge_enabled', null) === false) {
            add_option('reu_purge_enabled', 0);
        }
    });

    // 2c. Backup automÃ¡tico de etiquetas ante cualquier cambio
    add_filter('pre_update_option_reu_etiquetas', function($new_value, $old_value){
        if (!empty($old_value)) {
            update_option('reu_etiquetas_backup', $old_value);
            update_option('reu_etiquetas_backup_time', current_time('mysql'));
        }
        return $new_value;
    }, 10, 2);

    // 2b. Programar tarea diaria de purga de registros antiguos
    function reu_schedule_purge_cron() {
        $days = intval(get_option('reu_retention_days', 0));
        $enabled = (bool) get_option('reu_purge_enabled', 0);
        if ($enabled && $days > 0 && !wp_next_scheduled('reu_purge_old_events')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'reu_purge_old_events');
        }
    }
    function reu_clear_purge_cron() {
        $ts = wp_next_scheduled('reu_purge_old_events');
        if ($ts) wp_unschedule_event($ts, 'reu_purge_old_events');
    }
    register_activation_hook(__FILE__, 'reu_schedule_purge_cron');
    register_deactivation_hook(__FILE__, 'reu_clear_purge_cron');
    // Mantener el cron sincronizado con el ajuste actual
    function reu_sync_purge_cron() {
        $days = intval(get_option('reu_retention_days', 0));
        $enabled = (bool) get_option('reu_purge_enabled', 0);
        $scheduled = wp_next_scheduled('reu_purge_old_events');
        if ($enabled && $days > 0) {
            if (!$scheduled) reu_schedule_purge_cron();
        } else {
            if ($scheduled) reu_clear_purge_cron();
        }
    }
    add_action('plugins_loaded', 'reu_sync_purge_cron');

    add_action('reu_purge_old_events', function(){
        $days = intval(get_option('reu_retention_days', 0));
        $enabled = (bool) get_option('reu_purge_enabled', 0);
        if (!$enabled) return;
        if ($days <= 0) return; // 0 = sin purga
        global $wpdb;
        $tabla = $wpdb->prefix . 'registro_eventos_log';
        $cutoff = date('Y-m-d H:i:s', current_time('timestamp') - ($days * DAY_IN_SECONDS));
        // Borrar en bloques por seguridad
        $wpdb->query($wpdb->prepare("DELETE FROM $tabla WHERE fecha < %s", $cutoff));
    });

    // Helper estable para obtener el ID de sesión de WooCommerce
    if (!function_exists('reu_get_wc_session_id')) {
        function reu_get_wc_session_id() {
            if (!function_exists('WC') || !WC()->session) {
                return '';
            }

            $wc_native_session = '';
            $cookie_name = 'wp_woocommerce_session_' . (defined('COOKIEHASH') ? COOKIEHASH : '');
            if (isset($_COOKIE[$cookie_name]) && is_string($_COOKIE[$cookie_name])) {
                $parts = explode('||', $_COOKIE[$cookie_name]);
                if (!empty($parts[0])) {
                    $wc_native_session = sanitize_text_field($parts[0]);
                }
            }

            if (empty($wc_native_session)) {
                $customer_id = WC()->session->get('customer_id');
                if (empty($customer_id) && method_exists(WC()->session, 'get_customer_id')) {
                    $customer_id = WC()->session->get_customer_id();
                }
                if (!empty($customer_id)) {
                    $wc_native_session = sanitize_text_field((string) $customer_id);
                }
            }

            if (empty($wc_native_session)) {
                return '';
            }

            $map_key = 'reu_session_map_' . md5($wc_native_session);
            $cached = wp_cache_get($map_key, 'reu_sessions');
            if ($cached !== false) {
                return $cached;
            }

            global $wpdb;
            $tabla = $wpdb->prefix . 'registro_eventos_log';

            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT wc_session_id, MAX(fecha) as ultima_fecha
                 FROM $tabla
                 WHERE wc_session_id REGEXP '^[0-9]+(\\\\.[0-9]+)?$'
                 AND DATE(fecha) >= DATE_SUB(NOW(), INTERVAL 2 DAY)
                 GROUP BY wc_session_id
                 ORDER BY id DESC LIMIT 1"
            ));

            if ($existing && preg_match('/^(\d+)(?:\.(\d+))?$/', $existing->wc_session_id, $matches)) {
                $base_session = $matches[1];
                $visit_number = isset($matches[2]) ? (int)$matches[2] : 0;

                $time_diff = strtotime('now') - strtotime($existing->ultima_fecha);
                $min_gap = 30 * 60;

                if ($time_diff > $min_gap) {
                    $visit_number++;
                    $readable_id = $visit_number > 0 ? "{$base_session}.{$visit_number}" : $base_session;
                } else {
                    $readable_id = $existing->wc_session_id;
                }

                wp_cache_set($map_key, $readable_id, 'reu_sessions', 3600);
                return $readable_id;
            }

            $counter = get_option('reu_session_counter', 0);
            $counter++;
            update_option('reu_session_counter', $counter, false);
            $readable_id = (string) $counter;

            wp_cache_set($map_key, $readable_id, 'reu_sessions', 3600);

            return $readable_id;
        }
    }

    // 3. Incluir el resto de archivos del plugin (asegurando orden para callbacks de menú)
    $inc_path = plugin_dir_path(__FILE__) . 'includes/';
    $reu_common_files = ['dashboard.php', 'functions.php', 'etiquetas.php', 'ajax-endpoints.php'];
    if (REU_HAS_WOOCOMMERCE && file_exists($inc_path . 'woo-embudo.php')) {
        $reu_common_files[] = 'woo-embudo.php';
    }
    $reu_common_files[] = 'menu.php';
    $reu_common_files[] = 'event_log.php';
    foreach ($reu_common_files as $file) {
        if (file_exists($inc_path . $file)) {
            require_once $inc_path . $file;
        }
    }
    // Woo events tracking (cart/checkout/purchase)
    if (REU_HAS_WOOCOMMERCE && file_exists($inc_path . 'woo-events.php')) {
        require_once $inc_path . 'woo-events.php';
    }

    // (Eliminado) Gestor de IDs WooCommerce – funcionalidad retirada

    // 4. Encolar CSS y JS solo donde corresponde en admin
    add_action('admin_enqueue_scripts', function($hook) {
        $admin_pages = reu_admin_pages();
        if (isset($_GET['page']) && in_array($_GET['page'], $admin_pages, true)) {
            wp_enqueue_style(
                'reu-admin-guide',
                plugins_url('assets/css/reu-admin-guide.css', __FILE__),
                [],
                null
            );
            wp_enqueue_style(
                'reu-admin-overrides',
                plugins_url('assets/css/reu-admin-overrides.css', __FILE__),
                [],
                null
            );
        }

        $reu_table_pages = ['registro_eventos_log', 'registro_eventos'];
        if (REU_HAS_WOOCOMMERCE) {
            $reu_table_pages[] = 'reu_woo_embudo';
        }
        if (isset($_GET['page']) && in_array($_GET['page'], $reu_table_pages, true)) {
            wp_enqueue_style(
                'reu-eventos-table',
                plugins_url('assets/css/reu-eventos-table.css', __FILE__),
                [],
                null
            );
            if (in_array($_GET['page'], ['registro_eventos_log', 'registro_eventos'])) {
                wp_enqueue_script(
                    'reu-export-csv',
                    plugins_url('assets/js/reu-export-csv.js', __FILE__),
                    ['jquery'],
                    false,
                    true
                );
                wp_localize_script('reu-export-csv', 'reuExport', [
                    'ajaxurl' => admin_url('admin-ajax.php')
                ]);
            }
        }

        if (isset($_GET['page']) && $_GET['page'] === 'registro_eventos') {
            wp_enqueue_script(
                'reu-detect-ads-ajax',
                plugins_url('assets/js/reu-detect-ads-ajax.js', __FILE__),
                ['jquery'],
                false,
                true
            );
            wp_localize_script('reu-detect-ads-ajax', 'reuDetectAds', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('reu_detect_ads_nonce')
            ]);
        }

        // (Eliminado) Encolado de assets del Gestor de IDs WooCommerce
    });

    add_filter('admin_body_class', function($classes) {
        if (isset($_GET['page']) && in_array($_GET['page'], reu_admin_pages(), true)) {
            $classes .= ' reu-hide-admin-notices';
        }
        return $classes;
    });

    // 5. Encolar JS para el frontend (sitio pÃºblico)
    add_action('wp_enqueue_scripts', function() {
        // No cargar nuestro JS de tracking en carrito/checkout (diagnÃ³stico)
        if (function_exists('is_cart') && (is_cart() || is_checkout())) {
            return;
        }
        wp_enqueue_script(
            'registro-eventos',
            plugins_url('assets/js/registro-eventos.js', __FILE__),
            ['jquery'],
            false,
            true
        );
        wp_localize_script('registro-eventos', 'registroEventosAjax', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('registro_eventos_nonce'),
            'requireConsent' => (bool) get_option('reu_require_consent', 0)
        ]);

        // Listener de formularios HubSpot: permite detectar envÃ­os desde iframes.
        wp_enqueue_script(
            'reu-hs-listener',
            plugins_url('assets/js/hs-listener.js', __FILE__),
            [],
            '1.0.0',
            true
        );
    });

    // 5b. Encolar JS para asignar IDs automÃ¡ticos a posts (blog)
    add_action('wp_enqueue_scripts', function() { if (function_exists('is_cart') && (is_cart() || is_checkout())) { return; } wp_enqueue_script('post-id-assigner',
            plugins_url('assets/js/post-id-assigner.js', __FILE__),
            ['jquery'],
            false,
            true
        );
    });

    // 5c. Guard para evitar dobles "Añadir al carrito" en single product (Elementor/temas que duplican el botón)
    add_action('wp_enqueue_scripts', function(){
        if (function_exists('is_product') && is_product()) {
            wp_enqueue_script(
                'reu-woo-atc-guard',
                plugins_url('assets/js/woo-atc-guard.js', __FILE__),
                ['jquery'],
                false,
                true
            );
        }
    });


    // --- BORRAR TODOS LOS REGISTROS DE EVENTOS DESDE EL ADMIN (SUPER SEGURO) ---
    add_action('admin_menu', function() {
        add_submenu_page(
            null, // No aparece en el menÃº, solo URL directa
            'Borrar todos los eventos',
            'Borrar eventos',
            'manage_options',
            'borrar_todos_eventos',
            function() {
                if (!current_user_can('manage_options')) return;
                if (isset($_POST['confirmar_borrado']) && check_admin_referer('borrar_eventos_confirm')) {
                    global $wpdb;
                    $tabla = $wpdb->prefix . 'registro_eventos_log';
                    $wpdb->query("DELETE FROM $tabla");
                    echo '<div class="notice notice-success reu-notice-spaced"><b>&iexcl;Todos los registros de eventos han sido borrados!</b></div>';
                }
                ?>
                <div class="wrap reu-delete-wrapper">
                    <h1 class="reu-delete-title">&#9888; Borrar TODOS los registros de eventos</h1>
                    <form method="post">
                        <?php wp_nonce_field('borrar_eventos_confirm'); ?>
                        <p class="reu-delete-description">
                            Esta acci&oacute;n <b>eliminar&aacute; todos los registros de la tabla de eventos</b> (<code>wp_registro_eventos_log</code>).
                            <br>Esta acci&oacute;n <span class="reu-text-danger"><b>NO se puede deshacer</b></span>.
                        </p>
                        <button type="submit" name="confirmar_borrado" class="button button-danger"
                            onclick="return confirm('&iquest;Seguro que deseas borrar TODOS los registros de eventos? &iexcl;NO se puede deshacer!')">
                            &#9888; Borrar TODOS los registros
                        </button>
                    </form>
                </div>
                <?php
            }
        );
    });
