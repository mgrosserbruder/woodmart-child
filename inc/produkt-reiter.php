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
function kr_reiter_angaben( $product, $nur_aktuell = false ) {
	if ( ! $product instanceof WC_Product ) {
		return null;
	}
	$text = trim( html_entity_decode( wp_strip_all_tags( $product->get_short_description() ), ENT_QUOTES, 'UTF-8' ) );
	if ( 0 !== strpos( $text, 'Hersteller:' ) && ! $nur_aktuell ) {
		// Vom Workflow „Produkttexte & Rank Math“ neu geschrieben: Angaben aus dem gesicherten Original lesen
		$text = trim( html_entity_decode( wp_strip_all_tags( (string) $product->get_meta( 'kr_opt_vorher_kurz' ) ), ENT_QUOTES, 'UTF-8' ) );
	}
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
	// Ganz ausblenden, wenn die aktuelle Kurzbeschreibung selbst das Import-Muster ist (KI-Texte bleiben sichtbar)
	if ( kr_reiter_angaben( $product, true ) ) {
		return '';
	}
	// Herstellerzeilen stehen nur im Reiter „Herstellerangaben“
	$bereinigt = kr_reiter_kurz_bereinigen( $kurz );
	return $bereinigt['html'];
}
add_filter( 'woocommerce_short_description', 'kr_reiter_kurzbeschreibung', 20 );

/**
 * Hersteller-Angaben aus einer Kurzbeschreibung entfernen:
 * - <li>, deren Text mit „Hersteller“ oder „Marke“ beginnt (ganz)
 * - „…, Hersteller X“ / „…, Marke X“ am Ende eines <li> (nur dieser Teil)
 * - Absätze „Hersteller: …“ / „Herstellerangaben …“
 * - danach leere Listen
 * Liefert array( 'html' => bereinigter Text, 'hersteller' => Name aus „Hersteller: X“ oder '' ).
 */
function kr_reiter_kurz_bereinigen( $html ) {
	$html     = (string) $html;
	$ergebnis = array( 'html' => $html, 'hersteller' => '' );
	if ( '' === trim( $html ) || false === stripos( $html, 'Hersteller' ) && false === stripos( $html, 'Marke' ) || ! class_exists( 'DOMDocument' ) ) {
		return $ergebnis;
	}
	$dom = new DOMDocument();
	$alt = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8" ?><div id="kr-kurz">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $alt );
	$wurzel = $dom->getElementById( 'kr-kurz' );
	if ( ! $wurzel ) {
		return $ergebnis;
	}
	$xp   = new DOMXPath( $dom );
	$text = function ( $knoten ) {
		return trim( preg_replace( '/\s+/u', ' ', str_replace( "\xc2\xa0", ' ', $knoten->textContent ) ) );
	};
	$name = function ( $t ) use ( &$ergebnis ) {
		if ( '' === $ergebnis['hersteller'] && preg_match( '/^Hersteller\s*:?\s*(.+)$/u', $t, $m ) && 0 !== strpos( $t, 'Herstellerangabe' ) ) {
			$ergebnis['hersteller'] = trim( $m[1], " .\t" );
		}
	};
	$geaendert = false;
	foreach ( iterator_to_array( $xp->query( './/li', $wurzel ) ) as $li ) {
		$t = $text( $li );
		if ( preg_match( '/^(Hersteller|Marke)\b/u', $t ) ) {
			$name( $t );
			$davor = $li->previousSibling;
			if ( $davor && XML_TEXT_NODE === $davor->nodeType && '' === trim( $davor->nodeValue ) ) {
				$davor->parentNode->removeChild( $davor );
			}
			$li->parentNode->removeChild( $li );
			$geaendert = true;
			continue;
		}
		// „…, Hersteller SOL’S“ am Ende: nur im letzten Textknoten kürzen
		$letzter = $xp->query( './/text()[normalize-space()][last()]', $li );
		$letzter = $letzter->length ? $letzter->item( $letzter->length - 1 ) : null;
		if ( $letzter && preg_match( '/^(.*?)[,;]\s*(Hersteller|Marke)\b\s*:?\s*([^,;]*)$/us', $letzter->nodeValue, $m ) ) {
			if ( 'Hersteller' === $m[2] && '' === $ergebnis['hersteller'] ) {
				$ergebnis['hersteller'] = trim( $m[3], " .\t" );
			}
			$letzter->nodeValue = rtrim( $m[1] );
			$geaendert          = true;
		}
	}
	foreach ( iterator_to_array( $xp->query( './/p', $wurzel ) ) as $absatz ) {
		$t = $text( $absatz );
		if ( 0 === strpos( $t, 'Hersteller:' ) || 0 === strpos( $t, 'Herstellerangaben' ) ) {
			$name( $t );
			$absatz->parentNode->removeChild( $absatz );
			$geaendert = true;
		}
	}
	if ( ! $geaendert ) {
		return $ergebnis;
	}
	foreach ( iterator_to_array( $xp->query( './/ul|.//ol', $wurzel ) ) as $liste ) {
		if ( ! $xp->query( './/li', $liste )->length ) {
			$liste->parentNode->removeChild( $liste );
		}
	}
	$neu = '';
	foreach ( $wurzel->childNodes as $kind ) {
		$neu .= $dom->saveHTML( $kind );
	}
	$ergebnis['html'] = $neu;
	return $ergebnis;
}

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

