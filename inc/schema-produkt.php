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
	// Lieferzeit für Google (offers.shippingDetails.deliveryTime): gesamt 2–5 Werktage
	// = Bearbeitung 1–3 Werktage + Versand (DHL) 1–2 Werktage, Mo–Fr. Angabe des Betreibers vom 19.12.2026.
	$angebote = isset( $entity['offers']['@type'] ) ? array( &$entity['offers'] ) : array();
	if ( ! $angebote && ! empty( $entity['offers'] ) && is_array( $entity['offers'] ) ) {
		foreach ( $entity['offers'] as &$angebot ) {
			$angebote[] = &$angebot;
		}
		unset( $angebot );
	}
	foreach ( $angebote as &$angebot ) {
		if ( ! is_array( $angebot ) || empty( $angebot['shippingDetails'] ) || ! is_array( $angebot['shippingDetails'] ) ) {
			continue;
		}
		$angebot['shippingDetails']['deliveryTime'] = array(
			'@type'            => 'ShippingDeliveryTime',
			'businessDays'     => array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array( 'https://schema.org/Monday', 'https://schema.org/Tuesday', 'https://schema.org/Wednesday', 'https://schema.org/Thursday', 'https://schema.org/Friday' ),
			),
			'handlingTime'     => array( '@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 3, 'unitCode' => 'DAY' ),
			'transitTime'      => array( '@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 2, 'unitCode' => 'DAY' ),
		);
	}
	unset( $angebot );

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
