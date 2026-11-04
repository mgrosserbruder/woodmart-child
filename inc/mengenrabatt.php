<?php
/**
 * kreativrohlinge.de – Mengenrabatt (Staffelpreise) mit Gewinnschutz.
 *
 * Regeln: inc/mengenrabatt.json. Stufe nach Gesamtmenge je Produkt im Warenkorb (Varianten eines
 * Produkts zählen zusammen). Der Rabatt wird je Artikel so begrenzt, dass nach Einkauf inkl. nicht
 * abziehbarer Vorsteuer (EK × 1,19, inc/vk-regeln.json) mindestens die Mindestspanne bleibt.
 * Ohne hinterlegten EK gibt es keinen Rabatt. Angebotspreise werden nicht zusätzlich rabattiert.
 *
 * Schalter: Option kr_mengenrabatt ('an' | 'aus', Standard 'an', per /wp/v2/settings).
 * Anzeige: Tabelle „Mengenrabatt“ über dem Warenkorb-Knopf, Hinweis je Position im Warenkorb.
 */

defined( 'ABSPATH' ) || exit;

function kr_mr_regeln() {
	static $regeln = null;
	if ( null === $regeln ) {
		$roh    = file_get_contents( __DIR__ . '/mengenrabatt.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$regeln = $roh ? json_decode( $roh, true ) : null;
		if ( ! is_array( $regeln ) || empty( $regeln['stufen'] ) ) {
			$regeln = array();
		}
	}
	return $regeln;
}

function kr_mr_aktiv() {
	return 'aus' !== get_option( 'kr_mengenrabatt', 'an' ) && kr_mr_regeln();
}

function kr_mr_vorsteuer() {
	return function_exists( 'kr_vk_regeln' ) && ! empty( kr_vk_regeln()['vorsteuer_faktor'] ) ? (float) kr_vk_regeln()['vorsteuer_faktor'] : 1.19;
}

/** Rabattsatz der Stufe für eine Menge (0 = keine Stufe). */
function kr_mr_stufe( $menge ) {
	$satz = 0.0;
	foreach ( kr_mr_regeln()['stufen'] as $stufe ) {
		if ( $menge >= (int) $stufe['ab'] ) {
			$satz = (float) $stufe['rabatt'];
		}
	}
	return $satz;
}

/**
 * Rabattierter Preis für einen Artikel bei gegebenem Rabattsatz, begrenzt durch die Mindestspanne.
 *
 * @return float|null null = kein Rabatt möglich
 */
function kr_mr_preis( $preis, $ek, $satz ) {
	$preis = (float) $preis;
	if ( $satz <= 0 || $preis <= 0 || ! is_numeric( $ek ) || (float) $ek <= 0 ) {
		return null;
	}
	$boden = (float) $ek * kr_mr_vorsteuer() / ( 1 - (float) kr_mr_regeln()['mindestspanne'] );
	$neu   = max( round( $preis * ( 1 - $satz ), 2 ), round( $boden, 2 ) );
	return $neu < $preis - 0.004 ? $neu : null;
}

/** Ungekürzter Preis und EK eines Produkts/einer Variante (Angebotspreis → kein Rabatt). */
function kr_mr_basis( $produkt_id ) {
	static $cache = array();
	if ( ! array_key_exists( $produkt_id, $cache ) ) {
		$p                      = wc_get_product( $produkt_id );
		$cache[ $produkt_id ] = ( ! $p || $p->is_on_sale( 'edit' ) ) ? null : array( (float) $p->get_regular_price( 'edit' ), $p->get_meta( '_kr_ek_netto' ) );
	}
	return $cache[ $produkt_id ];
}

/** Warenkorb: Mengen je Produkt zählen und Preise setzen (klassisch und Block-Warenkorb). */
function kr_mr_warenkorb( $cart ) {
	if ( ( is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) || ! kr_mr_aktiv() ) {
		return;
	}
	$mengen = array();
	foreach ( $cart->get_cart() as $item ) {
		$mengen[ $item['product_id'] ] = ( $mengen[ $item['product_id'] ] ?? 0 ) + (int) $item['quantity'];
	}
	foreach ( $cart->get_cart() as $key => $item ) {
		$satz  = kr_mr_stufe( $mengen[ $item['product_id'] ] );
		$id    = $item['variation_id'] ? $item['variation_id'] : $item['product_id'];
		$basis = kr_mr_basis( $id );
		$neu   = $basis ? kr_mr_preis( $basis[0], $basis[1], $satz ) : null;
		if ( null !== $neu ) {
			$item['data']->set_price( $neu );
			$cart->cart_contents[ $key ]['kr_mr'] = array( round( ( 1 - $neu / $basis[0] ) * 100 ), $basis[0] );
		} else {
			unset( $cart->cart_contents[ $key ]['kr_mr'] );
			if ( $basis ) {
				$item['data']->set_price( $basis[0] );
			}
		}
	}
}
add_action( 'woocommerce_before_calculate_totals', 'kr_mr_warenkorb', 20 );

/** Hinweis an der Warenkorb-Position. */
function kr_mr_positionshinweis( $daten, $item ) {
	if ( ! empty( $item['kr_mr'] ) ) {
		$daten[] = array(
			'key'   => 'Mengenrabatt',
			'value' => sprintf( '−%d %% (statt %s)', $item['kr_mr'][0], html_entity_decode( wp_strip_all_tags( wc_price( $item['kr_mr'][1] ) ), ENT_QUOTES, 'UTF-8' ) ),
		);
	}
	return $daten;
}
add_filter( 'woocommerce_get_item_data', 'kr_mr_positionshinweis', 10, 2 );

/** Tabelle „Mengenrabatt“ auf der Produktseite (nur Stufen mit tatsächlichem Rabatt). */
function kr_mr_tabelle() {
	global $product;
	if ( ! kr_mr_aktiv() || ! $product instanceof WC_Product ) {
		return;
	}
	$ids    = $product->is_type( 'variable' ) ? $product->get_children() : array( $product->get_id() );
	$zeilen = array();
	foreach ( kr_mr_regeln()['stufen'] as $stufe ) {
		$saetze = array();
		$preise = array();
		foreach ( $ids as $id ) {
			$basis = kr_mr_basis( $id );
			$neu   = $basis ? kr_mr_preis( $basis[0], $basis[1], (float) $stufe['rabatt'] ) : null;
			if ( null !== $neu ) {
				$saetze[] = ( 1 - $neu / $basis[0] ) * 100;
				$preise[] = $neu;
			}
		}
		if ( $saetze ) {
			$zeilen[] = array( (int) $stufe['ab'], (int) round( min( $saetze ) ), (int) round( max( $saetze ) ), min( $preise ), max( $preise ), count( $saetze ) === count( $ids ) );
		}
	}
	if ( ! $zeilen ) {
		return;
	}
	echo '<div class="kr-mengenrabatt"><p class="kr-mengenrabatt__titel">Mengenrabatt <span>– je Artikel, Größen und Farben zählen zusammen</span></p><table><tbody>';
	foreach ( $zeilen as $z ) {
		$prozent = $z[1] === $z[2] ? sprintf( '−%d %%', $z[1] ) : sprintf( '−%d bis %d %%', $z[1], $z[2] );
		$preis   = $product->is_type( 'variable' ) ? ( $z[3] === $z[4] ? wc_price( $z[3] ) : 'ab ' . wc_price( $z[3] ) ) : wc_price( $z[3] );
		echo '<tr><th>ab ' . (int) $z[0] . ' Stück</th><td>' . esc_html( $prozent ) . '</td><td>' . wp_kses_post( $preis ) . ' / Stück</td></tr>';
	}
	echo '</tbody></table><p class="kr-mengenrabatt__hinweis">Der Rabatt wird im Warenkorb automatisch abgezogen.</p></div>';
}
add_action( 'woocommerce_before_add_to_cart_form', 'kr_mr_tabelle', 15 );

add_action( 'init', function () {
	register_setting(
		'kr_mengenrabatt',
		'kr_mengenrabatt',
		array(
			'type'         => 'string',
			'default'      => 'an',
			'description'  => 'Mengenrabatt an oder aus.',
			'show_in_rest' => array( 'schema' => array( 'type' => 'string', 'enum' => array( 'an', 'aus' ) ) ),
		)
	);
} );
