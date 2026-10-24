<?php
/**
 * kreativrohlinge.de – Einkaufspreise (EK) von Gröner & Schulze im Backend anzeigen.
 *
 * Die Werte schreibt der n8n-Sync in interne Meta-Felder (Unterstrich = für Kunden unsichtbar):
 *   _kr_ek_netto   EK netto ab 1 Stück, z. B. "2.99"
 *   _kr_ek_staffel Staffel-EK als JSON, z. B. [[1,2.99],[36,2.9]]
 *   _kr_ek_stand   Datum der letzten Aktualisierung (JJJJ-MM-TT)
 *
 * Nur Anzeige, nur im Backend, nur für Benutzer mit „manage_woocommerce“
 * (Administrator, Shop-Manager). Verkaufspreise werden nicht verändert.
 */

defined( 'ABSPATH' ) || exit;

const KR_EK_NETTO   = '_kr_ek_netto';
const KR_EK_STAFFEL = '_kr_ek_staffel';
const KR_EK_STAND   = '_kr_ek_stand';

function kr_ek_darf_sehen() {
	return is_admin() && current_user_can( 'manage_woocommerce' );
}

/** EK netto als Zahl oder null. */
function kr_ek_netto( $product_id ) {
	$wert = get_post_meta( $product_id, KR_EK_NETTO, true );
	return ( '' === $wert || ! is_numeric( $wert ) ) ? null : (float) $wert;
}

/** Marge auf Basis des Netto-Verkaufspreises: array( euro, prozent ) oder null. */
function kr_ek_marge( WC_Product $product, $ek ) {
	if ( null === $ek || '' === $product->get_price() ) {
		return null;
	}
	$vk_netto = (float) wc_get_price_excluding_tax( $product );
	if ( $vk_netto <= 0 ) {
		return null;
	}
	$euro = $vk_netto - $ek;
	return array( $euro, $euro / $vk_netto * 100 );
}

function kr_ek_marge_html( $marge ) {
	if ( null === $marge ) {
		return '';
	}
	$farbe = $marge[0] < 0 ? '#b32d2e' : ( $marge[1] < 25 ? '#996800' : '#007017' );
	return sprintf(
		'<span style="color:%s">%s (%s %%)</span>',
		esc_attr( $farbe ),
		wc_price( $marge[0] ),
		esc_html( number_format_i18n( $marge[1], 0 ) )
	);
}

/** Infokasten mit EK, Staffel, Marge und Stand (Produkt- und Variantenbearbeitung). */
function kr_ek_infokasten( WC_Product $product ) {
	$id = $product->get_id();
	$ek = kr_ek_netto( $id );
	if ( null === $ek ) {
		echo '<p class="form-field kr-ek-info"><label>EK netto (G&amp;S)</label><span style="color:#646970">noch nicht übernommen</span></p>';
		return;
	}

	$staffel = json_decode( (string) get_post_meta( $id, KR_EK_STAFFEL, true ), true );
	$staffel_text = array();
	if ( is_array( $staffel ) ) {
		foreach ( $staffel as $stufe ) {
			if ( is_array( $stufe ) && 2 === count( $stufe ) ) {
				$staffel_text[] = sprintf( 'ab %s St.: %s', esc_html( number_format_i18n( $stufe[0] ) ), wc_price( $stufe[1] ) );
			}
		}
	}
	$stand = get_post_meta( $id, KR_EK_STAND, true );

	echo '<div class="form-field kr-ek-info" style="clear:both;padding:6px 12px;margin:6px 0;background:#f6f7f7;border-left:3px solid #2271b1">';
	printf(
		'<strong>EK netto (G&amp;S):</strong> %s &nbsp; <strong>Marge:</strong> %s',
		wc_price( $ek ), // phpcs:ignore WordPress.Security.EscapeOutput -- HTML von WooCommerce
		kr_ek_marge_html( kr_ek_marge( $product, $ek ) ) ?: '–' // phpcs:ignore WordPress.Security.EscapeOutput -- in kr_ek_marge_html escaped
	);
	if ( $staffel_text ) {
		echo '<br><small>Staffel: ' . implode( ' · ', $staffel_text ) . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Teile einzeln escaped
	}
	if ( $stand ) {
		echo '<br><small style="color:#646970">Stand: ' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $stand ) ) ) . ' · nur intern sichtbar</small>';
	}
	echo '</div>';
}

