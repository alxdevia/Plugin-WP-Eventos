<?php
// includes/woo-embudo.php

function reu_parse_date_range_woo() {
    $today = date('Y-m-d', current_time('timestamp'));
    $inicio = isset($_GET['filtro_inicio']) ? sanitize_text_field($_GET['filtro_inicio']) : '';
    $fin    = isset($_GET['filtro_fin'])    ? sanitize_text_field($_GET['filtro_fin'])    : '';
    $fecha  = isset($_GET['filtro_fecha'])  ? sanitize_text_field($_GET['filtro_fecha'])  : '';
    if ($fecha !== '') {
        return [$fecha . ' 00:00:00', date('Y-m-d', strtotime($fecha.' +1 day')) . ' 00:00:00', $fecha, '', ''];
    }
    if ($inicio !== '' || $fin !== '') {
        if ($inicio === '' && $fin !== '') $inicio = $fin;
        if ($fin === '' && $inicio !== '') $fin = $inicio;
        return [$inicio.' 00:00:00', date('Y-m-d', strtotime($fin.' +1 day')) . ' 00:00:00', '', $inicio, $fin];
    }
    return [$today.' 00:00:00', date('Y-m-d', strtotime($today.' +1 day')) . ' 00:00:00', $today, '', ''];
}

if (!function_exists('reu_woo_get_row_value')) {
    function reu_woo_get_row_value($row, $key) {
        if (is_array($row)) {
            return isset($row[$key]) ? $row[$key] : '';
        }
        return isset($row->$key) ? $row->$key : '';
    }
}

if (!function_exists('reu_woo_compute_fuente_from_row')) {
    function reu_woo_compute_fuente_from_row($row) {
        $base = trim((string)reu_woo_get_row_value($row, 'fuente'));
        $params = [
            'utm_source'   => reu_woo_get_row_value($row, 'utm_source'),
            'utm_medium'   => reu_woo_get_row_value($row, 'utm_medium'),
            'utm_campaign' => reu_woo_get_row_value($row, 'utm_campaign'),
            'utm_content'  => reu_woo_get_row_value($row, 'utm_content'),
            'utm_term'     => reu_woo_get_row_value($row, 'utm_term'),
            'gclid'        => reu_woo_get_row_value($row, 'gclid'),
            'gbraid'       => reu_woo_get_row_value($row, 'gbraid'),
            'gad_campaignid'=> reu_woo_get_row_value($row, 'gad_campaignid'),
            'gad_source'   => reu_woo_get_row_value($row, 'gad_source'),
        ];
        $has_params = false;
        foreach ($params as $val) {
            if (!empty($val)) { $has_params = true; break; }
        }
        if ($base === '' && !$has_params) {
            return 'directo';
        }
        if ($base === '' || strtolower($base) === 'directo' || strtolower($base) === 'organico') {
            if (function_exists('reu_classify_fuente_from_params')) {
                $derived = reu_classify_fuente_from_params($params);
                if (!empty($derived)) {
                    $base = $derived;
                } elseif (!empty($params['utm_source'])) {
                    $base = $params['utm_source'];
                }
            } elseif (!empty($params['utm_source'])) {
                $base = $params['utm_source'];
            }
        }
        if ($base === '') {
            $base = 'directo';
        }
        return $base;
    }
}

if (!function_exists('reu_woo_get_last_event_row')) {
    function reu_woo_get_last_event_row($wc_session, $start, $end) {
        if (!$wc_session) { return null; }
        global $wpdb;
        $tabla = $wpdb->prefix . 'registro_eventos_log';
        return $wpdb->get_row($wpdb->prepare(
            "SELECT fecha,tipo,selector,fuente,utm_source,utm_medium,utm_campaign,utm_content,utm_term,gclid,gbraid,gad_campaignid,gad_source FROM $tabla WHERE wc_session_id = %s AND fecha >= %s AND fecha < %s ORDER BY fecha DESC LIMIT 1",
            $wc_session,
            $start,
            $end
        ));
    }
}

if (!function_exists('reu_woo_action_label')) {
    function reu_woo_action_label($tipo, $selector = '') {
        $selector = (string) $selector;
        if ($tipo === 'add_to_cart' || strpos($selector, 'add_to_cart_') === 0 || strpos($selector, 'single_add_to_cart_') === 0) {
            if (strpos($selector, 'single_add_to_cart_') === 0) {
                return 'Anadir al carrito (Ficha)';
            }
            if (strpos($selector, 'add_to_cart_') === 0) {
                return 'Anadir al carrito (Listado)';
            }
            return 'Anadir al carrito';
        }
        $map = [
            'view_cart'               => 'Ver carrito',
            'checkout_start'          => 'Finalizar compra',
            'checkout_complete'       => 'Finalizar checkout',
            'purchase'                => 'Pedido completado',
            'cart_item_removed'       => 'Eliminar producto (Carrito)',
            'cart_quantity_updated'   => 'Actualizar cantidad (Carrito)',
            'cart_emptied'            => 'Vaciar carrito',
            'coupon_applied_checkout' => 'Cupon aplicado (Checkout)',
            'coupon_applied_cart'     => 'Cupon aplicado (Carrito)',
            'coupon_removed_checkout' => 'Cupon eliminado (Checkout)',
            'coupon_removed_cart'     => 'Cupon eliminado (Carrito)',
        ];
        if (isset($map[$tipo])) {
            return $map[$tipo];
        }
        if ($tipo !== '') {
            return ucwords(str_replace('_', ' ', $tipo));
        }
        return 'Accion';
    }
}

