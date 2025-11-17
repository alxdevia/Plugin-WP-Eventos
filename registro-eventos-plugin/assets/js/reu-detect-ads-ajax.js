//assets/js/reu-detect-ads-ajax.js

jQuery(document).ready(function($){
    var titulo = $('.wrap h1').first();
    if (!titulo.length) return;

    var btn = $('<button class="button button-primary reu-detect-tracking-btn">Comprobar Etiquetas de Tracking</button>');
    titulo.after(btn);

    btn.on('click', function(e){
        e.preventDefault();
        btn.prop('disabled', true).text('Comprobando...');
        $('.reu-tracking-aviso').remove();

        $.post(
            reuDetectAds.ajaxurl,
            {
                action: 'reu_detectar_etiqueta_ads',
                nonce: reuDetectAds.nonce
            },
            function(resp){
                btn.prop('disabled', false).text('Comprobar etiquetas de tracking');

                if (!resp || !resp.success || !resp.data) {
                    return;
                }

                // ---- Google Ads ----
                var avisoAds = $('<div class="reu-tracking-aviso"></div>');

                if (resp.data.ads && resp.data.ads.found) {
                    var codigosAds = (resp.data.ads.codes || []).map(function(code){
                        return '<code class="reu-code-chip">' + code + '</code>';
                    }).join(' ');

                    avisoAds
                        .addClass('reu-tracking-aviso--success')
                        .html(
                            '<span class="reu-tracking-icon">✅</span>' +
                            '<b>Etiqueta global de Google Ads detectada:</b><br><br>' +
                            codigosAds +
                            '<br><br>¡Todo está listo para medir conversiones!'
                        );
                } else {
                    avisoAds
                        .addClass('reu-tracking-aviso--warning')
                        .html(
                            '<span class="reu-tracking-icon">⚠️</span>' +
                            '<b>No se ha detectado la etiqueta global de Google Ads (<code>AW-XXXXXXX</code>) en la portada de la web.</b>' +
                            '<br><br>' +
                            '<b>¿Cómo instalar la etiqueta global?</b>' +
                            '<ul class="reu-tracking-list">' +
                                '<li>' +
                                    '<b>Método fácil (recomendado):</b><br>' +
                                    'Instala y configura <a href="https://es.wordpress.org/plugins/google-site-kit/" target="_blank"><b>Site Kit by Google</b></a> desde el repositorio oficial de WordPress.' +
                                    '<ul class="reu-tracking-sublist">' +
                                        '<li>Activa el plugin y sigue el asistente para vincular Google Analytics y Google Ads.</li>' +
                                        '<li>Site Kit se encargará de añadir la etiqueta automáticamente.</li>' +
                                        '<li><a href="https://sitekit.withgoogle.com/documentation/" target="_blank">Ver guía oficial de Site Kit</a></li>' +
                                    '</ul>' +
                                '</li>' +
                                '<li>' +
                                    '<b>Instalación manual:</b><br>' +
                                    'Añade este código en el <b>&lt;head&gt;</b> de tu web usando un plugin como ' +
                                    '<a href="https://es.wordpress.org/plugins/insert-headers-and-footers/" target="_blank">Insert Headers and Footers</a>:' +
                                    '<pre class="reu-pre-block">&lt;script async src="https://www.googletagmanager.com/gtag/js?id=AW-XXXXXXXXX"&gt;&lt;/script&gt;\n&lt;script&gt;\n  window.dataLayer = window.dataLayer || [];\n  function gtag(){dataLayer.push(arguments);}\n  gtag(\'js\', new Date());\n  gtag(\'config\', \'AW-XXXXXXXXX\');\n&lt;/script&gt;</pre>' +
                                '</li>' +
                            '</ul>' +
                            '<div class="reu-warning-text">' +
                                '<b>Importante:</b> Sin esta etiqueta, Google Ads <b>NO podrá registrar conversiones</b> aunque configures etiquetas aquí.<br>' +
                                '<a href="https://support.google.com/google-ads/answer/6095821?hl=es" target="_blank">Más información oficial</a>' +
                            '</div>'
                        );
                }

                titulo.after(avisoAds);

                // ---- Google Analytics ----
                var avisoAnalytics = $('<div class="reu-tracking-aviso"></div>');

                if (resp.data.analytics && resp.data.analytics.found) {
                    var codigosGa = (resp.data.analytics.codes || []).map(function(code){
                        return '<code class="reu-code-chip">' + code + '</code>';
                    }).join(' ');

                    avisoAnalytics
                        .addClass('reu-tracking-aviso--success')
                        .html(
                            '<span class="reu-tracking-icon">✅</span>' +
                            '<b>Etiqueta de Google Analytics detectada:</b><br><br>' +
                            codigosGa +
                            '<br><br>¡Listo para registrar analíticas!'
                        );
                } else {
                    avisoAnalytics
                        .addClass('reu-tracking-aviso--warning')
                        .html(
                            '<span class="reu-tracking-icon">⚠️</span>' +
                            '<b>No se ha detectado la etiqueta de Google Analytics (<code>G-XXXXXXX</code> o <code>UA-XXXXX</code>) en la portada de la web.</b><br>' +
                            '<b>¿Cómo instalar Google Analytics?</b>' +
                            '<ul class="reu-tracking-list">' +
                                '<li><b>Recomendado:</b> Usa <a href="https://es.wordpress.org/plugins/google-site-kit/" target="_blank"><b>Site Kit by Google</b></a> para instalar y vincular Google Analytics.</li>' +
                                '<li><b>Instalación manual:</b> Añade el código de Google Analytics en el <b>&lt;head&gt;</b> con tu ID.</li>' +
                            '</ul>' +
                            '<div class="reu-warning-text">' +
                                '<b>Importante:</b> Sin esta etiqueta, no tendrás estadísticas de tráfico fiables.<br>' +
                                '<a href="https://support.google.com/analytics/answer/1008015?hl=es" target="_blank">Más información oficial</a>' +
                            '</div>'
                        );
                }

                avisoAds.after(avisoAnalytics);

                // ---- Facebook Pixel ----
                if (resp.data.facebook && resp.data.facebook.found && resp.data.facebook.codes && resp.data.facebook.codes.length > 0) {
                    var listaFb = resp.data.facebook.codes.map(function(code){
                        var via = '';
                        if (resp.data.facebook.sources && resp.data.facebook.sources[code]) {
                            var fuente = resp.data.facebook.sources[code].join(', ');
                            if (fuente.indexOf('PixelYourSite') !== -1) {
                                via = ' <span class="reu-text-blue reu-text-sm">(vía el plugin PixelYourSite)</span>';
                            } else {
                                via = ' <span class="reu-text-soft reu-text-sm">(' + fuente + ')</span>';
                            }
                        }
                        return '<code class="reu-code-chip">' + code + '</code>' + via;
                    }).join(' ');

                    var avisoFB = $('<div class="reu-tracking-aviso reu-tracking-aviso--info"></div>');
                    avisoFB.html(
                        '<span class="reu-tracking-icon-circle">' +
                            '<svg width="23" height="23" viewBox="0 0 23 23">' +
                                '<circle cx="11.5" cy="11.5" r="10.5" fill="#207cfb" stroke="#207cfb" stroke-width="2"></circle>' +
                                '<polyline points="6,12 10,16 17,8" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"></polyline>' +
                            '</svg>' +
                        '</span>' +
                        '<span><b>Meta Pixel detectado:</b> ' + listaFb + '</span>'
                    );

                    avisoAnalytics.after(avisoFB);
                }
            }
        );
    });
});
