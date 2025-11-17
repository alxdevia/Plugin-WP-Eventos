<?php
// uninstall.php — Limpieza de datos al desinstalar el plugin

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Solo borrar si el usuario lo ha activado en ajustes
$delete_all = (bool) get_option('reu_delete_data_on_uninstall', 0);
if (!$delete_all) {
    // Asegura al menos desprogramar cron
    if (function_exists('wp_clear_scheduled_hook')) {
        wp_clear_scheduled_hook('reu_purge_old_events');
    }
    return;
}

global $wpdb;

// Desprogramar cron
if (function_exists('wp_clear_scheduled_hook')) {
    wp_clear_scheduled_hook('reu_purge_old_events');
}

// Eliminar opciones
delete_option('reu_etiquetas');
delete_option('reu_retention_days');
delete_option('reu_require_consent');
delete_option('reu_delete_data_on_uninstall');

// Limpiar transients de rate limit
$opt_table = $wpdb->options;
$wpdb->query("DELETE FROM {$opt_table} WHERE option_name LIKE '_transient_reu_rl_%' OR option_name LIKE '_transient_timeout_reu_rl_%'");

// Eliminar tablas personalizadas
$tabla_logs = $wpdb->prefix . 'registro_eventos_log';
$tabla_woo  = $wpdb->prefix . 'woo_ids_manager';
$wpdb->query("DROP TABLE IF EXISTS {$tabla_logs}");
$wpdb->query("DROP TABLE IF EXISTS {$tabla_woo}");

