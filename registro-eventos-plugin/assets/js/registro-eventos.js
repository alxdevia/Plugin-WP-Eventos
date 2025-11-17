// assets/js/registro-eventos.js

// ---------------------- Utils URL/Storage ----------------------
function getURLParams() {
  var params = {};
  var q = window.location.search.replace(/^\?/, '');
  if (!q) return params;
  q.split('&').forEach(function (pair) {
    if (!pair) return;
    var p = pair.split('=');
    if (p.length >= 2) {
      var k = decodeURIComponent(p[0] || '').toLowerCase();
      var v = decodeURIComponent(p[1] || '');
      if (typeof params[k] === 'undefined' && v !== '') params[k] = v;
    }
  });
  return params;
}

// Claves que ya usaba el plugin para persistir + añadimos utm_content y utm_term
const reu_tracking_keys = [
  'utm_source',
  'utm_medium',
  'utm_campaign',
  'utm_content',   // 🔹 añadido
  'utm_term',      // 🔹 añadido
  'gclid',
  'gbraid',
  'gad_campaignid',
  'gad_source'
];

// TTL 24h para la atribución
const REU_TTL_MS = 24 * 60 * 60 * 1000;
const REU_COOKIE_NAME = 'reu_attrib';
const REU_COOKIE_MAX_AGE = Math.floor(REU_TTL_MS / 1000);
function reuNow() { return Date.now(); }
function reuGetLastTouchMs() {
  var v = localStorage.getItem('reu_last_touch_ms');
  return v ? parseInt(v, 10) : 0;
}
function reuSetLastTouchNow() {
  localStorage.setItem('reu_last_touch_ms', String(reuNow()));
}
function reuIsLastTouchValid() {
  var t = reuGetLastTouchMs();
  return t && (reuNow() - t) <= REU_TTL_MS;
}
function reuClearAttribution() {
  reu_tracking_keys.forEach(function (k) { localStorage.removeItem('reu_' + k); });
  localStorage.removeItem('reu_last_touch_ms');
  reuDeleteAttributionCookie();
}

// No limpiar al entrar sin tracking; solo limpiar si el TTL expiró
function reuMaybeExpireAttribution() {
  if (!reuIsLastTouchValid()) {
    reuClearAttribution();
  }
}

// Guardar utm_* y otros si llegan en la URL
function reuSaveTrackingParams(params) {
  var savedSomething = false;
  reu_tracking_keys.forEach(function (key) {
    if (params[key]) {
      localStorage.setItem('reu_' + key, params[key]);
      savedSomething = true;
    }
  });
  if (savedSomething) {
    reuSetLastTouchNow();
    reuSyncAttributionCookie();
  }
}

// Leer de localStorage si no está en la URL
function reuGetTrackingParam(key, params) {
  return params[key] || localStorage.getItem('reu_' + key) || '';
}

function reuDeleteAttributionCookie() {
  try {
    document.cookie = REU_COOKIE_NAME + '=; Max-Age=0; path=/; SameSite=Lax';
  } catch (e) {}
}

function reuSyncAttributionCookie() {
  try {
    if (!navigator.cookieEnabled) return;
    var lastTouch = reuGetLastTouchMs();
    if (!lastTouch) {
      reuDeleteAttributionCookie();
      return;
    }
    var payload = { ts: lastTouch };
    var hasValue = false;
    reu_tracking_keys.forEach(function (key) {
      var val = localStorage.getItem('reu_' + key) || '';
      payload[key] = val;
      if (val) hasValue = true;
    });
    if (!hasValue) {
      reuDeleteAttributionCookie();
      return;
    }
    var encoded = encodeURIComponent(JSON.stringify(payload));
    document.cookie = REU_COOKIE_NAME + '=' + encoded + '; Max-Age=' + REU_COOKIE_MAX_AGE + '; path=/; SameSite=Lax';
  } catch (e) {}
}

