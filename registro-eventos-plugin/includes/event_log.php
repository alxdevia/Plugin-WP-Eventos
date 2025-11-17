<?php
// Seguridad: impedir acceso directo
if (!defined('ABSPATH')) exit;
//// includes/event_log.php

// --- FUNCIÓN PARA MOSTRAR FUENTE "BONITA" ---
function reu_pretty_fuente($fuente, $row = null) {
    if (is_null($fuente)) return '';

    // Leer campos auxiliares del registro (si están disponibles)
    $gclid        = $row ? (is_array($row) ? ($row['gclid'] ?? '')        : ($row->gclid ?? ''))        : '';
    $gbraid       = $row ? (is_array($row) ? ($row['gbraid'] ?? '')       : ($row->gbraid ?? ''))       : '';
    $utm_source   = $row ? (is_array($row) ? strtolower($row['utm_source']   ?? '') : strtolower($row->utm_source   ?? '')) : '';
    $utm_medium   = $row ? (is_array($row) ? strtolower($row['utm_medium']   ?? '') : strtolower($row->utm_medium   ?? '')) : '';

    // Normalizaciones útiles (medios pagados ampliados)
    $paid_mediums = ['cpc','ppc','cpa','cpm','paid','paid_social','paid-social','paidsearch','paid_search'];
    $is_paid_medium = in_array($utm_medium, $paid_mediums, true) || (strpos($utm_medium, 'paid') !== false);

    // Regla especial: Google Ads (detalla por gclid/gbraid)
    switch (strtolower($fuente)) {
        case 'google_ads':
        case 'googleads':
            if ($gclid && $gbraid) return 'Google Ads (Dual)';
            if ($gclid)           return 'Google Ads (Tradicional)';
            if ($gbraid)          return 'Google Ads (PMax)';
            return 'Google Ads';
    }

    // Redes ya soportadas explícitamente por fuente
    switch (strtolower($fuente)) {
        case 'facebook_paid':      return 'Facebook (Pago)';
        case 'facebook_organic':   return 'Facebook (Orgánico)';
        case 'instagram_paid':     return 'Instagram (Pago)';
        case 'instagram_organic':  return 'Instagram (Orgánico)';
        case 'linkedin_paid':      return 'LinkedIn (Pago)';
        case 'linkedin_organic':   return 'LinkedIn (Orgánico)';
        case 'tiktok_paid':        return 'TikTok (Pago)';
        case 'tiktok_organic':     return 'TikTok (Orgánico)';
        case 'x_paid':             return 'X (Pago)';
        case 'x_organic':          return 'X (Orgánico)';
        case 'google_organic':     return 'Google (Orgánico)';
        case 'bing_organic':       return 'Bing (Orgánico)';
        case 'yahoo_organic':      return 'Yahoo (Orgánico)';
        case 'directo':            return 'Directo';
        case 'organico':           // abajo intentamos embellecer con utm_source si es TikTok/X, si no, devolvemos "Orgánico"
            // Embellecer orgánico para redes sin mapeo propio en getFuenteVisita (p. ej., TikTok y X/Twitter)
            if ($utm_source === 'tiktok') {
                return $is_paid_medium ? 'TikTok (Pago)' : 'TikTok (Orgánico)';
            }
            if ($utm_source === 'x' || $utm_source === 'twitter') {
                return $is_paid_medium ? 'X (Pago)' : 'X (Orgánico)';
            }
            // También podemos mejorar casos de facebook/instagram/linkedin si por algún motivo llegaron como "orgánico"
            if ($utm_source === 'facebook')   return $is_paid_medium ? 'Facebook (Pago)'   : 'Facebook (Orgánico)';
            if ($utm_source === 'instagram')  return $is_paid_medium ? 'Instagram (Pago)'  : 'Instagram (Orgánico)';
            if ($utm_source === 'linkedin')   return $is_paid_medium ? 'LinkedIn (Pago)'   : 'LinkedIn (Orgánico)';
            if ($utm_source === 'google')     return 'Google (Orgánico)';
            if ($utm_source === 'bing')       return 'Bing (Orgánico)';
            if ($utm_source === 'yahoo')      return 'Yahoo (Orgánico)';
            return 'Orgánico';
        default:
            // Si la fuente no está mapeada pero tenemos utm_source de redes conocidas, mostrarlas bonito
            if ($utm_source === 'tiktok')     return $is_paid_medium ? 'TikTok (Pago)'     : 'TikTok (Orgánico)';
            if ($utm_source === 'x' || $utm_source === 'twitter')
                                              return $is_paid_medium ? 'X (Pago)'          : 'X (Orgánico)';
            if ($utm_source === 'facebook')   return $is_paid_medium ? 'Facebook (Pago)'   : 'Facebook (Orgánico)';
            if ($utm_source === 'instagram')  return $is_paid_medium ? 'Instagram (Pago)'  : 'Instagram (Orgánico)';
            if ($utm_source === 'linkedin')   return $is_paid_medium ? 'LinkedIn (Pago)'   : 'LinkedIn (Orgánico)';

            // Si nada de lo anterior aplica, capitalizamos la fuente tal cual
            return ucfirst($fuente);
    }
}

// Devuelve el último segmento (slug) de una URL para mostrar más corto
function reu_page_slug($url) {
    if (empty($url)) return '';
    $parts = parse_url($url);
    $path = isset($parts['path']) ? $parts['path'] : '';
    if ($path === '' || $path === '/') return isset($parts['host']) ? $parts['host'] : $url;
    $segments = array_values(array_filter(explode('/', $path), function($s){ return $s !== ''; }));
    if (empty($segments)) return isset($parts['host']) ? $parts['host'] : $url;
    return end($segments);
}

// Sanitiza valores potencialmente peligrosos para CSV (mitiga CSV injection en Excel)
function reu_csv_safe($value) {
    $value = (string)$value;
    if ($value === '') return '';
    // Si comienza con signos interpretados como fórmula en Excel, prefijar comilla simple
    if (preg_match('/^[=+\-@].*/', $value)) {
        return "'" . $value;
    }
    return $value;
}

