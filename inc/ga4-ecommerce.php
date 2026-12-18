<?php
/**
 * GA4-E-Commerce-Ereignisse für kreativrohlinge.de.
 *
 * Meldet view_item, add_to_cart, begin_checkout und purchase an Google Analytics 4
 * (G-FH4F9D5SV8). Gesendet wird NUR, wenn das GA-Skript bereits geladen ist – das
 * passiert ausschließlich nach Zustimmung zu "Google Analytics" im Usercentrics-Banner
 * (WoodMart-Snippet "Google Analytics 4"). Ohne Zustimmung werden die Ereignisse verworfen.
 *
 * add_to_cart läuft über WooCommerce-Warenkorb-Fragmente (AJAX), damit nichts
 * Sitzungsbezogenes in den Seiten-Cache (WP Super Cache) gerät.
 *
 * @package woodmart-child
 */

defined( 'ABSPATH' ) || exit;

const KR_GA4_ID = 'G-FH4F9D5SV8';

/**
 * Baut ein GA4-Item aus einem Produkt bzw. einer Variante.
 *
 * @param WC_Product $product Produkt oder Variante.
 * @param int|float  $qty     Menge.
 * @param float|null $price   Stückpreis (brutto); null = aktueller Anzeigepreis.
 * @return array
 */
function kr_ga4_item( $product, $qty = 1, $price = null ) {
	$eltern = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
	$item   = array(
		'item_id'   => $product->get_sku() ? $product->get_sku() : (string) $product->get_id(),
		'item_name' => $eltern ? $eltern->get_name() : $product->get_name(),
		'price'     => round( (float) ( null === $price ? wc_get_price_to_display( $product ) : $price ), 2 ),
		'quantity'  => max( 1, (int) $qty ),
	);
	if ( $product->is_type( 'variation' ) ) {
		$variante = wc_get_formatted_variation( $product, true, false, false );
		if ( $variante ) {
			$item['item_variant'] = wp_strip_all_tags( $variante );
		}
	}
	if ( $eltern ) {
		$kategorien = get_the_terms( $eltern->get_id(), 'product_cat' );
		if ( $kategorien && ! is_wp_error( $kategorien ) ) {
			$item['item_category'] = $kategorien[0]->name;
		}
	}
	return $item;
}

/**
 * Merkt sich jedes In-den-Warenkorb-Legen in der WooCommerce-Sitzung.
 */
add_action(
	'woocommerce_add_to_cart',
	function ( $cart_item_key, $product_id, $quantity, $variation_id ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $product ) {
			return;
		}
		$offen   = (array) WC()->session->get( 'kr_ga4_add', array() );
		$offen[] = kr_ga4_item( $product, $quantity );
		WC()->session->set( 'kr_ga4_add', array_slice( $offen, -20 ) );
	},
	10,
	4
);

/**
 * Liefert offene add_to_cart-Daten als Warenkorb-Fragment aus (nur per AJAX, nie im Seiten-Cache).
 */
add_filter(
	'woocommerce_add_to_cart_fragments',
	function ( $fragments ) {
		$daten = '';
		if ( function_exists( 'WC' ) && WC()->session ) {
			$offen = (array) WC()->session->get( 'kr_ga4_add', array() );
			if ( $offen ) {
				$praezision = ini_get( 'serialize_precision' );
				ini_set( 'serialize_precision', '-1' );
				$daten = wp_json_encode(
					array(
						'id'    => wp_generate_uuid4(),
						'items' => array_values( $offen ),
					)
				);
				ini_set( 'serialize_precision', $praezision );
				WC()->session->set( 'kr_ga4_add', array() );
			}
		}
		$fragments['div.kr-ga4-add'] = '<div class="kr-ga4-add" hidden data-ga="' . esc_attr( $daten ) . '"></div>';
		return $fragments;
	}
);

/**
 * Ermittelt die Ereignisse der aktuellen Seite.
 *
 * @return array Liste von [ Ereignisname, Parameter, Einmal-Schlüssel ].
 */
