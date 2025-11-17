<?php
// includes/woo-events.php

if (!defined('REU_ATTR_TTL_SECONDS')) {
    define('REU_ATTR_TTL_SECONDS', 24 * 60 * 60);
}

// Registra eventos de checkout/cart en el log con wc_session_id para trazabilidad

// Helpers para atribuciÃ³n y dispositivo
if (!function_exists('reu_detect_device_from_ua')) {
    function reu_detect_device_from_ua($ua) {
        $ua = strtolower((string)$ua);
        if (preg_match('/ipad|tablet|kindle|playbook|silk/i', $ua)) return 'tablet';
        if (preg_match('/mobile|android|touch|webos|hpwos|iphone|ipod|blackberry|iemobile|opera mini/i', $ua)) return 'mobile';
        return 'desktop';
    }
}

// Helpers para atribuciÃ³n de fuente y recogida de parÃ¡metros de marketing
if (!function_exists('reu_collect_request_marketing_params')) {
    function reu_collect_request_marketing_params() {
        $keys = ['utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid','gbraid','gad_campaignid','gad_source'];
        $out = [];
        $cookieData = reu_get_cookie_attribution_data();
        $has_url_params = false;
        foreach ($keys as $k) {
            if (isset($_GET[$k]) && $_GET[$k] !== '') {
                $out[$k] = sanitize_text_field(wp_unslash($_GET[$k]));
                $has_url_params = true;
            } elseif (isset($cookieData[$k]) && $cookieData[$k] !== '') {
                $out[$k] = $cookieData[$k];
            } else {
                $out[$k] = '';
            }
        }
        $refData = reu_infer_marketing_from_referer();
        if (!empty($refData)) {
            $should_override = !$has_url_params;
            if (!$should_override && isset($refData['utm_source']) && $refData['utm_source'] !== '') {
                $current_source = strtolower($out['utm_source'] ?? '');
                $ref_source = strtolower($refData['utm_source']);
                $should_override = ($current_source === '' || $current_source === 'organico' || $current_source === 'directo' || $current_source !== $ref_source);
            }
            if ($should_override) {
                foreach (['utm_source','utm_medium'] as $key) {
                    if (!empty($refData[$key])) {
                        $out[$key] = $refData[$key];
                    }
                }
            }
        }
        return $out;
    }
}

if (!function_exists('reu_get_cookie_attribution_data')) {
    function reu_get_cookie_attribution_data() {
        if (empty($_COOKIE['reu_attrib'])) {
            return [];
        }
        $raw = rawurldecode(wp_unslash($_COOKIE['reu_attrib']));
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $timestamp = isset($decoded['ts']) ? (int) $decoded['ts'] : 0;
        if ($timestamp <= 0) {
            return [];
        }
        $nowMs = (int) round(microtime(true) * 1000);
        if (($nowMs - $timestamp) > (REU_ATTR_TTL_SECONDS * 1000)) {
            return [];
        }
        $keys = ['utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid','gbraid','gad_campaignid','gad_source'];
        $out = [];
        foreach ($keys as $key) {
            if (isset($decoded[$key]) && $decoded[$key] !== '') {
                $out[$key] = sanitize_text_field($decoded[$key]);
            }
        }
        return $out;
    }
}

if (!function_exists('reu_infer_marketing_from_referer')) {
    function reu_infer_marketing_from_referer() {
        $ref = isset($_SERVER['HTTP_REFERER']) ? strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_REFERER']))) : '';
        if (!$ref) return [];
        $social_map = [
            ['match' => ['facebook.', 'fb.'], 'source' => 'facebook'],
            ['match' => ['instagram.'], 'source' => 'instagram'],
            ['match' => ['linkedin.', 'lnkd.in'], 'source' => 'linkedin'],
            ['match' => ['tiktok.'], 'source' => 'tiktok'],
            ['match' => ['twitter.', 't.co', 'x.com'], 'source' => 'x'],
        ];
        foreach ($social_map as $item) {
            foreach ($item['match'] as $needle) {
                if (strpos($ref, $needle) !== false) {
                    return [
                        'utm_source' => $item['source'],
                        'utm_medium' => 'organic'
                    ];
                }
            }
        }
        if (strpos($ref, 'google.') !== false) {
            return ['utm_source' => 'google', 'utm_medium' => 'organic'];
        }
        if (strpos($ref, 'bing.') !== false) {
            return ['utm_source' => 'bing', 'utm_medium' => 'organic'];
        }
        if (strpos($ref, 'yahoo.') !== false) {
            return ['utm_source' => 'yahoo', 'utm_medium' => 'organic'];
        }
        return [];
    }
}

if (!function_exists('reu_classify_fuente_from_params')) {
    function reu_classify_fuente_from_params($p) {
        $utm_source = strtolower($p['utm_source'] ?? '');
        $utm_medium = strtolower($p['utm_medium'] ?? '');
        $gclid      = $p['gclid'] ?? '';
        $gbraid     = $p['gbraid'] ?? '';
        $paid_mediums = ['cpc','ppc','cpa','cpm','paid','paid_social','paid-social','paidsearch','paid_search'];
        $is_paid = in_array($utm_medium, $paid_mediums, true) || (strpos($utm_medium, 'paid') !== false);
        if ($gclid || $gbraid) return 'google_ads';
        if ($utm_source === 'google' && $is_paid) return 'google_ads';
        if (in_array($utm_source, ['facebook','instagram','linkedin','tiktok','x','twitter'], true)) {
            if ($is_paid) return $utm_source === 'twitter' ? 'x_paid' : $utm_source . '_paid';
            return 'organico';
        }
        if (in_array($utm_source, ['google','bing','yahoo'], true)) {
            if ($utm_medium === 'organic' || $utm_medium === '') return $utm_source . '_organic';
        }
        if ($utm_source !== '') return $utm_source; // lo embelleceremos con reu_pretty_fuente en UI
        return 'directo';
    }
}

