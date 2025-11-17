<?php
    // includes/etiquetas.php
    // Compat: leer y normalizar la opción de etiquetas aunque el formato difiera por versiones
    if (!function_exists('reu_get_etiquetas_normalized')) {
        function reu_get_etiquetas_normalized() {
            $raw = get_option('reu_etiquetas', []);
            $etqs = $raw;
            if (is_string($raw)) {
                $try = json_decode($raw, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($try)) {
                    $etqs = $try;
                } else {
                    $maybe = @unserialize($raw);
                    if ($maybe !== false && is_array($maybe)) {
                        $etqs = $maybe;
                    } else {
                        // Intentar reparar longitudes de cadenas serializadas dañadas por migraciones
                        $fixed = reu_fix_serialized_lengths($raw);
                        if ($fixed) {
                            $maybe2 = @unserialize($fixed);
                            if ($maybe2 !== false && is_array($maybe2)) {
                                $etqs = $maybe2;
                            }
                        }
                    }
                }
            } elseif (is_object($raw)) {
                $etqs = json_decode(json_encode($raw), true);
            }
            if (!is_array($etqs)) $etqs = [];

            // Normalizar cada elemento a claves estándar
            $out = [];
            foreach ($etqs as $e) {
                if (is_object($e)) $e = json_decode(json_encode($e), true);
                if (!is_array($e)) continue;
                $norm = [
                    'tipo'            => $e['tipo']            ?? ($e['event_type'] ?? ($e['type'] ?? '')),
                    'selector'        => $e['selector']        ?? ($e['css_id'] ?? ($e['id'] ?? '')),
                    'telefono'        => $e['telefono']        ?? ($e['phone'] ?? ''),
                    'nombre_etiqueta' => $e['nombre_etiqueta'] ?? ($e['nombre'] ?? ($e['label'] ?? '')),
                    'id_ads'          => $e['id_ads']          ?? ($e['conversion_id'] ?? ($e['google_ads_id'] ?? '')),
                    'hs_guid'         => $e['hs_guid']         ?? ($e['hubspot_guid'] ?? ''),
                ];
                // omitir entradas sin selector o sin nombre para evitar basura
                if (!empty($norm['selector']) && !empty($norm['nombre_etiqueta'])) {
                    $out[] = $norm;
                }
            }
            return $out;
        }
    }

    if (!function_exists('reu_fix_serialized_lengths')) {
        function reu_fix_serialized_lengths($str) {
            if (!is_string($str) || strpos($str, 's:') === false) return '';
            // Recalcular longitudes de s:N:"..."; a partir del contenido entre comillas
            $pattern = '/s:(\d+):"(.*?)";/s';
            $fixed = preg_replace_callback($pattern, function($m){
                $content = $m[2];
                $len = strlen($content); // bytes
                return 's:' . $len . ':"' . $content . '";';
            }, $str);
            return $fixed;
        }
    }
    /**
     * Pantalla de gestión de etiquetas (añadir/editar/eliminar) con validación y avisos.
     */
    function reu_configurar_etiqueta() {
        $mensaje      = "";
        $editando     = false;
        $edit_selector = null;
        $datos_editar = [];

        // Mostrar mensajes de éxito tras recarga
        if (isset($_GET['success'])) {
            switch ($_GET['success']) {
                case 'guardado':
                    $mensaje = "<div class='notice notice-success reu-allow-notice'><p>Etiqueta guardada correctamente.</p></div>";
                    break;
                case 'editado':
                    $mensaje = "<div class='notice notice-success reu-allow-notice'><p>Etiqueta editada correctamente.</p></div>";
                    break;
                case 'eliminado':
                    $mensaje = "<div class='notice notice-success reu-allow-notice'><p>Etiqueta eliminada correctamente.</p></div>";
                    break;
                case 'eliminados':
                    $count = isset($_GET['count']) ? max(0, intval($_GET['count'])) : 0;
                    if ($count > 0) {
                        $mensaje = "<div class='notice notice-success reu-allow-notice'><p>Se eliminaron {$count} etiquetas.</p></div>";
                    } else {
                        $mensaje = "<div class='notice notice-warning reu-allow-notice'><p>No se eliminaron etiquetas.</p></div>";
                    }
                    break;
            }
        }

        // Herramientas de mantenimiento de etiquetas (restaurar/repair)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reu_restore_etiquetas'])) {
            check_admin_referer('reu_etq_tools_nonce');
            $backup = get_option('reu_etiquetas_backup', []);
            if (!empty($backup)) {
                update_option('reu_etiquetas', $backup);
                $mensaje = "<div class='notice notice-success reu-allow-notice'><p>Etiquetas restauradas desde el último backup.</p></div>";
            } else {
                $mensaje = "<div class='notice notice-warning reu-allow-notice'><p>No hay backup de etiquetas disponible.</p></div>";
            }
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reu_repair_etiquetas'])) {
            check_admin_referer('reu_etq_tools_nonce');
            $raw = get_option('reu_etiquetas', '');
            if (is_string($raw)) {
                $fixed = function_exists('reu_fix_serialized_lengths') ? reu_fix_serialized_lengths($raw) : '';
                $arr = @unserialize($fixed ?: $raw);
                if (is_array($arr) && !empty($arr)) {
                    update_option('reu_etiquetas', $arr);
                    $mensaje = "<div class='notice notice-success reu-allow-notice'><p>Etiquetas reparadas y guardadas.</p></div>";
                } else {
                    $mensaje = "<div class='notice notice-warning reu-allow-notice'><p>No fue posible reparar la opción actual.</p></div>";
                }
            }
        }

        // Obtener etiquetas (normalizadas por compatibilidad)
        $etiquetas = reu_get_etiquetas_normalized();

        // Eliminar varias etiquetas seleccionadas (POST)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reu_bulk_delete'])) {
            if (!isset($_POST['reu_bulk_nonce']) || !wp_verify_nonce($_POST['reu_bulk_nonce'], 'reu_bulk_delete_action')) {
                wp_die('Acción no autorizada (nonce).');
            }
            $seleccionadas = isset($_POST['selected_selectors']) ? (array) $_POST['selected_selectors'] : [];
            $seleccionadas = array_values(array_filter(array_unique(array_map('sanitize_text_field', $seleccionadas))));

            if (!empty($seleccionadas)) {
                $restantes = array_values(array_filter($etiquetas, function($etq) use ($seleccionadas) {
                    return !in_array($etq['selector'] ?? '', $seleccionadas, true);
                }));
                $eliminadas = count($etiquetas) - count($restantes);

                if ($eliminadas > 0) {
                    update_option('reu_etiquetas', $restantes);

                    $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 20;
                    if (!in_array($per_page, [20, 50, 100], true)) {
                        $per_page = 20;
                    }
                    $total_restantes = count($restantes);
                    $total_paginas   = $total_restantes > 0 ? max(1, ceil($total_restantes / $per_page)) : 1;
                    $current_page = isset($_POST['etq_paged']) ? max(1, intval($_POST['etq_paged'])) : 1;
                    if ($current_page > $total_paginas) {
                        $current_page = $total_paginas;
                    }
                    if ($current_page < 1) {
                        $current_page = 1;
                    }
                    $redirect_args = [
                        'page'      => 'registro_eventos',
                        'success'   => 'eliminados',
                        'count'     => $eliminadas,
                        'per_page'  => $per_page,
                        'etq_paged' => $current_page,
                    ];

                    $keep_keys = ['buscar_nombre', 'filtro_tipo'];
                    foreach ($keep_keys as $key) {
                        if (!empty($_POST[$key])) {
                            $redirect_args[$key] = sanitize_text_field($_POST[$key]);
                        }
                    }

                    wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
                    exit;
                } else {
                    $mensaje = "<div class='notice notice-warning reu-allow-notice'><p>No se encontraron etiquetas coincidentes para eliminar.</p></div>";
                }
            } else {
                $mensaje = "<div class='notice notice-warning reu-allow-notice'><p>Selecciona al menos una etiqueta.</p></div>";
            }
        }

        // Eliminar etiqueta por selector único (redirige después) + nonce
        if (isset($_GET['eliminar_selector'])) {
            if ( ! isset($_GET['_wpnonce']) || ! wp_verify_nonce($_GET['_wpnonce'], 'reu_eliminar_etiqueta')) {
                wp_die('Acción no autorizada (nonce).');
            }
            $eliminar_selector = sanitize_text_field($_GET['eliminar_selector']);
            $nuevas            = [];
            foreach ($etiquetas as $etq) {
                if (($etq['selector'] ?? '') !== $eliminar_selector) {
                    $nuevas[] = $etq;
                }
            }
            update_option('reu_etiquetas', $nuevas);
            wp_safe_redirect( admin_url('admin.php?page=registro_eventos&success=eliminado') );
            exit;
        }

        // Editar etiqueta - cargar valores
        if (isset($_GET['editar_selector'])) {
            $editando     = true;
            $edit_selector = sanitize_text_field($_GET['editar_selector']);
            foreach ($etiquetas as $idx => $etq) {
                if (($etq['selector'] ?? '') === $edit_selector) {
                    $datos_editar = $etq;
                    $edit_index   = $idx;
                    break;
                }
            }
        }

        // Guardar nueva o editar etiqueta (redirige después)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reu_guardar_etiqueta'])) {
            $tipo     = ($_POST['tipo_evento'] === 'Otro') ? sanitize_text_field($_POST['tipo_evento_otro']) : sanitize_text_field($_POST['tipo_evento']);
            $selector = sanitize_text_field($_POST['selector_css']);
            $telefono = sanitize_text_field($_POST['telefono']);
            $nombre_etiqueta = sanitize_text_field($_POST['nombre_etiqueta']);
            $id_ads   = sanitize_text_field($_POST['id_ads']);
            // GUID del formulario HubSpot (solo aplica para tipo Formulario HubSpot)
            $hs_guid  = isset($_POST['hs_guid']) ? sanitize_text_field($_POST['hs_guid']) : '';
            // Normalizar el GUID de HubSpot: sólo minúsculas, dígitos y guiones
            if ( $hs_guid !== '' ) {
                $hs_guid = strtolower( preg_replace( '/[^a-zA-Z0-9\-]/', '', $hs_guid ) );
            }
            // Si el tipo es Formulario HubSpot y hay GUID, genera selector automáticamente.
            if (strcasecmp($tipo, 'Formulario HubSpot') === 0 && ! empty($hs_guid)) {
                $selector = 'reu-trigger-hsform-' . $hs_guid;
            }

            // VALIDACIONES
            $errores = [];

            if (empty($selector)) {
                $errores[] = "El campo <b>Selector CSS</b> es obligatorio.";
            } elseif (preg_match('/[^a-zA-Z0-9_\-]/', $selector)) {
                $errores[] = "El <b>Selector CSS</b> solo puede contener letras, números, guiones y guiones bajos.";
            }

            if (empty($nombre_etiqueta)) {
                $errores[] = "El campo <b>Nombre de la etiqueta</b> es obligatorio.";
            }

            if (empty($tipo)) {
                $errores[] = "El campo <b>Tipo de evento</b> es obligatorio.";
            }

            // Duplicados
            // Para formularios HubSpot comprobamos duplicado por GUID (hs_guid),
            // de lo contrario, comprobamos duplicado por selector.
            if ( ! $editando ) {
                foreach ( $etiquetas as $etq ) {
                    // Si ambos son HubSpot y tienen mismo GUID, error
                    if ( strcasecmp( $tipo, 'Formulario HubSpot' ) === 0 &&
                         isset( $hs_guid ) && $hs_guid !== '' &&
                         strcasecmp( $etq['tipo'] ?? '', 'Formulario HubSpot' ) === 0 &&
                         isset( $etq['hs_guid'] ) && $etq['hs_guid'] === $hs_guid ) {
                        $errores[] = 'Ya existe una etiqueta para este formulario HubSpot.';
                        break;
                    }
                    // Si no es HubSpot, o tipos distintos, comprobamos duplicado de selector
                    if ( ( $etq['selector'] ?? '' ) === $selector ) {
                        $errores[] = 'Ya existe una etiqueta con ese <b>Selector CSS</b>.';
                        break;
                    }
                }
            } else {
                foreach ( $etiquetas as $idx => $etq ) {
                    // Al editar HubSpot, impedimos duplicar GUID salvo que sea el mismo registro
                    if ( strcasecmp( $tipo, 'Formulario HubSpot' ) === 0 &&
                         isset( $hs_guid ) && $hs_guid !== '' &&
                         strcasecmp( $etq['tipo'] ?? '', 'Formulario HubSpot' ) === 0 &&
                         isset( $etq['hs_guid'] ) && $etq['hs_guid'] === $hs_guid &&
                         $idx != $edit_index ) {
                        $errores[] = 'Ya existe otra etiqueta para este formulario HubSpot.';
                        break;
                    }
                    // Duplicado de selector salvo el mismo registro
                    if ( ( $etq['selector'] ?? '' ) === $selector && $etq['selector'] !== $edit_selector ) {
                        $errores[] = 'Ya existe otra etiqueta con ese <b>Selector CSS</b>.';
                        break;
                    }
                }
            }

        if ($errores) {
            // Construir el mensaje de error usando <p> en lugar de <ul><li> para que
            // los estilos de .notice p aplicados en el CSS se respeten. Cada
            // error se envuelve en su propio párrafo.
            $mensaje  = "<div class='notice notice-error reu-allow-notice'>";
            foreach ($errores as $err) {
                // Escapar la cadena por seguridad y evitar HTML no deseado.
                $mensaje .= '<p>' . $err . '</p>';
            }
            $mensaje .= '</div>';
                // Mantener valores en el formulario tras error (tanto para nuevas etiquetas como para edición)
                $datos_editar = [
                    'tipo'            => $tipo,
                    'selector'        => $selector,
                    'telefono'        => $telefono,
                    'nombre_etiqueta' => $nombre_etiqueta,
                    'id_ads'          => $id_ads,
                    'hs_guid'         => $hs_guid,
                ];
            } else {
                if ($editando && isset($edit_index)) {
                    $etiquetas[$edit_index] = [
                        'tipo'            => $tipo,
                        'selector'        => $selector,
                        'telefono'        => $telefono,
                        'nombre_etiqueta' => $nombre_etiqueta,
                        'id_ads'          => $id_ads,
                        'hs_guid'         => $hs_guid,
                    ];
                    update_option( 'reu_etiquetas', $etiquetas );
                    // Redirigir de forma segura tras editar
                    wp_redirect( admin_url( 'admin.php?page=registro_eventos' ) . '&success=editado' );
                    exit;
                } else {
                    $etiquetas[] = [
                        'tipo'            => $tipo,
                        'selector'        => $selector,
                        'telefono'        => $telefono,
                        'nombre_etiqueta' => $nombre_etiqueta,
                        'id_ads'          => $id_ads,
                        'hs_guid'         => $hs_guid,
                    ];
                    update_option('reu_etiquetas', $etiquetas);
                    // Redirigir de forma segura al listado tras guardar. Se usa wp_redirect en lugar
                    // de wp_safe_redirect para evitar posibles bloqueos con query args.
                    wp_redirect( admin_url( 'admin.php?page=registro_eventos' ) . '&success=guardado' );
                    exit;
                }
            }
        }

        // Recargar etiquetas tras edición/eliminación
        $etiquetas = reu_get_etiquetas_normalized();

        // Tipos predefinidos
        $tipos_predef = [
            'Formulario',
            'Teléfono',
            'WhatsApp',
            'Descarga PDF',
            'Banner',
            'Audio',
            'Video',
            'Formulario HubSpot',
        ];
        // Determinar el tipo actual a mostrar en el formulario. Si hay datos previos
        // (por ejemplo tras un error) se utiliza ese valor, tanto en edición
        // como en creación de nueva etiqueta.
        $tipo_actual = isset($datos_editar['tipo']) ? $datos_editar['tipo'] : '';
        $es_personalizado = ($tipo_actual && ! in_array($tipo_actual, $tipos_predef));
        ?>
        <div class="wrap">
            <h1><?php echo $editando ? 'Editar Etiqueta' : 'Configurar Etiqueta'; ?></h1>
            <?php echo $mensaje; ?>
            <form method="post">
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="tipo_evento">Tipo de Evento</label></th>
                        <td>
                            <select name="tipo_evento" id="tipo_evento" onchange="mostrarTelefonoYInput(this.value); mostrarHubSpot(this.value);">
                                <option value="">-- Selecciona tipo --</option>
                            <?php foreach ($tipos_predef as $tipo_pre): ?>
                                <option value="<?php echo esc_attr($tipo_pre); ?>" <?php echo ($tipo_actual === $tipo_pre) ? 'selected' : ''; ?>><?php echo esc_html($tipo_pre); ?></option>
                            <?php endforeach; ?>
                                <option value="Otro" <?php if ($es_personalizado) echo 'selected'; ?>>Otro (personalizado)</option>
                            </select>
                            <input name="tipo_evento_otro" type="text" id="tipo_evento_otro" class="reu-input-otro <?php echo $es_personalizado ? '' : 'is-hidden'; ?>" value="<?php echo $es_personalizado ? esc_attr($tipo_actual) : ''; ?>" placeholder="Escribe tu propio tipo de evento">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="selector_css">Selector CSS</label></th>
                        <td>
                    <input name="selector_css" type="text" id="selector_css" value="<?php echo esc_attr($datos_editar['selector'] ?? ''); ?>" class="regular-text" <?php echo (isset($datos_editar['tipo']) && strcasecmp($datos_editar['tipo'], 'Formulario HubSpot') === 0) ? 'readonly' : ''; ?> required>
                            <div class="reu-field-help">
                                Escribe solo el <strong>nombre del ID</strong> del elemento, <b>sin el símbolo</b> <code>#</code> ni espacios. Ejemplo: <code>mi_formulario</code><br>
                                <b>¿Dónde se coloca?</b> Debe ser el <b>ID</b> del formulario o elemento HTML que quieras rastrear.
                                <ul class="reu-list-nested">
                                    <li>
                                        <b>HTML clásico:</b> Si tu formulario es <code>&lt;form id="mi_formulario"&gt;...&lt;/form&gt;</code>, escribe <code>mi_formulario</code>.
                                    </li>
                                    <li>
                                        <b>Elementor Pro:</b> Selecciona el formulario en el editor de Elementor, ve a la pestaña <b>Avanzado</b>, añade un valor en el campo <b>ID de CSS</b> (por ejemplo, <code>formulario_contacto</code>) y usa ese mismo nombre aquí.
                                    </li>
                                </ul>
                                <span class="reu-field-help-tip">
                                    Si tienes dudas, haz clic derecho en el formulario y selecciona “Inspeccionar” para ver su atributo <code>id</code> en el código HTML.
                                </span>
                            </div>
                        </td>
                    </tr>
                    <tr id="fila-hs-guid" <?php
                        // Mostrar la fila del GUID cuando el tipo actual es Formulario HubSpot
                        $mostrar_hs = ($tipo_actual === 'Formulario HubSpot');
                        echo $mostrar_hs ? '' : 'class="is-hidden"';
                    ?>>
                        <th scope="row"><label for="hs_guid">HubSpot Form GUID</label></th>
                        <td>
                    <input name="hs_guid" type="text" id="hs_guid" value="<?php echo esc_attr($datos_editar['hs_guid'] ?? ''); ?>" class="regular-text" placeholder="400fae17-f3f3-42a1-86f8-3c7748cc2f75">
                            <div class="reu-field-help">
                                Pega aquí el ID del formulario (GUID) que proporciona HubSpot. Este valor se utiliza para generar el selector automáticamente.
                            </div>
                        </td>
                    </tr>
                    <tr id="fila-telefono" <?php
                        // Mostrar la fila del teléfono si el tipo actual es Teléfono o contiene 'tel'
                        $mostrar_tel = (strcasecmp($tipo_actual, 'Teléfono') === 0 || ($tipo_actual && strpos(strtolower($tipo_actual), 'tel') !== false));
                        echo $mostrar_tel ? '' : 'class="is-hidden"';
                    ?>>
                        <th scope="row"><label for="telefono">Teléfono</label></th>
                        <td>
                        <input name="telefono" type="text" id="telefono" value="<?php echo esc_attr($datos_editar['telefono'] ?? ''); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="nombre_etiqueta">Nombre de la etiqueta</label></th>
                        <td>
                            <input name="nombre_etiqueta" type="text" id="nombre_etiqueta" value="<?php echo esc_attr($datos_editar['nombre_etiqueta'] ?? ''); ?>" class="regular-text" required>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="id_ads">ID de conversión de Google Ads</label></th>
                        <td>
                            <input name="id_ads" type="text" id="id_ads" value="<?php echo esc_attr($datos_editar['id_ads'] ?? ''); ?>" class="regular-text" placeholder="AW-XXXXXX/XXXXXX">
                            <div class="reu-field-help">
                                Introduce aquí el ID de conversión (Conversion ID) de Google Ads para este evento.<br>
                                Lo encontrarás en Google Ads &gt; Herramientas &gt; Conversiones &gt; Detalles de la acción de conversión.<br>
                                <a href="https://support.google.com/google-ads/answer/12216226?hl=es" target="_blank">¿Dónde encontrar el ID de conversión?</a>
                            </div>
                        </td>
                    </tr>
                </table>
                <p class="submit reu-submit">
                    <input type="submit" name="reu_guardar_etiqueta" id="submit" class="button button-primary" value="<?php echo $editando ? 'Actualizar Etiqueta' : 'Guardar Etiqueta'; ?>">
                    <?php if ($editando): ?>
                        <a href="<?php echo admin_url('admin.php?page=registro_eventos'); ?>" class="button">Cancelar</a>
                    <?php endif; ?>
                    

                    <br><br>

                    <button id="reu-actualizar-posts-etiquetas" type="button" class="button button-secondary">
                        Asignar/Actualizar etiquetas Blog (posts)
                    </button>
                    <p class="reu-field-help">
                        Sincroniza etiquetas automáticas para las entradas del blog usando su ID de post.
                    </p>
                    <span id="reu-posts-etiquetas-msg" class="reu-inline-feedback" aria-live="polite"></span>

                    <script>
                    jQuery(function($){
                        const $btn = $('#reu-actualizar-posts-etiquetas');
                        const $msg = $('#reu-posts-etiquetas-msg');
                        const syncNonce = '<?php echo esc_js( wp_create_nonce('reu_posts_sync_nonce') ); ?>';
                        const tablaNonce = '<?php echo esc_js( wp_create_nonce('reu_tabla_etiquetas_nonce') ); ?>';
                        let postsMsgTimeout = null;

                        function setPostsMsg(state, text, allowHtml) {
                            if (!$msg.length) return;
                            $msg.removeClass('is-working is-success is-error');
                            if (postsMsgTimeout) {
                                clearTimeout(postsMsgTimeout);
                                postsMsgTimeout = null;
                            }
                            if (!state || !text) {
                                $msg.text('');
                                return;
                            }
                            let cls = '';
                            if (state === 'working') cls = 'is-working';
                            else if (state === 'success') cls = 'is-success';
                            else if (state === 'error') cls = 'is-error';
                            if (cls) $msg.addClass(cls);
                            if (allowHtml) $msg.html(text);
                            else $msg.text(text);
                            if (state === 'success' || state === 'error' || state === 'info') {
                                postsMsgTimeout = setTimeout(function(){
                                    setPostsMsg('', '');
                                }, 6000);
                            }
                        }

                        function recargarTabla() {
                            $.post(ajaxurl, {
                                action:'reu_recargar_tabla_etiquetas',
                                nonce: tablaNonce
                            }, function(tabla){
                                $('#reu-etiquetas-table-wrap').html(tabla);
                                if (window.reuInitBulkControls) {
                                    window.reuInitBulkControls();
                                }
                            });
                        }

                        $btn.on('click', function(e){
                            e.preventDefault();
                            setPostsMsg('working', 'Analizando entradas del blog...');
                            $.post(ajaxurl, {
                                action: 'reu_preview_sincronizar_etiquetas_posts',
                                nonce: syncNonce
                            }, function(preview){
                                if (!preview || !preview.success) {
                                    const errorMsg = preview && preview.data && preview.data.error ? preview.data.error : 'No se pudo analizar las etiquetas.';
                                    setPostsMsg('error', errorMsg);
                                    return;
                                }
                                const data = preview.data || {};
                                const nuevos = data.creados || 0;
                                const actualizados = data.actualizados || 0;
                                const total = data.total || 0;
                                let confirmText = 'Resumen de asignación automática:\n'
                                    + '- Entradas analizadas: ' + total + '\n'
                                    + '- Etiquetas nuevas: ' + nuevos + '\n'
                                    + '- Etiquetas actualizadas: ' + actualizados + '\n\n'
                                    + '¿Quieres continuar?';
                                if (!window.confirm(confirmText)) {
                                    setPostsMsg('info', 'Asignación cancelada.');
                                    return;
                                }
                                setPostsMsg('working', 'Sincronizando entradas del blog...');
                                $.post(ajaxurl, {
                                    action:'reu_sincronizar_etiquetas_posts',
                                    nonce: syncNonce
                                }, function(resp){
                                    if(resp && resp.success && resp.data){
                                        setPostsMsg('success', 'Se han <b>creado ' + resp.data.creados + '</b> y <b>actualizado ' + resp.data.actualizados + '</b> etiquetas de posts.', true);
                                        recargarTabla();
                                    } else {
                                        const errorMsg = resp && resp.data && resp.data.error ? resp.data.error : 'No se pudo sincronizar posts.';
                                        setPostsMsg('error', errorMsg);
                                    }
                                }).fail(function(){
                                    setPostsMsg('error', 'Error de conexión.');
                                });
                            }).fail(function(){
                                setPostsMsg('error', 'Error de conexión.');
                            });
                        });
                    });
                    </script>
                    <script>
                    jQuery(function($) {
                        const contenedor = $('#reu-etiquetas-table-wrap');
                        const $form = $('#reu-filtro-etiquetas-form');
                        const $toolsForm = $('#reu-etiquetas-tools-form');
                        const $toolsMsg = $('#reu-tools-feedback');
                        const reconNonce = '<?php echo esc_js( wp_create_nonce('reu_reconstruir_logs_nonce') ); ?>';
                        const tablaNonce = '<?php echo esc_js( wp_create_nonce('reu_tabla_etiquetas_nonce') ); ?>';
                        let toolsMsgTimeout = null;

                        function setToolsMsg(state, message, allowHtml) {
                            if (!$toolsMsg.length) return;
                            $toolsMsg.removeClass('is-working is-success is-error');
                            if (toolsMsgTimeout) {
                                clearTimeout(toolsMsgTimeout);
                                toolsMsgTimeout = null;
                            }
                            if (!state || !message) {
                                $toolsMsg.text('');
                                return;
                            }
                            let cls = '';
                            if (state === 'working') cls = 'is-working';
                            else if (state === 'success') cls = 'is-success';
                            else if (state === 'error') cls = 'is-error';
                            if (cls) {
                                $toolsMsg.addClass(cls);
                            }
                            if (allowHtml) {
                                $toolsMsg.html(message);
                            } else {
                                $toolsMsg.text(message);
                            }
                            if (state === 'success' || state === 'error' || state === 'info') {
                                toolsMsgTimeout = setTimeout(function(){
                                    setToolsMsg('', '');
                                }, 6000);
                            }
                        }

                        function getToolsNonce() {
                            if (!$toolsForm.length) return '';
                            return $toolsForm.find('input[name="_wpnonce"]').val() || '';
                        }

                        function initBulkControls() {
                            const $bulkForm = $('#reu-bulk-etiquetas-form');
                            if (!$bulkForm.length) return;

                            const $selectAll = $bulkForm.find('#reu-select-all');
                            const $rowChecks = $bulkForm.find('.reu-row-checkbox');
                            const $deleteBtn = $bulkForm.find('#reu-bulk-delete-btn');
                            const $countEl  = $bulkForm.find('.reu-bulk-count');

                            function refreshState() {
                                const total = $rowChecks.length;
                                const checked = $rowChecks.filter(':checked').length;
                                if ($selectAll.length) {
                                    $selectAll.prop('checked', total > 0 && checked === total);
                                    $selectAll.prop('indeterminate', checked > 0 && checked < total);
                                }
                                if ($deleteBtn.length) $deleteBtn.prop('disabled', checked === 0);
                                if ($countEl.length) $countEl.text(checked);
                            }

                            $selectAll.off('.reuBulk').on('change.reuBulk', function() {
                                $rowChecks.prop('checked', $(this).is(':checked'));
                                refreshState();
                            });

                            $rowChecks.off('.reuBulk').on('change.reuBulk', refreshState);

                            $bulkForm.off('submit.reuBulk').on('submit.reuBulk', function(e) {
                                const checked = $bulkForm.find('.reu-row-checkbox:checked').length;
                                if (checked === 0) {
                                    e.preventDefault();
                                    refreshState();
                                    return;
                                }
                                if (!window.confirm('¿Eliminar las etiquetas seleccionadas?')) {
                                    e.preventDefault();
                                }
                            });

                            refreshState();
                        }

                        window.reuInitBulkControls = initBulkControls;

                        function recargarEtiquetas(extra = {}) {
                            const $bulkForm = $('#reu-bulk-etiquetas-form');
                            const currentPerPage = $bulkForm.length ? $bulkForm.find('input[name="per_page"]').val() : '';
                            const baseData = {
                                action: 'reu_recargar_tabla_etiquetas',
                                nonce:  tablaNonce,
                                buscar_nombre: $form.find('input[name="buscar_nombre"]').val(),
                                filtro_tipo:   $form.find('select[name="filtro_tipo"]').val(),
                                per_page: currentPerPage
                            };
                            const data = { ...baseData, ...extra };

                            contenedor.html('<p class="reu-loading-text">Cargando etiquetas...</p>');

                            $.post(ajaxurl, data, function(tabla) {
                                contenedor.html(tabla);
                                contenedor[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
                                initBulkControls();
                            });
                        }

                        $(document).off('change', 'select[name="filtro_tipo"]').on('change', 'select[name="filtro_tipo"]', function() {
                            recargarEtiquetas();
                        });

                        $form.off('submit').on('submit', function(e) {
                            e.preventDefault();
                            recargarEtiquetas();
                        });

                        $(document).off('click', '.tablenav-pages a.page-number, .tablenav-pages a.prev-page, .tablenav-pages a.next-page');
                        $(document).on('click', '.tablenav-pages a.page-number, .tablenav-pages a.prev-page, .tablenav-pages a.next-page', function(e) {
                            e.preventDefault();
                            const url = new URL($(this).attr('href'), window.location.origin);
                            const paged = url.searchParams.get('etq_paged');
                            const perPage = url.searchParams.get('per_page');
                            const extraData = {};
                            if (paged) extraData.etq_paged = paged;
                            if (perPage) extraData.per_page = perPage;
                            recargarEtiquetas(extraData);
                        });

                        $('#reu-reconstruir-logs').off('click').on('click', function(e) {
                            e.preventDefault();
                            setToolsMsg('working', 'Calculando etiquetas disponibles...');
                            $.post(ajaxurl, {
                                action: 'reu_preview_reconstruir_etiquetas',
                                nonce: reconNonce
                            }, function(preview) {
                                if (!preview || !preview.success) {
                                    const errorMsg = preview && preview.data && preview.data.error ? preview.data.error : 'No se pudo obtener la previsualización.';
                                    setToolsMsg('error', errorMsg);
                                    return;
                                }
                                const data = preview.data || {};
                                const nuevos = data.creables || 0;
                                const actualizables = data.actualizables || 0;
                                let confirmText = '';
                                if (nuevos === 0 && actualizables === 0) {
                                    confirmText = 'No hay cambios que aplicar. ¿Quieres ejecutar la reconstrucción igualmente?';
                                } else {
                                    confirmText = 'Resumen de reconstrucción:\n';
                                    confirmText += '- Etiquetas nuevas: ' + nuevos + '\n';
                                    confirmText += '- Etiquetas a completar: ' + actualizables + '\n\n';
                                    confirmText += '¿Quieres continuar?';
                                }

                                if (!window.confirm(confirmText)) {
                                    setToolsMsg('info', 'Reconstrucción cancelada.');
                                    return;
                                }

                                setToolsMsg('working', 'Reconstruyendo etiquetas...');
                                $.post(ajaxurl, {
                                    action: 'reu_reconstruir_etiquetas_logs',
                                    nonce: reconNonce
                                }, function(resp) {
                                    if (resp && resp.success && resp.data) {
                                        setToolsMsg('success', 'Creadas <b>' + resp.data.creados + '</b>, actualizadas <b>' + resp.data.actualizados + '</b>. Total: ' + resp.data.total, true);
                                        recargarEtiquetas();
                                    } else {
                                        const errorMsg = resp && resp.data && resp.data.error ? resp.data.error : 'No se pudo reconstruir.';
                                        setToolsMsg('error', errorMsg);
                                    }
                                }).fail(function() {
                                    setToolsMsg('error', 'Error de conexión.');
                                });
                            }).fail(function() {
                                setToolsMsg('error', 'Error de conexión.');
                            });
                        });

                        if ($toolsForm.length) {
                            $toolsForm.on('click', 'button[name="reu_restore_etiquetas"]', function(e) {
                                e.preventDefault();
                                const nonce = getToolsNonce();
                                setToolsMsg('working', 'Consultando copia de seguridad...');
                                $.post(ajaxurl, {
                                    action: 'reu_preview_restore_etiquetas',
                                    nonce: nonce
                                }, function(resp) {
                                    if (!resp || !resp.success) {
                                        const errorMsg = resp && resp.data && resp.data.error ? resp.data.error : 'No se pudo consultar la copia de seguridad.';
                                        setToolsMsg('error', errorMsg);
                                        return;
                                    }
                                    const data = resp.data || {};
                                    if (!data.en_backup) {
                                        setToolsMsg('error', 'No hay copia de seguridad disponible.');
                                        return;
                                    }
                                    const confirmText = 'Resumen de restauración:\n'
                                        + '- Etiquetas en backup: ' + data.en_backup + '\n'
                                        + '- Etiquetas actuales: ' + data.actuales + '\n\n'
                                        + 'Se reemplazará la lista actual. ¿Quieres continuar?';
                                    if (!window.confirm(confirmText)) {
                                        setToolsMsg('info', 'Restauración cancelada.');
                                        return;
                                    }
                                    setToolsMsg('working', 'Restaurando etiquetas...');
                                    $.post(ajaxurl, {
                                        action: 'reu_restore_etiquetas',
                                        nonce: nonce
                                    }, function(result) {
                                        if (result && result.success && result.data) {
                                            const totals = result.data;
                                            setToolsMsg('success', 'Se restauraron <b>' + (totals.restauradas || 0) + '</b> etiquetas del backup.', true);
                                            recargarEtiquetas();
                                        } else {
                                            const errorMsg = result && result.data && result.data.error ? result.data.error : 'No se pudo restaurar la copia.';
                                            setToolsMsg('error', errorMsg);
                                        }
                                    }).fail(function() {
                                        setToolsMsg('error', 'Error de conexión.');
                                    });
                                }).fail(function() {
                                    setToolsMsg('error', 'Error de conexión.');
                                });
                            });

                            $toolsForm.on('click', 'button[name="reu_repair_etiquetas"]', function(e) {
                                e.preventDefault();
                                const nonce = getToolsNonce();
                                setToolsMsg('working', 'Analizando la opción guardada...');
                                $.post(ajaxurl, {
                                    action: 'reu_preview_repair_etiquetas',
                                    nonce: nonce
                                }, function(resp) {
                                    if (!resp || !resp.success) {
                                        const errorMsg = resp && resp.data && resp.data.error ? resp.data.error : 'No se pudo analizar la opción.';
                                        setToolsMsg('error', errorMsg);
                                        return;
                                    }
                                    const data = resp.data || {};
                                    if (!data.possible) {
                                        setToolsMsg('info', 'La opción de etiquetas ya está en formato válido. No es necesario repararla.');
                                        return;
                                    }
                                    const confirmText = 'Resumen de reparación:\n'
                                        + '- Registros recuperables: ' + data.count + '\n\n'
                                        + '¿Quieres continuar?';
                                    if (!window.confirm(confirmText)) {
                                        setToolsMsg('info', 'Reparación cancelada.');
                                        return;
                                    }
                                    setToolsMsg('working', 'Reparando etiquetas...');
                                    $.post(ajaxurl, {
                                        action: 'reu_repair_etiquetas',
                                        nonce: nonce
                                    }, function(result) {
                                        if (result && result.success && result.data) {
                                            const totals = result.data;
                                            setToolsMsg('success', 'Se repararon <b>' + (totals.reparadas || 0) + '</b> etiquetas.', true);
                                            recargarEtiquetas();
                                        } else {
                                            const errorMsg = result && result.data && result.data.error ? result.data.error : 'No se pudo reparar la opción.';
                                            setToolsMsg('error', errorMsg);
                                        }
                                    }).fail(function() {
                                        setToolsMsg('error', 'Error de conexión.');
                                    });
                                }).fail(function() {
                                    setToolsMsg('error', 'Error de conexión.');
                                });
                            });
                        }

                        initBulkControls();
                    });

                    </script>
                </p>
            </form>

            <h2>Etiquetas guardadas</h2>
            <div id="reu-etiquetas-filtros-wrap">
                <div class="reu-tools-actions">
                    <button id="reu-reconstruir-logs" type="button" class="button">Reconstruir etiquetas desde logs</button>
                    <form id="reu-etiquetas-tools-form" method="post" class="reu-inline-form">
                        <?php wp_nonce_field('reu_etq_tools_nonce'); ?>
                        <button type="submit" name="reu_restore_etiquetas" class="button">Restaurar etiquetas</button>
                        <button type="submit" name="reu_repair_etiquetas" class="button">Reparar etiquetas</button>
                    </form>
                    <div class="reu-tools-description">
                        <b>Reconstruir</b>: crea/completa etiquetas a partir de los eventos guardados.
                        <b>Restaurar</b>: recupera el último conjunto de etiquetas guardado automáticamente.
                        <b>Reparar</b>: intenta arreglar etiquetas dañadas por migraciones (formato antiguo).
                    </div>
                    <div class="reu-tools-feedback-wrap">
                        <span id="reu-tools-feedback" class="reu-inline-feedback" aria-live="polite"></span>
                    </div>
                </div>
            </div>

            <div id="reu-etiquetas-table-wrap">
                <?php reu_pinta_tabla_etiquetas(); ?>
            </div>
        </div>
        <script>
        function mostrarTelefonoYInput(valor) {
            var fila = document.getElementById('fila-telefono');
            var inputOtro = document.getElementById('tipo_evento_otro');
            if (valor === 'Teléfono') {
                if (fila) {
                    fila.classList.remove('is-hidden');
                    fila.style.display = '';
                }
            } else {
                if (fila) {
                    fila.classList.add('is-hidden');
                    fila.style.display = 'none';
                }
            }
            if (valor === 'Otro') {
                inputOtro.style.display = '';
            } else {
                inputOtro.style.display = 'none';
                inputOtro.value = '';
            }
        }
        // Mostrar/ocultar fila HubSpot y manejar selector automático
        function mostrarHubSpot(valor) {
            var filaHs = document.getElementById('fila-hs-guid');
            var selectorInput = document.getElementById('selector_css');
            var hsInput = document.getElementById('hs_guid');
            if (valor === 'Formulario HubSpot') {
                if (filaHs) {
                    filaHs.classList.remove('is-hidden');
                    filaHs.style.display = '';
                }
                if (selectorInput) {
                    selectorInput.readOnly = true;
                    // Autocompletar selector si hay GUID
                    if (hsInput && hsInput.value.trim() !== '') {
                        selectorInput.value = 'reu-trigger-hsform-' + hsInput.value.trim();
                    } else {
                        selectorInput.value = '';
                    }
                }
            } else {
                if (filaHs) {
                    filaHs.classList.add('is-hidden');
                    filaHs.style.display = 'none';
                }
                if (selectorInput) {
                    selectorInput.readOnly = false;
                }
            }
        }
        document.addEventListener('DOMContentLoaded', function() {
            var tipoEvento = document.getElementById('tipo_evento');
            var hsInput = document.getElementById('hs_guid');
            var selectorInput = document.getElementById('selector_css');
            if (tipoEvento) {
                mostrarTelefonoYInput(tipoEvento.value);
                mostrarHubSpot(tipoEvento.value);
                tipoEvento.addEventListener('change', function() {
                    mostrarTelefonoYInput(this.value);
                    mostrarHubSpot(this.value);
                });
            }
            // Escuchar cambios en GUID para actualizar selector
            if (hsInput) {
                hsInput.addEventListener('input', function() {
                    var tipoVal = tipoEvento ? tipoEvento.value : '';
                    if (tipoVal === 'Formulario HubSpot') {
                        if (selectorInput) {
                            selectorInput.value = this.value.trim() ? ('reu-trigger-hsform-' + this.value.trim()) : '';
                        }
                    }
                });
            }
        });
        </script>
        <?php
    }

    // Función para pintar la tabla de etiquetas, reutilizable y llamada por AJAX
    function reu_pinta_tabla_etiquetas($from_ajax = false) {
        $etiquetas = reu_get_etiquetas_normalized();

        $filtro_tipo   = isset($_POST['filtro_tipo']) ? sanitize_text_field($_POST['filtro_tipo']) : (isset($_GET['filtro_tipo']) ? sanitize_text_field($_GET['filtro_tipo']) : '');
        $buscar_nombre = isset($_POST['buscar_nombre']) ? sanitize_text_field($_POST['buscar_nombre']) : (isset($_GET['buscar_nombre']) ? sanitize_text_field($_GET['buscar_nombre']) : '');
        $pagina_actual = isset($_POST['etq_paged']) ? intval($_POST['etq_paged']) : (isset($_GET['etq_paged']) ? intval($_GET['etq_paged']) : 1);
        if ($pagina_actual < 1) {
            $pagina_actual = 1;
        }

        if ($filtro_tipo !== '') {
            $etiquetas = array_filter($etiquetas, function($e) use ($filtro_tipo) {
                return isset($e['tipo']) && stripos($e['tipo'], $filtro_tipo) !== false;
            });
        }

        if ($buscar_nombre !== '') {
            $etiquetas = array_filter($etiquetas, function($e) use ($buscar_nombre) {
                return isset($e['nombre_etiqueta']) && stripos($e['nombre_etiqueta'], $buscar_nombre) !== false;
            });
        }

        $hay_tel   = false;
        $hay_idads = false;
        foreach ($etiquetas as $e) {
            if (!empty($e['telefono'])) {
                $hay_tel = true;
            }
            if (!empty($e['id_ads'])) {
                $hay_idads = true;
            }
            if ($hay_tel && $hay_idads) {
                break;
            }
        }

        $por_pagina   = 20;
        $per_page_req = isset($_GET['per_page']) ? intval($_GET['per_page']) : (isset($_POST['per_page']) ? intval($_POST['per_page']) : 20);
        if (in_array($per_page_req, [20, 50, 100], true)) {
            $por_pagina = $per_page_req;
        }

        $total_etiquetas = count($etiquetas);
        $total_paginas   = max(1, ceil($total_etiquetas / $por_pagina));
        if ($pagina_actual > $total_paginas) {
            $pagina_actual = $total_paginas;
        }
        if ($pagina_actual < 1) {
            $pagina_actual = 1;
        }
        $offset    = ($pagina_actual - 1) * $por_pagina;
        $etiquetas = array_slice($etiquetas, $offset, $por_pagina);

        echo '<div class="reu-etiquetas-table-inner">';
        echo '<div class="reu-inline-filter-wrap">';
        reu_pinta_filtro_form();
        echo '</div>';
        $bulk_action = add_query_arg('page', 'registro_eventos', admin_url('admin.php'));
        echo '<form id="reu-bulk-etiquetas-form" method="post" action="' . esc_url($bulk_action) . '">';
        echo '<input type="hidden" name="buscar_nombre" value="' . esc_attr($buscar_nombre) . '">';
        echo '<input type="hidden" name="filtro_tipo" value="' . esc_attr($filtro_tipo) . '">';
        echo '<input type="hidden" name="per_page" value="' . esc_attr($por_pagina) . '">';
        echo '<input type="hidden" name="etq_paged" value="' . esc_attr($pagina_actual) . '">';
        wp_nonce_field('reu_bulk_delete_action', 'reu_bulk_nonce');

        echo '<div class="reu-bulk-toolbar">';
        echo '<button type="submit" name="reu_bulk_delete" id="reu-bulk-delete-btn" class="button button-secondary" disabled>Eliminar seleccionadas</button>';
        echo '<span class="reu-bulk-count-wrap">Seleccionadas: <span class="reu-bulk-count">0</span></span>';
        echo '</div>';

        echo '<table id="tabla_eventos" class="widefat striped">';
        echo '<thead>
            <tr>
                <th class="col-select"><input type="checkbox" id="reu-select-all"></th>
                <th class="col-ellipsis">#</th>
                <th class="col-ellipsis">Tipo</th>
                <th class="col-ellipsis col-selector">Selector</th>
                ' . ($hay_tel ? '<th class="col-ellipsis">Teléfono</th>' : '') . '
                <th class="col-ellipsis">Nombre etiqueta</th>
                ' . ($hay_idads ? '<th class="col-ellipsis">ID Google Ads</th>' : '') . '
                <th class="col-ellipsis">Acciones</th>
            </tr>
        </thead>';
        echo '<tbody>';
        if (empty($etiquetas)) {
            $colspan = 6 + ($hay_tel ? 1 : 0) + ($hay_idads ? 1 : 0);
            echo '<tr><td colspan="' . $colspan . '" class="col-ellipsis">No se encontraron etiquetas.</td></tr>';
        } else {
            foreach ($etiquetas as $i => $etiqueta) {
                $selector_val = $etiqueta['selector'] ?? '';
                $delete_url = wp_nonce_url(
                    admin_url('admin.php?page=registro_eventos&eliminar_selector=' . urlencode($selector_val)),
                    'reu_eliminar_etiqueta',
                    '_wpnonce'
                );
                $edit_url = admin_url('admin.php?page=registro_eventos&editar_selector=' . urlencode($selector_val));
                echo '<tr>';
                echo '<td class="col-select"><input type="checkbox" class="reu-row-checkbox" name="selected_selectors[]" value="' . esc_attr($selector_val) . '"></td>';
                echo '<td class="col-ellipsis">' . ($offset + $i + 1) . '</td>';
                echo '<td class="col-ellipsis">' . esc_html($etiqueta['tipo'] ?? '') . '</td>';
                $selector_title = esc_attr($selector_val);
                $selector_text  = esc_html($selector_val);
                echo '<td class="col-ellipsis col-selector" title="' . $selector_title . '"><code class="reu-selector-chip">' . $selector_text . '</code></td>';
                if ($hay_tel) {
                    echo '<td class="col-ellipsis">' . esc_html($etiqueta['telefono'] ?? '') . '</td>';
                }
                $nombre_etiqueta = $etiqueta['nombre_etiqueta'] ?? '';
                echo '<td class="col-ellipsis col-nombre-etiqueta" title="' . esc_attr($nombre_etiqueta) . '">' . esc_html($nombre_etiqueta) . '</td>';
                if ($hay_idads) {
                    echo '<td class="col-ellipsis">' . esc_html($etiqueta['id_ads'] ?? '') . '</td>';
                }
                echo '<td class="col-ellipsis">
                        <a href="' . esc_url($edit_url) . '" class="button">Editar</a>
                        <a href="' . esc_url($delete_url) . '" class="button" onclick="return confirm(\'¿Seguro que deseas eliminar esta etiqueta?\');">Eliminar</a>
                    </td>';
                echo '</tr>';
            }
        }
        echo '</tbody>';
        echo '</table>';

        echo '<div class="tablenav">';
        if ($total_etiquetas > 0) {
            $from_i  = ($pagina_actual - 1) * $por_pagina + 1;
            $to_i    = min($pagina_actual * $por_pagina, $total_etiquetas);
            $info_txt = 'Mostrando ' . $from_i . ' - ' . $to_i . ' de ' . intval($total_etiquetas);
        } else {
            $info_txt = 'Mostrando 0 de 0';
        }
        echo '<div class="tablenav-info">' . $info_txt . '</div>';

        if ($total_paginas > 1) {
            echo '<div class="tablenav-pages">';
            $base_url = remove_query_arg('etq_paged');
            $base_url = add_query_arg([
                'buscar_nombre' => $buscar_nombre,
                'filtro_tipo'   => $filtro_tipo,
                'per_page'      => $por_pagina,
            ], $base_url);

            echo '<span class="reu-per-page-label">Mostrar:</span>';
            foreach ([20, 50, 100] as $pp) {
                $u = add_query_arg(['etq_paged' => 1, 'per_page' => $pp], $base_url);
                if ($pp === $por_pagina) {
                    echo '<span class="current">' . $pp . '</span> ';
                } else {
                    echo '<a class="page-number" href="' . esc_url($u) . '">' . $pp . '</a> ';
                }
            }

            if ($pagina_actual > 1) {
                echo '<a class="prev-page" href="' . esc_url(add_query_arg('etq_paged', $pagina_actual - 1, $base_url)) . '">&#171; Anterior</a> ';
            }
            for ($i = 1; $i <= $total_paginas; $i++) {
                if ($i == $pagina_actual) {
                    echo '<span class="current">' . $i . '</span> ';
                } elseif ($i <= 3 || $i > $total_paginas - 2 || abs($i - $pagina_actual) <= 1) {
                    echo '<a class="page-number" href="' . esc_url(add_query_arg('etq_paged', $i, $base_url)) . '">' . $i . '</a> ';
                } elseif ($i == 4 || $i == $total_paginas - 2) {
                    echo '<span class="dots">...</span> ';
                }
            }
            if ($pagina_actual < $total_paginas) {
                echo '<a class="next-page" href="' . esc_url(add_query_arg('etq_paged', $pagina_actual + 1, $base_url)) . '">Siguiente &#187;</a>';
            }
            echo '</div>';
        }
        echo '</div>';

        echo '</form>';
        echo '</div>';
    }

    function reu_pinta_filtro_form() {
        $filtro_tipo   = isset($_GET['filtro_tipo']) ? sanitize_text_field($_GET['filtro_tipo']) : '';
        $buscar_nombre = isset($_GET['buscar_nombre']) ? sanitize_text_field($_GET['buscar_nombre']) : '';

        echo '<form id="reu-filtro-etiquetas-form" method="get" class="reu-inline-filter-form">';
        echo '<input type="hidden" name="page" value="registro_eventos">';

        echo '<select name="filtro_tipo">';
        echo '<option value="">Todos los tipos</option>';
        $tipos_unicos = array_unique(array_column(reu_get_etiquetas_normalized(), 'tipo'));
        foreach ($tipos_unicos as $tipo) {
            echo '<option value="' . esc_attr($tipo) . '" ' . selected($filtro_tipo, $tipo, false) . '>' . esc_html($tipo) . '</option>';
        }
        echo '</select>';

        echo '<input type="text" name="buscar_nombre" placeholder="Buscar por nombre de etiqueta" value="' . esc_attr($buscar_nombre) . '" class="reu-inline-filter-input">';
        echo '<button type="submit" id="reu-filtrar-btn" class="button button-primary">Filtrar</button>';
        echo '</form>';
    }