function reu_woo_embudo_page() {
    global $wpdb; $tabla = $wpdb->prefix.'registro_eventos_log';
    list($start, $end, $fecha_filtro, $filtro_inicio, $filtro_fin) = reu_parse_date_range_woo();

    // Paginacion simple con selector
    $pagina_actual = max(1, intval($_GET['paged'] ?? 1));
    $por_pagina = 20;
    $per_page_req = isset($_GET['per_page']) ? intval($_GET['per_page']) : 20;
    if (in_array($per_page_req, [20,50,100], true)) $por_pagina = $per_page_req;
    $offset = ($pagina_actual - 1) * $por_pagina;

    $where = "WHERE fecha >= %s AND fecha < %s AND wc_session_id <> '' AND tipo IN ('add_to_cart','view_cart','checkout_start','checkout_complete','purchase')";
    $where_base = "WHERE fecha >= %s AND fecha < %s AND wc_session_id <> ''";
    $params = [$start, $end];

    $filtro_fuente = isset($_GET['filtro_fuente']) ? sanitize_text_field($_GET['filtro_fuente']) : '';
    // Filtro opcional por sesion (wc_session_id)
    $filtro_wc_session = isset($_GET['filtro_wc_session']) ? sanitize_text_field($_GET['filtro_wc_session']) : '';
    if ($filtro_wc_session !== '') { $where .= ' AND wc_session_id = %s'; $where_base .= ' AND wc_session_id = %s'; $params[] = $filtro_wc_session; }

    // Conteo total de sesiones (respetando filtro de fuente si aplica)
    if ($filtro_fuente !== '') {
        $total_sql = "SELECT COUNT(*) FROM (
            SELECT wc_session_id,
                   SUBSTRING_INDEX(
                     GROUP_CONCAT(
                       CASE WHEN COALESCE(NULLIF(fuente,''), NULLIF(utm_source,'')) IS NULL OR COALESCE(NULLIF(fuente,''), NULLIF(utm_source,'')) = ''
                            THEN 'directo'
                            ELSE COALESCE(NULLIF(fuente,''), NULLIF(utm_source,''))
                       END ORDER BY fecha DESC SEPARATOR '||'
                     ), '||', 1) as fuente_touch
            FROM $tabla $where
            GROUP BY wc_session_id
            HAVING fuente_touch = %s
        ) t";
        $total_registros = (int)$wpdb->get_var($wpdb->prepare($total_sql, array_merge($params, [$filtro_fuente])));
    } else {
        $total_sql = "SELECT COUNT(*) FROM (SELECT wc_session_id FROM $tabla $where GROUP BY wc_session_id) t";
        $total_registros = (int)$wpdb->get_var($wpdb->prepare($total_sql, $params));
    }

    // Datos agrupados por Sesi&oacute;n
    $sql = "
        SELECT wc_session_id,
               SUBSTRING_INDEX(
                 GROUP_CONCAT(
                   CASE WHEN COALESCE(NULLIF(fuente,''), NULLIF(utm_source,'')) IS NULL OR COALESCE(NULLIF(fuente,''), NULLIF(utm_source,'')) = ''
                        THEN 'directo'
                        ELSE COALESCE(NULLIF(fuente,''), NULLIF(utm_source,''))
                   END ORDER BY fecha DESC SEPARATOR '||'
                 ), '||', 1) as fuente_touch,
               SUBSTRING_INDEX(
                 GROUP_CONCAT(
                   CASE WHEN NULLIF(dispositivo,'') IS NULL THEN NULL ELSE dispositivo END
                   ORDER BY fecha ASC SEPARATOR '||'
                 ), '||', 1) as device_first,
               MAX(order_id) as order_id,
               MAX(items_count) as items_count,
               MAX(cart_total) as cart_total,
               MAX(fecha) as last_activity,
               SUM(CASE WHEN tipo='add_to_cart' THEN 1 ELSE 0 END) as v_add,
               SUM(CASE WHEN tipo='view_cart' THEN 1 ELSE 0 END) as v_cart,
               SUM(CASE WHEN tipo='checkout_start' THEN 1 ELSE 0 END) as v_checkout,
               SUM(CASE WHEN tipo IN ('checkout_complete','purchase') THEN 1 ELSE 0 END) as v_order,
               MAX(CASE WHEN utm_source <> '' OR utm_medium <> '' OR utm_campaign <> '' OR utm_content <> '' OR utm_term <> '' OR gclid <> '' OR gbraid <> '' OR gad_campaignid <> '' OR gad_source <> '' THEN 1 ELSE 0 END) as has_source_meta
        FROM $tabla
        $where
        GROUP BY wc_session_id
        HAVING 1=1" . ($filtro_fuente !== '' ? " AND fuente_touch = %s" : "") . "
        ORDER BY last_activity DESC
        LIMIT %d OFFSET %d
    ";
    $rows = $wpdb->get_results($wpdb->prepare($sql, $filtro_fuente !== '' ? array_merge($params, [$filtro_fuente, $por_pagina, $offset]) : array_merge($params, [$por_pagina, $offset])));
    if ($rows) {
        foreach ($rows as $r) {
            $last_row = reu_woo_get_last_event_row($r->wc_session_id, $start, $end);
            if ($last_row) {
                $r->fuente_touch = reu_woo_compute_fuente_from_row($last_row);
                $r->fuente_row = $last_row;
            }
        }
    }

    $base_url = remove_query_arg('paged');
    $base_url = add_query_arg([
        'filtro_fecha'  => $fecha_filtro,
        'filtro_inicio' => $filtro_inicio,
        'filtro_fin'    => $filtro_fin,
        'filtro_fuente' => $filtro_fuente,
        'filtro_wc_session' => $filtro_wc_session,
        'per_page'      => $por_pagina,
        'page'          => 'reu_woo_embudo'
    ], $base_url);
    $total_paginas = max(1, ceil($total_registros / $por_pagina));

    // Vista de detalle de articulos de un pedido concreto
    $detalle_items = isset($_GET['detalle_items']) ? sanitize_text_field($_GET['detalle_items']) : '';
    $order_view_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
    $event_view_id = isset($_GET['event_id']) ? intval($_GET['event_id']) : 0;
    if ($detalle_items && ($order_view_id > 0 || $event_view_id > 0)) {
        echo '<div class="wrap">';
        echo '<h1>WooCommerce - Artículos del pedido</h1>';
        // Enlace para volver al detalle de sesión si venimos de él
        $back_args = ['page'=>'reu_woo_embudo'];
        if (isset($_GET['filtro_wc_session'])) { $back_args['detalle'] = '1'; $back_args['filtro_wc_session'] = sanitize_text_field($_GET['filtro_wc_session']); }
        if ($filtro_inicio || $filtro_fin) { $back_args['filtro_inicio']=$filtro_inicio; $back_args['filtro_fin']=$filtro_fin; }
        else if ($fecha_filtro) { $back_args['filtro_fecha']=$fecha_filtro; }
        echo '<p><a class="button" href="'.esc_url(add_query_arg($back_args, admin_url('admin.php'))).'">« Volver</a></p>';
        echo '<table class="widefat striped" id="tabla_eventos">';
        echo '<thead><tr>';
        echo '<th>Producto</th><th>Cantidad</th><th>Precio</th><th>Subtotal</th><th>Total</th>';
        echo '</tr></thead><tbody>';
        $currency = 'EUR';
        $subtotal_sum = 0.0; $total_sum = 0.0;
        if ($order_view_id > 0 && function_exists('wc_get_order')) {
            $order = wc_get_order($order_view_id);
            if ($order) {
                $currency = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol($order->get_currency()) : $currency;
                foreach ($order->get_items() as $item) {
                    $qty = intval($item->get_quantity());
                    $total = floatval($item->get_total());
                    $subtotal = floatval($item->get_subtotal());
                    $unit = $qty > 0 ? ($total / $qty) : 0;
                    $subtotal_sum += $subtotal; $total_sum += $total;
                    echo '<tr>';
                    echo '<td class="col-ellipsis" title="'.esc_attr(wp_strip_all_tags($item->get_name())).'">'.esc_html(wp_strip_all_tags($item->get_name())).'</td>';
                    echo '<td>'.esc_html($qty).'</td>';
                    echo '<td>'.esc_html(number_format($unit,2)).' '.esc_html($currency).'</td>';
                    echo '<td>'.esc_html(number_format($subtotal,2)).' '.esc_html($currency).'</td>';
                    echo '<td>'.esc_html(number_format($total,2)).' '.esc_html($currency).'</td>';
                    echo '</tr>';
                }
            }
        } elseif ($event_view_id > 0) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT items_detail FROM $tabla WHERE id = %d", $event_view_id));
            $json = $row ? $row->items_detail : '';
            if (!$json) {
                // Buscar el ultimo items_detail no vacío de la sesión en el rango.
                // Usar $where_base (sin filtrar por tipo) para poder recuperar items_detail aunque el evento actual no pertenezca a los tipos del embudo.
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT items_detail FROM $tabla $where_base AND wc_session_id = %s AND items_detail <> '' ORDER BY fecha DESC LIMIT 1",
                    array_merge($params, [$filtro_wc_session])
                ));
                $json = $row ? $row->items_detail : '';
            }
            $arr = $json ? json_decode($json, true) : [];
            if (is_array($arr)) {
                foreach ($arr as $it) {
                    $name = isset($it['name']) ? $it['name'] : '';
                    $qty  = isset($it['qty']) ? (int)$it['qty'] : 0;
                    $unit = isset($it['unit_price']) ? (float)$it['unit_price'] : 0.0;
                    $line = isset($it['line_total']) ? (float)$it['line_total'] : ($unit * $qty);
                    $subtotal_sum += $line; $total_sum += $line;
                    echo '<tr>';
                    echo '<td class="col-ellipsis" title="'.esc_attr($name).'">'.esc_html($name).'</td>';
                    echo '<td>'.esc_html($qty).'</td>';
                    echo '<td>'.esc_html(number_format($unit,2)).' '.esc_html($currency).'</td>';
                    echo '<td>'.esc_html(number_format($line,2)).' '.esc_html($currency).'</td>';
                    echo '<td>'.esc_html(number_format($line,2)).' '.esc_html($currency).'</td>';
                    echo '</tr>';
                }
            }
        }
        echo '</tbody></table>';

        // Totales
        echo '<div class="tablenav reu-tablenav-spaced">';
        echo '<div class="tablenav-info">';
        echo '<strong>Subtotal:</strong> '.esc_html(number_format($subtotal_sum,2)).' '.esc_html($currency).' · ';
        echo '<strong>Total:</strong> '.esc_html(number_format($total_sum,2)).' '.esc_html($currency);
        echo '</div></div>';
        echo '</div>';
        return;
    }

    $det_sess = isset($_GET['filtro_wc_session']) ? sanitize_text_field($_GET['filtro_wc_session']) : '';
    $detalle_fuente = isset($_GET['detalle_fuente']) ? sanitize_text_field($_GET['detalle_fuente']) : '';
    if ($detalle_fuente && $det_sess !== '') {
        echo '<div class="wrap">';
        echo '<h1>WooCommerce · Fuente / UTM</h1>';
        $back_args = ['page' => 'reu_woo_embudo'];
        if (isset($_GET['detalle']) && $_GET['detalle'] === '1') { $back_args['detalle'] = '1'; }
        $back_args['filtro_wc_session'] = $det_sess;
        if ($filtro_inicio || $filtro_fin) { $back_args['filtro_inicio'] = $filtro_inicio; $back_args['filtro_fin'] = $filtro_fin; }
        else if ($fecha_filtro) { $back_args['filtro_fecha'] = $fecha_filtro; }
        echo '<p><a class="button" href="'.esc_url(add_query_arg($back_args, admin_url('admin.php'))).'">« Volver</a></p>';

        $source_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT fecha,nombre_etiqueta,tipo,selector,fuente,utm_source,utm_medium,utm_campaign,utm_content,utm_term,gclid,gbraid,gad_campaignid,gad_source FROM $tabla $where_base AND wc_session_id = %s ORDER BY fecha ASC",
            array_merge($params, [$det_sess])
        ));

        if ($source_rows) {
        $last_row = end($source_rows);
        reset($source_rows);
        $agg = [
            'fuente' => '',
            'utm_source' => '',
            'utm_medium' => '',
            'utm_campaign' => '',
            'utm_content' => '',
            'utm_term' => '',
            'gclid' => '',
            'gbraid' => '',
            'gad_campaignid' => '',
            'gad_source' => '',
        ];
        $utm_columns = [
            'utm_source'    => 'Fuente (UTM)',
            'utm_medium'    => 'Medio (UTM)',
                    'utm_campaign'  => 'Campaña (UTM)',
            'utm_content'   => 'Contenido (UTM)',
            'utm_term'      => 'Palabra clave (UTM)',
            'gclid'         => 'ID clic Google Ads (gclid)',
            'gbraid'        => 'ID clic Google Ads PMax (gbraid)',
            'gad_campaignid'=> 'ID campaña Google Ads',
            'gad_source'    => 'Fuente Google Ads',
        ];
        $agg_row_for_pretty = null;
        if ($last_row) {
            $agg['utm_source'] = $last_row->utm_source;
            $agg['utm_medium'] = $last_row->utm_medium;
            $agg['utm_campaign'] = $last_row->utm_campaign;
            $agg['utm_content'] = $last_row->utm_content;
            $agg['utm_term'] = $last_row->utm_term;
            $agg['gclid'] = $last_row->gclid;
            $agg['gbraid'] = $last_row->gbraid;
            $agg['gad_campaignid'] = $last_row->gad_campaignid;
            $agg['gad_source'] = $last_row->gad_source;
            $agg['fuente'] = reu_woo_compute_fuente_from_row($last_row);
            $agg_row_for_pretty = $last_row;
        }
        if (!$agg_row_for_pretty) {
            $agg_row_for_pretty = (object)[
                'utm_source' => $agg['utm_source'],
                'utm_medium' => $agg['utm_medium'],
                'gclid' => $agg['gclid'],
                'gbraid' => $agg['gbraid'],
            ];
        }
        $fuente_bonita = '';
        if ($agg['fuente'] !== '') {
            $fuente_bonita = function_exists('reu_pretty_fuente') ? reu_pretty_fuente($agg['fuente'], $agg_row_for_pretty) : $agg['fuente'];
        }

            echo '<h2>Último toque disponible</h2>';
            echo '<table class="widefat striped" id="tabla_eventos">';
            $agg_fields_to_show = [];
            foreach ($utm_columns as $key => $label) {
                if ($agg[$key] !== '') { $agg_fields_to_show[$key] = $label; }
            }

            echo '<thead><tr>';
            echo '<th>Fuente</th>';
            foreach ($agg_fields_to_show as $label) {
                echo '<th>'.esc_html($label).'</th>';
            }
            echo '</tr></thead><tbody>';
            echo '<tr>';
            echo '<td>'.esc_html($fuente_bonita).'</td>';
            foreach ($agg_fields_to_show as $key => $label) {
                echo '<td>'.esc_html($agg[$key]).'</td>';
            }
            echo '</tr>';
            echo '</tbody></table>';

            echo '<h2 class="reu-session-events-title">Eventos de la sesión</h2>';
            echo '<table class="widefat striped" id="tabla_eventos">';
            $event_fields_to_show = [];
            foreach ($utm_columns as $key => $label) { $event_fields_to_show[$key] = false; }
            foreach ($source_rows as $row) {
                foreach ($utm_columns as $key => $label) {
                    if (!$event_fields_to_show[$key] && !empty($row->$key)) {
                        $event_fields_to_show[$key] = true;
                    }
                }
            }
            echo '<thead><tr><th>Fecha</th><th>Nombre etiqueta</th><th>Acción</th><th>Tipo</th>';
            foreach ($utm_columns as $key => $label) {
                if (!empty($event_fields_to_show[$key])) {
                    echo '<th>'.esc_html($label).'</th>';
                }
            }
            echo '</tr></thead><tbody>';
            foreach ($source_rows as $row) {
                $accion_label_src = function_exists('reu_woo_action_label') ? reu_woo_action_label($row->tipo, $row->selector) : $row->tipo;
                echo '<tr>';
                echo '<td>'.esc_html($row->fecha).'</td>';
                $nombre_etiqueta = reu_woo_get_row_value($row, 'nombre_etiqueta');
                echo '<td>'.($nombre_etiqueta !== '' ? esc_html($nombre_etiqueta) : '&mdash;').'</td>';
                echo '<td>'.esc_html($accion_label_src).'</td>';
                $selector_display = $row->selector ? '<code class="reu-selector-chip">'.esc_html($row->selector).'</code>' : '&mdash;';
                echo '<td>'.$selector_display.'</td>';
                foreach ($utm_columns as $key => $label) {
                    if (!empty($event_fields_to_show[$key])) {
                        echo '<td>'.esc_html($row->$key).'</td>';
                    }
                }
                echo '</tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p>No hay eventos con informacion de fuente en el rango seleccionado.</p>';
        }
        echo '</div>';
        return;
    }

    // Vista de detalle por sesion (centralizado aqui)
    $detalle = isset($_GET['detalle']) ? sanitize_text_field($_GET['detalle']) : '';
    if ($detalle && $det_sess !== '') {
        echo '<div class="wrap">';
        echo '<h1>WooCommerce - Detalle de sesión</h1>';
        echo '<p><a class="button" href="'.esc_url(remove_query_arg(['detalle','filtro_wc_session'])).'">« Volver al embudo</a></p>';
        $det_sql = "SELECT id,fecha,tipo,nombre_etiqueta,selector,order_id,items_count,cart_total,fuente,utm_source,utm_medium,utm_campaign,dispositivo,items_detail,pagina
                    FROM $tabla $where_base AND wc_session_id = %s ORDER BY fecha ASC";
        $det_rows = $wpdb->get_results($wpdb->prepare($det_sql, array_merge($params, [$det_sess])));

        // Resumen de la sesion en el rango
        $fuente_touch = '';
        $utm_summary = [
            'utm_source' => '',
            'utm_medium' => '',
            'utm_campaign' => '',
            'utm_content' => '',
            'utm_term' => '',
            'gclid' => '',
            'gbraid' => '',
        ];
        $has_cart = false; $has_checkout = false; $has_order = false;
        $items_max = 0; $total_max = 0.0; $order_id_final = 0;
        $has_source_detail = false;
        if ($det_rows) {
            foreach ($det_rows as $idx => $rr0) {
                // last-touch fuente (fuente || utm_source)
                $fuente_candidate = !empty($rr0->fuente) ? $rr0->fuente : (!empty($rr0->utm_source) ? $rr0->utm_source : '');
                if ($fuente_candidate !== '') {
                    $fuente_touch = $fuente_candidate;
                }
                if (!empty($rr0->utm_source)) { $utm_summary['utm_source'] = $rr0->utm_source; }
                if (!empty($rr0->utm_medium)) { $utm_summary['utm_medium'] = $rr0->utm_medium; }
                if (!empty($rr0->utm_campaign)) { $utm_summary['utm_campaign'] = $rr0->utm_campaign; }
                if (!empty($rr0->utm_content)) { $utm_summary['utm_content'] = $rr0->utm_content; }
                if (!empty($rr0->utm_term)) { $utm_summary['utm_term'] = $rr0->utm_term; }
                if (!empty($rr0->gclid)) { $utm_summary['gclid'] = $rr0->gclid; }
                if (!empty($rr0->gbraid)) { $utm_summary['gbraid'] = $rr0->gbraid; }
                if (!$has_source_detail && (!empty($rr0->utm_source) || !empty($rr0->utm_medium) || !empty($rr0->utm_campaign) || !empty($rr0->utm_content) || !empty($rr0->utm_term) || !empty($rr0->gclid) || !empty($rr0->gbraid) || !empty($rr0->gad_campaignid) || !empty($rr0->gad_source))) {
                    $has_source_detail = true;
                }
                if ($rr0->tipo === 'view_cart') $has_cart = true;
                if ($rr0->tipo === 'checkout_start') $has_checkout = true;
                if ($rr0->tipo === 'checkout_complete' || $rr0->tipo === 'purchase' || intval($rr0->order_id) > 0) $has_order = true;
                $items_max = max($items_max, intval($rr0->items_count));
                $total_max = max($total_max, floatval($rr0->cart_total));
                if (intval($rr0->order_id) > 0) $order_id_final = intval($rr0->order_id);
            }
        }
        // Default a directo si No hay fuente/utm_source
        if ($fuente_touch === '' || is_null($fuente_touch)) { $fuente_touch = 'directo'; }
        $fuente_label_det = function_exists('reu_pretty_fuente') ? reu_pretty_fuente($fuente_touch) : $fuente_touch;
        if ($fuente_label_det === '' || is_null($fuente_label_det)) $fuente_label_det = 'Directo';
        $pasos = [];
        $pasos[] = $has_cart ? 'Ver carrito' : '-';
        $pasos[] = $has_checkout ? 'Checkout' : '-';
        $pasos[] = $has_order ? 'Pedido completado' : '-';

        // URL export detalle
        $export_args = [
            'page' => 'reu_woo_embudo',
            'export_detalle' => '1',
            'filtro_wc_session' => $det_sess
        ];
        if ($filtro_inicio || $filtro_fin) { $export_args['filtro_inicio'] = $filtro_inicio; $export_args['filtro_fin'] = $filtro_fin; }
        else if ($fecha_filtro) { $export_args['filtro_fecha'] = $fecha_filtro; }
        $export_url = add_query_arg($export_args, admin_url('admin.php'));

        echo '<div class="reu-summary">';
        echo '<p><strong>Sesión:</strong> '.esc_html($det_sess).'</p>';
        echo '<p><strong>Fuente:</strong> '.esc_html($fuente_label_det).'</p>';
        echo '<p><strong>Pasos:</strong> '.esc_html(implode(' -> ', $pasos)).'</p>';
        echo '<p><strong>Eventos en rango:</strong> '.intval($det_rows ? count($det_rows) : 0).'</p>';
        echo '<p><strong>Nº artículos (máx.):</strong> '.intval($items_max).'</p>';
        echo '<p><strong>Total carrito (máx.):</strong> '.esc_html(number_format($total_max, 2)).'</p>';
        if ($order_id_final > 0) {
            $order_link = admin_url('post.php?post='.$order_id_final.'&action=edit');
            echo '<p><strong>Pedido:</strong> <a href="'.esc_url($order_link).'">#'.intval($order_id_final).'</a></p>';
        } else {
            echo '<p><strong>Pedido:</strong> --</p>';
        }
        if (implode('', $utm_summary) !== '') {
            echo '<div class="reu-summary-utm">';
            if ($utm_summary['utm_source'] !== '' || $utm_summary['utm_medium'] !== '') {
                echo '<p><strong>Fuente / Medio (UTM):</strong> '.esc_html($utm_summary['utm_source']).' / '.esc_html($utm_summary['utm_medium']).'</p>';
            }
            if ($utm_summary['utm_campaign'] !== '') {
                echo '<p><strong>Campaña (UTM):</strong> '.esc_html($utm_summary['utm_campaign']).'</p>';
            }
            if ($utm_summary['utm_content'] !== '') {
                echo '<p><strong>Contenido (UTM):</strong> '.esc_html($utm_summary['utm_content']).'</p>';
            }
            if ($utm_summary['utm_term'] !== '') {
                echo '<p><strong>Palabra clave (UTM):</strong> '.esc_html($utm_summary['utm_term']).'</p>';
            }
            if ($utm_summary['gclid'] !== '') {
                echo '<p><strong>ID clic Google Ads (gclid):</strong> '.esc_html($utm_summary['gclid']).'</p>';
            }
            if ($utm_summary['gbraid'] !== '') {
                echo '<p><strong>ID clic Google Ads PMax (gbraid):</strong> '.esc_html($utm_summary['gbraid']).'</p>';
            }
            echo '</div>';
        }
        echo '<p><a class="button" href="'.esc_url($export_url).'">Exportar CSV (detalle)</a></p>';
        echo '</div>';
        echo '<table class="widefat striped" id="tabla_eventos">';
        echo '<thead><tr>';
        echo '<th>Fecha</th><th>Nombre etiqueta</th><th>Acción</th><th>Tipo</th><th>Pedido</th><th>Nº artículos</th><th>Total carrito</th><th>Fuente</th><th>Dispositivo</th>';
        echo '</tr></thead><tbody>';
        if ($det_rows) {
            foreach ($det_rows as $rr) {
                $base_fuente = reu_woo_compute_fuente_from_row($rr);
                $fuente_label = function_exists('reu_pretty_fuente') ? reu_pretty_fuente($base_fuente, $rr) : $base_fuente;
                if ($fuente_label === null || $fuente_label === '') { $fuente_label = 'Directo'; }
                echo '<tr>';
                echo '<td>'.esc_html($rr->fecha).'</td>';
                echo '<td title="'.esc_attr($rr->nombre_etiqueta).'">'.esc_html($rr->nombre_etiqueta).'</td>';
                $accion_label = function_exists('reu_woo_action_label') ? reu_woo_action_label($rr->tipo, $rr->selector) : $rr->tipo;
                echo '<td>'.esc_html($accion_label).'</td>';
                $selector_chip = $rr->selector ? '<code class="reu-selector-chip">'.esc_html($rr->selector).'</code>' : '&mdash;';
                echo '<td>'.$selector_chip.'</td>';
                echo '<td>'.esc_html((int)$rr->order_id ?: '').'</td>';
                // Link a detalle de articulos: si hay pedido, por order_id; si no, por event_id (items_detail)
                if (!empty($rr->order_id)) {
                    $it_args = [
                        'page' => 'reu_woo_embudo',
                        'detalle_items' => '1',
                        'order_id' => (int)$rr->order_id,
                        'filtro_wc_session' => $det_sess
                    ];
                    if ($filtro_inicio || $filtro_fin) { $it_args['filtro_inicio']=$filtro_inicio; $it_args['filtro_fin']=$filtro_fin; }
                    else if ($fecha_filtro) { $it_args['filtro_fecha']=$fecha_filtro; }
                    $it_url = add_query_arg($it_args, admin_url('admin.php'));
                    echo '<td><a href="'.esc_url($it_url).'" title="Ver articulos del pedido">'.esc_html((int)$rr->items_count).'</a></td>';
                } else {
                    $it_args = [
                        'page' => 'reu_woo_embudo',
                        'detalle_items' => '1',
                        'event_id' => (int)$rr->id,
                        'filtro_wc_session' => $det_sess
                    ];
                    if ($filtro_inicio || $filtro_fin) { $it_args['filtro_inicio']=$filtro_inicio; $it_args['filtro_fin']=$filtro_fin; }
                    else if ($fecha_filtro) { $it_args['filtro_fecha']=$fecha_filtro; }
                    $it_url = add_query_arg($it_args, admin_url('admin.php'));
                    echo '<td><a href="'.esc_url($it_url).'" title="Ver articulos (carrito)">'.esc_html((int)$rr->items_count).'</a></td>';
                }
                echo '<td>'.esc_html(number_format((float)$rr->cart_total, 2)).'</td>';
                $src_args = [
                    'page' => 'reu_woo_embudo',
                    'detalle_fuente' => '1',
                    'filtro_wc_session' => $det_sess
                ];
                if ($detalle === '1') { $src_args['detalle'] = '1'; }
                if ($filtro_inicio || $filtro_fin) { $src_args['filtro_inicio'] = $filtro_inicio; $src_args['filtro_fin'] = $filtro_fin; }
                else if ($fecha_filtro) { $src_args['filtro_fecha'] = $fecha_filtro; }
                if ($has_source_detail) {
                    $src_url = add_query_arg($src_args, admin_url('admin.php'));
                    echo '<td><a href="'.esc_url($src_url).'" title="Ver detalles de fuente">'.esc_html($fuente_label).'</a></td>';
                } else {
                    echo '<td>'.esc_html($fuente_label).'</td>';
                }
                echo '<td>'.esc_html($rr->dispositivo ?: '-').'</td>';
                echo '</tr>';
            }
        } else {
        echo '<tr><td colspan="9">No hay eventos para esta sesión en el rango seleccionado.</td></tr>';
        }
        echo '</tbody></table>';
        echo '</div>';
        return; // No mostrar la tabla de embudo
    }

    // Render (lista de sesiones)
    echo '<div class="wrap">';
    echo '<h1>WooCommerce &middot; Embudo</h1>';
    echo '<p class="description" style="margin-bottom: 15px;">📊 <strong>Sobre las sesiones:</strong> Cada número representa un carrito único. Los decimales (ej: 1.1, 1.2) indican visitas repetidas del mismo carrito dentro de 48 horas (si pasan más de 30 minutos entre visitas).</p>';
    echo '<form method="get" class="reu-filter-form" id="woo_embudo_form">';
    echo '<input type="hidden" name="page" value="reu_woo_embudo">';
    echo '<input type="date" name="filtro_fecha" value="'.esc_attr($fecha_filtro).'" />';
    echo '<span class="reu-inline-or">o</span>';
    echo '<label class="reu-inline-label">Desde</label>';
    echo '<input type="date" name="filtro_inicio" value="'.esc_attr($filtro_inicio).'" />';
    echo '<label class="reu-inline-label to">Hasta</label>';
    echo '<input type="date" name="filtro_fin" value="'.esc_attr($filtro_fin).'" />';
    // Select de fuente (opcional) basado en first-touch (fuente/utm_source) con fallback a directo
    $fuentes_sql = "SELECT DISTINCT ff FROM (
        SELECT wc_session_id,
               SUBSTRING_INDEX(
                 GROUP_CONCAT(
                   CASE WHEN COALESCE(NULLIF(fuente,''), NULLIF(utm_source,'')) IS NULL OR COALESCE(NULLIF(fuente,''), NULLIF(utm_source,'')) = ''
                        THEN 'directo'
                        ELSE COALESCE(NULLIF(fuente,''), NULLIF(utm_source,''))
                   END ORDER BY fecha ASC SEPARATOR '||'
                 ), '||', 1) as ff
        FROM $tabla $where
        GROUP BY wc_session_id
    ) t ORDER BY ff";
    $fuentes = $wpdb->get_col($wpdb->prepare($fuentes_sql, $params));
    // Lista de sesiones visibles en el rango/filtros actuales (max 300)
    $ses_sql = "SELECT wc_session_id FROM (SELECT wc_session_id, MAX(fecha) as last_activity FROM $tabla $where GROUP BY wc_session_id) s ORDER BY last_activity DESC LIMIT 300";
    $sesiones = $wpdb->get_col($wpdb->prepare($ses_sql, $params));
    echo '<select name="filtro_fuente">';
    echo '<option value="">-- Fuente (todas) --</option>';
    foreach ($fuentes as $f) {
        $sel = ($filtro_fuente !== '' && $filtro_fuente === $f) ? ' selected' : '';
        $label = function_exists('reu_pretty_fuente') ? reu_pretty_fuente($f) : $f;
        echo '<option value="'.esc_attr($f).'"'.$sel.'>'.esc_html($label).'</option>';
    }
    echo '</select>';
    // Selector de sesion
    echo '<select name="filtro_wc_session" class="reu-session-filter-select">';
    echo '<option value="">-- Sesión (todas) --</option>';
    if ($sesiones) {
        foreach ($sesiones as $sid) {
            $sel = ($filtro_wc_session !== '' && $sid === $filtro_wc_session) ? ' selected' : '';
            echo '<option value="'.esc_attr($sid).'"'.$sel.'>'.esc_html($sid).'</option>';
        }
    }
    echo '</select>';
    echo '<button class="button button-primary" type="submit">Filtrar</button>';
    echo '<a class="button" href="'.esc_url(add_query_arg(['export2'=>'1'], $base_url)).'">Exportar CSV</a>';
    echo '</form>';

    echo '<table class="widefat striped" id="tabla_eventos">';
    echo '<thead><tr>';
    echo '<th class="col-ellipsis" title="Número de sesión. Los decimales (ej: 1.1, 1.2) indican visitas repetidas del mismo carrito dentro de 48h">Sesión</th>';
    echo '<th class="col-ellipsis col-steps">Pasos</th>';
    echo '<th class="col-ellipsis">Nº artículos</th>';
    echo '<th class="col-ellipsis">Total carrito</th>';
    echo '<th class="col-ellipsis">Pedido</th>';
    echo '<th class="col-ellipsis">Fuente</th>';
    echo '<th class="col-ellipsis">Dispositivo</th>';
    echo '<th class="col-ellipsis">Última actividad</th>';
    echo '<th class="col-ellipsis">Acciones</th>';
    echo '</tr></thead><tbody>';
    if ($rows) {
        foreach ($rows as $r) {
            $steps = [];
            $steps[] = $r->v_add > 0 ? 'Añadir al carrito' : '-';
            $steps[] = $r->v_cart > 0 ? 'Ver carrito' : '-';
            $steps[] = $r->v_checkout > 0 ? 'Checkout' : '-';
            $steps[] = ($r->v_order > 0 || (int)$r->order_id > 0) ? 'Pedido completado' : '-';
            echo '<tr>';
            $detail_args = [
                'page' => 'reu_woo_embudo',
                'detalle' => '1',
                'filtro_wc_session' => $r->wc_session_id
            ];
            if ($filtro_inicio || $filtro_fin) {
                $detail_args['filtro_inicio'] = $filtro_inicio;
                $detail_args['filtro_fin'] = $filtro_fin;
            } else if ($fecha_filtro) {
                $detail_args['filtro_fecha'] = $fecha_filtro;
            }
            $detail_url = add_query_arg($detail_args, admin_url('admin.php'));
            echo '<td class="col-ellipsis">'.esc_html($r->wc_session_id).'</td>';
            echo '<td class="col-ellipsis col-steps">'.esc_html(implode(' -> ', $steps)).'</td>';
            echo '<td class="col-ellipsis">'.esc_html((int)$r->items_count).'</td>';
            echo '<td class="col-ellipsis">'.esc_html(number_format((float)$r->cart_total, 2)).'</td>';
            echo '<td class="col-ellipsis">'.esc_html((int)$r->order_id ?: '').'</td>';
            $fuente_label = function_exists('reu_pretty_fuente') ? reu_pretty_fuente($r->fuente_touch, $r->fuente_row ?? null) : $r->fuente_touch;
            if ($fuente_label === null || $fuente_label === '') { $fuente_label = 'Desconocida'; }
            $has_source_detail = !empty($r->has_source_meta);
            if ($has_source_detail) {
                $src_args = [
                    'page' => 'reu_woo_embudo',
                    'detalle_fuente' => '1',
                    'filtro_wc_session' => $r->wc_session_id
                ];
                if ($filtro_inicio || $filtro_fin) { $src_args['filtro_inicio'] = $filtro_inicio; $src_args['filtro_fin'] = $filtro_fin; }
                else if ($fecha_filtro) { $src_args['filtro_fecha'] = $fecha_filtro; }
                $src_url = add_query_arg($src_args, admin_url('admin.php'));
                echo '<td class="col-ellipsis"><a href="'.esc_url($src_url).'" title="Ver detalles de fuente">'.esc_html($fuente_label).'</a></td>';
            } else {
                echo '<td class="col-ellipsis">'.esc_html($fuente_label).'</td>';
            }
            echo '<td class="col-ellipsis">'.esc_html(isset($r->device_first) && $r->device_first !== '' ? $r->device_first : '-').'</td>';
            echo '<td class="col-ellipsis">'.esc_html($r->last_activity).'</td>';
            echo '<td class="col-ellipsis"><a class="button button-small" href="'.esc_url($detail_url).'" title="Ver registros">Ver registros</a></td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="8">No hay sesiones en el rango seleccionado.</td></tr>';
    }
    echo '</tbody></table>';

    // Normaliza cabeceras y separadores visuales en el admin (evita problemas de codificacion)


    // Tablenav con info y paginas

    if ($total_registros > 0) {
        $from_i = ($pagina_actual - 1) * $por_pagina + 1; $to_i = min($pagina_actual * $por_pagina, $total_registros);
        echo '<div class="tablenav-info">Mostrando ' . intval($from_i) . ' &ndash; ' . intval($to_i) . ' de ' . intval($total_registros) . '</div>';
    } else {
        echo '<div class="tablenav-info">Mostrando 0 de 0</div>';
    }
    if ($total_paginas > 1) {
        echo '<div class="tablenav-pages">';
        echo '<span class="per-page-label">Mostrar:</span>';
        foreach ([20,50,100] as $pp) {
            $u = add_query_arg(['paged'=>1, 'per_page'=>$pp], $base_url);
            if ($pp == $por_pagina) echo '<span class="current">'.$pp.'</span> ';
            else echo '<a class="page-number" href="'.esc_url($u).'">'.$pp.'</a> ';
        }
        if ($pagina_actual > 1) echo '<a class="prev-page" href="'.esc_url(add_query_arg('paged', $pagina_actual-1, $base_url)).'">&#171; Anterior</a> ';
        for ($i=1;$i<=$total_paginas;$i++) {
            if ($i == $pagina_actual) echo '<span class="current">'.$i.'</span> ';
            elseif ($i <= 3 || $i > $total_paginas - 2 || abs($i - $pagina_actual) <= 1) echo '<a class="page-number" href="'.esc_url(add_query_arg('paged', $i, $base_url)).'">'.$i.'</a> ';
            elseif ($i == 4 || $i == $total_paginas - 2) echo '<span class="dots">...</span> ';
        }
        if ($pagina_actual < $total_paginas) echo '<a class="next-page" href="'.esc_url(add_query_arg('paged', $pagina_actual+1, $base_url)).'">Siguiente &#187;</a>';
        echo '</div>';
    }
    echo '</div>';
    echo '</div>';
}