if (!function_exists('reu_get_last_touch_for_session')) {
    function reu_get_last_touch_for_session($wc_session) {
        if (!$wc_session) return [];
        global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
        $row = $wpdb->get_row($wpdb->prepare("SELECT fuente, utm_source, utm_medium, utm_campaign, utm_content, utm_term, gclid, gbraid, gad_campaignid, gad_source FROM $tabla WHERE wc_session_id = %s ORDER BY fecha ASC LIMIT 1", $wc_session));
        return $row ? (array) $row : [];
    }
}

if (!function_exists('reu_get_last_touch_for_session')) {
    function reu_get_last_touch_for_session($wc_session) {
        if (!$wc_session) return [];
        global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
        $row = $wpdb->get_row($wpdb->prepare("SELECT fuente, utm_source, utm_medium, utm_campaign, utm_content, utm_term, gclid, gbraid, gad_campaignid, gad_source FROM $tabla WHERE wc_session_id = %s ORDER BY fecha DESC LIMIT 1", $wc_session));
        return $row ? (array) $row : [];
    }
}

if (!function_exists('reu_marketing_has_signals')) {
    function reu_marketing_has_signals($data) {
        if (!is_array($data)) return false;
        $keys = ['utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid','gbraid','gad_campaignid','gad_source'];
        foreach ($keys as $k) {
            if (!empty($data[$k])) return true;
        }
        return false;
    }
}

if (!function_exists('reu_is_generic_source')) {
    function reu_is_generic_source($src) {
        $s = strtolower((string)$src);
        return ($s === '' || $s === 'directo' || $s === 'organico' || $s === 'organic');
    }
}

if (!function_exists('reu_should_override_touch')) {
    function reu_should_override_touch($touch, $req) {
        if (!reu_marketing_has_signals($req)) return false;
        if (!reu_marketing_has_signals($touch)) return true;
        $touchSource = strtolower($touch['utm_source'] ?? '');
        $reqSource = strtolower($req['utm_source'] ?? '');
        if ($reqSource && $reqSource !== $touchSource) return true;
        $touchMedium = strtolower($touch['utm_medium'] ?? '');
        $reqMedium = strtolower($req['utm_medium'] ?? '');
        if ($reqMedium && $reqMedium !== $touchMedium) return true;
        if (reu_is_generic_source($touchSource)) return true;
        return false;
    }
}

if (!function_exists('reu_build_marketing_context')) {
    function reu_build_marketing_context($wc_session) {
        $touch = reu_get_last_touch_for_session($wc_session);
        $req = reu_collect_request_marketing_params();
        $primary = [];
        $secondary = [];
        if (reu_should_override_touch($touch, $req)) {
            $primary = $req;
            $secondary = $touch;
        } else {
            if (reu_marketing_has_signals($touch)) {
                $primary = $touch;
                $secondary = $req;
            } else {
                $primary = $req;
                $secondary = $touch;
            }
        }
        return [$primary, $secondary];
    }
}

if (!function_exists('reu_prepare_marketing_values')) {
    function reu_prepare_marketing_values($primary, $secondary = []) {
        $keys = ['utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid','gbraid','gad_campaignid','gad_source'];
        $out = [];
        foreach ($keys as $k) {
            if (!empty($primary[$k])) {
                $out[$k] = $primary[$k];
            } elseif (!empty($secondary[$k])) {
                $out[$k] = $secondary[$k];
            } else {
                $out[$k] = '';
            }
        }
        return $out;
    }
}

