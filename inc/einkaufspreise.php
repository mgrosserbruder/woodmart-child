<?php
/**
 * kreativrohlinge.de – Einkaufspreise (EK) von Gröner & Schulze im Backend anzeigen.
 *
 * Die Werte schreibt der n8n-Sync in interne Meta-Felder (Unterstrich = für Kunden unsichtbar):
 *   _kr_ek_netto   EK netto ab 1 Stück, z. B. "2.99"
 *   _kr_ek_staffel Staffel-EK als JSON, z. B. [[1,2.99],[36,2.9]]
 *   _kr_ek_stand   Datum der letzten Aktualisierung (JJJJ-MM-TT)
 *
 * Nur im Backend, nur für Benutzer mit „manage_woocommerce“ (Administrator, Shop-Manager).
 * Verkaufspreise werden nicht verändert.
 *
 * Handeintrag: Im Feld „EK netto von Hand“ kann ein EK gesetzt werden. Er wird in _kr_ek_netto
 * geschrieben und gilt, bis n8n einen neuen G&S-Wert liefert (n8n überschreibt dann _kr_ek_netto).
 *   _kr_ek_quelle  "manuell" nach einem Handeintrag
 *   _kr_ek_manuell der von Hand eingetragene Wert – weicht _kr_ek_netto davon ab, hat n8n überschrieben
 */

defined( 'ABSPATH' ) || exit;

const KR_EK_NETTO   = '_kr_ek_netto';
const KR_EK_STAFFEL = '_kr_ek_staffel';
const KR_EK_STAND   = '_kr_ek_stand';
const KR_EK_QUELLE  = '_kr_ek_quelle';
const KR_EK_MANUELL = '_kr_ek_manuell';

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
	// Kleinunternehmer (§ 19 UStG): Vorsteuer nicht abziehbar – der EK kostet netto × 1,19.
	$faktor = function_exists( 'kr_vk_regeln' ) && ! empty( kr_vk_regeln()['vorsteuer_faktor'] ) ? (float) kr_vk_regeln()['vorsteuer_faktor'] : 1.19;
	$euro   = $vk_netto - $ek * $faktor;
	return array( $euro, $euro / $vk_netto * 100 );
}

/**
 * Marge direkt aus dem gespeicherten Preis (Meta _price) – für die Produktliste, ohne Produktobjekt.
 * Kleinunternehmer ohne Steuerberechnung: Preis = Netto-VK. Ist die Steuerberechnung aktiv, wird nichts berechnet.
 */
function kr_ek_marge_aus_preis( $preis, $ek ) {
	if ( null === $ek || '' === $preis || ! is_numeric( $preis ) || wc_tax_enabled() ) {
		return null;
	}
	$vk_netto = (float) $preis;
	if ( $vk_netto <= 0 ) {
		return null;
	}
	$faktor = function_exists( 'kr_vk_regeln' ) && ! empty( kr_vk_regeln()['vorsteuer_faktor'] ) ? (float) kr_vk_regeln()['vorsteuer_faktor'] : 1.19;
	$euro   = $vk_netto - $ek * $faktor;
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

/** true, wenn der aktuelle EK von Hand eingetragen und seitdem nicht von n8n überschrieben wurde. */
function kr_ek_ist_manuell( $product_id ) {
	if ( 'manuell' !== get_post_meta( $product_id, KR_EK_QUELLE, true ) ) {
		return false;
	}
	$netto   = get_post_meta( $product_id, KR_EK_NETTO, true );
	$manuell = get_post_meta( $product_id, KR_EK_MANUELL, true );
	return is_numeric( $netto ) && is_numeric( $manuell ) && abs( (float) $netto - (float) $manuell ) < 0.005;
}

/**
 * Handeintrag speichern. Leeres Feld: einen eigenen Handwert entfernen, einen G&S-Wert unverändert lassen.
 * Wert: als EK netto übernehmen (bis n8n einen neuen G&S-Wert schreibt).
 */
function kr_ek_manuell_speichern( $product_id, $roh ) {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return false;
	}
	$roh     = trim( (string) wc_clean( wp_unslash( $roh ) ) );
	$manuell = kr_ek_ist_manuell( $product_id );

	if ( '' === $roh ) {
		if ( $manuell ) {
			foreach ( array( KR_EK_NETTO, KR_EK_STAND, KR_EK_QUELLE, KR_EK_MANUELL ) as $key ) {
				delete_post_meta( $product_id, $key );
			}
			return true;
		}
		return false;
	}

	$wert = wc_format_decimal( $roh, 2 );
	if ( ! is_numeric( $wert ) || (float) $wert < 0 ) {
		return false;
	}
	if ( $manuell && abs( (float) get_post_meta( $product_id, KR_EK_NETTO, true ) - (float) $wert ) < 0.005 ) {
		return false; // unverändert
	}
	update_post_meta( $product_id, KR_EK_NETTO, $wert );
	update_post_meta( $product_id, KR_EK_MANUELL, $wert );
	update_post_meta( $product_id, KR_EK_QUELLE, 'manuell' );
	update_post_meta( $product_id, KR_EK_STAND, current_time( 'Y-m-d' ) );
	return true;
}

/**
 * Nach dem Speichern im Backend: Häkchen „VK von Hand“ übernehmen und – wenn sich der EK geändert hat
 * oder das Häkchen entfernt wurde – den VK neu berechnen (inc/verkaufspreise.php).
 */
