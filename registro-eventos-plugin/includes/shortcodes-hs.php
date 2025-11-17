<?php
/**
 * Shortcode: [reu_hsform portal="143806631" id="400fae17-f3f3-42a1-86f8-3c7748cc2f75"]
 * - Inserta el shortcode original de HubSpot
 * - Añade un botón oculto con ID único (#reu-trigger-hsform-<GUID>)
 *   que el plugin puede usar como selector para registrar el envío.
 */

if ( ! defined('ABSPATH') ) exit;

add_shortcode('reu_hsform', function($atts){
    $a = shortcode_atts([
        'portal' => '',
        'id'     => '',
    ], $atts, 'reu_hsform');

    $portal = sanitize_text_field($a['portal']);
    $guid   = sanitize_text_field($a['id']);

    if ( empty($portal) || empty($guid) ) {
        return '';
    }

    // Shortcode original de HubSpot
    $hubspot_sc = sprintf(
        '[hubspot type="form" portal="%s" id="%s"]',
        esc_attr($portal),
        esc_attr($guid)
    );

    // Disparador oculto: #reu-trigger-hsform-<GUID>
    $trigger_id = 'reu-trigger-hsform-' . $guid;
    $trigger = '<button id="'.esc_attr($trigger_id).'" type="button" class="reu-hidden-trigger" aria-hidden="true"></button>';

    return do_shortcode($hubspot_sc) . $trigger;
});