if (!function_exists('reu_log_event')) {
    function reu_log_event($tipo, $nombre = '', $selector = '', $pagina = '') {
        // Evitar interferir con respuestas AJAX (wc-ajax) y REST
        if (function_exists('wp_doing_ajax') && wp_doing_ajax()) return;
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        if (is_admin() && !(function_exists('wp_doing_ajax') && wp_doing_ajax())) return;
        global $wpdb;
        $tabla = $wpdb->prefix . 'registro_eventos_log';
        $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
        $items = (function_exists('WC') && WC()->cart) ? intval(WC()->cart->get_cart_contents_count()) : 0;
        $total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            try {
                // Asegurar totales calculados antes de leerlos
                WC()->cart->calculate_totals();
                $totals = WC()->cart->get_totals();
                $total = isset($totals['total']) ? (float)$totals['total'] : (float) WC()->cart->get_cart_contents_total();
            } catch (\Throwable $e) { $total = (function_exists('WC') && WC()->cart) ? (float) WC()->cart->get_cart_contents_total() : 0.0; }
        } elseif (is_checkout() && function_exists('WC') && WC()->session) {
            // fallback minimal
            $total = 0.0;
        }
        // AtribuciÃ³n de fuente y UTM (first-touch por sesiÃ³n; si no, request; si no, directo)
        list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
        $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
        $fuente_calc = reu_classify_fuente_from_params($context_primary);

        // De-dup de eventos renderizados por la misma vista (previene dobles en temas/widgets)
        $now_ts = current_time('timestamp');
        if (in_array($tipo, ['view_cart','checkout_start'], true)) {
            global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
            $last = $wpdb->get_row($wpdb->prepare("SELECT id, fecha, items_count, cart_total FROM $tabla WHERE wc_session_id = %s AND tipo = %s ORDER BY id DESC LIMIT 1", $wc_session, $tipo));
            if ($last) {
                $last_ts = strtotime($last->fecha);
                if ($tipo === 'checkout_start') {
                    // Ventana corta para dobles renders del bloque de checkout
                    if ($last_ts && abs($now_ts - $last_ts) <= 5) return;
                } else { // view_cart
                    $same_counts = (intval($last->items_count) === intval($items));
                    $same_total  = (round((float)$last->cart_total, 2) === round((float)$total, 2));
                    // Si no hay cambios en el estado del carrito, evita registrar refrescos en â‰¤60s
                    if ($same_counts && $same_total) {
                        if ($last_ts && abs($now_ts - $last_ts) <= 60) return;
                    } else {
                        // Hubo cambio real (ej. pasÃ³ de 1 a 2): aÃºn asÃ­ evita doble disparo en el mismo render
                        if ($last_ts && abs($now_ts - $last_ts) <= 3) return;
                    }
                }
            }
        }

        // Construir detalle de artÃ­culos para view_cart / checkout_start si hay carrito
        $items_detail_json = '';
        if (in_array($tipo, ['view_cart','checkout_start'], true) && function_exists('WC') && WC()->cart) {
            try {
                $cart = WC()->cart->get_cart();
                $items_arr = [];
                foreach ($cart as $ci) {
                    $prod = $ci['data'];
                    $name = method_exists($prod, 'get_name') ? $prod->get_name() : '';
                    $qty  = isset($ci['quantity']) ? (int)$ci['quantity'] : 1;
                    $line_subtotal = isset($ci['line_subtotal']) ? (float)$ci['line_subtotal'] : 0.0;
                    $line_total = isset($ci['line_total']) ? (float)$ci['line_total'] : 0.0;
                    $unit_price = $qty > 0 ? ($line_subtotal / $qty) : 0.0;
                    $unit_price_discounted = $qty > 0 ? ($line_total / $qty) : 0.0;
                    $discount = $line_subtotal - $line_total;
                    $items_arr[] = [
                        'name' => wp_strip_all_tags($name),
                        'qty'  => $qty,
                        'unit_price' => round($unit_price, 2),
                        'unit_price_discounted' => round($unit_price_discounted, 2),
                        'line_subtotal' => round($line_subtotal, 2),
                        'line_total' => round($line_total, 2),
                        'discount' => round($discount, 2),
                    ];
                }
                if ($items_arr) { $items_detail_json = wp_json_encode($items_arr); }
            } catch (\Throwable $e) {}
        }

        $data = [
            'fecha'           => current_time('mysql'),
            'tipo'            => $tipo,
            'selector'        => $selector,
            'nombre_etiqueta' => $nombre,
            'pagina'          => $pagina ?: (isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url($_SERVER['REQUEST_URI'])) : ''),
            'wc_session_id'   => $wc_session,
            'items_count'     => $items,
            'cart_total'      => $total,
            'fuente'          => $fuente_calc,
            'dispositivo'     => reu_detect_device_from_ua(isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : ''),
            'ip'              => reu_get_client_ip(),
            'user_agent'      => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : '',
            'items_detail'    => $items_detail_json,
        ];
        foreach ($marketing_values as $k => $val) {
            $data[$k] = $val;
        }
        $wpdb->insert($tabla, $data);
    }
}

// Ver carrito
add_action('woocommerce_before_cart', function(){ reu_log_event('view_cart', 'Ver carrito', 'view_cart'); });

 // Inicio checkout
add_action('woocommerce_before_checkout_form', function(){
    if (!function_exists('is_checkout') || !is_checkout() || (function_exists('is_cart') && is_cart())) {
        return;
    }
    $checkout_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('checkout') : 0;
    $current_page_id = get_queried_object_id();
    if ($checkout_page_id && $current_page_id !== $checkout_page_id) {
        return;
    }
    reu_log_event('checkout_start', 'Inicio checkout', 'checkout');
});

// Pedido creado (checkout completo) â€“ enlaza order_id
add_action('woocommerce_checkout_create_order', function($order){
    global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
    $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
    list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
    $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
    $fuente_calc = reu_classify_fuente_from_params($context_primary);
    // Detalle de artÃ­culos desde el pedido
    $items_detail_json = '';
    if ($order) {
        try {
            $items_arr = [];
            foreach ($order->get_items() as $item) {
                $qty = (int)$item->get_quantity();
                $total = (float)$item->get_total();
                $unit = $qty > 0 ? ($total / $qty) : 0.0;
                $items_arr[] = [
                    'name' => wp_strip_all_tags($item->get_name()),
                    'qty'  => $qty,
                    'unit_price' => round($unit, 2),
                    'line_total' => round($total, 2),
                ];
            }
            if ($items_arr) { $items_detail_json = wp_json_encode($items_arr); }
        } catch (\Throwable $e) {}
    }
    $data = [
        'fecha'           => current_time('mysql'),
        'tipo'            => 'checkout_complete',
        'selector'        => 'place_order',
        'nombre_etiqueta' => 'Finalizar compra',
        'pagina'          => esc_url_raw(home_url($_SERVER['REQUEST_URI'] ?? '/')),
        'wc_session_id'   => $wc_session,
        'order_id'        => $order ? $order->get_id() : 0,
        'items_count'     => (function_exists('WC') && WC()->cart) ? WC()->cart->get_cart_contents_count() : 0,
        'cart_total'      => $order ? floatval($order->get_total()) : 0,
        'fuente'          => $fuente_calc,
        'dispositivo'     => reu_detect_device_from_ua(isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : ''),
        'ip'              => reu_get_client_ip(),
        'user_agent'      => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : '',
        'items_detail'    => $items_detail_json,
    ];
    foreach ($marketing_values as $k => $val) {
        $data[$k] = $val;
    }
    $wpdb->insert($tabla, $data);
    // Guardar wc_session_id en metadatos del pedido para usarlo en hooks posteriores
    try { if ($order && method_exists($order, 'update_meta_data')) { $order->update_meta_data('_reu_wc_session_id', $wc_session); $order->save(); } } catch (\Throwable $e) {}
    // Guardar wc_session_id en metadatos del pedido para usarlo en hooks posteriores
    try { if ($order && method_exists($order, 'update_meta_data')) { $order->update_meta_data('_reu_wc_session_id', $wc_session); $order->save(); } } catch (\Throwable $e) {}
});