// Export CSV via admin-post (solo export2)
add_action('admin_init', function(){
    if (!isset($_GET['page']) || $_GET['page'] !== 'reu_woo_embudo') return;
    if (!isset($_GET['export2'])) return;
    if (!current_user_can('manage_options')) wp_die('No autorizado');
    global $wpdb; $tabla = $wpdb->prefix.'registro_eventos_log';
    list($start, $end) = reu_parse_date_range_woo();
    $where = "WHERE fecha >= %s AND fecha < %s AND wc_session_id <> ''";
    $params = [$start, $end];
    $filtro_fuente = isset($_GET['filtro_fuente']) ? sanitize_text_field($_GET['filtro_fuente']) : '';
    $filtro_wc_session = isset($_GET['filtro_wc_session']) ? sanitize_text_field($_GET['filtro_wc_session']) : '';
    if ($filtro_wc_session !== '') { $where .= ' AND wc_session_id = %s'; $params[] = $filtro_wc_session; }
    $sql = "
        SELECT wc_session_id,
               SUBSTRING_INDEX(
                 GROUP_CONCAT(
                   CASE WHEN COALESCE(NULLIF(fuente,''), NULLIF(utm_source,'')) IS NULL OR COALESCE(NULLIF(fuente,''), NULLIF(utm_source,'')) = ''
                        THEN 'directo'
                        ELSE COALESCE(NULLIF(fuente,''), NULLIF(utm_source,''))
                   END ORDER BY fecha DESC SEPARATOR '||'
                 ), '||', 1) as fuente_touch,
               SUBSTRING_INDEX(
                 GROUP_CONCAT(
                   CASE WHEN NULLIF(dispositivo,'') IS NULL THEN NULL ELSE dispositivo END
                   ORDER BY fecha ASC SEPARATOR '||'
                 ), '||', 1) as device_first,
               MAX(order_id) as order_id,
               MAX(items_count) as items_count,
               MAX(cart_total) as cart_total,
               MAX(fecha) as last_activity,
               SUM(CASE WHEN tipo='add_to_cart' THEN 1 ELSE 0 END) as v_add,
               SUM(CASE WHEN tipo='view_cart' THEN 1 ELSE 0 END) as v_cart,
               SUM(CASE WHEN tipo='checkout_start' THEN 1 ELSE 0 END) as v_checkout,
               SUM(CASE WHEN tipo IN ('checkout_complete','purchase') THEN 1 ELSE 0 END) as v_order
        FROM $tabla
        $where
        GROUP BY wc_session_id
        HAVING 1=1" . ($filtro_fuente !== '' ? " AND fuente_touch = %s" : "") . "
        ORDER BY last_activity DESC
    ";
    $rows = $wpdb->get_results($wpdb->prepare($sql, $filtro_fuente !== '' ? array_merge($params, [$filtro_fuente]) : $params));
    if ($rows) {
        foreach ($rows as $r) {
            $last_row = reu_woo_get_last_event_row($r->wc_session_id, $start, $end);
            if ($last_row) {
                $r->fuente_touch = reu_woo_compute_fuente_from_row($last_row);
                $r->fuente_row = $last_row;
            }
        }
    }
    $timestamp = current_time('Ymd_His');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="woo_embudo_' . $timestamp . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    $headers = ['Sesión','Pasos','Nº artículos','Total carrito','Pedido','Fuente','Dispositivo','Última actividad'];
    fputcsv($out, $headers, ';');
    foreach ($rows as $r) {
        $steps = [ $r->v_add>0?'Añadir al carrito':'-', $r->v_cart>0?'Ver carrito':'-', $r->v_checkout>0?'Checkout':'-', ($r->v_order>0 || (int)$r->order_id>0)?'Pedido completado':'-' ];
        $fuente_csv = function_exists('reu_pretty_fuente') ? reu_pretty_fuente($r->fuente_touch, $r->fuente_row ?? null) : $r->fuente_touch;
        fputcsv($out, [
            $r->wc_session_id,
            implode(' -> ', $steps),
            (int)$r->items_count,
            number_format((float)$r->cart_total, 2),
            (int)$r->order_id,
            $fuente_csv,
            ($r->device_first ?? ''),
            $r->last_activity
        ], ';');
    }
    fclose($out); exit;
});

