<?php
// includes/dashboard.php

function reu_dashboard_page() {
    if (!current_user_can('manage_options')) return;
    // Guardar ajustes
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reu_save_settings'])) {
        check_admin_referer('reu_settings_nonce');
        $days = max(0, intval($_POST['reu_retention_days'] ?? 0));
        update_option('reu_retention_days', $days);
        $purge_enabled = isset($_POST['reu_purge_enabled']) ? 1 : 0;
        update_option('reu_purge_enabled', $purge_enabled);
        $require = isset($_POST['reu_require_consent']) ? 1 : 0;
        update_option('reu_require_consent', $require);
        $delete_on_uninstall = isset($_POST['reu_delete_data_on_uninstall']) ? 1 : 0;
        update_option('reu_delete_data_on_uninstall', $delete_on_uninstall);
        echo '<div class="updated notice reu-allow-notice"><p>Ajustes guardados.</p></div>';
        if (function_exists('reu_sync_purge_cron')) {
            reu_sync_purge_cron();
        }
        // Opción: ejecutar purga inmediata si se redujo el periodo de retención
        if (isset($_POST['reu_purge_now'])) {
            do_action('reu_purge_old_events');
            echo '<div class="updated notice reu-allow-notice"><p>Purga ejecutada.</p></div>';
        }
    }
    // (Movido a Gestión de Etiquetas) Restaurar/Reparar etiquetas
    $current_days = intval(get_option('reu_retention_days', 0));
    $current_require = (bool) get_option('reu_require_consent', 0);
    $current_delete = (bool) get_option('reu_delete_data_on_uninstall', 0);
    $current_purge_enabled = (bool) get_option('reu_purge_enabled', 0);