// Pedido pagado (purchase)
add_action('woocommerce_thankyou', function($order_id){
    if (!$order_id) return; $order = wc_get_order($order_id); if (!$order) return;
    global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
    $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
    if (!$wc_session && $order && method_exists($order, 'get_meta')) {
        $wc_session = sanitize_text_field($order->get_meta('_reu_wc_session_id'));
    }
    list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
    $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
    $fuente_calc = reu_classify_fuente_from_params($context_primary);
    // Detalle de artÃ­culos desde el pedido
    $items_detail_json = '';
    try {
        $items_arr = [];
        if ($order) {
            foreach ($order->get_items() as $item) {
                $qty = (int)$item->get_quantity();
                $total = (float)$item->get_total();
                $unit = $qty > 0 ? ($total / $qty) : 0.0;
                $items_arr[] = [
                    'name' => wp_strip_all_tags($item->get_name()),
                    'qty'  => $qty,
                    'unit_price' => round($unit, 2),
                    'line_total' => round($total, 2),
                ];
            }
        }
        if ($items_arr) { $items_detail_json = wp_json_encode($items_arr); }
    } catch (\Throwable $e) {}
    $data = [
        'fecha'           => current_time('mysql'),
        'tipo'            => 'purchase',
        'selector'        => 'order_received',
        'nombre_etiqueta' => 'Pedido completado',
        'pagina'          => esc_url_raw(home_url($_SERVER['REQUEST_URI'] ?? '/')),
        'wc_session_id'   => $wc_session,
        'order_id'        => $order_id,
        'items_count'     => count($order->get_items()),
        'cart_total'      => floatval($order->get_total()),
        'fuente'          => $fuente_calc,
        'dispositivo'     => reu_detect_device_from_ua($_SERVER['HTTP_USER_AGENT'] ?? ''),
        'ip'              => $_SERVER['REMOTE_ADDR'] ?? '',
        'user_agent'      => $_SERVER['HTTP_USER_AGENT'] ?? '',
        'items_detail'    => $items_detail_json,
    ];
    foreach ($marketing_values as $k => $val) {
        $data[$k] = $val;
    }
    $wpdb->insert($tabla, $data);
});

// Fallback: marcar compra cuando el gateway no dispara thankyou (p.ej. redirecciones externas)
add_action('woocommerce_payment_complete', function($order_id){
    if (!$order_id) return; $order = wc_get_order($order_id); if (!$order) return;
    global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
    // Evitar duplicados
    $exists = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabla WHERE order_id = %d AND tipo = 'purchase'", $order_id));
    if ($exists > 0) return;
    $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
    if (!$wc_session && method_exists($order, 'get_meta')) { $wc_session = sanitize_text_field($order->get_meta('_reu_wc_session_id')); }
    list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
    $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
    $fuente_calc = reu_classify_fuente_from_params($context_primary);
    // Detalle artÃ­culos
    $items_detail_json = '';
    try {
        $items_arr = [];
        foreach ($order->get_items() as $item) {
            $qty = (int)$item->get_quantity();
            $tot = (float)$item->get_total();
            $unit = $qty>0 ? ($tot/$qty) : 0.0;
            $items_arr[] = [ 'name'=>wp_strip_all_tags($item->get_name()), 'qty'=>$qty, 'unit_price'=>round($unit,2), 'line_total'=>round($tot,2) ];
        }
        if ($items_arr) { $items_detail_json = wp_json_encode($items_arr); }
    } catch (\Throwable $e) {}
    $data = [
        'fecha'           => current_time('mysql'),
        'tipo'            => 'purchase',
        'selector'        => 'order_received',
        'nombre_etiqueta' => 'Pedido completado',
        'pagina'          => esc_url_raw(home_url($_SERVER['REQUEST_URI'] ?? '/')),
        'wc_session_id'   => $wc_session,
        'order_id'        => $order_id,
        'items_count'     => count($order->get_items()),
        'cart_total'      => floatval($order->get_total()),
        'fuente'          => $fuente_calc,
        'dispositivo'     => reu_detect_device_from_ua($_SERVER['HTTP_USER_AGENT'] ?? ''),
        'ip'              => $_SERVER['REMOTE_ADDR'] ?? '',
        'user_agent'      => $_SERVER['HTTP_USER_AGENT'] ?? '',
        'items_detail'    => $items_detail_json,
    ];
    foreach ($marketing_values as $k => $val) {
        $data[$k] = $val;
    }
    $wpdb->insert($tabla, $data);
});

// Fallback adicional: cuando el estado cambia a completed sin thankyou
add_action('woocommerce_order_status_completed', function($order_id){
    if (!$order_id) return;
    global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
    $exists = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabla WHERE order_id = %d AND tipo = 'purchase'", $order_id));
    if ($exists > 0) return;
    // Delegar en el hook payment_complete para generar el log
    do_action('woocommerce_payment_complete', $order_id);
});

// TambiÃ©n cuando el estado pasa a "processing" (pagado pero en preparaciÃ³n)
add_action('woocommerce_order_status_processing', function($order_id){
    if (!$order_id) return;
    global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
    $exists = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabla WHERE order_id = %d AND tipo = 'purchase'", $order_id));
    if ($exists > 0) return;
    do_action('woocommerce_payment_complete', $order_id);
});

