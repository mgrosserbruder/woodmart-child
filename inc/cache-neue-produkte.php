<?php
/**
 * kreativrohlinge.de – Seiten-Cache nach Veröffentlichen/Entfernen eines Produkts gezielt erneuern.
 *
 * Seit 20.12.2026 hält WP Super Cache Seiten 24 Stunden. Wird ein Produkt veröffentlicht (z. B. neue
 * Artikel aus dem Lieferanten-Import) oder wieder entfernt, sollen Startseite, Shop und seine
 * Kategorieseiten nicht bis zu einem Tag den alten Stand zeigen. Statt den ganzen Cache zu leeren
 * (dann wären alle Seiten wieder langsam), werden nur diese Adressen gelöscht.
 * Reine Text-Änderungen an veröffentlichten Produkten (nächtliche Text-Nachbesserung) lösen nichts aus –
 * die Produktseite selbst erneuert WP Super Cache ohnehin.
 */

defined( 'ABSPATH' ) || exit;

function kr_cache_produkt_adressen( $produkt_id ) {
	$adressen = array( home_url( '/' ) );
	if ( function_exists( 'wc_get_page_permalink' ) ) {
		$adressen[] = wc_get_page_permalink( 'shop' );
	}
	$begriffe = get_the_terms( $produkt_id, 'product_cat' );
	if ( is_array( $begriffe ) ) {
		foreach ( $begriffe as $begriff ) {
			// Kategorie und alle übergeordneten Kategorien (dort erscheint das Produkt ebenfalls).
			$ids = array_merge( array( $begriff->term_id ), get_ancestors( $begriff->term_id, 'product_cat', 'taxonomy' ) );
			foreach ( $ids as $id ) {
				$link = get_term_link( (int) $id, 'product_cat' );
				if ( ! is_wp_error( $link ) ) {
					$adressen[] = $link;
				}
			}
		}
	}
	return array_unique( $adressen );
}

add_action( 'transition_post_status', function ( $neu, $alt, $post ) {
	if ( 'product' !== $post->post_type || $neu === $alt || ( 'publish' !== $neu && 'publish' !== $alt ) ) {
		return;
	}
	if ( ! function_exists( 'wpsc_delete_url_cache' ) ) {
		return;
	}
	foreach ( kr_cache_produkt_adressen( $post->ID ) as $adresse ) {
		wpsc_delete_url_cache( $adresse );
	}
}, 20, 3 );
