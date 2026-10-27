<?php
/**
 * kreativrohlinge.de – Verkaufspreise (VK) automatisch aus dem Einkaufspreis (EK) berechnen.
 *
 * Regeln: inc/vk-regeln.json (Faktor-Staffel nach EK, Mindestspanne nach nicht abziehbarer
 * Vorsteuer, kaufmännische Rundung auf ,45/,95). Ausgelöst, wenn ein EK geschrieben wird:
 *   - n8n-Sync (REST, Produkt bzw. Variante mit meta _kr_ek_netto) – im selben Speichervorgang,
 *     ohne zusätzliche Anfrage
 *   - Handeintrag „EK netto von Hand“ (inc/einkaufspreise.php)
 *
 * Schalter (Option kr_vk_automatik, per /wp/v2/settings): 'trockenlauf' (Standard: nur Vorschlag
 * in _kr_vk_vorschlag + Protokoll), 'an' (Regulärer Preis wird gesetzt), 'aus'.
 *
 * Sicherungen:
 *   - _kr_vk_manuell = yes („VK von Hand“) → nie automatisch geändert
 *   - Änderung über max_aenderung (30 %) → nur Vorschlag, nicht gesetzt (Schutz vor Datenfehlern)
 *   - aktiver Angebotspreis ≥ neuer VK → nur Vorschlag
 *   - nur der Reguläre Preis; Angebotspreise, Status, Bestand bleiben unverändert
 * Protokoll: WooCommerce → Status → Protokolle, Quelle „kr-verkaufspreise“.
 */

defined( 'ABSPATH' ) || exit;

const KR_VK_MANUELL   = '_kr_vk_manuell';
const KR_VK_VORSCHLAG = '_kr_vk_vorschlag';

/** Regeltabelle (einmal je Anfrage). */
function kr_vk_regeln() {
	static $regeln = null;
	if ( null === $regeln ) {
		$roh    = file_get_contents( __DIR__ . '/vk-regeln.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$regeln = $roh ? json_decode( $roh, true ) : null;
		if ( ! is_array( $regeln ) || empty( $regeln['staffel'] ) ) {
			$regeln = array();
		}
	}
	return $regeln;
}

/** 'aus' | 'trockenlauf' | 'an' */
function kr_vk_modus() {
	$modus = get_option( 'kr_vk_automatik', 'trockenlauf' );
	return in_array( $modus, array( 'aus', 'trockenlauf', 'an' ), true ) ? $modus : 'trockenlauf';
}

/**
 * Kaufmännisch auf den nächsten Preispunkt runden (unter 10 €: ,45 oder ,95; sonst ,95),
 * aber nie unter $mindest (Mindestspanne) – dann den nächsthöheren Preispunkt nehmen.
 */
function kr_vk_runden( $preis, $mindest = 0.0 ) {
	$preis   = (float) $preis;
	$schritt = $preis < 10 ? 0.5 : 1.0;
	$versatz = $preis < 10 ? 0.45 : 0.95;
	$wert    = round( round( ( $preis - $versatz ) / $schritt, 6 ) ) * $schritt + $versatz;
	while ( $wert < (float) $mindest - 0.000001 ) {
		$wert += $schritt;
	}
	return round( $wert, 2 );
}

/** Verkaufspreis für einen EK netto oder null. */
function kr_vk_berechnen( $ek ) {
	$regeln = kr_vk_regeln();
	$ek     = (float) $ek;
	if ( ! $regeln || $ek <= 0 ) {
		return null;
	}
	$faktor = null;
	foreach ( $regeln['staffel'] as $stufe ) {
		if ( $ek >= (float) $stufe['ab_ek'] ) {
			$faktor = (float) $stufe['faktor'];
		}
	}
	if ( ! $faktor ) {
		return null;
	}
	$mindest = $ek * (float) $regeln['vorsteuer_faktor'] / ( 1 - (float) $regeln['mindestspanne'] );
	return kr_vk_runden( max( $ek * $faktor, $mindest ), $mindest );
}

function kr_vk_log( $text ) {
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->info( $text, array( 'source' => 'kr-verkaufspreise' ) );
	}
}

/**
 * VK am Produktobjekt setzen bzw. vorschlagen (ohne zu speichern).
 *
 * @return string Ergebnis für Protokoll/Tests: '', manuell, gleich, vorschlag, sprung, angebot, gesetzt
 */