function kr_ek_vk_folgen( $product_id, $vk_manuell, $ek_geaendert ) {
	if ( ! function_exists( 'kr_vk_haekchen_speichern' ) ) {
		return;
	}
	$vorher = get_post_meta( $product_id, KR_VK_MANUELL, true );
	kr_vk_haekchen_speichern( $product_id, $vk_manuell );
	if ( $ek_geaendert || ( 'yes' === $vorher && 'no' === $vk_manuell ) ) {
		kr_vk_nach_handeintrag( $product_id );
	}
}

/** Eingabefeld für den Handeintrag (vorbelegt nur mit einem eigenen Handwert). */
function kr_ek_eingabefeld( $product_id, $name ) {
	$wert = kr_ek_ist_manuell( $product_id ) ? wc_format_localized_price( get_post_meta( $product_id, KR_EK_NETTO, true ) ) : '';
	printf(
		'<br><label style="font-weight:600">EK netto von Hand (%1$s):</label> <input type="text" class="wc_input_price short" style="width:8em;float:none" name="%2$s" value="%3$s" placeholder="z. B. 2,99" autocomplete="off"> <small style="color:#646970">gilt bis zum nächsten automatischen G&amp;S-Wert · Feld leeren entfernt den Handwert</small>',
		esc_html( get_woocommerce_currency_symbol() ),
		esc_attr( $name ),
		esc_attr( $wert )
	);
	if ( function_exists( 'kr_vk_haekchen' ) ) {
		kr_vk_haekchen( $product_id, str_replace( 'kr_ek_manuell', 'kr_vk_manuell', $name ) );
	}
}

/** Infokasten mit EK, Staffel, Marge und Stand (Produkt- und Variantenbearbeitung). */
function kr_ek_infokasten( WC_Product $product, $feldname ) {
	$id = $product->get_id();
	$ek = kr_ek_netto( $id );
	if ( null === $ek ) {
		echo '<div class="form-field kr-ek-info"><strong>EK netto (G&amp;S):</strong> <span style="color:#646970">noch nicht übernommen</span>';
		kr_ek_eingabefeld( $id, $feldname );
		echo '</div>';
		return;
	}
	$manuell = kr_ek_ist_manuell( $id );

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
		'<strong>EK netto (%s):</strong> %s &nbsp; <strong>Marge:</strong> %s',
		$manuell ? 'von Hand' : 'G&amp;S',
		wc_price( $ek ), // phpcs:ignore WordPress.Security.EscapeOutput -- HTML von WooCommerce
		kr_ek_marge_html( kr_ek_marge( $product, $ek ) ) ?: '–' // phpcs:ignore WordPress.Security.EscapeOutput -- in kr_ek_marge_html escaped
	);
	if ( $staffel_text && ! $manuell ) {
		echo '<br><small>Staffel: ' . implode( ' · ', $staffel_text ) . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Teile einzeln escaped
	}
	if ( $stand ) {
		echo '<br><small style="color:#646970">Stand: ' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $stand ) ) ) . ' · nur intern sichtbar</small>';
	}
	kr_ek_eingabefeld( $id, $feldname );
	echo '</div>';
}

// Einfache Produkte: unter den Preisfeldern im Reiter „Allgemein“.
add_action( 'woocommerce_product_options_pricing', function () {
	global $product_object;
	if ( kr_ek_darf_sehen() && $product_object instanceof WC_Product ) {
		kr_ek_infokasten( $product_object, 'kr_ek_manuell' );
	}
} );

// Speichern (einfache Produkte) – WooCommerce hat Nonce und Rechte beim Speichern bereits geprüft.
add_action( 'woocommerce_process_product_meta', function ( $post_id ) {
	if ( isset( $_POST['kr_ek_manuell'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- geprüft von WooCommerce
		$geaendert = kr_ek_manuell_speichern( $post_id, $_POST['kr_ek_manuell'] ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- in kr_ek_manuell_speichern bereinigt
		kr_ek_vk_folgen( $post_id, isset( $_POST['kr_vk_manuell'] ) ? 'yes' : 'no', $geaendert ); // phpcs:ignore WordPress.Security.NonceVerification
	}
} );

// Varianten: unter den Preisfeldern jeder Variante.
add_action( 'woocommerce_variation_options_pricing', function ( $loop, $variation_data, $variation ) {
	if ( ! kr_ek_darf_sehen() ) {
		return;
	}
	$product = wc_get_product( $variation->ID );
	if ( $product ) {
		kr_ek_infokasten( $product, 'kr_ek_manuell_var[' . (int) $loop . ']' );
	}
}, 10, 3 );

// Speichern (Varianten) – WooCommerce prüft Nonce und Rechte beim Speichern der Varianten.
add_action( 'woocommerce_save_product_variation', function ( $variation_id, $i ) {
	if ( isset( $_POST['kr_ek_manuell_var'][ $i ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- geprüft von WooCommerce
		$geaendert = kr_ek_manuell_speichern( $variation_id, $_POST['kr_ek_manuell_var'][ $i ] ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- in kr_ek_manuell_speichern bereinigt
		kr_ek_vk_folgen( $variation_id, isset( $_POST['kr_vk_manuell_var'][ $i ] ) ? 'yes' : 'no', $geaendert ); // phpcs:ignore WordPress.Security.NonceVerification
	}
}, 10, 2 );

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
			// Marge ohne Produktobjekt je Variante (spart Speicher bei Produkten mit vielen Varianten)
			$marge = kr_ek_marge_aus_preis( get_post_meta( $kind_id, '_price', true ), $ek );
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
	if ( kr_ek_ist_manuell( $post_id ) ) {
		echo ' <small style="color:#646970">(Hand)</small>';
	}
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
