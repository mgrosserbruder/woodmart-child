<?php
/**
 * Enqueue script and styles for child theme
 */
function woodmart_child_enqueue_styles() {
	wp_register_style( 'child-style', get_stylesheet_directory_uri() . '/style.css', array( 'woodmart-style' ), woodmart_get_theme_info( 'Version' ) );
	wp_style_add_data( 'child-style', 'path', get_stylesheet_directory() . '/style.css' );

	wp_enqueue_style( 'child-style' );
}
add_action( 'wp_enqueue_scripts', 'woodmart_child_enqueue_styles', 10010 );

// Mindestbestellwert 40 €
add_action('woocommerce_checkout_process', 'mindestbestellwert_pruefen');
add_action('woocommerce_before_cart_contents', 'mindestbestellwert_pruefen');
add_action('woocommerce_cart_has_errors', 'mindestbestellwert_pruefen');
function mindestbestellwert_pruefen() {
    global $woocommerce;
    if ($woocommerce->cart->subtotal < 40) {
        wc_add_notice(
            'Mindestbestellwert ist 40 €. Bitte lege noch ' . 
            wc_price(40 - $woocommerce->cart->subtotal) . 
            ' mehr in den Warenkorb.',
            'error'
        );
    }
}
// Hinweis in Cart Totals
add_action('woocommerce_cart_totals_before_order_total', 'mindestbestellwert_hinweis_cart');
function mindestbestellwert_hinweis_cart() {
    global $woocommerce;
    $subtotal = $woocommerce->cart->subtotal;
    if ($subtotal < 40) {
        $rest = wc_price(40 - $subtotal);
        echo '<tr><td colspan="2" style="color:red;font-weight:bold;padding:10px 0;">
            ⚠️ Mindestbestellwert 40 € nicht erreicht!<br>
            <small>Bitte lege noch ' . $rest . ' mehr in den Warenkorb.</small>
        </td></tr>';
    }
}

// Hinweis in der Kasse
add_action('woocommerce_before_checkout_form', 'mindestbestellwert_hinweis_kasse');
function mindestbestellwert_hinweis_kasse() {
    global $woocommerce;
    $subtotal = $woocommerce->cart->subtotal;
    if ($subtotal < 40) {
        $rest_formatted = number_format(40 - $subtotal, 2, ',', '.') . ' €';
echo '<div style="background:red;color:white;padding:15px;margin-bottom:20px;border-radius:5px;font-weight:bold;">
    ⚠️ Mindestbestellwert 40 € nicht erreicht!
    Bitte lege noch <span style="color:black!important;font-weight:bold;">' . $rest_formatted . '</span> mehr in den Warenkorb.
</div>';
    }
}