/** Reihenfolge der Herstellerzeilen im Reiter „Herstellerangaben“. */
const KR_HERSTELLER_ZEILEN = array( 'Hersteller', 'Herstellerangaben', 'Herstelleranschrift', 'Verantwortliche Person (EU)' );

/**
 * Inhalt des Reiters „Herstellerangaben“: zuerst die Herstellerzeilen (aus der Beschreibung bzw. der alten
 * Kurzbeschreibung), danach der Germanized-Reiter zur Produktsicherheit (GPSR) vollständig, sonst die
 * Germanized-Herstelleranschrift und Sicherheitshinweise.
 */
function kr_reiter_hersteller_inhalt( $key = '', $tab = array() ) {
	global $product;
	$teile   = kr_reiter_beschreibung_zerlegen( $product );
	$zeilen  = $teile ? $teile['hersteller'] : array();
	$angaben = kr_reiter_angaben( $product );
	if ( empty( $zeilen['Hersteller'] ) && ! empty( $angaben['Hersteller'] ) ) {
		$zeilen['Hersteller'] = esc_html( $angaben['Hersteller'] );
	}
	if ( empty( $zeilen['Hersteller'] ) && $product ) {
		$kurz = kr_reiter_kurz_bereinigen( $product->get_short_description() );
		if ( '' !== $kurz['hersteller'] ) {
			$zeilen['Hersteller'] = esc_html( wp_strip_all_tags( $kurz['hersteller'] ) );
		}
	}
	$sortiert = array();
	foreach ( KR_HERSTELLER_ZEILEN as $bezeichnung ) {
		if ( ! empty( $zeilen[ $bezeichnung ] ) ) {
			$sortiert[ $bezeichnung ] = $zeilen[ $bezeichnung ];
		}
	}
	echo '<div class="kr-hersteller">';
	if ( $sortiert ) {
		echo '<table class="woocommerce-product-attributes shop_attributes"><tbody>';
		foreach ( $sortiert as $bezeichnung => $wert ) {
			echo '<tr><th>' . esc_html( $bezeichnung ) . '</th><td>' . wp_kses_post( $wert ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( ! empty( $tab['kr_gzd'] ) && is_callable( $tab['kr_gzd'] ) ) {
		call_user_func( $tab['kr_gzd'], $key, $tab );
	} else {
		// Germanized (Produktsicherheit/GPSR): Herstellerdaten, falls dort gepflegt und nicht schon oben
		if ( empty( $sortiert['Herstellerangaben'] ) && empty( $sortiert['Herstelleranschrift'] ) && function_exists( 'wc_gzd_get_product' ) ) {
			$gzd = wc_gzd_get_product( $product );
			if ( $gzd && method_exists( $gzd, 'get_manufacturer' ) ) {
				$hersteller = $gzd->get_manufacturer();
				if ( $hersteller && method_exists( $hersteller, 'get_formatted_address' ) && $hersteller->get_formatted_address() ) {
					echo '<p><strong>Herstelleranschrift:</strong><br>' . wp_kses_post( $hersteller->get_formatted_address() ) . '</p>';
				}
			}
		}
		$sicherheit = $product ? $product->get_meta( '_safety_instructions' ) : '';
		if ( $sicherheit ) {
			echo '<h3>Sicherheitshinweise</h3>' . wp_kses_post( wpautop( $sicherheit ) );
		}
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
	$teile   = kr_reiter_beschreibung_zerlegen( $product );
	$kurz    = kr_reiter_kurz_bereinigen( $product->get_short_description() );
	if ( $gzd_reiter || ! empty( $angaben['Hersteller'] ) || ! empty( $teile['hersteller'] ) || '' !== $kurz['hersteller'] || $product->get_meta( '_safety_instructions' ) ) {
		$tabs['kr_hersteller'] = array(
			'title'    => 'Herstellerangaben',
			'priority' => 30,
			'callback' => 'kr_reiter_hersteller_inhalt',
			'kr_gzd'   => ( $gzd_reiter && ! empty( $gzd_reiter['callback'] ) ) ? $gzd_reiter['callback'] : null,
		);
	}
	return $tabs;
}
add_filter( 'woocommerce_product_tabs', 'kr_reiter_ordnen', 98 );

/**
 * Importierte Beschreibung für die Anzeige zerlegen (Ergebnis je Produkt zwischengespeichert):
 *   beschreibung  – ohne Hersteller-Tabelle, „Herstellerangaben“-Absatz, Druckdaten- und Eigenschaften-Block
 *   verarbeitung  – Druckdaten (Temperatur, Druck, Zeit, Manschette) samt Hinweis, als HTML
 *   eigenschaften – Zeilen aus dem Block „Eigenschaften“ (z. B. Transfertechnik), Bezeichnung => Wert
 *   hersteller    – Hersteller, Herstellerangaben/-anschrift, Verantwortliche Person (EU) aus allen Tabellen und
 *                   Absätzen der Beschreibung (Wert als HTML) – erscheinen nur im Reiter „Herstellerangaben“
 */
function kr_reiter_beschreibung_zerlegen( $product ) {
	static $cache = array();
	if ( ! $product instanceof WC_Product ) {
		return null;
	}
	$id = $product->get_id();
	if ( isset( $cache[ $id ] ) ) {
		return $cache[ $id ];
	}
	$html     = (string) $product->get_description();
	$ergebnis = array( 'beschreibung' => $html, 'verarbeitung' => '', 'eigenschaften' => array(), 'hersteller' => array() );
	if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
		return $cache[ $id ] = $ergebnis;
	}

	$dom   = new DOMDocument();
	$alt   = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8" ?><div id="kr-wurzel">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $alt );
	$xp    = new DOMXPath( $dom );
	$wurzel = $dom->getElementById( 'kr-wurzel' );
	if ( ! $wurzel ) {
		return $cache[ $id ] = $ergebnis;
	}

	$text = function ( $knoten ) {
		return trim( preg_replace( '/\s+/u', ' ', str_replace( "\xc2\xa0", ' ', $knoten->textContent ) ) );
	};
	// Höchster Vorfahr (unterhalb der Wurzel), der nichts anderes enthält als dieses Element
	$huelle = function ( $knoten ) use ( $text, $wurzel ) {
		$eigen = $text( $knoten );
		while ( $knoten->parentNode && $knoten->parentNode !== $wurzel && $text( $knoten->parentNode ) === $eigen ) {
			$knoten = $knoten->parentNode;
		}
		return $knoten;
	};
	$zeilen = function ( $tabelle ) use ( $xp, $text ) {
		$liste = array();
		foreach ( $xp->query( './/tr', $tabelle ) as $tr ) {
			$zellen = $xp->query( './th|./td', $tr );
			if ( $zellen->length >= 2 ) {
				$liste[ $text( $zellen->item( 0 ) ) ] = $text( $zellen->item( 1 ) );
			}
		}
		return $liste;
	};
	$entfernen = array();

	// Druckdaten / Verarbeitungshinweise
	$druck = $dom->getElementById( 'druckdaten' );
	if ( ! $druck ) {
		foreach ( $xp->query( '//table' ) as $t ) {
			if ( isset( $zeilen( $t )['Temperatur'] ) ) {
				$druck = $t->parentNode;
				break;
			}
		}
	}
	if ( $druck ) {
		$teile = '';
		foreach ( $xp->query( './/table', $druck ) as $t ) {
			$teile .= '<table class="kr-verarbeitung woocommerce-product-attributes shop_attributes"><tbody>';
			foreach ( $zeilen( $t ) as $k => $v ) {
				$teile .= '<tr><th>' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
			}
			$teile .= '</tbody></table>';
		}
		foreach ( $xp->query( './/*[self::small or self::p or self::div][contains(normalize-space(.), "Hinweis")][not(.//table)]', $druck ) as $h ) {
			$teile .= '<p class="kr-verarbeitung-hinweis">' . esc_html( $text( $h ) ) . '</p>';
			break;
		}
		$ergebnis['verarbeitung'] = $teile;
		$entfernen[]              = $huelle( $druck );
	}

	// Block „Eigenschaften“
	$eig = $dom->getElementById( 'eigenschaften' );
	if ( $eig ) {
		foreach ( $xp->query( './/table', $eig ) as $t ) {
			$ergebnis['eigenschaften'] += $zeilen( $t );
		}
		$entfernen[] = $huelle( $eig );
	}

	// Herstellerzeilen aus ALLEN Tabellen (auch „Technische Produktinformationen“) herauslösen
	foreach ( iterator_to_array( $xp->query( '//table' ) ) as $t ) {
		$weg = 0;
		foreach ( iterator_to_array( $xp->query( './/tr', $t ) ) as $tr ) {
			$zellen = $xp->query( './th|./td', $tr );
			if ( $zellen->length < 2 ) {
				continue;
			}
			$bezeichnung = rtrim( $text( $zellen->item( 0 ) ), ': ' );
			// Variante „Hersteller (Herstellerangaben)“ → Bezeichnung in der Klammer, sonst „Herstellerangaben“
			if ( preg_match( '/^Hersteller\s*\((.*)\)$/u', $bezeichnung, $klammer ) ) {
				$bezeichnung = in_array( trim( $klammer[1] ), KR_HERSTELLER_ZEILEN, true ) ? trim( $klammer[1] ) : 'Herstellerangaben';
			}
			if ( ! in_array( $bezeichnung, KR_HERSTELLER_ZEILEN, true ) ) {
				continue;
			}
			$wert = '';
			foreach ( $zellen->item( 1 )->childNodes as $kind ) {
				$wert .= $dom->saveHTML( $kind );
			}
			if ( empty( $ergebnis['hersteller'][ $bezeichnung ] ) && '' !== trim( $wert ) ) {
				$ergebnis['hersteller'][ $bezeichnung ] = trim( $wert );
			}
			$tr->parentNode->removeChild( $tr );
			$weg++;
		}
		// Nur noch Kopfzeile („Merkmal | Wert“) übrig → Tabelle samt direkt davorstehender Überschrift entfernen
		if ( $weg && ! $xp->query( './/tr[not(ancestor::thead)][td]', $t )->length ) {
			$huelle_t = $huelle( $t );
			$davor    = $huelle_t->previousSibling;
			while ( $davor && XML_TEXT_NODE === $davor->nodeType && '' === trim( $davor->nodeValue ) ) {
				$davor = $davor->previousSibling;
			}
			if ( $davor && XML_ELEMENT_NODE === $davor->nodeType && preg_match( '/^h[2-6]$/i', $davor->nodeName ) ) {
				$entfernen[] = $davor;
			}
			$entfernen[] = $huelle_t;
		}
	}

	// Kleine Tabelle nur mit Material/Grammatur (Rest der alten Import-Tabelle)
	foreach ( $xp->query( '//table' ) as $t ) {
		$z = $zeilen( $t );
		if ( $z && ! array_diff( array_keys( $z ), array( 'Hersteller', 'Material', 'Grammatur' ) ) ) {
			$entfernen[] = $huelle( $t );
		}
	}

	// Absätze „Herstellerangaben …“, „Hersteller: …“ (übernehmen, falls keine Tabellenzeile) und
	// „Frühere Herstellerangabe …“ (verwerfen) aus der Beschreibung entfernen
	foreach ( $xp->query( '//p' ) as $p ) {
		$t = $text( $p );
		if ( 0 === strpos( $t, 'Frühere Herstellerangabe' ) ) {
			$entfernen[] = $p;
		} elseif ( 0 === strpos( $t, 'Herstellerangaben' ) ) {
			$wert = trim( preg_replace( '/^Herstellerangaben\s*:?\s*/u', '', $t ) );
			if ( empty( $ergebnis['hersteller']['Herstellerangaben'] ) && '' !== $wert ) {
				$ergebnis['hersteller']['Herstellerangaben'] = esc_html( $wert );
			}
			$entfernen[] = $p;
		} elseif ( 0 === strpos( $t, 'Hersteller:' ) ) {
			$wert = trim( substr( $t, strlen( 'Hersteller:' ) ) );
			if ( empty( $ergebnis['hersteller']['Hersteller'] ) && '' !== $wert ) {
				$ergebnis['hersteller']['Hersteller'] = esc_html( $wert );
			}
			$entfernen[] = $p;
		}
	}

	foreach ( $entfernen as $knoten ) {
		if ( $knoten->parentNode ) {
			$knoten->parentNode->removeChild( $knoten );
		}
	}
	// Leere Absätze/Container aufräumen
	do {
		$leer = array();
		foreach ( $xp->query( '//p|//div[not(@id="kr-wurzel")]' ) as $k ) {
			if ( '' === $text( $k ) && ! $xp->query( './/img|.//iframe|.//video|.//table', $k )->length ) {
				$leer[] = $k;
			}
		}
		foreach ( $leer as $k ) {
			$k->parentNode->removeChild( $k );
		}
	} while ( $leer );

	$neu = '';
	foreach ( $wurzel->childNodes as $kind ) {
		$neu .= $dom->saveHTML( $kind );
	}
	$ergebnis['beschreibung'] = trim( str_replace( 'Geeignet fuer', 'Geeignet für', $neu ) );
	return $cache[ $id ] = $ergebnis;
}

/** Beschreibung im Reiter „Beschreibung“ ohne die ausgelagerten Teile anzeigen. */
function kr_reiter_beschreibung_inhalt() {
	global $product;
	$teile = kr_reiter_beschreibung_zerlegen( $product );
	echo '<div class="kr-beschreibung">' . wp_kses_post( wpautop( $teile ? $teile['beschreibung'] : '' ) ) . '</div>';
}

/** Reiter „Verarbeitungshinweise“. */
function kr_reiter_verarbeitung_inhalt() {
	global $product;
	$teile = kr_reiter_beschreibung_zerlegen( $product );
	echo '<div class="kr-verarbeitung-wrap">' . wp_kses_post( $teile['verarbeitung'] ) . '</div>';
}

/** Zusatzzeilen aus dem alten Eigenschaften-Block (z. B. Transfertechnik) in die Eigenschaften-Tabelle. */
function kr_reiter_eigenschaften_aus_beschreibung( $zeilen, $product ) {
	$teile = kr_reiter_beschreibung_zerlegen( $product );
	if ( ! $teile ) {
		return $zeilen;
	}
	$vorhanden = array_map( function ( $z ) {
		return wp_strip_all_tags( $z['label'] );
	}, $zeilen );
	foreach ( $teile['eigenschaften'] as $bezeichnung => $wert ) {
		if ( 'Hersteller' === $bezeichnung || in_array( $bezeichnung, $vorhanden, true ) || '' === $wert ) {
			continue; // Hersteller steht im Reiter „Herstellerangaben“
		}
		$zeilen[ 'kr_' . sanitize_key( $bezeichnung ) ] = array( 'label' => esc_html( $bezeichnung ), 'value' => esc_html( $wert ) );
	}
	return $zeilen;
}
add_filter( 'woocommerce_display_product_attributes', 'kr_reiter_eigenschaften_aus_beschreibung', 25, 2 );

/** Beschreibungs- und Verarbeitungs-Reiter einhängen (nach kr_reiter_ordnen). */
function kr_reiter_beschreibung_reiter( $tabs ) {
	global $product;
	$teile = kr_reiter_beschreibung_zerlegen( $product );
	if ( ! $teile ) {
		return $tabs;
	}
	if ( isset( $tabs['description'] ) ) {
		$tabs['description']['callback'] = 'kr_reiter_beschreibung_inhalt';
	}
	if ( '' !== $teile['verarbeitung'] ) {
		$tabs['kr_verarbeitung'] = array(
			'title'    => 'Verarbeitungshinweise',
			'priority' => 25,
			'callback' => 'kr_reiter_verarbeitung_inhalt',
		);
	}
	if ( $teile['eigenschaften'] && ! isset( $tabs['additional_information'] ) ) {
		$tabs['additional_information'] = array(
			'title'    => 'Eigenschaften',
			'priority' => 20,
			'callback' => 'woocommerce_product_additional_information_tab',
		);
	}
	return $tabs;
}
add_filter( 'woocommerce_product_tabs', 'kr_reiter_beschreibung_reiter', 99 );

/**
 * Leere Merkmale im Shop ausblenden: Importierte Produkte haben teils ein Merkmal ohne Wert (z. B. „Größe“
 * mit leerer Option). WooCommerce verlangt dafür eine Auswahl, die es nicht gibt („Bitte wähle
 * Produktoptionen aus“). Nur Anzeige im Shop – im Backend und über die REST-API bleiben die Daten unverändert.
 */
/**
 * Gilt im Shop einschließlich der Hintergrund-Anfragen beim „In den Warenkorb“ (admin-ajax von der
 * Shopseite, wc-ajax, Store API) – sonst prüft WooCommerce dort das leere Merkmal weiter als Pflichtfeld.
 * Nicht im Backend (auch nicht in dessen AJAX-Anfragen) und nicht in der wc/v3-REST-API (n8n).
 */
function kr_merkmal_filter_aktiv() {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : (string) ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return false !== strpos( $route, '/wc/store' );
	}
	if ( is_admin() ) {
		if ( ! wp_doing_ajax() ) {
			return false;
		}
		$herkunft = (string) wp_get_referer();
		return '' !== $herkunft && false === strpos( $herkunft, '/wp-admin/' );
	}
	return true;
}

function kr_leere_merkmale_ausblenden( $attribute, $product ) {
	if ( ! kr_merkmal_filter_aktiv() ) {
		return $attribute;
	}
	foreach ( $attribute as $schluessel => $merkmal ) {
		if ( ! $merkmal instanceof WC_Product_Attribute ) {
			continue;
		}
		$werte = $merkmal->is_taxonomy() ? $merkmal->get_options() : array_filter( array_map( 'trim', (array) $merkmal->get_options() ), 'strlen' );
		if ( ! $werte ) {
			unset( $attribute[ $schluessel ] );
		}
	}
	return $attribute;
}
add_filter( 'woocommerce_product_get_attributes', 'kr_leere_merkmale_ausblenden', 20, 2 );

/**
 * Preisangaben auf der Produktseite: Das WoodMart-Layout (Element „wd_single_product_price“) gibt die
 * Germanized-Hinweise nicht aus. Hier werden Kleinunternehmer-Hinweis und Versandkosten-Hinweis (inkl.
 * Mindermengenzuschlag, Text aus Germanized → woocommerce_gzd_shipping_costs_text) direkt unter dem Preis
 * ergänzt – Pflichtangaben nach PAngV, Mindermengenzuschlag laut IT-Recht Kanzlei bei jeder Preisangabe.
 */
function kr_preis_pflichtangaben( $inhalt, $widget ) {
	if ( ! is_object( $widget ) || 'wd_single_product_price' !== $widget->get_name() || false !== strpos( $inhalt, 'shipping-costs-info' ) ) {
		return $inhalt;
	}
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return $inhalt;
	}
	$hinweise = '';
	$klein    = get_option( 'woocommerce_gzd_small_enterprise_text', '' );
	if ( $klein && 'yes' === get_option( 'woocommerce_gzd_small_enterprise', 'yes' ) ) {
		$hinweise .= '<p class="wc-gzd-additional-info small-business-info">' . esc_html( $klein ) . '</p>';
	}
	$versand = '';
	if ( function_exists( 'wc_gzd_get_product' ) ) {
		$gzd = wc_gzd_get_product( $product );
		if ( $gzd && method_exists( $gzd, 'get_shipping_costs_html' ) ) {
			$versand = $gzd->get_shipping_costs_html();
		}
	}
	if ( ! $versand ) {
		$seite   = (int) get_option( 'woocommerce_shipping_costs_page_id' );
		$text    = get_option( 'woocommerce_gzd_shipping_costs_text', 'zzgl. {link}Versandkosten{/link}' );
		$versand = str_replace( array( '{link}', '{/link}' ), array( '<a href="' . esc_url( $seite ? get_permalink( $seite ) : '' ) . '" target="_blank">', '</a>' ), esc_html( $text ) );
	}
	$hinweise .= '<p class="wc-gzd-additional-info shipping-costs-info">' . wp_kses_post( $versand ) . '</p>';
	return $inhalt . '<div class="kr-preis-hinweise">' . $hinweise . '</div>';
}
add_filter( 'elementor/widget/render_content', 'kr_preis_pflichtangaben', 10, 2 );