// ---------------------- Heurísticas de atribución ----------------------
// 1) Click IDs de redes pagadas → asignan utm_source + utm_medium=paid
function reuApplyClickIdHeuristics(params) {
  if (params.fbclid) {
    params.utm_source = params.utm_source || 'facebook';
    params.utm_medium = 'paid';
  } else if (params.ttclid) {
    params.utm_source = params.utm_source || 'tiktok';
    params.utm_medium = 'paid';
  } else if (params.li_fat_id) {
    params.utm_source = params.utm_source || 'linkedin';
    params.utm_medium = 'paid';
  } else if (params.twclid) {
    params.utm_source = params.utm_source || 'x';
    params.utm_medium = 'paid';
  }
  return params;
}

// 2) Referrer orgánico de redes si no hay UTM ni click IDs
function reuMaybeInferFromReferrer(params) {
  if (params.utm_source || params.gclid || params.gbraid) return params;

  var ref = (document.referrer || '').toLowerCase();
  if (!ref) return params;

  if (ref.indexOf('facebook.') !== -1 || ref.indexOf('fb.') !== -1) {
    params.utm_source = 'facebook';
    params.utm_medium = params.utm_medium || 'organic';
  } else if (ref.indexOf('instagram.') !== -1) {
    params.utm_source = 'instagram';
    params.utm_medium = params.utm_medium || 'organic';
  } else if (ref.indexOf('linkedin.') !== -1 || ref.indexOf('lnkd.in') !== -1) {
    params.utm_source = 'linkedin';
    params.utm_medium = params.utm_medium || 'organic';
  } else if (ref.indexOf('tiktok.') !== -1) {
    params.utm_source = 'tiktok';
    params.utm_medium = params.utm_medium || 'organic';
  } else if (ref.indexOf('twitter.') !== -1 || ref.indexOf('t.co') !== -1 || ref.indexOf('x.com') !== -1) {
    params.utm_source = 'x';
    params.utm_medium = params.utm_medium || 'organic';
  } else {
    var searchSource = null;
    if (ref.indexOf('google.') !== -1) {
      searchSource = 'google';
    } else if (ref.indexOf('bing.') !== -1) {
      searchSource = 'bing';
    } else if (ref.indexOf('yahoo.') !== -1) {
      searchSource = 'yahoo';
    }
    if (searchSource) {
      params.utm_source = searchSource;
      params.utm_medium = params.utm_medium || 'organic';
    }
  }

  return params;
}

// 3) Pipeline: decide y persiste la atribución de esta visita
function reuHandleAttributionOnLoad() {
  var urlParams = getURLParams();

  reuMaybeExpireAttribution();

  var hasNewSignals = false;
  for (var k in urlParams) {
    if (!urlParams.hasOwnProperty(k)) continue;
    if (k.indexOf('utm_') === 0 || k === 'gclid' || k === 'gbraid' || k === 'gad_campaignid' || k === 'gad_source' ||
        k === 'fbclid' || k === 'ttclid' || k === 'li_fat_id' || k === 'twclid') {
      hasNewSignals = true; break;
    }
  }

  var lastTouchValid = reuIsLastTouchValid();

  if (hasNewSignals) {
    urlParams = reuApplyClickIdHeuristics(urlParams);
    reuSaveTrackingParams(urlParams);
  } else {
    var inferred = reuMaybeInferFromReferrer({});
    if (inferred.utm_source) {
      var inferredMedium = inferred.utm_medium || 'organic';
      var storedSource = reuGetTrackingParam('utm_source', {});
      var storedMedium = reuGetTrackingParam('utm_medium', {});
      var shouldOverwrite = !lastTouchValid ||
        !storedSource ||
        storedSource !== inferred.utm_source ||
        (!storedMedium && inferredMedium) ||
        (storedMedium && storedMedium !== inferredMedium);
      if (shouldOverwrite) {
        reuSaveTrackingParams({
          utm_source: inferred.utm_source,
          utm_medium: inferredMedium
        });
      }
    }
  }
  reuSyncAttributionCookie();
}

