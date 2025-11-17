<?php
    // includes/ajax-endpoints.php

    /**
     * Endpoint AJAX para obtener etiquetas desde JS (frontend).
     */
    add_action('wp_ajax_nopriv_reu_obtener_etiquetas', 'reu_obtener_etiquetas');
    add_action('wp_ajax_reu_obtener_etiquetas', 'reu_obtener_etiquetas');
    function reu_obtener_etiquetas() {
        $etiquetas = get_option('reu_etiquetas', []);
        wp_send_json_success($etiquetas);
    }

    /**
     * AJAX: Detección de etiquetas (Ads, Analytics, Facebook, LinkedIn, etc.)
     * SOLO autenticados con rol admin (sin hook nopriv) + nonce obligatorio.
     */
    add_action('wp_ajax_reu_detectar_etiqueta_ads', 'reu_ajax_detectar_etiquetas');

    function reu_ajax_detectar_etiquetas() {
        reu_verify_ajax_permissions('manage_options', 'reu_detect_ads_nonce', 'nonce');

        $url = home_url('/');
        $response = wp_remote_get($url);

        $data = [
            'ads'      => ['found' => false, 'codes' => []],
            'analytics'=> ['found' => false, 'codes' => []],
            'facebook' => ['found' => false, 'codes' => [], 'sources' => []],
            'linkedin' => ['found' => false, 'codes' => []],
            'tiktok'   => ['found' => false, 'codes' => []],
            'twitter'  => ['found' => false, 'codes' => []],
        ];

        if (!is_wp_error($response)) {
            $body = wp_remote_retrieve_body($response);

            // Google Ads
            if (preg_match_all('/AW-\d{6,}/', $body, $m_ads)) {
                $data['ads']['found'] = true;
                $data['ads']['codes'] = array_unique($m_ads[0]);
            }

            // Google Analytics (GA4, UA, GTM)
            if (preg_match_all('/(G-[A-Z0-9]{8,}|UA-\d{4,}-\d+|GTM-[A-Z0-9]+)/i', $body, $m_analytics)) {
                $data['analytics']['found'] = true;
                $data['analytics']['codes'] = array_unique($m_analytics[0]);
            }

            // Facebook Pixel
            $codes = [];
            $sources = [];

            if (preg_match_all("/fbq\\(['\"]init['\"],\\s*['\"](\\d+)['\"]\\)/", $body, $m_fb)) {
                foreach($m_fb[1] as $id) { $codes[] = $id; $sources[$id][] = 'Clásico'; }
            }
            if (preg_match_all('/"facebook"\s*:\s*\{"pixelIds":\["?(\d+)/', $body, $m_fbjs)) {
                foreach($m_fbjs[1] as $id) { $codes[] = $id; $sources[$id][] = 'PixelYourSite-JS'; }
            }
            if (preg_match_all('/facebook\.com\/tr\?id=(\d+)/', $body, $m_fbimg)) {
                foreach($m_fbimg[1] as $id) { $codes[] = $id; $sources[$id][] = 'PixelYourSite-noscript'; }
            }
            $pys_fb = get_option('pys_facebook');
            if (!empty($pys_fb['pixel_id']) && is_array($pys_fb['pixel_id'])) {
                foreach ($pys_fb['pixel_id'] as $id) {
                    if ($id && !in_array($id, $codes)) { $codes[] = $id; $sources[$id][] = 'PixelYourSite-config (pys_facebook)'; }
                }
            }
            if (count($codes) > 0) {
                $data['facebook']['found']   = true;
                $data['facebook']['codes']   = array_unique($codes);
                $data['facebook']['sources'] = $sources;
            } else {
                $data['facebook']['found']   = false;
                $data['facebook']['codes']   = [];
                $data['facebook']['sources'] = [];
            }

            // LinkedIn
            if (preg_match('/li_tag/i', $body) || preg_match('/partnerId[\'"]?\s*:\s*[\'"](\d{7,})[\'"]/', $body, $m_ln)) {
                $data['linkedin']['found'] = true;
                if (isset($m_ln[1])) $data['linkedin']['codes'][] = $m_ln[1];
            }

            // TikTok
            if (preg_match_all("/ttq\.load\(['\"](\w{8,})['\"]\)/", $body, $m_tt)) {
                $data['tiktok']['found'] = true;
                $data['tiktok']['codes'] = array_unique($m_tt[1]);
            }

            // Twitter/X
            if (preg_match_all("/twq\\(['\"]init['\"],['\"]([a-zA-Z0-9]{5,})['\"]\\)/", $body, $m_tw)) {
                $data['twitter']['found'] = true;
                $data['twitter']['codes'] = array_unique($m_tw[1]);
            }
        }
        wp_send_json_success($data);
    }

    /**
     * Recargar la tabla de etiquetas (admin). Un solo handler.
     */
    add_action('wp_ajax_reu_recargar_tabla_etiquetas', 'reu_recargar_tabla_etiquetas');
    function reu_recargar_tabla_etiquetas() {
        reu_verify_ajax_permissions('manage_options', 'reu_tabla_etiquetas_nonce', 'nonce');

        $sanitized = reu_sanitize_post_data(['buscar_nombre', 'filtro_tipo', 'etq_paged']);
        $_GET['buscar_nombre'] = $sanitized['buscar_nombre'];
        $_GET['filtro_tipo']   = $sanitized['filtro_tipo'];
        $_GET['etq_paged']     = $sanitized['etq_paged'] ?: 1;

        if (function_exists('reu_pinta_tabla_etiquetas')) {
            reu_pinta_tabla_etiquetas(true);
        }
        wp_die();
    }

    /**
     * Sincronizar etiquetas automáticas de posts (admin).
     */
    add_action('wp_ajax_reu_sincronizar_etiquetas_posts', 'reu_sincronizar_etiquetas_posts');
    add_action('wp_ajax_reu_preview_sincronizar_etiquetas_posts', 'reu_preview_sincronizar_etiquetas_posts');
    add_action('wp_ajax_reu_restore_etiquetas', 'reu_restore_etiquetas_ajax');
    add_action('wp_ajax_reu_repair_etiquetas', 'reu_repair_etiquetas_ajax');
    function reu_sincronizar_etiquetas_posts() {
        // Reemplazamos la validación manual por la función centralizada que
        // verifica permisos y nonce de forma segura.
        reu_verify_ajax_permissions('manage_options', 'reu_posts_sync_nonce', 'nonce');

        $etiquetas = reu_get_etiquetas_safe();

        $ya_asignados = [];

        foreach ($etiquetas as $etq) {
            if (!empty($etq['selector'])) {
                $ya_asignados[$etq['selector']] = $etq;
            }
        }

        $args = [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ];
        $post_ids = get_posts($args);

        $creados = 0;
        $actualizados = 0;

        foreach ($post_ids as $post_id) {
            $selector = 'post_id_' . $post_id;
            $titulo   = get_the_title($post_id);

            if (isset($ya_asignados[$selector])) {
                // Ya existe: actualiza nombre si ha cambiado
                if (($ya_asignados[$selector]['nombre_etiqueta'] ?? '') !== $titulo) {
                    foreach ($etiquetas as &$e) {
                        if (($e['selector'] ?? '') === $selector) {
                            $e['nombre_etiqueta'] = $titulo;
                        }
                    }
                    $actualizados++;
                }
            } else {
                $etiquetas[] = [
                    'tipo'            => 'Blog Post',
                    'selector'        => $selector,
                    'telefono'        => '',
                    'nombre_etiqueta' => $titulo,
                    'id_ads'          => ''
                ];
                $creados++;
            }
        }

        update_option('reu_etiquetas', $etiquetas);

        wp_send_json_success([
            'creados'      => $creados,
            'actualizados' => $actualizados,
            'total'        => count($post_ids),
        ]);
        wp_die();
    }
        
        function reu_preview_sincronizar_etiquetas_posts() {
            reu_verify_ajax_permissions('manage_options', 'reu_posts_sync_nonce', 'nonce');

            $etiquetas = reu_get_etiquetas_safe();
            $ya_asignados = [];
            foreach ($etiquetas as $etq) {
                if (!empty($etq['selector'])) {
                    $ya_asignados[$etq['selector']] = $etq;
                }
            }

            $post_ids = get_posts([
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
            ]);

            $creados = 0;
            $actualizados = 0;

            foreach ($post_ids as $post_id) {
                $selector = 'post_id_' . $post_id;
                $titulo   = get_the_title($post_id);

                if (isset($ya_asignados[$selector])) {
                    if (($ya_asignados[$selector]['nombre_etiqueta'] ?? '') !== $titulo) {
                        $actualizados++;
                    }
                } else {
                    $creados++;
                }
            }

            wp_send_json_success([
                'creados'      => $creados,
                'actualizados' => $actualizados,
                'total'        => count($post_ids),
            ]);
            wp_die();
        }

    function reu_restore_etiquetas_ajax() {
        reu_verify_ajax_permissions('manage_options', 'reu_etq_tools_nonce', 'nonce');

        $backup = get_option('reu_etiquetas_backup', []);
        if (!is_array($backup) || empty($backup)) {
            wp_send_json_error(['error' => 'No hay copia de seguridad disponible.']);
            return;
        }

        update_option('reu_etiquetas', $backup);

        wp_send_json_success([
            'restauradas' => count($backup),
        ]);
        wp_die();
    }

    function reu_repair_etiquetas_ajax() {
        reu_verify_ajax_permissions('manage_options', 'reu_etq_tools_nonce', 'nonce');

        $raw = get_option('reu_etiquetas', '');
        if (!is_string($raw)) {
            wp_send_json_error(['error' => 'La opción actual no se puede reparar automáticamente.']);
            return;
        }

        $fixed = function_exists('reu_fix_serialized_lengths') ? reu_fix_serialized_lengths($raw) : '';
        $arr = @unserialize($fixed ?: $raw);
        if (!is_array($arr) || empty($arr)) {
            wp_send_json_error(['error' => 'No se pudo reparar la opción actual.']);
            return;
        }

        update_option('reu_etiquetas', $arr);

        wp_send_json_success([
            'reparadas' => count($arr),
        ]);
        wp_die();
    }

    add_action('wp_ajax_reu_reconstruir_etiquetas_logs', 'reu_reconstruir_etiquetas_logs');
    add_action('wp_ajax_reu_preview_reconstruir_etiquetas', 'reu_preview_reconstruir_etiquetas');
    add_action('wp_ajax_reu_preview_restore_etiquetas', 'reu_preview_restore_etiquetas');
    add_action('wp_ajax_reu_preview_repair_etiquetas', 'reu_preview_repair_etiquetas');

    function reu_reconstruir_etiquetas_logs() {
        reu_verify_ajax_permissions('manage_options', 'reu_reconstruir_logs_nonce', 'nonce');

        global $wpdb;
        $tabla = $wpdb->prefix . 'registro_eventos_log';
        $rows = $wpdb->get_results(
            "SELECT tipo, selector, telefono, nombre_etiqueta, id_ads FROM $tabla GROUP BY tipo, selector, telefono, nombre_etiqueta, id_ads",
            ARRAY_A
        );

        $etiquetas = reu_get_etiquetas_safe();

        $map = [];
        foreach ($etiquetas as $e) {
            if (!empty($e['selector'])) $map[$e['selector']] = $e;
        }

        $creados = 0; $actualizados = 0;
        foreach ($rows as $r) {
            $selector = $r['selector'];
            if (!$selector) continue;
            $nuevo = [
                'tipo'            => $r['tipo'] ?? '',
                'selector'        => $selector,
                'telefono'        => $r['telefono'] ?? '',
                'nombre_etiqueta' => $r['nombre_etiqueta'] ?? '',
                'id_ads'          => $r['id_ads'] ?? '',
            ];
            if (!isset($map[$selector])) {
                $map[$selector] = $nuevo;
                $creados++;
            } else {
                $changed = false;
                foreach (['tipo','telefono','nombre_etiqueta','id_ads'] as $k) {
                    if (empty($map[$selector][$k]) && !empty($nuevo[$k])) {
                        $map[$selector][$k] = $nuevo[$k];
                        $changed = true;
                    }
                }
                if ($changed) $actualizados++;
            }
        }

        update_option('reu_etiquetas', array_values($map));

        wp_send_json_success(['creados' => $creados, 'actualizados' => $actualizados, 'total' => count($map)]);
        wp_die();
    }

    function reu_preview_reconstruir_etiquetas() {
        reu_verify_ajax_permissions('manage_options', 'reu_reconstruir_logs_nonce', 'nonce');

        global $wpdb;
        $tabla = $wpdb->prefix . 'registro_eventos_log';
        $rows = $wpdb->get_results(
            "SELECT tipo, selector, telefono, nombre_etiqueta, id_ads FROM $tabla GROUP BY tipo, selector, telefono, nombre_etiqueta, id_ads",
            ARRAY_A
        );

        $etiquetas = reu_get_etiquetas_safe();

        $existentes = [];
        foreach ($etiquetas as $etq) {
            if (!empty($etq['selector'])) {
                $existentes[$etq['selector']] = $etq;
            }
        }

        $preview_map = $existentes;
        $creables = 0;
        $actualizables = 0;
        foreach ($rows as $r) {
            $selector = $r['selector'];
            if (!$selector) {
                continue;
            }
            $nuevo = [
                'tipo'            => $r['tipo'] ?? '',
                'selector'        => $selector,
                'telefono'        => $r['telefono'] ?? '',
                'nombre_etiqueta' => $r['nombre_etiqueta'] ?? '',
                'id_ads'          => $r['id_ads'] ?? '',
            ];
            if (!isset($preview_map[$selector])) {
                $preview_map[$selector] = $nuevo;
                $creables++;
            } else {
                $existente = $preview_map[$selector];
                $changed = false;
                foreach (['tipo','telefono','nombre_etiqueta','id_ads'] as $k) {
                    if (empty($existente[$k]) && !empty($nuevo[$k])) {
                        $existente[$k] = $nuevo[$k];
                        $changed = true;
                    }
                }
                if ($changed) {
                    $preview_map[$selector] = $existente;
                    $actualizables++;
                }
            }
        }

        wp_send_json_success([
            'creables'      => $creables,
            'actualizables' => $actualizables,
            'existentes'    => count($existentes),
            'total_logs'    => count($rows),
        ]);
        wp_die();
    }

    function reu_preview_restore_etiquetas() {
        reu_verify_ajax_permissions('manage_options', 'reu_etq_tools_nonce', 'nonce');

        $backup = get_option('reu_etiquetas_backup', []);
        if (!is_array($backup)) {
            $backup = [];
        }

        $actuales = reu_get_etiquetas_safe();

        wp_send_json_success([
            'en_backup' => count($backup),
            'actuales'  => count($actuales),
        ]);
        wp_die();
    }

    function reu_preview_repair_etiquetas() {
        reu_verify_ajax_permissions('manage_options', 'reu_etq_tools_nonce', 'nonce');

        $raw = get_option('reu_etiquetas', '');
        $possible = false;
        $count = 0;

        if (is_string($raw)) {
            $fixed = function_exists('reu_fix_serialized_lengths') ? reu_fix_serialized_lengths($raw) : '';
            $arr = @unserialize($fixed ?: $raw);
            if (is_array($arr) && !empty($arr)) {
                $possible = true;
                $count = count($arr);
            }
        }

        wp_send_json_success([
            'possible' => $possible,
            'count'    => $count,
        ]);
        wp_die();
    }
