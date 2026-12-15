<?php
/**
 * kreativrohlinge.de – Produkt-Schema (Rank Math) für Google korrigieren.
 *
 * - name: Produkttitel statt SEO-Titel („… | Kreativrohlinge“).
 * - brand: aus der WooCommerce-Markentaxonomie (product_brand), falls Rank Math keine Marke setzt.
 * - mpn: Hersteller-Artikelnummer aus Germanized (_ts_mpn) beim einfachen Produkt, falls vorhanden.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'rank_math/snippet/rich_snippet_product_entity', function ( $entity ) {
	if ( ! function_exists( 'wc_get_product' ) || ! is_singular( 'product' ) ) {
		return $entity;
	}
	$product = wc_get_product( get_the_ID() );
	if ( ! $product ) {
		return $entity;
	}
	$entity['name'] = wp_strip_all_tags( $product->get_name() );

	if ( empty( $entity['brand']['name'] ) && taxonomy_exists( 'product_brand' ) ) {
		$marken = get_the_terms( $product->get_id(), 'product_brand' );
		if ( $marken && ! is_wp_error( $marken ) ) {
			$entity['brand'] = array( '@type' => 'Brand', 'name' => $marken[0]->name );
		}
	}
	if ( empty( $entity['mpn'] ) ) {
		$mpn = (string) $product->get_meta( '_ts_mpn' );
		if ( '' !== $mpn ) {
			$entity['mpn'] = $mpn;
		}
	}
	return $entity;
}, 20 );

/**
 * XML-Sitemap immer frisch erzeugen: Der Rank-Math-Sitemap-Cache lieferte nach vielen Veröffentlichungen
 * (Werkzeug-Import) veraltete Stände – fehlende Produkte, Entwürfe, doppelte Einträge. Bei ~250 Produkten
 * ist die Sitemap ohne Cache schnell genug; WP Super Cache schließt Sitemaps ebenfalls aus.
 */
add_filter( 'rank_math/sitemap/enable_caching', '__return_false' );