// ---------------------- Fuente de la visita (para el log) ----------------------
function getFuenteVisita(params) {
  var utm_source = (reuGetTrackingParam('utm_source', params) || '').toLowerCase();
  var utm_medium = (reuGetTrackingParam('utm_medium', params) || '').toLowerCase();

  var paidMediums = ['cpc','ppc','cpa','cpm','paid','paid_social','paid-social','paidsearch','paid_search'];
  function isPaid(m){ return !!m && (paidMediums.indexOf(m) !== -1 || m.indexOf('paid') !== -1); }

  if (
    reuGetTrackingParam('gclid', params) ||
    reuGetTrackingParam('gbraid', params) ||
    (utm_source === 'google' && isPaid(utm_medium))
  ) {
    return 'google_ads';
  }

  if (utm_source === 'facebook') {
    if (isPaid(utm_medium)) return 'facebook_paid';
    return 'facebook_organic';
  }
  if (utm_source === 'instagram') {
    if (isPaid(utm_medium)) return 'instagram_paid';
    return 'instagram_organic';
  }
  if (utm_source === 'linkedin') {
    if (isPaid(utm_medium)) return 'linkedin_paid';
    return 'linkedin_organic';
  }
  if (utm_source === 'tiktok') {
    if (isPaid(utm_medium)) return 'tiktok_paid';
    return 'tiktok_organic';
  }
  if (utm_source === 'x' || utm_source === 'twitter') {
    if (isPaid(utm_medium)) return 'x_paid';
    return 'x_organic';
  }

  if (
    (utm_source === 'google' && (utm_medium === 'organic' || utm_medium === 'seo'))
  ) { return 'google_organic'; }
  if (utm_source === 'bing'   && utm_medium === 'organic') { return 'bing_organic'; }
  if (utm_source === 'yahoo'  && utm_medium === 'organic') { return 'yahoo_organic'; }

  if (!utm_source && !reuGetTrackingParam('gclid', params) && !reuGetTrackingParam('gbraid', params) && document.referrer) {
    var ref = document.referrer.toLowerCase();
    if (ref.match(/google\./))  return 'google_organic';
    if (ref.match(/bing\./))    return 'bing_organic';
    if (ref.match(/yahoo\./))   return 'yahoo_organic';
    if (ref.match(/facebook\./) || ref.match(/fb\./)) return 'facebook_organic';
    if (ref.match(/instagram\./)) return 'instagram_organic';
    if (ref.match(/linkedin\./) || ref.match(/lnkd\.in/))  return 'linkedin_organic';
    if (ref.match(/tiktok\./))    return 'tiktok_organic';
    if (ref.match(/twitter\./) || ref.match(/t\.co/) || ref.match(/x\.com/)) return 'x_organic';
  }

  return 'directo';
}

// --------- Detección de dispositivo ----------
function reuDetectDevice() {
  var ua = navigator.userAgent.toLowerCase();
  if (/ipad|tablet|kindle|playbook|silk/.test(ua)) return 'tablet';
  if (/mobile|android|touch|webos|hpwos|iphone|ipod|blackberry|iemobile|opera mini/.test(ua)) return 'mobile';
  return 'desktop';
}

