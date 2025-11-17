<?php
// includes/db-setup.php
/**
 * Crea o actualiza la tabla de logs del plugin, sin borrar datos existentes.
 */
if (!function_exists('reu_crear_tabla_logs')) {
    function reu_crear_tabla_logs() {
        global $wpdb;
        $tabla = $wpdb->prefix . 'registro_eventos_log';
        $charset_collate = $wpdb->get_charset_collate();

        // Estructura completa de la tabla
        $sql = "CREATE TABLE $tabla (
            id INT(11) NOT NULL AUTO_INCREMENT,
            fecha DATETIME NOT NULL,
            tipo VARCHAR(32) NOT NULL,
            selector VARCHAR(255) NOT NULL,
            nombre_etiqueta VARCHAR(255) NOT NULL,
            id_ads VARCHAR(255) DEFAULT '',
            telefono VARCHAR(64) DEFAULT '',
            fuente VARCHAR(32) DEFAULT '',
            dispositivo VARCHAR(32) DEFAULT '',
            pagina TEXT NOT NULL,
            items_detail LONGTEXT,
            wc_session_id VARCHAR(64) DEFAULT '',
            order_id BIGINT(20) DEFAULT 0,
            items_count INT(11) DEFAULT 0,
            cart_total DECIMAL(12,2) DEFAULT 0,
            utm_source VARCHAR(255) DEFAULT '',
            utm_medium VARCHAR(255) DEFAULT '',
            utm_campaign VARCHAR(255) DEFAULT '',
            utm_content VARCHAR(255) DEFAULT '',
            utm_term VARCHAR(255) DEFAULT '',
            gclid VARCHAR(255) DEFAULT '',
            gbraid VARCHAR(255) DEFAULT '',
            gad_campaignid VARCHAR(255) DEFAULT '',
            gad_source VARCHAR(255) DEFAULT '',
            ip VARCHAR(64) DEFAULT '',
            user_agent TEXT,
            PRIMARY KEY (id),
            KEY idx_fecha (fecha),
            KEY idx_tipo (tipo),
            KEY idx_fuente (fuente),
            KEY idx_nombre (nombre_etiqueta(191)),
            KEY idx_wc_session (wc_session_id),
            KEY idx_order (order_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}
}

// One-time safe migration check: ensure new columns/indexes exist
    if (!function_exists('reu_maybe_upgrade_table')) {
        function reu_maybe_upgrade_table() {
        global $wpdb;
        $tabla = $wpdb->prefix . 'registro_eventos_log';
        // Removed 'active_coupons' from the migration check to avoid unnecessary schema changes
        $needed = ['wc_session_id','order_id','items_count','cart_total','items_detail','utm_content','utm_term','gclid','gbraid','gad_campaignid','gad_source','ip','user_agent'];
        $missing = false;
            foreach ($needed as $col) {
            $exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $tabla LIKE %s", $col));
        if (!$exists) { $missing = true; break; }
        }
            if ($missing) {
                if (function_exists('reu_crear_tabla_logs')) {
            reu_crear_tabla_logs();
        }
    }
}
}