function kr_ga4_seiten_ereignisse() {
	$waehrung   = get_woocommerce_currency();
	$ereignisse = array();

	if ( is_product() ) {
		$product = wc_get_product( get_queried_object_id() );
		if ( $product ) {
			$item         = kr_ga4_item( $product );
			$ereignisse[] = array(
				'view_item',
				array(
					'currency' => $waehrung,
					'value'    => $item['price'],
					'items'    => array( $item ),
				),
				'',
			);
		}
	} elseif ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
		global $wp;
		$order_id = isset( $wp->query_vars['order-received'] ) ? absint( $wp->query_vars['order-received'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		$key      = isset( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $order && $key && hash_equals( $order->get_order_key(), $key ) && ! $order->has_status( 'failed' ) ) {
			$items = array();
			foreach ( $order->get_items() as $position ) {
				$product = $position->get_product();
				if ( $product ) {
					$menge   = max( 1, (int) $position->get_quantity() );
					$items[] = kr_ga4_item( $product, $menge, ( (float) $position->get_total() + (float) $position->get_total_tax() ) / $menge );
				}
			}
			$ereignisse[] = array(
				'purchase',
				array(
					'transaction_id' => (string) $order->get_order_number(),
					'currency'       => $order->get_currency(),
					'value'          => round( (float) $order->get_total(), 2 ),
					'tax'            => round( (float) $order->get_total_tax(), 2 ),
					'shipping'       => round( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(), 2 ),
					'items'          => $items,
				),
				'purchase-' . $order->get_id(),
			);
		}
	} elseif ( is_checkout() && function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty() ) {
		$items = array();
		foreach ( WC()->cart->get_cart() as $position ) {
			if ( ! empty( $position['data'] ) ) {
				$items[] = kr_ga4_item( $position['data'], $position['quantity'] );
			}
		}
		$ereignisse[] = array(
			'begin_checkout',
			array(
				'currency' => $waehrung,
				'value'    => round( (float) WC()->cart->get_total( 'edit' ), 2 ),
				'items'    => $items,
			),
			'',
		);
	}
	return $ereignisse;
}

/**
 * Gibt Platzhalter und Sende-Skript im Footer aus.
 */
add_action(
	'wp_footer',
	function () {
		if ( is_admin() || ! function_exists( 'WC' ) ) {
			return;
		}
		$ereignisse = kr_ga4_seiten_ereignisse();
		$praezision = ini_get( 'serialize_precision' );
		ini_set( 'serialize_precision', '-1' ); // 10.95 statt 10.949999… im JSON
		$ereignisse_json = wp_json_encode( $ereignisse );
		ini_set( 'serialize_precision', $praezision );
		?>
<div class="kr-ga4-add" hidden data-ga=""></div>
<script id="kr-ga4-ecommerce">
(function () {
	var GA_ID = <?php echo wp_json_encode( KR_GA4_ID ); ?>;
	var seite = <?php echo $ereignisse_json; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
	var warteschlange = [];
	var versuche = 0;

	function gaGeladen() {
		return typeof window.gtag === 'function' && !!document.querySelector('script[src*="gtag/js?id=' + GA_ID + '"]');
	}
	function gesendet(schluessel) {
		try { return (sessionStorage.getItem('kr_ga4_sent') || '').split(',').indexOf(schluessel) > -1; } catch (e) { return false; }
	}
	function merken(schluessel) {
		try {
			var liste = (sessionStorage.getItem('kr_ga4_sent') || '').split(',').filter(Boolean).slice(-30);
			liste.push(schluessel);
			sessionStorage.setItem('kr_ga4_sent', liste.join(','));
		} catch (e) {}
	}
	function senden() {
		if (!gaGeladen()) { return false; }
		while (warteschlange.length) {
			var e = warteschlange.shift();
			if (e[2] && gesendet(e[2])) { continue; }
			e[1].send_to = GA_ID;
			window.gtag('event', e[0], e[1]);
			if (e[2]) { merken(e[2]); }
		}
		return true;
	}
	function planen() {
		if (senden() || versuche > 60) { return; }
		versuche++;
		setTimeout(planen, 1000);
	}
	function warenkorbPruefen() {
		var el = document.querySelector('div.kr-ga4-add');
		var roh = el && el.getAttribute('data-ga');
		if (!roh) { return; }
		try {
			var d = JSON.parse(roh);
			if (!d.id || gesendet('add-' + d.id) || !d.items || !d.items.length) { return; }
			var wert = 0;
			d.items.forEach(function (i) { wert += (i.price || 0) * (i.quantity || 1); });
			warteschlange.push(['add_to_cart', { currency: <?php echo wp_json_encode( get_woocommerce_currency() ); ?>, value: Math.round(wert * 100) / 100, items: d.items }, 'add-' + d.id]);
			versuche = 0;
			planen();
		} catch (e) {}
	}

	if (document.body && document.body.classList.contains('admin-bar')) { return; }
	seite.forEach(function (e) { warteschlange.push(e); });
	['UC_UI_INITIALIZED', 'UC_UI_VIEW_CHANGED', 'UC_CONSENT'].forEach(function (ev) {
		window.addEventListener(ev, function () { setTimeout(senden, 300); });
	});
	if (window.jQuery) {
		jQuery(document.body).on('added_to_cart wc_fragments_refreshed wc_fragments_loaded', function () { setTimeout(warenkorbPruefen, 50); });
	}
	planen();
	warenkorbPruefen();
})();
</script>
		<?php
	},
	99
);
