<?php
/**
 * kreativrohlinge.de – Produktseite: Herstellerangaben und Eigenschaften in eigene Reiter statt in die
 * Kurzbeschreibung (Wunsch Shopbetreiber 28.10.2026). Nur Anzeige – Produktdaten bleiben unverändert.
 *
 * Die Kurzbeschreibung der importierten Produkte hat das Muster
 *   „Hersteller: Tee Jays | Material: Polyester|100 % Polyester | Grammatur: 280 g/m²“.
 * Daraus werden die Reiter „Eigenschaften“ (Material, Grammatur neben Farbe/Größe/Gewicht) und
 * „Herstellerangaben“ (Hersteller; liefert Germanized einen Reiter zur Produktsicherheit/GPSR, wird dessen Inhalt
 * vollständig darunter gezeigt, sonst Herstelleranschrift und Sicherheitshinweise aus Germanized) befüllt.
 * Reiter-Reihenfolge: Beschreibung · Eigenschaften · Herstellerangaben. Bewertungen stehen im
 * WoodMart-Layout als eigener Abschnitt und erscheinen deshalb nicht zusätzlich als Reiter.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Angaben aus der Kurzbeschreibung lesen.
 *
 * @return array<string,string>|null z. B. array( 'Hersteller' => 'Tee Jays', 'Material' => '100 % Polyester', … )
 */
function kr_reiter_angaben( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return null;
	}
	$text = trim( html_entity_decode( wp_strip_all_tags( $product->get_short_description() ), ENT_QUOTES, 'UTF-8' ) );
	if ( 0 !== strpos( $text, 'Hersteller:' ) ) {
		return null;
	}
	$angaben = array();
	foreach ( explode( ' | ', $text ) as $teil ) {
		if ( false === strpos( $teil, ':' ) ) {
			continue;
		}
		list( $schluessel, $wert ) = array_map( 'trim', explode( ':', $teil, 2 ) );
		if ( '' === $schluessel || '' === $wert ) {
			continue;
		}
		if ( 'Material' === $schluessel ) {
			// „Polyester|100 % Polyester“ → die genaueste Angabe; „Edelstahl|Bambus“ → „Edelstahl, Bambus“
			$teile = array_values( array_unique( array_filter( array_map( 'trim', explode( '|', $wert ) ) ) ) );
			$mit_anteil = array_values( array_filter( $teile, function ( $t ) {
				return false !== strpos( $t, '%' );
			} ) );
			$wert = $mit_anteil ? implode( ', ', $mit_anteil ) : implode( ', ', $teile );
		}
		$angaben[ $schluessel ] = $wert;
	}
	return $angaben ? $angaben : null;
}

/** Kurzbeschreibung unter dem Titel ausblenden, wenn sie nur aus diesen Angaben besteht. */
function kr_reiter_kurzbeschreibung( $kurz ) {
	if ( ! is_product() ) {
		return $kurz;
	}
	global $product;
	return kr_reiter_angaben( $product ) ? '' : $kurz;
}
add_filter( 'woocommerce_short_description', 'kr_reiter_kurzbeschreibung', 20 );

/** Material und Grammatur in die Eigenschaften-Tabelle aufnehmen. */
function kr_reiter_eigenschaften( $zeilen, $product ) {
	$angaben = kr_reiter_angaben( $product );
	foreach ( array( 'Material', 'Grammatur' ) as $schluessel ) {
		if ( ! empty( $angaben[ $schluessel ] ) ) {
			$zeilen[ 'kr_' . sanitize_key( $schluessel ) ] = array(
				'label' => $schluessel,
				'value' => esc_html( $angaben[ $schluessel ] ),
			);
		}
	}
	return $zeilen;
}
add_filter( 'woocommerce_display_product_attributes', 'kr_reiter_eigenschaften', 20, 2 );