// AÃ±adir al carrito (incluye AJAX). Registramos sin usar reu_log_event para no interferir con respuestas AJAX.
add_action('woocommerce_add_to_cart', function($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data){
    try {
        global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
        $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
        // Selector normalizado para consolidaciÃ³n
        $selector = 'add_to_cart_' . (int)$product_id;
        // AtribuciÃ³n usando Ãºltimo toque o seÃ±al reciente
        list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
        $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
        $fuente_calc = reu_classify_fuente_from_params($context_primary);
        // MÃ©tricas carrito
        $items = (function_exists('WC') && WC()->cart) ? intval(WC()->cart->get_cart_contents_count()) : max(1, (int)$quantity);
        $total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            try {
                WC()->cart->calculate_totals();
                $totals = WC()->cart->get_totals();
                $total = isset($totals['total']) ? (float)$totals['total'] : (float) WC()->cart->get_cart_contents_total();
            } catch (\Throwable $e) { $total = (float) WC()->cart->get_cart_contents_total(); }
        }
        // Detalle de carrito
        $items_detail_json = '';
        if (function_exists('WC') && WC()->cart) {
            try {
                $cart = WC()->cart->get_cart();
                $items_arr = [];
                foreach ($cart as $ci) {
                    $prod = $ci['data'];
                    $name = method_exists($prod, 'get_name') ? $prod->get_name() : '';
                    $qty  = isset($ci['quantity']) ? (int)$ci['quantity'] : 1;
                    $line_total = isset($ci['line_total']) ? (float)$ci['line_total'] : 0.0;
                    $unit = $qty > 0 ? ($line_total / $qty) : 0.0;
                    $items_arr[] = [
                        'name' => wp_strip_all_tags($name),
                        'qty'  => $qty,
                        'unit_price' => round($unit, 2),
                        'line_total' => round((float)$line_total, 2),
                    ];
                }
                if ($items_arr) { $items_detail_json = wp_json_encode($items_arr); }
            } catch (\Throwable $e) {}
        }
        // PÃ¡gina: mejor el permalink del producto que el endpoint wc-ajax
        $pagina = function_exists('get_permalink') ? esc_url_raw(get_permalink($product_id)) : (isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url($_SERVER['REQUEST_URI'])) : '');
        $selector = 'add_to_cart_' . (int)$product_id;
        $nombre = function_exists('get_the_title') ? get_the_title($product_id) : 'AÃ±adir al carrito';
        // De-dup por lock transitorio para evitar condiciones de carrera (AJAX simultÃ¡neo)
        $lock_key = 'reu_atc_lock_' . md5($wc_session . '|' . $selector);
        $now_ts = current_time('timestamp');
        // Ãšltimo evento para esta sesiÃ³n/producto
        $last = $wpdb->get_row($wpdb->prepare("SELECT id, fecha, items_count, cart_total FROM $tabla WHERE wc_session_id = %s AND tipo = 'add_to_cart' AND selector = %s ORDER BY id DESC LIMIT 1", $wc_session, $selector));
        $last_ts = $last ? strtotime($last->fecha) : 0;
        $stale_last = ($last_ts ? (($now_ts - $last_ts) > 5) : false);
        $transition_new = false;
        if ($last) {
            $transition_new = ((intval($last->items_count) === 0 || round((float)$last->cart_total,2) == 0.0) && ($items > 0 || round((float)$total,2) > 0));
        }
        $locked_val = get_transient($lock_key);
        if ($locked_val) {
            // Ver si es realmente el mismo evento (AJAX duplicado) o una acciÃ³n nueva
        $target_row = $last ?: $wpdb->get_row($wpdb->prepare("SELECT id, items_count, cart_total FROM $tabla WHERE wc_session_id = %s AND tipo='add_to_cart' AND selector=%s ORDER BY id DESC LIMIT 1", $wc_session, $selector));
            $same_counts_lock = $target_row ? (intval($target_row->items_count) === intval($items)) : false;
            $same_total_lock  = $target_row ? (round((float)$target_row->cart_total, 2) === round((float)$total, 2)) : false;
            if ($target_row && $same_counts_lock && $same_total_lock && !$transition_new && !$stale_last) {
                $wpdb->update($tabla, [
                    'fecha' => current_time('mysql'),
                    'items_count' => $items,
                    'cart_total' => $total,
                    'items_detail' => $items_detail_json,
                ], [ 'id' => (int)$target_row->id ]);
                return;
            }
            // De lo contrario, tratamos como una acciÃ³n nueva (el lock se sobrescribirÃ¡ mÃ¡s abajo)
        }
        set_transient($lock_key, 'PENDING', 1);

        // De-dup: evitar dobles registros instantÃ¡neos (AJAX + fallback, o doble disparo)
        if ($last) {
            $same_counts = (intval($last->items_count) === intval($items));
            $same_total  = (round((float)$last->cart_total, 2) === round((float)$total, 2));
            if ($last_ts && abs($now_ts - $last_ts) <= 1) {
                if ($same_counts && $same_total && !$transition_new) {
                    return; // descartar duplicado exacto en 1s
                } else {
                    if (!$transition_new) {
                        // Para evitar listas infinitas por doble llamada exacta con diferente orden, si cambia dentro de 1s pero no venimos de carrito vacÃ­o, dejamos continuar -> insertarÃ¡ nueva fila
                    }
                }
            }
        }

        $data = [
            'fecha'           => current_time('mysql'),
            'tipo'            => 'add_to_cart',
            'selector'        => $selector,
            'nombre_etiqueta' => $nombre,
            'pagina'          => $pagina,
            'wc_session_id'   => $wc_session,
            'items_count'     => $items,
            'cart_total'      => $total,
            'fuente'          => $fuente_calc,
            'dispositivo'     => reu_detect_device_from_ua($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'ip'              => $_SERVER['REMOTE_ADDR'] ?? '',
            'user_agent'      => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'items_detail'    => $items_detail_json,
        ];
        foreach ($marketing_values as $k => $val) {
            $data[$k] = $val;
        }
        $wpdb->insert($tabla, $data);
        // Establecer lock 1s con el id insertado para coalescer simultÃ¡neos
        if ($wpdb->insert_id) {
            set_transient($lock_key, (int)$wpdb->insert_id, 1);
            // Limpieza: conservar el evento mÃ¡s reciente en la ventana y eliminar anteriores
            $cutoff = date('Y-m-d H:i:s', current_time('timestamp') - 3);
            $dupes = $wpdb->get_results($wpdb->prepare(
                "SELECT id FROM $tabla WHERE wc_session_id = %s AND tipo='add_to_cart' AND selector = %s AND fecha >= %s ORDER BY id DESC",
                $wc_session, $selector, $cutoff
            ));
            if ($dupes && count($dupes) > 1) {
                $keep_id = (int)$dupes[0]->id; // mÃ¡s reciente
                $ids_to_delete = array_map(function($r){ return (int)$r->id; }, array_slice($dupes, 1));
                if (!empty($ids_to_delete)) {
                    $ids_str = implode(',', array_map('intval', $ids_to_delete));
                    $wpdb->query("DELETE FROM $tabla WHERE id IN ($ids_str)");
                }
            }
        }
        
    } catch (\Throwable $e) {
        // silencio para no romper AJAX
    }
}, 10, 6);

