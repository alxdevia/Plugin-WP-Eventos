// Guard: evitar dobles disparos de "Añadir al carrito" en páginas de producto
// - Algunos temas/constructores (Elementor) duplican el botón dentro del mismo <form>
// - Quitamos el modo AJAX en single product y consolidamos a un solo botón visible
// - Además, bloqueamos clics repetidos en 1.5s
jQuery(function($){
  if (!$('body').hasClass('single-product')) return;

  $('form.cart').each(function(){
    var $form = $(this);
    var pid = $form.find('input[name="add-to-cart"]').val();
    var $buttons = $form.find('button[name="add-to-cart"]');

    // Si hay más de un botón de envío, conservar el primero que sea visible y con texto
    if ($buttons.length > 1) {
      // Priorizar el que NO tenga clase ajax_add_to_cart (queremos submit normal en single)
      var $preferred = $buttons.filter(':visible').filter(function(){ return !$(this).hasClass('ajax_add_to_cart'); }).first();
      if ($preferred.length === 0) $preferred = $buttons.filter(':visible').first();
      // Ocultar el resto para evitar dobles eventos
      $buttons.not($preferred).remove();
      $buttons = $preferred;
    }

    var $btn = $buttons.first();
    // En single product, desactivar AJAX para que no se duplique con el submit del form
    $btn.removeClass('ajax_add_to_cart');

    // Unificar ID si hace falta
    if (pid && !$btn.attr('id')) { $btn.attr('id', 'add_to_cart_' + pid); }

    // Evitar doble clic en ráfaga
    $btn.on('click.reuAtcGuard', function(){
      if ($btn.data('reuClicked')) { return false; }
      $btn.data('reuClicked', true);
      setTimeout(function(){ $btn.data('reuClicked', false); }, 1500);
      return true;
    });
  });
});

