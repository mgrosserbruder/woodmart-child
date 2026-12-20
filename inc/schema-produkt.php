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
 * Lieferzeit nachträglich im fertigen JSON-LD ergänzen: shippingDetails wird erst nach dem
 * Produkt-Filter oben angefügt, daher hier am Ende (Priorität 999) über den ganzen Graphen.
 */
add_filter( 'rank_math/json_ld', function ( $daten ) {
	if ( ! is_singular( 'product' ) || ! is_array( $daten ) ) {
		return $daten;
	}
	$lieferzeit = array(
		'@type'        => 'ShippingDeliveryTime',
		'businessDays' => array(
			'@type'     => 'OpeningHoursSpecification',
			'dayOfWeek' => array( 'https://schema.org/Monday', 'https://schema.org/Tuesday', 'https://schema.org/Wednesday', 'https://schema.org/Thursday', 'https://schema.org/Friday' ),
		),
		'handlingTime' => array( '@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 3, 'unitCode' => 'DAY' ),
		'transitTime'  => array( '@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 2, 'unitCode' => 'DAY' ),
	);
	$ergaenzen = function ( &$knoten ) use ( &$ergaenzen, $lieferzeit ) {
		if ( ! is_array( $knoten ) ) {
			return;
		}
		if ( isset( $knoten['shippingDetails'] ) && is_array( $knoten['shippingDetails'] ) ) {
			if ( isset( $knoten['shippingDetails']['@type'] ) ) {
				$knoten['shippingDetails']['deliveryTime'] = $lieferzeit;
			} else {
				foreach ( $knoten['shippingDetails'] as &$sd ) {
					if ( is_array( $sd ) ) {
						$sd['deliveryTime'] = $lieferzeit;
					}
				}
				unset( $sd );
			}
		}
		foreach ( $knoten as &$kind ) {
			if ( is_array( $kind ) ) {
				$ergaenzen( $kind );
			}
		}
		unset( $kind );
	};
	$ergaenzen( $daten );
	return $daten;
}, 999 );

/**
 * XML-Sitemap immer frisch erzeugen: Der Rank-Math-Sitemap-Cache lieferte nach vielen Veröffentlichungen
 * (Werkzeug-Import) veraltete Stände – fehlende Produkte, Entwürfe, doppelte Einträge. Bei ~250 Produkten
 * ist die Sitemap ohne Cache schnell genug; WP Super Cache schließt Sitemaps ebenfalls aus.
 */
add_filter( 'rank_math/sitemap/enable_caching', '__return_false' );

/**
 * Germanized-Lieferzeit „2-5 Werktage“ einmalig anlegen (Angabe des Betreibers vom 19.12.2026),
 * damit sie als Fallback gewählt werden kann. Die Fallback-Einstellung selbst wird in
 * WooCommerce → Einstellungen → Germanized gesetzt; hier wird nur der Begriff angelegt.
 */
add_action( 'init', function () {
	if ( get_option( 'kr_lieferzeit_angelegt' ) || ! taxonomy_exists( 'product_delivery_time' ) ) {
		return;
	}
	if ( ! term_exists( '2-5 Werktage', 'product_delivery_time' ) ) {
		$ergebnis = wp_insert_term( '2-5 Werktage', 'product_delivery_time', array( 'slug' => '2-5-werktage' ) );
		if ( is_wp_error( $ergebnis ) ) {
			return;
		}
	}
	update_option( 'kr_lieferzeit_angelegt', 1, false );
}, 30 );