add_action('woocommerce_remove_cart_item', function($cart_item_key, $cart){
    if (function_exists('reu_get_wc_session_id')) {
        $wc_session = reu_get_wc_session_id();
        if ($wc_session) {
            set_transient('reu_last_wc_session_before_remove', $wc_session, 120);
        }
    }
}, 5, 2);

add_action('woocommerce_cart_item_removed', function($cart_item_key, $cart){
    try {
        global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
        $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
        if (empty($wc_session)) {
            $wc_session = get_transient('reu_last_wc_session_before_remove');
        }
        if (empty($wc_session)) {
            return;
        }
        $cart_item = isset($cart->removed_cart_contents[$cart_item_key]) ? $cart->removed_cart_contents[$cart_item_key] : null;
        $product_id = $cart_item ? (isset($cart_item['product_id']) ? (int)$cart_item['product_id'] : 0) : 0;
        $product_name = $product_id && function_exists('get_the_title') ? get_the_title($product_id) : '';
        $selector = 'eliminar_producto_carrito';
        $nombre = $product_name ? $product_name : 'Eliminar del carrito';
        list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
        $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
        $fuente_calc = reu_classify_fuente_from_params($context_primary);
        $items = (function_exists('WC') && WC()->cart) ? intval(WC()->cart->get_cart_contents_count()) : 0;
        $total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            try {
                WC()->cart->calculate_totals();
                $totals = WC()->cart->get_totals();
                $total = isset($totals['total']) ? (float)$totals['total'] : (float) WC()->cart->get_cart_contents_total();
            } catch (\Throwable $e) { $total = (float) WC()->cart->get_cart_contents_total(); }
        }
        $items_detail_json = '';
        if (function_exists('WC') && WC()->cart) {
            try {
                $cart_data = WC()->cart->get_cart();
                $items_arr = [];
                foreach ($cart_data as $ci) {
                    $prod = $ci['data'];
                    $name = method_exists($prod, 'get_name') ? $prod->get_name() : '';
                    $qty  = isset($ci['quantity']) ? (int)$ci['quantity'] : 1;
                    $line_total = isset($ci['line_total']) ? (float)$ci['line_total'] : 0.0;
                    $unit = $qty > 0 ? ($line_total / $qty) : 0.0;
                    $items_arr[] = ['name' => wp_strip_all_tags($name), 'qty'  => $qty, 'unit_price' => round($unit, 2), 'line_total' => round((float)$line_total, 2)];
                }
                if ($items_arr) { $items_detail_json = wp_json_encode($items_arr); }
            } catch (\Throwable $e) {}
        }
        $pagina = $product_id && function_exists('get_permalink') ? esc_url_raw(get_permalink($product_id)) : (isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url($_SERVER['REQUEST_URI'])) : '');
        $data = ['fecha' => current_time('mysql'), 'tipo' => 'cart_item_removed', 'selector' => $selector, 'nombre_etiqueta' => $nombre, 'pagina' => $pagina, 'wc_session_id' => $wc_session, 'items_count' => $items, 'cart_total' => $total, 'fuente' => $fuente_calc, 'dispositivo' => reu_detect_device_from_ua($_SERVER['HTTP_USER_AGENT'] ?? ''), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '', 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '', 'items_detail' => $items_detail_json];
        foreach ($marketing_values as $k => $val) { $data[$k] = $val; }
        $wpdb->insert($tabla, $data);
    } catch (\Throwable $e) {}
}, 10, 2);

add_action('woocommerce_after_cart_item_quantity_update', function($cart_item_key, $quantity, $old_quantity, $cart){
    try {
        if ($quantity === $old_quantity) return;
        global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
        $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
        $cart_item = isset($cart->cart_contents[$cart_item_key]) ? $cart->cart_contents[$cart_item_key] : null;
        $product_id = $cart_item ? (isset($cart_item['product_id']) ? (int)$cart_item['product_id'] : 0) : 0;
        $product_name = $product_id && function_exists('get_the_title') ? get_the_title($product_id) : '';
        $selector = 'actualizar_cantidad_carrito';
        $nombre = $product_name ? $product_name . ' (cantidad: ' . $old_quantity . ' â†’ ' . $quantity . ')' : 'Actualizar cantidad';
        list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
        $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
        $fuente_calc = reu_classify_fuente_from_params($context_primary);
        $items = (function_exists('WC') && WC()->cart) ? intval(WC()->cart->get_cart_contents_count()) : 0;
        $total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            try {
                WC()->cart->calculate_totals();
                $totals = WC()->cart->get_totals();
                $total = isset($totals['total']) ? (float)$totals['total'] : (float) WC()->cart->get_cart_contents_total();
            } catch (\Throwable $e) { $total = (float) WC()->cart->get_cart_contents_total(); }
        }
        $items_detail_json = '';
        if (function_exists('WC') && WC()->cart) {
            try {
                $cart_data = WC()->cart->get_cart();
                $items_arr = [];
                foreach ($cart_data as $ci) {
                    $prod = $ci['data'];
                    $name = method_exists($prod, 'get_name') ? $prod->get_name() : '';
                    $qty  = isset($ci['quantity']) ? (int)$ci['quantity'] : 1;
                    $line_total = isset($ci['line_total']) ? (float)$ci['line_total'] : 0.0;
                    $unit = $qty > 0 ? ($line_total / $qty) : 0.0;
                    $items_arr[] = ['name' => wp_strip_all_tags($name), 'qty'  => $qty, 'unit_price' => round($unit, 2), 'line_total' => round((float)$line_total, 2)];
                }
                if ($items_arr) { $items_detail_json = wp_json_encode($items_arr); }
            } catch (\Throwable $e) {}
        }
        $pagina = $product_id && function_exists('get_permalink') ? esc_url_raw(get_permalink($product_id)) : (isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url($_SERVER['REQUEST_URI'])) : '');
        $data = ['fecha' => current_time('mysql'), 'tipo' => 'cart_quantity_updated', 'selector' => $selector, 'nombre_etiqueta' => $nombre, 'pagina' => $pagina, 'wc_session_id' => $wc_session, 'items_count' => $items, 'cart_total' => $total, 'fuente' => $fuente_calc, 'dispositivo' => reu_detect_device_from_ua($_SERVER['HTTP_USER_AGENT'] ?? ''), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '', 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '', 'items_detail' => $items_detail_json];
        foreach ($marketing_values as $k => $val) { $data[$k] = $val; }
        $wpdb->insert($tabla, $data);
    } catch (\Throwable $e) {}
}, 10, 4);

