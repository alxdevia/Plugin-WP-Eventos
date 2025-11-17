// assets/js/hs-listener.js
(function(){
  if (typeof window === 'undefined') return;

  window.addEventListener('message', function (event) {
    try {
      const d = event && event.data;
      if (!d || d.type !== 'hsFormCallback') return;
      if (d.eventName !== 'onFormSubmitted') return;

      // GUID del formulario HubSpot (event.data.id)
      const guid = d.id;
      if (!guid) return;

      var triggerId = 'reu-trigger-hsform-' + guid;
      var el = document.getElementById(triggerId);
      if (el && typeof el.click === 'function') {
        el.click();
      }
    } catch(e) {
      // silencio; no romper página
    }
  });
})();
