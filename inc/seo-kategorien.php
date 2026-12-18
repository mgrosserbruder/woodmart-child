<?php
/**
 * SEO-Titel und Meta-Beschreibung für Produktkategorien (Rank Math).
 *
 * Die Kategorien haben fast alle keine eigene Beschreibung; Rank Math zeigte daher nur
 * „Tassen & Gläser - Kreativrohlinge“ und keine Meta-Beschreibung. Hier wird ein
 * aussagekräftiger Standard gesetzt – nur, solange für die Kategorie kein eigener
 * Rank-Math-Titel (Standard „Name - Kreativrohlinge“) bzw. keine Beschreibung vorhanden ist.
 *
 * @package woodmart-child
 */

defined( 'ABSPATH' ) || exit;

/** Liegt die Kategorie im Zubehör-Zweig (Werkzeug, Verpackung …)? Dort ist „Rohling“ falsch. */
function kr_seo_kat_ist_zubehoer( $term ) {
	$zubehoer = get_term_by( 'slug', 'zubehoer-verpackung', 'product_cat' );
	if ( ! $zubehoer ) {
		return false;
	}
	return (int) $term->term_id === (int) $zubehoer->term_id || term_is_ancestor_of( $zubehoer, $term, 'product_cat' );
}

/** Aktuelle Produktkategorie auf der ersten Archivseite, sonst null. */
function kr_seo_kat_term() {
	if ( ! function_exists( 'is_product_category' ) || ! is_product_category() ) {
		return null;
	}
	$term = get_queried_object();
	return ( $term instanceof WP_Term ) ? $term : null;
}

add_filter(
	'rank_math/frontend/title',
	function ( $title ) {
		$term = kr_seo_kat_term();
		if ( ! $term ) {
			return $title;
		}
		$name = wp_specialchars_decode( $term->name );
		// Nur den Rank-Math-Standard „Name - Kreativrohlinge“ ersetzen; gepflegte Titel bleiben.
		if ( 0 !== strpos( wp_specialchars_decode( (string) $title ), $name . ' - ' ) ) {
			return $title;
		}
		$teil  = kr_seo_kat_ist_zubehoer( $term ) ? $name . ' für Plotter & Druck' : $name . ' – Rohlinge zum Bedrucken';
		$seite = (int) get_query_var( 'paged' ) > 1 ? ' – Seite ' . (int) get_query_var( 'paged' ) : '';
		return $teil . $seite . ' | Kreativrohlinge';
	},
	20
);

add_filter(
	'rank_math/frontend/description',
	function ( $description ) {
		$term = kr_seo_kat_term();
		if ( ! $term || '' !== trim( wp_strip_all_tags( (string) $description ) ) ) {
			return $description; // gepflegte Beschreibung (Rank Math oder Kategorietext) bleibt
		}
		$name   = wp_specialchars_decode( $term->name );
		$anzahl = (int) $term->count;
		$menge  = $anzahl > 1 ? $anzahl . ' Artikel' : 'Artikel';
		if ( kr_seo_kat_ist_zubehoer( $term ) ) {
			return sprintf( '%s für Plotter, Sublimation und Textilveredelung: %s für Hobby und Gewerbe, mit Mengenrabatt. Jetzt bei Kreativrohlinge entdecken.', $name, $menge );
		}
		return sprintf( 'Rohlinge der Kategorie „%s“ zum Selbstgestalten – für Sublimation, Plotten und Textildruck: %s für Hobby und Gewerbe, mit Mengenrabatt.', $name, $menge );
	},
	20
);