function kr_vk_anwenden( WC_Product $produkt ) {
	if ( $produkt->is_type( array( 'variable', 'grouped', 'external' ) ) ) {
		return '';
	}
	$modus = kr_vk_modus();
	if ( 'aus' === $modus ) {
		return '';
	}
	if ( 'yes' === $produkt->get_meta( KR_VK_MANUELL ) ) {
		return 'manuell';
	}
	$ek  = $produkt->get_meta( '_kr_ek_netto' );
	$neu = is_numeric( $ek ) ? kr_vk_berechnen( $ek ) : null;
	if ( null === $neu ) {
		return '';
	}

	$alt   = (float) $produkt->get_regular_price();
	$kenn  = sprintf( '#%d „%s“: EK %s → VK %s (bisher %s)', $produkt->get_id(), $produkt->get_name(), $ek, $neu, $alt );
	if ( $alt > 0 && abs( $neu - $alt ) < 0.005 ) {
		$produkt->delete_meta_data( KR_VK_VORSCHLAG );
		return 'gleich';
	}

	$ergebnis = 'gesetzt';
	if ( $alt > 0 && abs( $neu - $alt ) / $alt > (float) kr_vk_regeln()['max_aenderung'] ) {
		$ergebnis = 'sprung';
	} elseif ( '' !== $produkt->get_sale_price() && (float) $produkt->get_sale_price() >= $neu ) {
		$ergebnis = 'angebot';
	} elseif ( 'trockenlauf' === $modus ) {
		$ergebnis = 'vorschlag';
	}

	if ( 'gesetzt' !== $ergebnis ) {
		$produkt->update_meta_data( KR_VK_VORSCHLAG, wc_format_decimal( $neu, 2 ) );
		kr_vk_log( strtoupper( $ergebnis ) . ' ' . $kenn );
		return $ergebnis;
	}
	$produkt->set_regular_price( wc_format_decimal( $neu, 2 ) );
	$produkt->delete_meta_data( KR_VK_VORSCHLAG );
	kr_vk_log( 'GESETZT ' . $kenn );
	return $ergebnis;
}

/** n8n/REST: nur reagieren, wenn die Anfrage einen EK mitschickt. */
function kr_vk_rest( $produkt, $anfrage ) {
	if ( ! $produkt instanceof WC_Product || ! $anfrage instanceof WP_REST_Request || empty( $anfrage['meta_data'] ) ) {
		return $produkt;
	}
	foreach ( (array) $anfrage['meta_data'] as $meta ) {
		if ( is_array( $meta ) && isset( $meta['key'] ) && '_kr_ek_netto' === $meta['key'] ) {
			kr_vk_anwenden( $produkt );
			break;
		}
	}
	return $produkt;
}
add_filter( 'woocommerce_rest_pre_insert_product_object', 'kr_vk_rest', 30, 2 );
add_filter( 'woocommerce_rest_pre_insert_product_variation_object', 'kr_vk_rest', 30, 2 );

/** Nach Handeintrag des EK bzw. Änderung des Häkchens „VK von Hand“ neu berechnen und speichern. */
function kr_vk_nach_handeintrag( $product_id ) {
	$produkt = wc_get_product( $product_id );
	if ( $produkt && in_array( kr_vk_anwenden( $produkt ), array( 'gesetzt', 'vorschlag', 'sprung', 'angebot', 'gleich' ), true ) ) {
		$produkt->save();
	}
}

/** Häkchen „VK von Hand“ im EK-Kasten. */
function kr_vk_haekchen( $product_id, $name ) {
	$vorschlag = get_post_meta( $product_id, KR_VK_VORSCHLAG, true );
	printf(
		'<br><label style="font-weight:600"><input type="checkbox" name="%1$s" value="yes" %2$s style="margin:0 4px 0 0"> VK von Hand festgelegt</label> <small style="color:#646970">(Häkchen = Verkaufspreis nie automatisch aus dem EK berechnen)</small>',
		esc_attr( $name ),
		checked( 'yes', get_post_meta( $product_id, KR_VK_MANUELL, true ), false )
	);
	if ( is_numeric( $vorschlag ) ) {
		echo '<br><small>Berechneter VK (Vorschlag, noch nicht gesetzt): <strong>' . wc_price( $vorschlag ) . '</strong></small>'; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML von WooCommerce
	}
}

function kr_vk_haekchen_speichern( $product_id, $wert ) {
	if ( current_user_can( 'manage_woocommerce' ) ) {
		update_post_meta( $product_id, KR_VK_MANUELL, 'yes' === $wert ? 'yes' : 'no' );
	}
}

/** Schalter per REST setzbar (nur Administratoren). */
add_action( 'init', function () {
	register_setting(
		'kr_verkaufspreise',
		'kr_vk_automatik',
		array(
			'type'         => 'string',
			'default'      => 'trockenlauf',
			'description'  => 'VK automatisch aus EK: aus, trockenlauf (nur Vorschlag) oder an.',
			'show_in_rest' => array( 'schema' => array( 'type' => 'string', 'enum' => array( 'aus', 'trockenlauf', 'an' ) ) ),
		)
	);
} );