// Obtener IP del cliente considerando proxies comunes
function reu_get_client_ip() {
    $candidates = [
        'HTTP_CF_CONNECTING_IP', // Cloudflare
        'HTTP_X_FORWARDED_FOR',  // Proxy estándar (puede contener lista)
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR'
    ];
    foreach ($candidates as $key) {
        if (!empty($_SERVER[$key])) {
            $raw = $_SERVER[$key];
            if ($key === 'HTTP_X_FORWARDED_FOR') {
                $parts = array_map('trim', explode(',', $raw));
                foreach ($parts as $ip) {
                    if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
                }
            } else {
                if (filter_var($raw, FILTER_VALIDATE_IP)) return $raw;
            }
        }
    }
    return '';
}

// --- PANEL ADMIN ---
function reu_eventos_log_panel() {
    global $wpdb;
    // Registros por página (selector en paginación)
    $por_pagina = 20;
    $per_page_req = isset($_GET['per_page']) ? intval($_GET['per_page']) : 20;
    if (in_array($per_page_req, [20,50,100], true)) { $por_pagina = $per_page_req; }
    $pagina_actual = max(1, intval($_GET['paged'] ?? 1));
    $offset = ($pagina_actual - 1) * $por_pagina;
    $tabla = $wpdb->prefix . 'registro_eventos_log';

    // Leer filtros
    $where = [];
    $params = [];

    $today = date('Y-m-d', current_time('timestamp'));
    $filtro_inicio = isset($_GET['filtro_inicio']) ? sanitize_text_field($_GET['filtro_inicio']) : '';
    $filtro_fin    = isset($_GET['filtro_fin'])    ? sanitize_text_field($_GET['filtro_fin'])    : '';
    $fecha_filtro  = isset($_GET['filtro_fecha'])  ? sanitize_text_field($_GET['filtro_fecha'])  : '';

    // Precedencia: fecha específica > rango > hoy
    if ($fecha_filtro !== '') {
        $start = $fecha_filtro . ' 00:00:00';
        $end   = date('Y-m-d', strtotime($fecha_filtro . ' +1 day')) . ' 00:00:00';
        // si se usa fecha, ignorar rango
        $filtro_inicio = '';
        $filtro_fin = '';
    } elseif ($filtro_inicio !== '' || $filtro_fin !== '') {
        if ($filtro_inicio === '' && $filtro_fin !== '') $filtro_inicio = $filtro_fin;
        if ($filtro_fin === '' && $filtro_inicio !== '') $filtro_fin = $filtro_inicio;
        $start = $filtro_inicio . ' 00:00:00';
        $end   = date('Y-m-d', strtotime($filtro_fin . ' +1 day')) . ' 00:00:00';
        // si se usa rango, limpiar fecha para evitar ambigüedad
        $fecha_filtro = '';
    } else {
        $fecha_filtro = $today;
        $start = $fecha_filtro . ' 00:00:00';
        $end   = date('Y-m-d', strtotime($fecha_filtro . ' +1 day')) . ' 00:00:00';
    }
    $where[] = '(fecha >= %s AND fecha < %s)';
    $params[] = $start; $params[] = $end;
    $date_params = [$start, $end];
    $filtro_tipo = isset($_GET['filtro_tipo']) ? sanitize_text_field($_GET['filtro_tipo']) : '';
    if ($filtro_tipo !== '') { $where[] = 'tipo = %s'; $params[] = $filtro_tipo; }

    // Selector exacto (si está, tiene prioridad y la etiqueta queda solo como UI)
    $filtro_selector = isset($_GET['filtro_selector']) ? sanitize_text_field($_GET['filtro_selector']) : '';
    if ($filtro_selector !== '') { $where[] = 'selector = %s'; $params[] = $filtro_selector; }

    $filtro_etiqueta = isset($_GET['filtro_etiqueta']) ? sanitize_text_field($_GET['filtro_etiqueta']) : '';
    if ($filtro_etiqueta !== '' && $filtro_selector === '') { $where[] = 'nombre_etiqueta = %s'; $params[] = $filtro_etiqueta; }

    $filtro_fuente = isset($_GET['filtro_fuente']) ? sanitize_text_field($_GET['filtro_fuente']) : '';
    if ($filtro_fuente !== '') { $where[] = 'fuente = %s'; $params[] = $filtro_fuente; }

    $filtro_dispositivo = isset($_GET['filtro_dispositivo']) ? sanitize_text_field($_GET['filtro_dispositivo']) : '';
    if ($filtro_dispositivo !== '') { $where[] = 'dispositivo = %s'; $params[] = $filtro_dispositivo; }
    $busqueda = isset($_GET['busqueda']) ? sanitize_text_field($_GET['busqueda']) : '';
    if ($busqueda !== '') {
        $where[] = '(selector LIKE %s OR pagina LIKE %s OR telefono LIKE %s)';
        $busq = '%' . $busqueda . '%';
        $params[] = $busq; $params[] = $busq; $params[] = $busq;
    }
    // Excluir SIEMPRE eventos de WooCommerce de este listado general
    // Los eventos de WooCommerce tienen wc_session_id, los eventos normales no
    $excluir_woo = "(wc_session_id IS NULL OR wc_session_id = '')";
    $where[] = $excluir_woo;
    $where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

    // Valores únicos para filtros (limitados por rango de fecha)
    $where_fecha_sql = 'WHERE (fecha >= %s AND fecha < %s) AND ' . $excluir_woo;
    $etiquetas_existentes   = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT nombre_etiqueta FROM $tabla $where_fecha_sql", $date_params));
    $tipos_existentes       = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT tipo FROM $tabla $where_fecha_sql", $date_params));
    $fuentes_existentes     = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT fuente FROM $tabla $where_fecha_sql", $date_params));
    $dispositivos_existentes= $wpdb->get_col($wpdb->prepare("SELECT DISTINCT dispositivo FROM $tabla $where_fecha_sql", $date_params));

    // Mostrar columna Teléfono solo si hay datos con los filtros actuales
    $where_tel_sql = $where_sql ? ($where_sql . " AND telefono <> ''") : "WHERE telefono <> ''";
    $hay_telefono = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabla $where_tel_sql", $params)) > 0;

    // ¿Vista agrupada o desagrupada?
    $modo_bruto = isset($_GET['vista_bruta']) && $_GET['vista_bruta'] == '1';

    // Nonce para exportación
    $nonce = wp_create_nonce('reu_exportar_eventos_excel');

    $columnas = [
        'id'             => 'ID',
        'fecha'          => 'Fecha',
        'tipo'           => 'Acción',
        'selector'       => 'Tipo',
        'nombre_etiqueta'=> 'Nombre Etiqueta',
        'id_ads'         => 'ID Google Ads',
        'telefono'       => 'Telefono',
        'fuente'         => 'Fuente',
        'dispositivo'    => 'Dispositivo',
        'pagina'         => 'Pagina',
        'utm_source'     => 'Fuente (UTM)',
        'utm_medium'     => 'Medio (UTM)',
        'utm_campaign'   => 'Campana (UTM)',
        'utm_content'    => 'Contenido (UTM)',
        'utm_term'       => 'Palabra clave (UTM)',
        'gclid'          => 'ID clic Google Ads (gclid)',
        'gbraid'         => 'ID clic PMax (gbraid)',
        'gad_campaignid' => 'ID campana Google Ads',
        'gad_source'     => 'Fuente Google Ads',
        'ip'             => 'IP',
        'user_agent'     => 'User agent'
    ];
    if (!$hay_telefono) { unset($columnas['telefono']); }
    $columnas_visibles_default = ['id','fecha','tipo','selector','nombre_etiqueta','fuente','dispositivo','pagina'];
    if ($hay_telefono) { array_splice($columnas_visibles_default, 5, 0, 'telefono'); }

    ?>
    <div class="wrap">
    
    <h1>Eventos Registrados</h1>
    <form method="get" class="reu-filter-form" id="filtro_eventos_form">
        <input type="hidden" name="page" value="registro_eventos_log">
        <input type="hidden" name="vista_bruta" value="<?php echo $modo_bruto ? '1' : '0'; ?>">
        <input type="date" name="filtro_fecha" value="<?php echo esc_attr($fecha_filtro); ?>" />
        <span class="reu-inline-or">o</span>
        <label class="reu-inline-label">Desde</label>
        <input type="date" name="filtro_inicio" value="<?php echo esc_attr($filtro_inicio ?? ''); ?>" />
        <label class="reu-inline-label to">Hasta</label>
        <input type="date" name="filtro_fin" value="<?php echo esc_attr($filtro_fin ?? ''); ?>" />
        <button class="button" type="button" id="btn_filtro_hoy">Hoy</button>
        <button class="button" type="button" id="btn_filtro_7d">Últimos 7 días</button>
        <button class="button" type="button" id="btn_more_filters">Más filtros</button>

        <div id="reu-extra-filters" class="reu-extra-filters">
        <select name="filtro_tipo">
            <option value="">--Tipo--</option>
            <?php foreach($tipos_existentes as $tipo): ?>
                <option value="<?php echo esc_attr($tipo); ?>" <?php if(($_GET['filtro_tipo'] ?? '') === $tipo) echo 'selected'; ?>>
                    <?php echo esc_html($tipo); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="filtro_dispositivo">
            <option value="">--Dispositivo--</option>
            <?php foreach($dispositivos_existentes as $d): ?>
                <option value="<?php echo esc_attr($d); ?>" <?php if(($_GET['filtro_dispositivo'] ?? '') === $d) echo 'selected'; ?>><?php echo esc_html($d); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="filtro_etiqueta">
            <option value="">--Etiqueta--</option>
            <?php foreach($etiquetas_existentes as $eti): ?>
                <option value="<?php echo esc_attr($eti); ?>" <?php if(($_GET['filtro_etiqueta'] ?? '') === $eti) echo 'selected'; ?>><?php echo esc_html($eti); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="filtro_fuente">
            <option value="">--Fuente--</option>
            <?php foreach($fuentes_existentes as $f): ?>
                <option value="<?php echo esc_attr($f); ?>" <?php if(($_GET['filtro_fuente'] ?? '') === $f) echo 'selected'; ?>><?php echo esc_html(reu_pretty_fuente($f)); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="busqueda" placeholder="Buscar..." value="<?php echo esc_attr($_GET['busqueda'] ?? ''); ?>" />
        <?php if ($modo_bruto): ?>
            <input type="hidden" name="filtro_selector" value="<?php echo esc_attr($_GET['filtro_selector'] ?? ''); ?>" />
        <?php endif; ?>
        </div>
        <div class="reu-actions-row">
            <button class="button button-primary">Filtrar</button>
            <button class="button" type="button" id="btn_clear_filters">Limpiar filtros</button>
            <input type="hidden" name="reu_exportar_nonce" value="<?php echo $nonce; ?>">
        </div>
    </form>

    <?php if ($modo_bruto): ?>
        <h2 class="reu-section-title">Registros en Bruto</h2>
        <?php
            // Enlace para volver a la vista agrupada manteniendo fecha/rango y, opcionalmente, etiqueta
            $back_args = [
                'page' => 'registro_eventos_log'
            ];
            if ($filtro_inicio || $filtro_fin) {
                $back_args['filtro_inicio'] = $filtro_inicio;
                $back_args['filtro_fin'] = $filtro_fin;
            } else if ($fecha_filtro) {
                $back_args['filtro_fecha'] = $fecha_filtro;
            }
            // No arrastrar etiqueta ni selector al volver a agrupada para evitar confusiones
            $back_url = add_query_arg($back_args, admin_url('admin.php'));
        ?>
        <a class="button" href="<?php echo esc_url($back_url); ?>">Volver a vista agrupada</a>
        <div class="reu-checkbox-cols">
            <div class="reu-checkbox-header">
                <button class="button" type="button" id="reu-preset-basic">Básico</button>
                <button class="button" type="button" id="reu-preset-full">Completo</button>
                <span class="reu-filter-hint">Puedes personalizar y se recordará tu selección</span>
            </div>
            <?php foreach ($columnas as $col => $label): ?>
                <label>
                    <input type="checkbox" class="col-toggle" data-col="<?php echo $col; ?>"
                        <?php echo in_array($col, $columnas_visibles_default) ? 'checked' : ''; ?>>
                    <?php echo esc_html($label); ?>
                </label>
            <?php endforeach; ?>
        </div>
        <button class="button" id="exportar_csv_bruto" type="button">Exportar CSV</button>
        <table class="widefat striped" id="tabla_eventos">
            <thead>
                <tr>
                <?php foreach ($columnas as $col => $label): ?>
                    <th class="col-ellipsis col-<?php echo $col; ?>"><?php echo esc_html($label); ?></th>
                <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php
                $params[] = $por_pagina;
                $params[] = $offset;
                $sql = "SELECT * FROM $tabla $where_sql ORDER BY fecha DESC LIMIT %d OFFSET %d";
                $registros = $wpdb->get_results($wpdb->prepare($sql, $params));

                if ($registros): foreach($registros as $row): ?>
                    <tr>
                        <?php foreach ($columnas as $col => $label): ?>
                            <?php $valor = isset($row->$col) ? $row->$col : ''; ?>
                            <td class="col-ellipsis col-<?php echo $col; ?>" title="<?php echo esc_attr($valor); ?>">
                                <?php
                                    if ($col === 'selector') {
                                        if ($valor !== '') {
                                            echo '<code class="reu-selector-chip">' . esc_html($valor) . '</code>';
                                        } else {
                                            echo '&mdash;';
                                        }
                                    } elseif ($col === 'fuente') {
                                        echo esc_html(reu_pretty_fuente($valor, $row));
                                    } elseif ($col === 'pagina') {
                                        echo esc_html(reu_page_slug($valor));
                                    } elseif ($col === 'telefono' && $valor === '') {
                                        echo '&mdash;';
                                    } elseif ($col === 'id_ads' && $valor === '') {
                                        echo '&mdash;';
                                    } elseif (strpos($col, 'utm_') === 0 || in_array($col, ['gclid','gbraid','gad_campaignid','gad_source'], true)) {
                                        echo esc_html($valor === '' ? '—' : $valor);
                                    } else {
                                        echo esc_html($valor);
                                    }
                                ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="<?php echo count($columnas); ?>">No hay registros.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    <?php else: ?>
        <h2 class="reu-section-title">Registros Agrupados</h2>
        <button class="button" id="exportar_csv_agrupada" type="button">Exportar CSV</button>
        <table class="widefat striped" id="tabla_eventos">
            <thead>
                <tr>
                    <th class="col-ellipsis">Nº de Clicks</th>
                    <th class="col-ellipsis col-tipo">Acción</th>
                    <th class="col-ellipsis col-selector">Tipo</th>
                    <th class="col-ellipsis col-nombre-etiqueta">Nombre Etiqueta</th>
                    <?php if ($hay_telefono): ?><th class="col-ellipsis col-telefono">Teléfono</th><?php endif; ?>
                    <th class="col-ellipsis col-fuente">Fuente</th>
                    <th class="col-ellipsis col-dispositivo">Dispositivo</th>
                    <th class="col-ellipsis col-pagina">Página</th>
                    <th class="col-ellipsis">Fecha último evento</th>
                    <th class="col-ellipsis">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Agrupar por campos relevantes
                $campos = [
                    'tipo', 'selector', 'nombre_etiqueta', 'telefono', 'fuente', 'dispositivo', 'pagina'
                ];
                $group_by = implode(', ', $campos);
                $select = $group_by . ', COUNT(*) as num_eventos, MAX(fecha) as fecha_max';

                $params[] = $por_pagina;
                $params[] = $offset;
                $sql = "SELECT $select FROM $tabla $where_sql GROUP BY $group_by ORDER BY fecha_max DESC LIMIT %d OFFSET %d";
                $registros = $wpdb->get_results($wpdb->prepare($sql, $params));
                if ($registros): foreach($registros as $row): ?>
                    <tr>
                        <td class="col-ellipsis"><?php echo esc_html($row->num_eventos); ?></td>
                        <td class="col-ellipsis col-tipo"><?php echo esc_html($row->tipo); ?></td>
                        <?php $selector_val = $row->selector ?? ''; ?>
                        <td class="col-ellipsis col-selector" title="<?php echo esc_attr($selector_val); ?>">
                            <?php if ($selector_val !== ''): ?>
                                <code class="reu-selector-chip"><?php echo esc_html($selector_val); ?></code>
                            <?php else: ?>
                                &mdash;
                            <?php endif; ?>
                        </td>
                        <td class="col-ellipsis col-nombre-etiqueta" title="<?php echo esc_attr($row->nombre_etiqueta); ?>"><?php echo esc_html($row->nombre_etiqueta); ?></td>
                        <?php if ($hay_telefono): ?>
                        <td class="col-ellipsis col-telefono"><?php echo esc_html($row->telefono); ?></td>
                        <?php endif; ?>
                        <td class="col-ellipsis col-fuente"><?php echo esc_html(reu_pretty_fuente($row->fuente, $row)); ?></td>
                        <td class="col-ellipsis col-dispositivo"><?php echo esc_html($row->dispositivo); ?></td>
                        <td class="col-ellipsis col-pagina" title="<?php echo esc_attr($row->pagina); ?>"><?php echo esc_html(reu_page_slug($row->pagina)); ?></td>
                        <td class="col-ellipsis"><?php echo esc_html($row->fecha_max); ?></td>
                        <td class="col-ellipsis">
                            <?php
                            $args = [
                                'page' => 'registro_eventos_log',
                                'vista_bruta' => '1',
                                // Solo filtrar por selector exacto para ver todos los eventos del elemento
                                'filtro_selector' => $row->selector,
                                // Prefijar etiqueta en UI (no filtra si hay selector)
                                'filtro_etiqueta' => $row->nombre_etiqueta,
                                // Limpiar otros filtros para evitar arrastres
                                'filtro_tipo' => '',
                                'filtro_fuente' => '',
                                'filtro_dispositivo' => '',
                                'busqueda' => ''
                            ];
                            if ($filtro_inicio || $filtro_fin) {
                                $args['filtro_inicio'] = $filtro_inicio;
                                $args['filtro_fin'] = $filtro_fin;
                            } else {
                                $args['filtro_fecha'] = $fecha_filtro;
                            }
                            $url = add_query_arg($args, admin_url('admin.php'));
                            ?>
                            <a class="button button-small" href="<?php echo esc_url($url); ?>" title="Etiqueta + selector">Ver registros</a>
                         </td>
                    </tr>
                <?php endforeach; else: ?>
                    <?php $colspan = 9 + ($hay_telefono ? 1 : 0); ?>
                    <tr><td colspan="<?php echo $colspan; ?>">No hay registros.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php endif;
        // PAGINACIÓN PARA AMBAS VISTAS
        $total_sql = $modo_bruto
            ? "SELECT COUNT(*) FROM $tabla $where_sql"
            : "SELECT COUNT(*) FROM (SELECT 1 FROM $tabla $where_sql GROUP BY $group_by) as sub";
        $total_registros = $wpdb->get_var($wpdb->prepare($total_sql, array_slice($params, 0, -2)));
        $total_paginas = ceil($total_registros / $por_pagina);

        echo '<div class="tablenav">';
        // Rango mostrado
        if ($total_registros > 0) {
            $from_i = ($pagina_actual - 1) * $por_pagina + 1;
            $to_i = min($pagina_actual * $por_pagina, $total_registros);
            $info_txt = 'Mostrando ' . $from_i . '–' . $to_i . ' de ' . intval($total_registros);
        } else {
            $info_txt = 'Mostrando 0 de 0';
        }
        echo '<div class="tablenav-info">' . $info_txt . '</div>';

        if ($total_paginas > 1) {
            echo '<div class="tablenav-pages">';
            // Base URL con todos los filtros aplicados
            $base_url = remove_query_arg('paged');
            $base_url = add_query_arg([
                'filtro_fecha'    => $fecha_filtro,
                'filtro_inicio'   => $filtro_inicio,
                'filtro_fin'      => $filtro_fin,
                'filtro_tipo'     => $_GET['filtro_tipo'] ?? '',
                'filtro_etiqueta' => $_GET['filtro_etiqueta'] ?? '',
                'filtro_fuente'   => $_GET['filtro_fuente'] ?? '',
                'filtro_dispositivo' => $_GET['filtro_dispositivo'] ?? '',
                'busqueda'        => $_GET['busqueda'] ?? '',
                'vista_bruta'     => $_GET['vista_bruta'] ?? '',
                'per_page'        => $por_pagina,
                'page'            => 'registro_eventos_log'
            ], $base_url);

            // Selector de tamaño de página
            echo '<span class="per-page-label">Mostrar:</span>';
            foreach ([20,50,100] as $pp) {
                $u = add_query_arg(['paged'=>1, 'per_page'=>$pp], $base_url);
                if ($pp == $por_pagina) {
                    echo '<span class="current">' . $pp . '</span> ';
                } else {
                    echo '<a class="page-number" href="' . esc_url($u) . '">' . $pp . '</a> ';
                }
            }

            if ($pagina_actual > 1) {
                echo '<a class="prev-page" href="' . esc_url(add_query_arg('paged', $pagina_actual - 1, $base_url)) . '">&#171; Anterior</a> ';
            }

            for ($i = 1; $i <= $total_paginas; $i++) {
                if ($i == $pagina_actual) {
                    echo '<span class="current">' . $i . '</span> ';
                } elseif ($i <= 3 || $i > $total_paginas - 2 || abs($i - $pagina_actual) <= 1) {
                    echo '<a class="page-number" href="' . esc_url(add_query_arg('paged', $i, $base_url)) . '">' . $i . '</a> ';
                } elseif ($i == 4 || $i == $total_paginas - 2) {
                    echo '<span class="dots">...</span> ';
                }
            }

            if ($pagina_actual < $total_paginas) {
                echo '<a class="next-page" href="' . esc_url(add_query_arg('paged', $pagina_actual + 1, $base_url)) . '">Siguiente &#187;</a>';
            }
            echo '</div>'; // .tablenav-pages
        }
        echo '</div>'; // .tablenav
        ?>
    <script>
    jQuery(document).ready(function($){
        // Fija el texto correcto del botón 7 días con acentos
        if (window.jQuery) { try { $('#btn_filtro_7d').text('Últimos 7 días'); } catch(e){} }
        $('.reu-checkbox-cols span[style]').removeAttr('style').addClass('reu-checkbox-hint').text('Puedes personalizar y se recordará tu selección');
        // Botones rápidos de rango
        $('#btn_filtro_hoy').on('click', function(){
            var today = '<?php echo esc_js($today); ?>';
            $('input[name="filtro_fecha"]').val(today);
            $('input[name="filtro_inicio"]').val('');
            $('input[name="filtro_fin"]').val('');
            $('#filtro_eventos_form').submit();
        });
        $('#btn_filtro_7d').on('click', function(){
            var end = new Date('<?php echo esc_js($today); ?>T00:00:00');
            var start = new Date(end);
            start.setDate(start.getDate() - 6); // últimos 7 días: hoy y 6 previos
            var toYMD = function(d){
                var m = (d.getMonth()+1).toString().padStart(2,'0');
                var day = d.getDate().toString().padStart(2,'0');
                return d.getFullYear() + '-' + m + '-' + day;
            };
            $('input[name="filtro_fecha"]').val('');
            $('input[name="filtro_inicio"]').val(toYMD(start));
            $('input[name="filtro_fin"]').val(toYMD(end));
            $('#filtro_eventos_form').submit();
        });

        // Si se cambia la fecha concreta, limpiar el rango
        $('input[name="filtro_fecha"]').on('change', function(){
            if ($(this).val()) {
                $('input[name="filtro_inicio"], input[name="filtro_fin"]').val('');
            }
        });
        // Si se ajusta un rango, limpiar la fecha concreta
        $('input[name="filtro_inicio"], input[name="filtro_fin"]').on('change', function(){
            if ($('input[name="filtro_inicio"]').val() || $('input[name="filtro_fin"]').val()) {
                $('input[name="filtro_fecha"]').val('');
            }
        });

        // Limpiar filtros (tipo, etiqueta, fuente, dispositivo, búsqueda)
        $('#btn_clear_filters').on('click', function(){
            $('select[name="filtro_tipo"]').val('');
            $('select[name="filtro_etiqueta"]').val('');
            $('select[name="filtro_fuente"]').val('');
            $('select[name="filtro_dispositivo"]').val('');
            $('input[name="busqueda"]').val('');
            $('input[name="filtro_selector"]').val('');
            $('#filtro_eventos_form').submit();
        });

        // Si cambias etiqueta/tipo/fuente/dispositivo, limpia el selector exacto para no arrastrarlo
        $('select[name="filtro_etiqueta"], select[name="filtro_tipo"], select[name="filtro_fuente"], select[name="filtro_dispositivo"]').on('change', function(){
            $('input[name="filtro_selector"]').val('');
        });

        // Toggle más filtros
        var hasExtras = (
            $('select[name="filtro_tipo"]').val() ||
            $('select[name="filtro_dispositivo"]').val() ||
            $('select[name="filtro_etiqueta"]').val() ||
            $('select[name="filtro_fuente"]').val() ||
            $('input[name="busqueda"]').val()
        );
        if (hasExtras) $('#reu-extra-filters').show();
        $('#btn_more_filters').on('click', function(){
            $('#reu-extra-filters').toggle();
        });
        // Mostrar/ocultar columnas según checkboxes (solo modo bruto)
        function toggleColumns() {
            $('.reu-checkbox-cols .col-toggle').each(function(){
                var col = $(this).data('col');
                var visible = $(this).is(':checked');
                $('.col-' + col).toggle(visible);
            });
        }
        $('.reu-checkbox-cols .col-toggle').on('change', toggleColumns);
        toggleColumns(); // Al cargar

        // Persistencia de columnas (vista en bruto)
        var LS_KEY = 'reu_cols_checked';
        function saveCols(){
            var cols = [];
            $('.reu-checkbox-cols .col-toggle:checked').each(function(){ cols.push($(this).data('col')); });
            try{ localStorage.setItem(LS_KEY, JSON.stringify(cols)); }catch(e){}
        }
        function loadCols(){
            try{
                var raw = localStorage.getItem(LS_KEY);
                if(!raw) return false;
                var cols = JSON.parse(raw) || [];
                if(!Array.isArray(cols) || cols.length===0) return false;
                $('.reu-checkbox-cols .col-toggle').each(function(){
                    var col = $(this).data('col');
                    $(this).prop('checked', cols.indexOf(col) !== -1);
                });
                toggleColumns();
                return true;
            }catch(e){ return false; }
        }
        // Presets
        $('#reu-preset-basic').on('click', function(){
            var basic = ['fecha','tipo','selector','nombre_etiqueta','fuente','dispositivo','pagina'];
            $('.reu-checkbox-cols .col-toggle').each(function(){
                var col = $(this).data('col');
                $(this).prop('checked', basic.indexOf(col) !== -1);
            });
            toggleColumns(); saveCols();
        });
        $('#reu-preset-full').on('click', function(){
            $('.reu-checkbox-cols .col-toggle').prop('checked', true);
            toggleColumns(); saveCols();
        });
        // Guardar cuando cambian
        $('.reu-checkbox-cols .col-toggle').on('change', function(){ toggleColumns(); saveCols(); });
        // Intentar cargar del storage
        loadCols();

        // Export para vista en bruto
        function reuCsvFilename(prefix) {
            var now = new Date();
            var pad = function(n){ return n.toString().padStart(2, '0'); };
            var ts = now.getFullYear().toString() +
                     pad(now.getMonth() + 1) +
                     pad(now.getDate()) + '_' +
                     pad(now.getHours()) +
                     pad(now.getMinutes()) +
                     pad(now.getSeconds());
            return prefix + '_' + ts + '.csv';
        }

        $('#exportar_csv_bruto').off('click').on('click', function(e){
            e.preventDefault();
            var data = $('#filtro_eventos_form').serialize();
            // Añade solo columnas visibles
            var cols = [];
            $('.reu-checkbox-cols .col-toggle:checked').each(function(){
                cols.push($(this).data('col'));
            });
            if(cols.length > 0){
                data += '&columnas=' + cols.join(',');
            }
            $.ajax({
                url: reuExport.ajaxurl,
                method: 'POST',
                data: data + '&action=reu_exportar_eventos_excel',
                xhrFields: { responseType: 'blob' },
                success: function(blob){
                    var filename = reuCsvFilename('eventos_registros_bruto');
                    if (window.navigator && window.navigator.msSaveOrOpenBlob) {
                        window.navigator.msSaveOrOpenBlob(blob, filename);
                    } else {
                        var url = window.URL.createObjectURL(blob);
                        var a = document.createElement('a');
                        a.href = url;
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        window.URL.revokeObjectURL(url);
                    }
                }
            });
        });

        // Export para vista agrupada
        $('#exportar_csv_agrupada').off('click').on('click', function(e){
            e.preventDefault();
            var data = $('#filtro_eventos_form').serialize();
            $.ajax({
                url: reuExport.ajaxurl,
                method: 'POST',
                data: data + '&action=reu_exportar_eventos_excel',
                xhrFields: { responseType: 'blob' },
                success: function(blob){
                    var filename = reuCsvFilename('eventos_registros_agrupados');
                    if (window.navigator && window.navigator.msSaveOrOpenBlob) {
                        window.navigator.msSaveOrOpenBlob(blob, filename);
                    } else {
                        var url = window.URL.createObjectURL(blob);
                        var a = document.createElement('a');
                        a.href = url;
                        a.download = filename;
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        window.URL.revokeObjectURL(url);
                    }
                }
            });
        });
    });
    </script>
    </div>
    <?php
}

