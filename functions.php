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

/**
 * kreativrohlinge.de – Design-Module aus assets/css/ laden.
 * Reihenfolge: base (Tokens) zuerst, danach die Bereiche. Versionsnummer = Änderungszeit,
 * damit Browser-Caches nach dem Einspielen neuer Dateien automatisch erneuert werden.
 */
function kr_enqueue_design_assets() {
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	$modules = array( 'base', 'header', 'home', 'shop', 'product', 'footer' );
	$deps    = array( 'child-style' );

	foreach ( $modules as $module ) {
		$file = '/assets/css/' . $module . '.css';
		if ( ! file_exists( $dir . $file ) ) {
			continue;
		}
		wp_enqueue_style( 'kr-' . $module, $uri . $file, $deps, filemtime( $dir . $file ) );
		$deps = array( 'kr-base' );
	}

	$js = '/assets/js/footer.js';
	if ( file_exists( $dir . $js ) ) {
		wp_enqueue_script( 'kr-footer', $uri . $js, array(), filemtime( $dir . $js ), true );
	}
}
add_action( 'wp_enqueue_scripts', 'kr_enqueue_design_assets', 10020 );

/**
 * kreativrohlinge.de – Elementor-Daten der WoodMart-HTML-Blöcke (Footer, Mega-Menüs) über die
 * REST-API lesbar und für Bearbeiter des jeweiligen Blocks schreibbar machen. Für Seiten macht
 * Elementor das selbst; ohne diese Registrierung ließe sich der Footer nur im Editor ändern.
 */
function kr_register_cms_block_elementor_meta() {
	$args = array(
		'type'          => 'string',
		'single'        => true,
		'show_in_rest'  => true,
		'auth_callback' => function ( $allowed, $meta_key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		},
	);

	register_post_meta( 'cms_block', '_elementor_data', $args );
	register_post_meta( 'cms_block', '_elementor_edit_mode', $args );
}
add_action( 'init', 'kr_register_cms_block_elementor_meta', 20 );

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