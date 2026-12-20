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
 * Versandregeln des Shops aus WooCommerce (Versandzone des Shop-Landes): Pauschale und
 * Grenze für kostenlosen Versand. Ändert sich etwas in WooCommerce → Versand, folgt das Schema.
 *
 * @return array{land:string,pauschale:float,frei_ab:float}|null
 */
function kr_schema_versandregeln() {
	static $regeln = false;
	if ( false !== $regeln ) {
		return $regeln;
	}
	$regeln = null;
	if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
		return $regeln;
	}
	$land = WC()->countries->get_base_country();
	$zone = WC_Shipping_Zones::get_zone_matching_package(
		array( 'destination' => array( 'country' => $land, 'state' => '', 'postcode' => '' ) )
	);
	$pauschale = null;
	$frei_ab   = 0.0;
	// Methoden direkt aus der Datenbank (ohne Frontend-Filter, die je nach leerem Warenkorb
	// „Kostenloser Versand“ ausblenden) und ihre Instanz-Einstellungen lesen.
	$speicher = WC_Data_Store::load( 'shipping-zone' );
	foreach ( (array) $speicher->get_methods( $zone->get_id(), true ) as $zeile ) {
		$einst = (array) get_option( 'woocommerce_' . $zeile->method_id . '_' . $zeile->instance_id . '_settings', array() );
		if ( 'flat_rate' === $zeile->method_id && null === $pauschale && isset( $einst['cost'] ) ) {
			$kosten = str_replace( ',', '.', (string) $einst['cost'] );
			if ( is_numeric( $kosten ) ) {
				$pauschale = (float) $kosten;
			}
		}
		if ( 'free_shipping' === $zeile->method_id && isset( $einst['requires'], $einst['min_amount'] )
			&& in_array( $einst['requires'], array( 'min_amount', 'either' ), true ) ) {
			$mindest = str_replace( ',', '.', (string) $einst['min_amount'] );
			if ( is_numeric( $mindest ) ) {
				$frei_ab = (float) $mindest;
			}
		}
	}
	if ( null !== $pauschale ) {
		$regeln = array( 'land' => $land, 'pauschale' => $pauschale, 'frei_ab' => $frei_ab );
	}
	return $regeln;
}

/** Lieferzeit 2–5 Werktage = Bearbeitung 1–3 + Versand 1–2 (Angabe Betreiber 19.12.2026). */
function kr_schema_lieferzeit() {
	return array(
		'@type'        => 'ShippingDeliveryTime',
		'businessDays' => array(
			'@type'     => 'OpeningHoursSpecification',
			'dayOfWeek' => array( 'https://schema.org/Monday', 'https://schema.org/Tuesday', 'https://schema.org/Wednesday', 'https://schema.org/Thursday', 'https://schema.org/Friday' ),
		),
		'handlingTime' => array( '@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 3, 'unitCode' => 'DAY' ),
		'transitTime'  => array( '@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 2, 'unitCode' => 'DAY' ),
	);
}

/**
 * Fertiges JSON-LD (Priorität 999, nach Rank Math):
 * - Produkt-Offer: Versandkosten wie an der Kasse für dieses Produkt allein (Pauschale, 0 € ab
 *   der Versandfrei-Grenze) plus Lieferzeit.
 * - Organization: Versandrichtlinie des Händlers nach Bestellwert (hasShippingService), damit
 *   Google „kostenlos ab …“ kennt. Der Mindermengenzuschlag ist keine Versandgebühr und wird
 *   – wie an der Kasse – nicht als Versandkosten ausgewiesen.
 */
add_filter( 'rank_math/json_ld', function ( $daten ) {
	if ( ! is_array( $daten ) ) {
		return $daten;
	}
	$regeln     = kr_schema_versandregeln();
	$lieferzeit = kr_schema_lieferzeit();
	$waehrung   = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR';
	$betrag     = function ( $wert ) {
		return number_format( (float) $wert, 2, '.', '' );
	};

	$versand_fuer = function ( $preis, $alt ) use ( $regeln, $lieferzeit, $waehrung, $betrag ) {
		$details = is_array( $alt ) && isset( $alt['@type'] ) ? $alt : array( '@type' => 'OfferShippingDetails' );
		if ( $regeln ) {
			$kosten = ( $regeln['frei_ab'] > 0 && (float) $preis >= $regeln['frei_ab'] ) ? 0 : $regeln['pauschale'];
			$details['shippingRate']        = array( '@type' => 'MonetaryAmount', 'value' => $betrag( $kosten ), 'currency' => $waehrung );
			$details['shippingDestination'] = array( '@type' => 'DefinedRegion', 'addressCountry' => $regeln['land'] );
		}
		$details['deliveryTime'] = $lieferzeit;
		return $details;
	};

	$bearbeiten = function ( &$knoten ) use ( &$bearbeiten, $versand_fuer, $regeln, $lieferzeit, $waehrung, $betrag ) {
		if ( ! is_array( $knoten ) ) {
			return;
		}
		$typ = isset( $knoten['@type'] ) ? (array) $knoten['@type'] : array();
		if ( is_singular( 'product' ) && array_intersect( $typ, array( 'Offer', 'AggregateOffer' ) ) && isset( $knoten['shippingDetails'] ) ) {
			$preis = isset( $knoten['price'] ) ? $knoten['price'] : ( isset( $knoten['lowPrice'] ) ? $knoten['lowPrice'] : 0 );
			$knoten['shippingDetails'] = $versand_fuer( $preis, $knoten['shippingDetails'] );
		}
		if ( $regeln && in_array( 'Organization', $typ, true ) && isset( $knoten['@id'] ) && '#organization' === substr( (string) $knoten['@id'], -13 ) && empty( $knoten['hasShippingService'] ) ) {
			$stufe = function ( $min, $max, $kosten ) use ( $regeln, $lieferzeit, $waehrung, $betrag ) {
				$wert = array( '@type' => 'MonetaryAmount', 'currency' => $waehrung, 'minValue' => $betrag( $min ) );
				if ( null !== $max ) {
					$wert['maxValue'] = $betrag( $max );
				}
				return array(
					'@type'               => 'ShippingConditions',
					'shippingDestination' => array( '@type' => 'DefinedRegion', 'addressCountry' => $regeln['land'] ),
					'orderValue'          => $wert,
					'shippingRate'        => array( '@type' => 'MonetaryAmount', 'value' => $betrag( $kosten ), 'currency' => $waehrung ),
					'transitTime'         => $lieferzeit['transitTime'],
				);
			};
			$bedingungen = $regeln['frei_ab'] > 0
				? array( $stufe( 0, $regeln['frei_ab'] - 0.01, $regeln['pauschale'] ), $stufe( $regeln['frei_ab'], null, 0 ) )
				: array( $stufe( 0, null, $regeln['pauschale'] ) );
			$knoten['hasShippingService'] = array(
				'@type'              => 'ShippingService',
				'name'               => 'Paketversand',
				'handlingTime'       => array( '@type' => 'ServicePeriod', 'duration' => $lieferzeit['handlingTime'], 'businessDays' => $lieferzeit['businessDays'] ),
				'shippingConditions' => $bedingungen,
			);
		}
		foreach ( $knoten as &$kind ) {
			if ( is_array( $kind ) ) {
				$bearbeiten( $kind );
			}
		}
		unset( $kind );
	};
	$bearbeiten( $daten );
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