add_action('woocommerce_cart_emptied', function(){
    try {
        global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
        $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
        list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
        $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
        $fuente_calc = reu_classify_fuente_from_params($context_primary);
        $data = ['fecha' => current_time('mysql'), 'tipo' => 'cart_emptied', 'selector' => 'vaciar_carrito', 'nombre_etiqueta' => 'Vaciar carrito', 'pagina' => isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url($_SERVER['REQUEST_URI'])) : '', 'wc_session_id' => $wc_session, 'items_count' => 0, 'cart_total' => 0, 'fuente' => $fuente_calc, 'dispositivo' => reu_detect_device_from_ua($_SERVER['HTTP_USER_AGENT'] ?? ''), 'ip' => $_SERVER['REMOTE_ADDR'] ?? '', 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '', 'items_detail' => ''];
        foreach ($marketing_values as $k => $val) { $data[$k] = $val; }
        $wpdb->insert($tabla, $data);
    } catch (\Throwable $e) {}
});

add_action('woocommerce_applied_coupon', function($coupon_code){
    try {
        global $wpdb; $tabla = $wpdb->prefix . 'registro_eventos_log';
        $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
        $is_checkout = function_exists('is_checkout') ? is_checkout() : false;
        $is_cart = function_exists('is_cart') ? is_cart() : false;

        if (!$is_checkout && !$is_cart && function_exists('WC')) {
            $checkout_page_id = wc_get_page_id('checkout');
            $cart_page_id = wc_get_page_id('cart');
            $current_page_id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
            if ($checkout_page_id > 0 && $current_page_id === $checkout_page_id) {
                $is_checkout = true;
            } elseif ($cart_page_id > 0 && $current_page_id === $cart_page_id) {
                $is_cart = true;
            }
        }

        if (!$is_checkout && !$is_cart) {
            $referer = $_SERVER['HTTP_REFERER'] ?? '';
            if (function_exists('WC')) {
                $checkout_url = wc_get_checkout_url();
                $cart_url = wc_get_cart_url();
                if ($checkout_url && strpos($referer, $checkout_url) !== false) {
                    $is_checkout = true;
                } elseif ($cart_url && strpos($referer, $cart_url) !== false) {
                    $is_cart = true;
                }
            }
        }

        if (!$is_checkout && !$is_cart && isset($_POST['woocommerce-process-checkout-nonce'])) {
            $is_checkout = true;
        }

        $selector = $is_checkout ? 'aplicar_cupon_checkout' : 'aplicar_cupon_carrito';
        $tipo = $is_checkout ? 'coupon_applied_checkout' : 'coupon_applied_cart';
        $nombre = ($is_checkout ? 'Cupón aplicado (Checkout): ' : 'Cupón aplicado (Carrito): ') . strtoupper((string)$coupon_code);

        list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
        $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
        $fuente_calc = reu_classify_fuente_from_params($context_primary);

        $items = (function_exists('WC') && WC()->cart) ? intval(WC()->cart->get_cart_contents_count()) : 0;
        $total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            try {
                WC()->cart->calculate_totals();
                $totals = WC()->cart->get_totals();
                $total = isset($totals['total']) ? (float)$totals['total'] : (float) WC()->cart->get_cart_contents_total();
            } catch (\Throwable $e) {
                $total = (function_exists('WC') && WC()->cart) ? (float) WC()->cart->get_cart_contents_total() : 0.0;
            }
        }

        $items_detail_json = '';
        if (function_exists('WC') && WC()->cart) {
            try {
                $cart_data = WC()->cart->get_cart();
                $items_arr = [];
                foreach ($cart_data as $ci) {
                    $prod = $ci['data'];
                    $name = method_exists($prod, 'get_name') ? $prod->get_name() : '';
                    $qty  = isset($ci['quantity']) ? (int)$ci['quantity'] : 1;
                    $line_subtotal = isset($ci['line_subtotal']) ? (float)$ci['line_subtotal'] : 0.0;
                    $line_total = isset($ci['line_total']) ? (float)$ci['line_total'] : 0.0;
                    $unit_price = $qty > 0 ? ($line_subtotal / $qty) : 0.0;
                    $unit_price_discounted = $qty > 0 ? ($line_total / $qty) : 0.0;
                    $discount = $line_subtotal - $line_total;
                    $items_arr[] = [
                        'name' => wp_strip_all_tags($name),
                        'qty'  => $qty,
                        'unit_price' => round($unit_price, 2),
                        'unit_price_discounted' => round($unit_price_discounted, 2),
                        'line_subtotal' => round($line_subtotal, 2),
                        'line_total' => round($line_total, 2),
                        'discount' => round($discount, 2),
                    ];
                }
                if ($items_arr) {
                    $items_detail_json = wp_json_encode($items_arr);
                }
            } catch (\Throwable $e) {}
        }

        $pagina = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url($_SERVER['REQUEST_URI'])) : '';
        $data = [
            'fecha'           => current_time('mysql'),
            'tipo'            => $tipo,
            'selector'        => $selector,
            'nombre_etiqueta' => $nombre,
            'pagina'          => $pagina,
            'wc_session_id'   => $wc_session,
            'items_count'     => $items,
            'cart_total'      => $total,
            'fuente'          => $fuente_calc,
            'dispositivo'     => reu_detect_device_from_ua($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'ip'              => reu_get_client_ip(),
            'user_agent'      => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'items_detail'    => $items_detail_json,
        ];
        foreach ($marketing_values as $k => $val) {
            $data[$k] = $val;
        }
        $wpdb->insert($tabla, $data);
    } catch (\Throwable $e) {}
}, 10, 1);