// Einfache Produkte: unter den Preisfeldern im Reiter „Allgemein“.
add_action( 'woocommerce_product_options_pricing', function () {
	global $product_object;
	if ( kr_ek_darf_sehen() && $product_object instanceof WC_Product ) {
		kr_ek_infokasten( $product_object );
	}
} );

// Varianten: unter den Preisfeldern jeder Variante.
add_action( 'woocommerce_variation_options_pricing', function ( $loop, $variation_data, $variation ) {
	if ( ! kr_ek_darf_sehen() ) {
		return;
	}
	$product = wc_get_product( $variation->ID );
	if ( $product ) {
		kr_ek_infokasten( $product );
	}
}, 10, 3 );

// Produktliste: Spalte „EK netto / Marge“ nach dem Preis.
add_filter( 'manage_edit-product_columns', function ( $columns ) {
	if ( ! kr_ek_darf_sehen() ) {
		return $columns;
	}
	$neu = array();
	foreach ( $columns as $key => $label ) {
		$neu[ $key ] = $label;
		if ( 'price' === $key ) {
			$neu['kr_ek'] = 'EK netto / Marge';
		}
	}
	if ( ! isset( $neu['kr_ek'] ) ) {
		$neu['kr_ek'] = 'EK netto / Marge';
	}
	return $neu;
}, 20 );

add_action( 'manage_product_posts_custom_column', function ( $column, $post_id ) {
	if ( 'kr_ek' !== $column || ! kr_ek_darf_sehen() ) {
		return;
	}
	$product = wc_get_product( $post_id );
	if ( ! $product ) {
		return;
	}

	if ( $product->is_type( 'variable' ) ) {
		$kinder = $product->get_children();
		if ( ! $kinder ) {
			echo '–';
			return;
		}
		update_meta_cache( 'post', $kinder ); // alle Varianten-Metadaten in einer Abfrage
		$eks    = array();
		$margen = array();
		foreach ( $kinder as $kind_id ) {
			$ek = kr_ek_netto( $kind_id );
			if ( null === $ek ) {
				continue;
			}
			$eks[] = $ek;
			$kind  = wc_get_product( $kind_id );
			$marge = $kind ? kr_ek_marge( $kind, $ek ) : null;
			if ( null !== $marge ) {
				$margen[] = $marge[1];
			}
		}
		if ( ! $eks ) {
			echo '<span style="color:#646970">–</span>';
			return;
		}
		$min = min( $eks );
		$max = max( $eks );
		echo wc_price( $min ) . ( $max > $min ? ' – ' . wc_price( $max ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML von WooCommerce
		if ( $margen ) {
			printf( '<br><small>Marge %s–%s %%</small>', esc_html( number_format_i18n( min( $margen ), 0 ) ), esc_html( number_format_i18n( max( $margen ), 0 ) ) );
		}
		return;
	}

	$ek = kr_ek_netto( $post_id );
	if ( null === $ek ) {
		echo '<span style="color:#646970">–</span>';
		return;
	}
	echo wc_price( $ek ); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML von WooCommerce
	$marge_html = kr_ek_marge_html( kr_ek_marge( $product, $ek ) );
	if ( $marge_html ) {
		echo '<br><small>' . $marge_html . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput -- in kr_ek_marge_html escaped
	}
}, 10, 2 );

// EK-Felder nie in der REST-Antwort für Benutzer ohne Shop-Rechte ausgeben (zusätzliche Absicherung).
foreach ( array( 'woocommerce_rest_prepare_product_object', 'woocommerce_rest_prepare_product_variation_object' ) as $kr_ek_hook ) {
	add_filter( $kr_ek_hook, function ( $response ) {
		if ( current_user_can( 'manage_woocommerce' ) || ! isset( $response->data['meta_data'] ) ) {
			return $response;
		}
		$response->data['meta_data'] = array_values( array_filter( $response->data['meta_data'], function ( $meta ) {
			$key = is_object( $meta ) ? $meta->key : ( $meta['key'] ?? '' );
			return 0 !== strpos( (string) $key, '_kr_ek_' );
		} ) );
		return $response;
	} );
}
