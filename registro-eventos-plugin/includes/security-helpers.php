<?php

if (!function_exists('reu_verify_ajax_permissions')) {
    function reu_verify_ajax_permissions($capability = 'manage_options', $nonce_action = '', $nonce_field = 'nonce') {
        if (!current_user_can($capability)) {
            wp_send_json_error(['error' => 'No tienes permisos']);
            wp_die();
        }
        
        if (!empty($nonce_action)) {
            if (!isset($_POST[$nonce_field]) || !wp_verify_nonce($_POST[$nonce_field], $nonce_action)) {
                wp_send_json_error(['error' => 'Nonce inválido']);
                wp_die();
            }
        }
        
        return true;
    }
}

if (!function_exists('reu_verify_ajax_referer_safe')) {
    function reu_verify_ajax_referer_safe($action, $query_arg = '_wpnonce') {
        if (isset($_POST[$query_arg])) {
            check_ajax_referer($action, $query_arg);
            return true;
        }
        return false;
    }
}

if (!function_exists('reu_get_etiquetas_safe')) {
    function reu_get_etiquetas_safe() {
        if (function_exists('reu_get_etiquetas_normalized')) {
            return reu_get_etiquetas_normalized();
        }
        
        $etiquetas = get_option('reu_etiquetas', []);
        if (!is_array($etiquetas)) {
            return [];
        }
        
        return $etiquetas;
    }
}

if (!function_exists('reu_sanitize_post_data')) {
    function reu_sanitize_post_data($keys) {
        $sanitized = [];
        foreach ($keys as $key) {
            if (isset($_POST[$key])) {
                $sanitized[$key] = sanitize_text_field($_POST[$key]);
            } else {
                $sanitized[$key] = '';
            }
        }
        return $sanitized;
    }
}