add_action('woocommerce_removed_coupon', function($coupon_code){
    try {
        global $wpdb;
        $tabla = $wpdb->prefix . 'registro_eventos_log';
        $wc_session = function_exists('reu_get_wc_session_id') ? reu_get_wc_session_id() : '';
        $is_checkout = function_exists('is_checkout') ? is_checkout() : false;
        $is_cart = function_exists('is_cart') ? is_cart() : false;

        if (!$is_checkout && !$is_cart && function_exists('WC')) {
            $checkout_page_id = wc_get_page_id('checkout');
            $cart_page_id = wc_get_page_id('cart');
            $current_page_id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
            if ($checkout_page_id > 0 && $current_page_id === $checkout_page_id) {
                $is_checkout = true;
            } elseif ($cart_page_id > 0 && $current_page_id === $cart_page_id) {
                $is_cart = true;
            }
        }

        if (!$is_checkout && !$is_cart) {
            $referer = $_SERVER['HTTP_REFERER'] ?? '';
            if (function_exists('WC')) {
                $checkout_url = wc_get_checkout_url();
                $cart_url = wc_get_cart_url();
                if ($checkout_url && strpos($referer, $checkout_url) !== false) {
                    $is_checkout = true;
                } elseif ($cart_url && strpos($referer, $cart_url) !== false) {
                    $is_cart = true;
                }
            }
        }

        if (!$is_checkout && !$is_cart && isset($_POST['woocommerce-process-checkout-nonce'])) {
            $is_checkout = true;
        }

        $selector = $is_checkout ? 'eliminar_cupon_checkout' : 'eliminar_cupon_carrito';
        $tipo = $is_checkout ? 'coupon_removed_checkout' : 'coupon_removed_cart';
        $nombre = ($is_checkout ? 'Cupón eliminado (Checkout): ' : 'Cupón eliminado (Carrito): ') . strtoupper((string)$coupon_code);

        list($context_primary, $context_secondary) = reu_build_marketing_context($wc_session);
        $marketing_values = reu_prepare_marketing_values($context_primary, $context_secondary);
        $fuente_calc = reu_classify_fuente_from_params($context_primary);

        $items = (function_exists('WC') && WC()->cart) ? intval(WC()->cart->get_cart_contents_count()) : 0;
        $total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            try {
                WC()->cart->calculate_totals();
                $totals = WC()->cart->get_totals();
                $total = isset($totals['total']) ? (float)$totals['total'] : (float) WC()->cart->get_cart_contents_total();
            } catch (\Throwable $e) {
                $total = (function_exists('WC') && WC()->cart) ? (float) WC()->cart->get_cart_contents_total() : 0.0;
            }
        }

        $items_detail_json = '';
        if (function_exists('WC') && WC()->cart) {
            try {
                $cart_data = WC()->cart->get_cart();
                $items_arr = [];
                foreach ($cart_data as $ci) {
                    $prod = $ci['data'];
                    $name = method_exists($prod, 'get_name') ? $prod->get_name() : '';
                    $qty  = isset($ci['quantity']) ? (int)$ci['quantity'] : 1;
                    $line_subtotal = isset($ci['line_subtotal']) ? (float)$ci['line_subtotal'] : 0.0;
                    $line_total = isset($ci['line_total']) ? (float)$ci['line_total'] : 0.0;
                    $unit_price = $qty > 0 ? ($line_subtotal / $qty) : 0.0;
                    $unit_price_discounted = $qty > 0 ? ($line_total / $qty) : 0.0;
                    $discount = $line_subtotal - $line_total;
                    $items_arr[] = [
                        'name' => wp_strip_all_tags($name),
                        'qty'  => $qty,
                        'unit_price' => round($unit_price, 2),
                        'unit_price_discounted' => round($unit_price_discounted, 2),
                        'line_subtotal' => round($line_subtotal, 2),
                        'line_total' => round($line_total, 2),
                        'discount' => round($discount, 2),
                    ];
                }
                if ($items_arr) {
                    $items_detail_json = wp_json_encode($items_arr);
                }
            } catch (\Throwable $e) {}
        }

        $pagina = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url($_SERVER['REQUEST_URI'])) : '';
        $data = [
            'fecha'           => current_time('mysql'),
            'tipo'            => $tipo,
            'selector'        => $selector,
            'nombre_etiqueta' => $nombre,
            'pagina'          => $pagina,
            'wc_session_id'   => $wc_session,
            'items_count'     => $items,
            'cart_total'      => $total,
            'fuente'          => $fuente_calc,
            'dispositivo'     => reu_detect_device_from_ua($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'ip'              => reu_get_client_ip(),
            'user_agent'      => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'items_detail'    => $items_detail_json,
        ];
        foreach ($marketing_values as $k => $val) {
            $data[$k] = $val;
        }
        $wpdb->insert($tabla, $data);
    } catch (\Throwable $e) {}
}, 10, 1);
