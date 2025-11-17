<?php
// includes/menu.php

// Menú y submenús para el panel de administración del plugin

if (file_exists(plugin_dir_path(__FILE__) . 'generador-utm.php')) {
    require_once plugin_dir_path(__FILE__) . 'generador-utm.php';
}

function reu_menu_admin() {
    add_menu_page(
        'Registro Eventos',
        'Registro Eventos',
        'manage_options',
        'reu_dashboard',
        'reu_dashboard_page',
        'dashicons-welcome-learn-more'
    );

    add_submenu_page(
        'reu_dashboard',
        'Gestión de Etiquetas',
        'Gestión de Etiquetas',
        'manage_options',
        'registro_eventos',
        'reu_configurar_etiqueta'
    );

    add_submenu_page(
        'reu_dashboard',
        'Eventos Registrados',
        'Eventos Registrados',
        'manage_options',
        'registro_eventos_log',
        'reu_eventos_log_panel'
    );

    if (defined('REU_HAS_WOOCOMMERCE') && REU_HAS_WOOCOMMERCE && function_exists('reu_woo_embudo_page')) {
        add_submenu_page(
            'reu_dashboard',
            'WooCommerce (Embudo)',
            'WooCommerce (Embudo)',
            'manage_options',
            'reu_woo_embudo',
            'reu_woo_embudo_page'
        );
    }

    add_submenu_page(
        'reu_dashboard',
        'Generador de URLs UTM',
        'Generador UTM',
        'manage_options',
        'generador_utm',
        'reu_generador_utm_html'
    );
}

add_action('admin_menu', 'reu_menu_admin');
