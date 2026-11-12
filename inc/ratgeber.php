<?php
/**
 * kreativrohlinge.de – Ratgeber (Blog-Beiträge mit Anleitungen und passenden Produkten).
 *
 * - Übersicht unter /ratgeber/ (Seite „Ratgeber“ = Beitragsseite), Themen unter /ratgeber/<thema>/
 *   (Kategorie-Basis „ratgeber“), Seitenzahlen /ratgeber/page/2/.
 * - Shortcode [kr_produkte ids="1,2,3" titel="Passende Rohlinge"] – Produktkästen mit Bild, Preis und
 *   Warenkorb-Knopf mitten im Artikel (nutzt den WooCommerce-Shortcode [products], zeigt nur veröffentlichte).
 * - Kästen [kr_tipp]…[/kr_tipp] und [kr_achtung]…[/kr_achtung] für Hinweise in Anleitungen.
 */

defined( 'ABSPATH' ) || exit;

const KR_RATGEBER_BASIS  = 'ratgeber';
const KR_RATGEBER_REWRITE = '1';

/** Kategorie-Basis „ratgeber“ statt „category“. */
add_filter( 'pre_option_category_base', function () {
	return KR_RATGEBER_BASIS;
} );

/** /ratgeber/page/N/ auf die Beitragsseite leiten (sonst würde die Kategorie-Regel greifen). */
add_action( 'init', function () {
	add_rewrite_rule( '^' . KR_RATGEBER_BASIS . '/page/([0-9]{1,})/?$', 'index.php?pagename=' . KR_RATGEBER_BASIS . '&paged=$matches[1]', 'top' );
	if ( KR_RATGEBER_REWRITE !== get_option( 'kr_ratgeber_rewrite' ) ) {
		flush_rewrite_rules( false );
		update_option( 'kr_ratgeber_rewrite', KR_RATGEBER_REWRITE, false );
	}
}, 20 );

/** [kr_produkte ids="…" titel="…" spalten="3"] */
function kr_ratgeber_produkte( $atts ) {
	$atts = shortcode_atts( array( 'ids' => '', 'titel' => 'Passende Rohlinge im Shop', 'spalten' => '3' ), $atts, 'kr_produkte' );
	$ids  = implode( ',', array_filter( array_map( 'absint', explode( ',', (string) $atts['ids'] ) ) ) );
	if ( '' === $ids || ! shortcode_exists( 'products' ) ) {
		return '';
	}
	$spalten = max( 1, min( 4, absint( $atts['spalten'] ) ) );
	$liste   = do_shortcode( '[products ids="' . $ids . '" columns="' . $spalten . '" orderby="post__in" limit="12"]' );
	if ( false === strpos( $liste, 'product' ) ) {
		return '';
	}
	return '<aside class="kr-produktbox"><p class="kr-produktbox__titel">' . esc_html( $atts['titel'] ) . '</p>' . $liste . '</aside>';
}
add_shortcode( 'kr_produkte', 'kr_ratgeber_produkte' );

/** [kr_tipp]…[/kr_tipp] und [kr_achtung]…[/kr_achtung] */
function kr_ratgeber_kasten( $atts, $inhalt, $tag ) {
	$art   = 'kr_achtung' === $tag ? 'achtung' : 'tipp';
	$titel = 'achtung' === $art ? 'Achtung' : 'Tipp';
	return '<div class="kr-kasten kr-kasten--' . $art . '"><p class="kr-kasten__titel">' . $titel . '</p>' . wp_kses_post( wpautop( do_shortcode( (string) $inhalt ) ) ) . '</div>';
}
add_shortcode( 'kr_tipp', 'kr_ratgeber_kasten' );
add_shortcode( 'kr_achtung', 'kr_ratgeber_kasten' );
