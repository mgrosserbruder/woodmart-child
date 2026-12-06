<?php
/**
 * kreativrohlinge.de – Veröffentlichen nur mit optimiertem Produkttext.
 *
 * Wird ein Produkt über die REST-API (n8n, Claude, andere Werkzeuge) auf „veröffentlicht“ gesetzt, ohne dass der
 * Produkttexte-Workflow es überarbeitet hat (Meta kr_opt_status = „geschrieben“), wird es stattdessen auf
 * „Ausstehender Review“ gesetzt. Veröffentlichen von Hand im WordPress-Backend bleibt möglich (bewusste Entscheidung
 * des Betreibers). Varianten sind nicht betroffen.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'woocommerce_before_product_object_save', function ( $product ) {
	if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || $product->is_type( 'variation' ) ) {
		return;
	}
	$aenderungen = $product->get_changes();
	if ( ! isset( $aenderungen['status'] ) || 'publish' !== $aenderungen['status'] ) {
		return;
	}
	if ( 'geschrieben' === $product->get_meta( 'kr_opt_status' ) ) {
		return;
	}
	$product->set_status( 'pending' );
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->info( sprintf( 'Produkt %d nicht veröffentlicht: kein optimierter Produkttext (kr_opt_status).', $product->get_id() ), array( 'source' => 'kr-veroeffentlichen-sperre' ) );
	}
} );

/**
 * Keine Produkte mit Lieferanten-Werbung im Bild (z. B. „gröner schulze“-Logo auf dem Produktfoto).
 * Erkannt wird das vom Bild-Check des Produkttexte-/Bild-Workflows (KI-Bildprüfung) oder von Hand;
 * markiert wird es mit dem Meta-Feld kr_bild_werbung = „ja“. Solche Produkte werden nie veröffentlicht –
 * weder per REST noch im Backend – sondern auf „Ausstehender Review“ gesetzt, bis das Bild ersetzt und
 * das Feld entfernt bzw. auf „nein“ gesetzt ist.
 */
add_action( 'woocommerce_before_product_object_save', function ( $product ) {
	if ( $product->is_type( 'variation' ) || 'publish' !== $product->get_status() ) {
		return;
	}
	if ( 'ja' !== $product->get_meta( 'kr_bild_werbung' ) ) {
		return;
	}
	$product->set_status( 'pending' );
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->info( sprintf( 'Produkt %d nicht veröffentlicht: Produktbild mit Lieferanten-Werbung (kr_bild_werbung).', $product->get_id() ), array( 'source' => 'kr-veroeffentlichen-sperre' ) );
	}
}, 20 );