?>
<div class="wrap">
    <div class="reu-plugin-guide">
        <h2><span class="reu-icons">🎯 <strong>Bienvenido a</strong></span>Registro de Eventos de Usuario</span></h2>
        <div class="reu-steps">
            <h2 class="reu-heading-reset">¿Qué hace este plugin?</h2>
            <p class="reu-paragraph-muted">
                Mide los clics importantes de tu web (botones, descargas, teléfono, formularios y tarjetas del blog)
                y te los muestra de forma clara para que sepas qué elementos funcionan y desde qué canal llegan
                (Directo, Orgánico, Google Ads, redes sociales, etc.). No necesitas programar: solo crear etiquetas
                con el ID del elemento que quieres medir y revisar los resultados por día o rango.
            </p>
        </div>
        <div class="reu-steps">
            <h2 class="reu-heading-reset">Guía rápida (3 pasos)</h2>
            <ol>
                <li><b>Crea las etiquetas</b>: entra en <a href="admin.php?page=registro_eventos">Gestión de Etiquetas</a> y añade un nombre y el <b>ID</b> del elemento que quieres medir (por ejemplo, el botón o enlace). Si es un <b>post del blog</b>, el plugin puede crear etiquetas automáticamente de las tarjetas del listado.</li>
                <li><b>Navega por tu web y realiza la acción</b> (clic en el botón, descargar, etc.).</li>
                <li>Ve a <a href="admin.php?page=registro_eventos_log">Eventos Registrados</a>, elige el <b>día o rango</b> y pulsa <b>Ver registros</b> para ver <b>las filas exactas</b> de cada elemento.</li>
            </ol>
            <p class="reu-paragraph-note">Consejo: si una fila de la vista agrupada muestra “Nº de clics = 6”, al pulsar <b>Ver registros</b> verás <b>6 filas</b> de ese elemento en el periodo elegido.</p>
        </div>
        <div class="reu-steps">
            <h2 class="reu-heading-reset">Qué mide y cómo leerlo</h2>
            <ul>
                <li><b>Tipo</b>: la clase de evento (Descarga, Teléfono, Blog Post, etc.).</li>
                <li><b>Selector</b>: el identificador del elemento (el ID que pusiste).</li>
                <li><b>Nombre de etiqueta</b>: un nombre humano para reconocerlo rápido.</li>
                <li><b>Fuente</b>: de dónde vino la visita (Directo, Orgánico, Google Ads, Facebook, etc.).</li>
                <li><b>Dispositivo</b>: móvil, tablet o escritorio.</li>
                <li><b>Página</b>: el slug donde ocurrió (el último tramo de la URL).</li>
            </ul>
        </div>
        <div class="reu-steps reu-card-highlight">
            <h2 class="reu-heading-reset">Ajustes</h2>
            <p class="reu-card-intro">
                Registra los clics más importantes de tu web (botones, descargas, teléfono, formularios y tarjetas del blog) para que sepas <b>qué funciona</b> y <b>de dónde viene la visita</b>.
                Elige un <b>día o rango</b> para analizar y utiliza <b>Ver registros</b> para ver cada clic detallado.
            </p>
            <form method="post">
                <?php wp_nonce_field('reu_settings_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="reu_retention_days">Retención de logs (días)</label></th>
                        <td>
                            <input type="number" min="0" step="1" name="reu_retention_days" id="reu_retention_days" value="<?php echo esc_attr($current_days); ?>" />
                            <p class="description">0 = no purgar automáticamente. Por defecto: 0 días.</p>
                            <label class="reu-block-label reu-mt-6">
                                <input type="checkbox" name="reu_purge_enabled" <?php checked($current_purge_enabled, true); ?> /> Activar purga automática diaria
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Consentimiento</th>
                        <td>
                            <label>
                                <input type="checkbox" name="reu_require_consent" <?php checked($current_require, true); ?> />
                                No registrar eventos hasta que el visitante acepte el uso de cookies/consentimiento en tu banner o herramienta de consentimiento.
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Desinstalación</th>
                        <td>
                            <label>
                                <input type="checkbox" name="reu_delete_data_on_uninstall" <?php checked($current_delete, true); ?> />
                                Eliminar todos los datos al desinstalar el plugin (logs, opciones, tablas auxiliares).
                            </label>
                            <p class="description">Desmarca para conservar datos si desinstalas temporalmente.</p>
                        </td>
                    </tr>
                </table>
                <p class="submit">
                    <button type="submit" name="reu_save_settings" class="button button-primary">Guardar ajustes</button>
                    <button type="submit" name="reu_purge_now" class="button">Purgar ahora</button>
                </p>
            </form>
        </div>
        <div class="reu-steps">
            <h2 class="reu-heading-reset">Consejos rápidos</h2>
            <ul>
                <li><b>Blog</b>: el plugin mide los clics en imagen/título de las tarjetas del listado. En la página del post no registra nada automáticamente (si quieres medir ahí, crea una etiqueta manual).</li>
                <li><b>Filtros</b>: usa “Hoy” o “Últimos 7 días”. “Más filtros” es opcional; si cambias un filtro, se limpia el selector exacto para evitar confusión.</li>
                <li><b>Exportar</b>: en “Registros en bruto” descarga los clics individuales; en “Agrupada”, el resumen por elemento.</li>
                <li><b>Retención</b>: define cada cuántos días limpiar el histórico (solo si activas la purga automática).</li>
                <li><b>Consentimiento</b>: activa esta opción si usas banner de cookies; el plugin respetará la preferencia del visitante.</li>
            </ul>
        </div>
                <div class="reu-steps">
                    <h2>¿Qué es un <b>ID de CSS</b>?</h2>
                    <p>
                        Un <b>ID de CSS</b> es un identificador único para un elemento de tu web. Ejemplo: Si tu formulario tiene <code>id="formulario_contacto"</code>, el ID de CSS es <code>formulario_contacto</code>.<br>
                        <b>No uses espacios ni caracteres especiales.</b> Usa solo letras, números o guiones bajos.
                    </p>
                </div>

                <div class="reu-steps">
                    <h2>¿Cómo asigno el ID CSS?</h2>
                    <ul>
                        <li><b>En Elementor:</b> Edita el widget, ve a <b>Avanzado</b> &rarr; <b>ID de CSS</b>, y pon ahí tu ID (ej: <code>formulario_contacto</code>). <a href="https://elementor.com/help/css-id/" target="_blank">Guía oficial sobre ID CSS en Elementor</a></li>
                        <li><b>En HTML puro:</b> Añade el atributo <code>id</code> al elemento. Ejemplo:<br>
                            <code>&lt;form id="formulario_contacto"&gt;...&lt;/form&gt;</code>
                        </li>
                    </ul>
                </div>

                <div class="reu-steps">
                    <h2>¿Cómo sé si estoy configurando bien mi etiqueta?</h2>
                    <ul>
                        <li>Haz clic derecho en el elemento que quieres rastrear y selecciona <b>Inspeccionar</b> en tu navegador.</li>
                        <li>Busca <code>id="algo"</code> en el código. Ese es el ID que debes usar.</li>
                        <li><b>Escribe solo el valor</b> (sin <code>#</code>, sin espacios, sin comillas).</li>
                    </ul>
                </div>

                <div class="reu-steps">
                    <h2>¿Dónde veré los resultados?</h2>
                    <p>
                        Verás los eventos en <b><a href="admin.php?page=registro_eventos_log">Eventos Registrados</a></b>.
                        Selecciona un <b>día</b> o un <b>rango</b> y pulsa <b>Filtrar</b>.
                        En la <b>Vista Agrupada</b> cada fila muestra el total de clics por elemento; pulsa <b>Ver registros</b> para ver <b>cada clic individual</b> (N = N) y, si lo necesitas, descarga el CSV.
                    </p>
                </div>

                <div class="reu-steps">
                    <h2>¿No funciona el registro de eventos?</h2>
                    <ul>
                        <li>Comprueba que el <b>ID de CSS</b> está bien escrito y asignado。</li>
                        <li>Verifica que el plugin está <b>activo</b> y actualizado。</li>
                        <li>Recarga la caché del navegador y de WordPress si usas plugins de caché。</li>
                    </ul>
                </div>

                <div class="reu-tip">
                    <span class="reu-icons">💡</span>
                    <b>TIP:</b> Para rastrear conversiones en Google Ads necesitas la etiqueta global instalada en tu web。
                    <br><a href="https://support.google.com/google-ads/answer/6095821?hl=es" target="_blank">¿Cómo instalar la etiqueta global de Google Ads?</a>
                </div>

                <!-- NUEVA SECCIÓN UTM -->
                <div class="reu-steps">
                    <h2 class="reu-heading-lg">¿Cómo asegurar que los eventos se registran con la fuente correcta (Google Ads, Facebook, Instagram, etc.)?</h2>
                    <div class="reu-text-md reu-mb-7">
                        <b class="reu-text-accent">Importante:</b> Las redes sociales <b>no añaden automáticamente parámetros UTM</b> al enlazar a tu web desde posts o anuncios。
                        Si quieres saber si un clic viene de Facebook, Instagram, LinkedIn, X, TikTok, WhatsApp, etc., debes <b>añadir los parámetros UTM</b> a cada enlace que pongas en esas redes。
                    </div>

                    <h3 class="reu-heading-reset reu-mt-14">¿Cómo hacerlo?</h3>
                    <div class="reu-text-sm">
                        Cuando pongas un enlace a tu web en un post o perfil, añade siempre:<br>
                        <code>?utm_source=facebook&utm_medium=organic</code>
                        O cambia <code>facebook</code> por <code>instagram</code>, <code>linkedin</code>, <code>x</code>, <code>tiktok</code>, etc。
                        <br>
                        <b>Ejemplo:</b>
                        <code>https://miweb.com/?utm_source=facebook&utm_medium=organic</code>
                    </div>
                    <div class="reu-text-sm reu-mt-8">
                        <b>En anuncios de pago:</b> añade <code>&utm_medium=paid</code> o <code>cpc</code>.<br>
                        <b>Ejemplo:</b>
                        <code>https://miweb.com/?utm_source=facebook&utm_medium=paid</code>
                    </div>

                    <h3 class="reu-heading-reset reu-mt-14">¿Por qué es importante?</h3>
                    <div class="reu-text-sm">
                        Si no añades los UTM, los clics se registrarán como <b>directo</b> u <b>orgánico sin identificar</b>.<br>
                        <b>Solo Google Ads</b> añade el parámetro <code>gclid</code> en los anuncios， el resto de plataformas no。
                    </div>

                    <h3 class="reu-heading-reset reu-mt-14">¿Dónde poner los UTM?</h3>
                    <div class="reu-text-sm">
                        En <b>cada enlace</b> a tu web publicado en redes, emails, WhatsApp, SMS, etc。<br>
                        Usa <a href="admin.php?page=generador_utm"><b>el generador de URLs con UTM del plugin</b></a> para crear enlaces fácilmente。
                    </div>

                    <h3 class="reu-heading-reset reu-mt-14">Resumen UTM para las redes principales:</h3>
                    <ul class="reu-list-disc">
                        <li><b>Facebook:</b> <code>?utm_source=facebook&utm_medium=organic</code> <span class="reu-text-soft">(post)</span> o <code>&utm_medium=paid</code> <span class="reu-text-soft">(anuncio)</span></li>
                        <li><b>Instagram:</b> <code>?utm_source=instagram&utm_medium=organic</code></li>
                        <li><b>LinkedIn:</b> <code>?utm_source=linkedin&utm_medium=organic</code></li>
                        <li><b>X (Twitter):</b> <code>?utm_source=x&utm_medium=organic</code></li>
                        <li><b>TikTok:</b> <code>?utm_source=tiktok&utm_medium=organic</code></li>
                        <li><b>Email marketing:</b> <code>?utm_source=email&utm_medium=campaign</code></li>
                        <li><b>WhatsApp:</b> <code>?utm_source=whatsapp&utm_medium=direct</code></li>
                    </ul>

                    <div class="reu-text-135 reu-text-note reu-mt-12">
                        <b>¿Qué ocurre si no añado UTM?</b><br>
                        El plugin marcará la fuente del evento como <b>directo</b> (tráfico directo/no identificado) y no podrás saber de dónde viene la conversión。
                    </div>
                </div>
                <!-- FIN NUEVA SECCIÓN UTM -->

            </div>
        </div>
    </div>
</div>
<?php
}