// --- ENDPOINT AJAX PARA GUARDAR EVENTOS DESDE EL FRONTEND ---
add_action('wp_ajax_nopriv_reu_guardar_evento', 'reu_guardar_evento_log');
add_action('wp_ajax_reu_guardar_evento', 'reu_guardar_evento_log');
function reu_guardar_evento_log() {
    check_ajax_referer('registro_eventos_nonce', 'nonce');
    if (!isset($_POST['tipo']) || !isset($_POST['selector'])) wp_send_json_error('Faltan parámetros.');

    global $wpdb;
    $tabla = $wpdb->prefix . 'registro_eventos_log';

    // Rate limiting básico por IP: máx. 60 eventos por minuto
    $ip_rl = reu_get_client_ip();
    if ($ip_rl) {
        $key = 'reu_rl_' . md5($ip_rl);
        $cnt = (int) get_transient($key);
        if ($cnt >= 60) {
            wp_send_json_error('Límite de eventos alcanzado, intenta más tarde.');
        } else {
            set_transient($key, $cnt + 1, MINUTE_IN_SECONDS);
        }
    }
    $datos = [
        'fecha'             => current_time('mysql'),
        'tipo'              => sanitize_text_field($_POST['tipo']),
        'selector'          => sanitize_text_field($_POST['selector']),
        'nombre_etiqueta'   => sanitize_text_field($_POST['nombre_etiqueta'] ?? ''),
        'id_ads'            => sanitize_text_field($_POST['id_ads'] ?? ''),
        'telefono'          => sanitize_text_field($_POST['telefono'] ?? ''),
        'fuente'            => sanitize_text_field($_POST['fuente'] ?? ''),
        'dispositivo'       => sanitize_text_field($_POST['dispositivo'] ?? ''),
        'pagina'            => esc_url_raw($_POST['pagina'] ?? ''),
        'wc_session_id'     => '',
        'order_id'          => intval($_POST['order_id'] ?? 0),
        'items_count'       => (function_exists('WC') && WC()->cart) ? intval(WC()->cart->get_cart_contents_count()) : intval($_POST['items_count'] ?? 0),
        'cart_total'        => (function_exists('WC') && WC()->cart) ? floatval(WC()->cart->get_total('edit')) : floatval($_POST['cart_total'] ?? 0),
        'utm_source'        => sanitize_text_field($_POST['utm_source'] ?? ''),
        'utm_medium'        => sanitize_text_field($_POST['utm_medium'] ?? ''),
        'utm_campaign'      => sanitize_text_field($_POST['utm_campaign'] ?? ''),
        'utm_content'       => sanitize_text_field($_POST['utm_content'] ?? ''),
        'utm_term'          => sanitize_text_field($_POST['utm_term'] ?? ''),
        'gclid'             => sanitize_text_field($_POST['gclid'] ?? ''),
        'gbraid'            => sanitize_text_field($_POST['gbraid'] ?? ''),
        'gad_campaignid'    => sanitize_text_field($_POST['gad_campaignid'] ?? ''),
        'gad_source'        => sanitize_text_field($_POST['gad_source'] ?? ''),
        'ip'                => reu_get_client_ip(),
        'user_agent'        => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : ''
    ];

    // -------- FILTRO ANTI-NULL para todos los campos de campaña/ads --------
    foreach(['utm_source','utm_medium','utm_campaign','utm_content','utm_term','gclid','gbraid','gad_campaignid','gad_source','dispositivo','wc_session_id'] as $k){
            if(empty($datos[$k])) $datos[$k] = '';
        }
    // ----------------------------------------------------------------------

    // Insertar en base de datos
    $wpdb->insert($tabla, $datos);
    if ($wpdb->last_error) {
        error_log('ERROR SQL: ' . $wpdb->last_error);
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Datos insert (debug): ' . print_r($datos, true));
        }
        wp_send_json_error('ERROR SQL: ' . $wpdb->last_error);
    }
    wp_send_json_success('Evento registrado');
}