// ---------------------- Main ----------------------
jQuery(document).ready(function ($) {
  reuHandleAttributionOnLoad();

  function reuHasConsent() {
    try {
      if (!registroEventosAjax || !registroEventosAjax.requireConsent) return true;
      if (window.reuConsentGranted === true) return true;
      if (localStorage.getItem('reu_consent') === 'granted') return true;
      // Intento de lectura de Google Consent Mode (si está disponible)
      if (window.google_tag_data && window.google_tag_data.consent && window.google_tag_data.consent.state) {
        var st = window.google_tag_data.consent.state;
        if ((st.ad_storage && st.ad_storage === 'granted') || (st.analytics_storage && st.analytics_storage === 'granted')) {
          return true;
        }
      }
    } catch (e) {}
    return !registroEventosAjax.requireConsent ? true : false;
  }

  $.ajax({
    url: registroEventosAjax.ajaxurl,
    method: 'POST',
    data: { action: 'reu_obtener_etiquetas' },
    success: function (resp) {
      if (resp.success && Array.isArray(resp.data)) {
        resp.data.forEach(function (etiqueta) {
          var sel = '#' + etiqueta.selector;
          var tipo = (etiqueta.tipo || '').toLowerCase();

          if (tipo === 'formulario') {
            $(document).on('submit', sel, function () {
              reuRegistrarEvento(etiqueta.tipo, etiqueta, window.location.href);
            });
          } else if (tipo === 'teléfono') {
            $(document).on('click', sel + ' a[href^="tel"]', function () {
              reuRegistrarEvento(etiqueta.tipo, etiqueta, window.location.href);
            });
          } else if (/audio|mp3|media|podcast|music|sonido|sound/i.test(etiqueta.tipo)) {
            var $audio = $(sel);
            if ($audio.length) {
              $audio.each(function () {
                this.addEventListener('play', function () {
                  reuRegistrarEvento(etiqueta.tipo, etiqueta, window.location.href);
                });
              });
            }
          } else if (/video|media|pelicula|movie|mp4|mpg|webm/i.test(etiqueta.tipo)) {
            var $video = $(sel);
            if ($video.length) {
              $video.each(function () {
                this.addEventListener('play', function () {
                  reuRegistrarEvento(etiqueta.tipo, etiqueta, window.location.href);
                });
              });
            }
          } else if (tipo === 'blog post') {
            // Solo contar clics en listados (no en la página del post)
            var isSinglePost = document.body.classList.contains('single-post') || document.body.classList.contains('single');
            if (!isSinglePost) {
              // Solo contar: clic en imagen enlazada o en el título enlazado de la tarjeta
              $(document).on('click', sel + ' a', function (e) {
                var $a = $(this);
                var isImageLink = $a.find('img').length > 0;
                var isTitleLink = $a.closest('.elementor-post__title, .post-title, h2, h3').length > 0;
                if (isImageLink || isTitleLink) {
                  reuRegistrarEvento(etiqueta.tipo, etiqueta, window.location.href);
                }
              });
            }
          } else {
            $(document).on('click', sel, function () {
              reuRegistrarEvento(etiqueta.tipo, etiqueta, window.location.href);
            });
          }
        });
      }
    }
  });

  // Global
  window.reuRegistrarEvento = function (tipo, etiqueta, pagina) {
    if (registroEventosAjax && registroEventosAjax.requireConsent && !reuHasConsent()) {
      return; // respetar consentimiento
    }
    var params = getURLParams();
    var tracking = {};
    reu_tracking_keys.forEach(function (key) {
      tracking[key] = reuGetTrackingParam(key, params);
    });

    // Evitar duplicados con el tracking server‑side de WooCommerce:
    // si el selector corresponde a botones de Woo (add_to_cart_* o single_add_to_cart_*),
    // no registramos por frontend y dejamos que Woo (PHP) lo registre solo.
    try {
      var selId = (etiqueta && etiqueta.selector) ? String(etiqueta.selector) : '';
      if (/^(add_to_cart_|single_add_to_cart_)/.test(selId)) {
        return; // ignorar para no duplicar con woo-events.php
      }
    } catch (e) {}

    var fuente = getFuenteVisita(params);
    var dispositivo = reuDetectDevice();

    $.post(registroEventosAjax.ajaxurl, {
      action: 'reu_guardar_evento',
      nonce: registroEventosAjax.nonce,
      tipo: tipo,
      selector: etiqueta.selector,
      nombre_etiqueta: etiqueta.nombre_etiqueta,
      id_ads: etiqueta.id_ads,
      telefono: etiqueta.telefono,
      pagina: pagina,
      utm_source: tracking.utm_source,
      utm_medium: tracking.utm_medium,
      utm_campaign: tracking.utm_campaign,
      utm_content: tracking.utm_content,   // 🔹 añadido
      utm_term: tracking.utm_term,         // 🔹 añadido
      gclid: tracking.gclid,
      gbraid: tracking.gbraid,
      gad_campaignid: tracking.gad_campaignid,
      gad_source: tracking.gad_source,
      fuente: fuente,
      dispositivo: dispositivo
    });

    if (window.gtag && etiqueta.id_ads && etiqueta.id_ads.startsWith('AW-')) {
      gtag('event', 'conversion', {
        'send_to': etiqueta.id_ads
      });
    }
  };
});