/** Inhalt des Reiters „Herstellerangaben“. */
function kr_reiter_hersteller_inhalt() {
	global $product;
	$angaben = kr_reiter_angaben( $product );
	echo '<div class="kr-hersteller">';
	if ( ! empty( $angaben['Hersteller'] ) ) {
		echo '<p><strong>Hersteller:</strong> ' . esc_html( $angaben['Hersteller'] ) . '</p>';
	}
	// Germanized (Produktsicherheit/GPSR): Herstellerdaten und Sicherheitshinweise, falls gepflegt
	if ( function_exists( 'wc_gzd_get_product' ) ) {
		$gzd = wc_gzd_get_product( $product );
		if ( $gzd && method_exists( $gzd, 'get_manufacturer' ) ) {
			$hersteller = $gzd->get_manufacturer();
			if ( $hersteller && method_exists( $hersteller, 'get_formatted_address' ) ) {
				$adresse = $hersteller->get_formatted_address();
				if ( $adresse ) {
					echo '<p><strong>Herstelleranschrift:</strong><br>' . wp_kses_post( $adresse ) . '</p>';
				}
			}
		}
	}
	$sicherheit = $product ? $product->get_meta( '_safety_instructions' ) : '';
	if ( $sicherheit ) {
		echo '<h3>Sicherheitshinweise</h3>' . wp_kses_post( wpautop( $sicherheit ) );
	}
	echo '</div>';
}

/** Reiter ordnen, umbenennen, „Herstellerangaben“ ergänzen. */
function kr_reiter_ordnen( $tabs ) {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return $tabs;
	}
	unset( $tabs['reviews'] ); // eigener Abschnitt im Layout

	if ( isset( $tabs['description'] ) ) {
		$tabs['description']['title']    = 'Beschreibung';
		$tabs['description']['priority'] = 10;
	}
	if ( isset( $tabs['additional_information'] ) ) {
		$tabs['additional_information']['title']    = 'Eigenschaften';
		$tabs['additional_information']['priority'] = 20;
	} elseif ( kr_reiter_angaben( $product ) ) {
		// Ohne Attribute/Gewicht blendet WooCommerce den Reiter aus – Material/Grammatur sollen trotzdem erscheinen
		$angaben = kr_reiter_angaben( $product );
		if ( ! empty( $angaben['Material'] ) || ! empty( $angaben['Grammatur'] ) ) {
			$tabs['additional_information'] = array(
				'title'    => 'Eigenschaften',
				'priority' => 20,
				'callback' => 'woocommerce_product_additional_information_tab',
			);
		}
	}

	// Germanized-Reiter zu Produktsicherheit/Hersteller (GPSR-Pflichtangaben) nicht ersetzen, sondern unter
	// „Herstellerangaben“ übernehmen: Herstellername davor, Germanized-Inhalt vollständig dahinter.
	$gzd_reiter = null;
	foreach ( array_keys( $tabs ) as $schluessel ) {
		if ( false !== strpos( $schluessel, 'safety' ) || false !== strpos( $schluessel, 'manufacturer' ) ) {
			$gzd_reiter = $tabs[ $schluessel ];
			unset( $tabs[ $schluessel ] );
			break;
		}
	}
	$angaben = kr_reiter_angaben( $product );
	if ( $gzd_reiter && ! empty( $gzd_reiter['callback'] ) ) {
		$original                = $gzd_reiter['callback'];
		$tabs['kr_hersteller'] = array(
			'title'    => 'Herstellerangaben',
			'priority' => 30,
			'callback' => function ( $key, $tab ) use ( $original, $angaben ) {
				if ( ! empty( $angaben['Hersteller'] ) ) {
					echo '<p><strong>Hersteller:</strong> ' . esc_html( $angaben['Hersteller'] ) . '</p>';
				}
				call_user_func( $original, $key, $tab );
			},
		);
	} elseif ( ! empty( $angaben['Hersteller'] ) || $product->get_meta( '_safety_instructions' ) ) {
		$tabs['kr_hersteller'] = array(
			'title'    => 'Herstellerangaben',
			'priority' => 30,
			'callback' => 'kr_reiter_hersteller_inhalt',
		);
	}
	return $tabs;
}
add_filter( 'woocommerce_product_tabs', 'kr_reiter_ordnen', 98 );
