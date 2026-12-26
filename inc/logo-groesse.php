<?php
/**
 * kreativrohlinge.de – Logo in passender Größe laden (Ladezeit, Freigabe Betreiber 26.12.2026).
 *
 * Der WoodMart-Header gibt das Logo mit sizes="(max-width: 1536px) 100vw, 1536px" aus, obwohl es nur
 * 150–300 px breit angezeigt wird (style="max-width:…px"). Das Handy lud deshalb die 768-px-Fassung.
 * Hier wird sizes auf die tatsächliche Anzeigebreite gesetzt; Bild, Link, alt-Text bleiben unverändert.
 * Rückbau: diese Datei und ihre require-Zeile in functions.php entfernen.
 */

defined( 'ABSPATH' ) || exit;

const KR_LOGO_BILD_ID = 108467;

add_filter( 'wp_get_attachment_image_attributes', function ( $attr, $bild ) {
	if ( ! $bild || KR_LOGO_BILD_ID !== (int) $bild->ID || empty( $attr['srcset'] ) ) {
		return $attr;
	}
	if ( ! empty( $attr['style'] ) && preg_match( '/max-width:\s*(\d+)px/', $attr['style'], $treffer ) ) {
		$attr['sizes'] = (int) $treffer[1] . 'px';
	} else {
		$attr['sizes'] = '(max-width: 1024px) 180px, 300px';
	}
	return $attr;
}, 20, 2 );