// Export CSV del detalle de una sesion
add_action('admin_init', function(){
    if (!isset($_GET['page']) || $_GET['page'] !== 'reu_woo_embudo') return;
    if (!isset($_GET['export_detalle'])) return;
    if (!current_user_can('manage_options')) wp_die('No autorizado');
    $wc_session = isset($_GET['filtro_wc_session']) ? sanitize_text_field($_GET['filtro_wc_session']) : '';
    if ($wc_session === '') wp_die('Sesión no especificada');
    global $wpdb; $tabla = $wpdb->prefix.'registro_eventos_log';
    list($start, $end) = reu_parse_date_range_woo();
    $where = "WHERE fecha >= %s AND fecha < %s AND wc_session_id = %s";
    $params = [$start, $end, $wc_session];
    $sql = "SELECT fecha,tipo,nombre_etiqueta,selector,order_id,items_count,cart_total,fuente,utm_source,utm_medium,utm_campaign,utm_content,utm_term,gclid,gbraid,gad_campaignid,gad_source,dispositivo,pagina FROM $tabla $where ORDER BY fecha ASC";
    $rows = $wpdb->get_results($wpdb->prepare($sql, $params));
    $timestamp = current_time('Ymd_His');
    $safe_session = preg_replace('/[^a-zA-Z0-9_-]/','', $wc_session);
    if ($safe_session === '') { $safe_session = 'sesion'; }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="woo_detalle_' . $safe_session . '_' . $timestamp . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    $optional_columns = [
        'utm_source'    => 'Fuente (UTM)',
        'utm_medium'    => 'Medio (UTM)',
        'utm_campaign'  => 'Campaña (UTM)',
        'utm_content'   => 'Contenido (UTM)',
        'utm_term'      => 'Palabra clave (UTM)',
        'gclid'         => 'ID clic Google Ads (gclid)',
        'gbraid'        => 'ID clic Google Ads PMax (gbraid)',
        'gad_campaignid'=> 'ID campaña Google Ads',
        'gad_source'    => 'Fuente Google Ads',
    ];
    $columns_to_export = array_fill_keys(array_keys($optional_columns), false);
    foreach ($rows as $r) {
        foreach ($optional_columns as $key => $_label) {
            if (!$columns_to_export[$key] && !empty($r->$key)) {
                $columns_to_export[$key] = true;
            }
        }
    }
    $headers = ['Fecha','Tipo','Nombre etiqueta','Acción','Selector','Pedido','Nº artículos','Total carrito','Fuente','Dispositivo'];
    foreach ($optional_columns as $key => $label) {
        if (!empty($columns_to_export[$key])) {
            $headers[] = $label;
        }
    }
    $headers[] = 'Pagina';
    fputcsv($out, $headers, ';');
    foreach ($rows as $r) {
        $fuente_ev = function_exists('reu_pretty_fuente') ? reu_pretty_fuente($r->fuente, $r) : $r->fuente;
        $accion_label = function_exists('reu_woo_action_label') ? reu_woo_action_label($r->tipo, $r->selector) : $r->tipo;
        $row_values = [
            $r->fecha,
            $r->tipo,
            $r->nombre_etiqueta,
            $accion_label,
            $r->selector,
            (int)$r->order_id,
            (int)$r->items_count,
            number_format((float)$r->cart_total, 2),
            $fuente_ev,
            $r->dispositivo,
        ];
        foreach ($optional_columns as $key => $_label) {
            if (!empty($columns_to_export[$key])) {
                $row_values[] = $r->$key;
            }
        }
        $row_values[] = $r->pagina;
        fputcsv($out, $row_values, ';');
    }
    fclose($out); exit;
});



