add_action('wp_ajax_reu_exportar_eventos_excel', function() {
    // Usar utilidades comunes para permisos y saneado
    reu_verify_ajax_permissions('manage_options', 'reu_exportar_eventos_excel', 'reu_exportar_nonce');

    if (function_exists('nocache_headers')) nocache_headers();
    if (function_exists('set_time_limit')) @set_time_limit(0);

    global $wpdb;
    $tabla = $wpdb->prefix . 'registro_eventos_log';

    // Saneado centralizado de parámetros POST
    $sanitized = reu_sanitize_post_data([
        'filtro_inicio', 'filtro_fin', 'filtro_fecha', 'filtro_tipo',
        'filtro_selector', 'filtro_etiqueta', 'filtro_fuente',
        'filtro_dispositivo', 'busqueda', 'vista_bruta'
    ]);

    $where = [];
    $params = [];
    $today = date('Y-m-d', current_time('timestamp'));

    // Precedencia: fecha específica > rango > hoy
    if (!empty($sanitized['filtro_fecha'])) {
        $fecha_filtro = $sanitized['filtro_fecha'];
        $start = $fecha_filtro . ' 00:00:00';
        $end   = date('Y-m-d', strtotime($fecha_filtro . ' +1 day')) . ' 00:00:00';
        // ignorar rango si se usa fecha
        $sanitized['filtro_inicio'] = '';
        $sanitized['filtro_fin'] = '';
    } elseif ($sanitized['filtro_inicio'] !== '' || $sanitized['filtro_fin'] !== '') {
        if ($sanitized['filtro_inicio'] === '' && $sanitized['filtro_fin'] !== '') $sanitized['filtro_inicio'] = $sanitized['filtro_fin'];
        if ($sanitized['filtro_fin'] === '' && $sanitized['filtro_inicio'] !== '') $sanitized['filtro_fin'] = $sanitized['filtro_inicio'];
        $start = $sanitized['filtro_inicio'] . ' 00:00:00';
        $end   = date('Y-m-d', strtotime($sanitized['filtro_fin'] . ' +1 day')) . ' 00:00:00';
        $fecha_filtro = '';
    } else {
        $fecha_filtro = $today;
        $start = $fecha_filtro . ' 00:00:00';
        $end   = date('Y-m-d', strtotime($fecha_filtro . ' +1 day')) . ' 00:00:00';
    }

    $where[] = '(fecha >= %s AND fecha < %s)';
    $params[] = $start; $params[] = $end;

    if ($sanitized['filtro_tipo'] !== '') {
        $where[] = 'tipo = %s';
        $params[] = $sanitized['filtro_tipo'];
    }
    if ($sanitized['filtro_selector'] !== '') {
        $where[] = 'selector = %s';
        $params[] = $sanitized['filtro_selector'];
    }
    if ($sanitized['filtro_etiqueta'] !== '' && $sanitized['filtro_selector'] === '') {
        $where[] = 'nombre_etiqueta = %s';
        $params[] = $sanitized['filtro_etiqueta'];
    }
    if ($sanitized['filtro_fuente'] !== '') {
        $where[] = 'fuente = %s';
        $params[] = $sanitized['filtro_fuente'];
    }
    if ($sanitized['filtro_dispositivo'] !== '') {
        $where[] = 'dispositivo = %s';
        $params[] = $sanitized['filtro_dispositivo'];
    }

    if ($sanitized['busqueda'] !== '') {
        $where[] = '(selector LIKE %s OR pagina LIKE %s OR telefono LIKE %s)';
        $busq = '%' . $sanitized['busqueda'] . '%';
        $params[] = $busq; $params[] = $busq; $params[] = $busq;
    }

    $where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

    $modo_bruto = $sanitized['vista_bruta'] == '1';

    // Columnas disponibles por defecto
    $todas_columnas = [
        'id','fecha','tipo','selector','nombre_etiqueta','id_ads','telefono',
        'fuente','dispositivo','pagina',
        'utm_source','utm_medium','utm_campaign','utm_content','utm_term',
        'gclid','gbraid','gad_campaignid','gad_source','ip','user_agent'
    ];

    $columnas = $todas_columnas;
    if ($modo_bruto && !empty($_POST['columnas'])) {
        $requested = explode(',', sanitize_text_field($_POST['columnas']));
        $columnas = array_values(array_intersect($todas_columnas, $requested));
        if (empty($columnas)) $columnas = $todas_columnas;
    }

    // Nombre de archivo y cabeceras
    $filename = $modo_bruto ? 'eventos_registros_bruto' : 'eventos_registros_agrupados';
    if (!empty($sanitized['filtro_inicio']) || !empty($sanitized['filtro_fin'])) {
        $filename .= '_' . ($sanitized['filtro_inicio'] ?: $fecha_filtro) . '_' . ($sanitized['filtro_fin'] ?: $fecha_filtro);
    } elseif (!empty($fecha_filtro)) {
        $filename .= '_' . $fecha_filtro;
    }
    $timestamp_suffix = current_time('Ymd_His');
    if ($timestamp_suffix) {
        $filename .= '_' . $timestamp_suffix;
    }
    $filename .= '.csv';

    $disposition = 'attachment; filename="' . $filename . '"';
    $disposition .= "; filename*=UTF-8''" . rawurlencode($filename);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: ' . $disposition);

    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF"); // BOM UTF-8 para Excel

    if ($modo_bruto) {
        // Encabezados dinámicos según columnas seleccionadas
        $encabezados = array_map(function($c){
            return ucfirst(str_replace('_', ' ', $c));
        }, $columnas);
        fputcsv($out, $encabezados, ';');

        $sql = "SELECT * FROM $tabla $where_sql ORDER BY fecha DESC";
        $registros = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);

        foreach ($registros as $row) {
            $fila = [];
            foreach ($columnas as $c) {
                if ($c === 'fuente') {
                    $fila[] = reu_csv_safe(reu_pretty_fuente($row[$c], $row));
                } else {
                    $fila[] = reu_csv_safe($row[$c]);
                }
            }
            fputcsv($out, $fila, ';');
        }
    } else {
        // Vista agrupada: columnas fijas
        fputcsv($out, [
            'Nº de Clicks', 'Tipo', 'Selector', 'Nombre Etiqueta', 'Teléfono',
            'Fuente', 'Dispositivo', 'Página', 'Fecha último evento'
        ], ';');

        $campos = [
            'tipo', 'selector', 'nombre_etiqueta', 'telefono', 'fuente', 'dispositivo', 'pagina'
        ];
        $group_by = implode(', ', $campos);
        $select = $group_by . ', COUNT(*) as num_eventos, MAX(fecha) as fecha_max';
        $sql = "SELECT $select FROM $tabla $where_sql GROUP BY $group_by ORDER BY fecha_max DESC";

        $registros = $wpdb->get_results($wpdb->prepare($sql, $params));
        foreach ($registros as $row) {
            fputcsv($out, [
                reu_csv_safe($row->num_eventos),
                reu_csv_safe($row->tipo),
                reu_csv_safe($row->selector),
                reu_csv_safe($row->nombre_etiqueta),
                reu_csv_safe($row->telefono),
                reu_csv_safe(reu_pretty_fuente($row->fuente, $row)),
                reu_csv_safe($row->dispositivo),
                reu_csv_safe($row->pagina),
                reu_csv_safe($row->fecha_max)
            ], ';');
        }
    }

    fclose($out);
    exit;
});
