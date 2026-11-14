<?php
/**
 * kreativrohlinge.de – öffentlicher Produktfeed (Google-Shopping-Format, RSS 2.0 mit g:-Namensraum)
 * unter https://kreativrohlinge.de/produktfeed.xml – für ChatGPT-Produkte, Meta, Pinterest u. a.
 *
 * - Nur lesend. Enthält ausschließlich veröffentlichte, lieferbare Produkte bzw. Varianten mit Bild und Preis.
 * - Varianten als eigene Einträge mit item_group_id (Elternprodukt), Farbe/Größe/Ausführung.
 * - Preise sind Endpreise (Kleinunternehmer § 19 UStG); Versand DE 9,90 €, ab 99 € Warenwert kostenlos.
 * - Wird stündlich per WP-Cron im Hintergrund neu erzeugt (Transient, 6 h gültig); Abrufe rechnen nur, wenn kein Cache da ist.
 */

defined( 'ABSPATH' ) || exit;

const KR_FEED_PFAD    = 'produktfeed.xml';
const KR_FEED_CACHE   = 'kr_produktfeed_xml';
const KR_FEED_REWRITE = '1';

add_action( 'init', function () {
	add_rewrite_rule( '^produktfeed\.xml$', 'index.php?kr_produktfeed=1', 'top' );
	if ( KR_FEED_REWRITE !== get_option( 'kr_produktfeed_rewrite' ) ) {
		flush_rewrite_rules( false );
		update_option( 'kr_produktfeed_rewrite', KR_FEED_REWRITE, false );
	}
}, 21 );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'kr_produktfeed';
	return $vars;
} );

/** Feed ausliefern – vor der Wartungsseite (Priorität -1000) und ohne Theme-Ausgabe. */
add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'kr_produktfeed' ) ) {
		return;
	}
	$xml = get_transient( KR_FEED_CACHE );
	if ( false === $xml ) {
		$xml = kr_produktfeed_erzeugen();
		set_transient( KR_FEED_CACHE, $xml, 6 * HOUR_IN_SECONDS );
	}
	status_header( 200 );
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex', true );
	header( 'Cache-Control: public, max-age=3600' );
	echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput -- XML wird in kr_produktfeed_erzeugen() maskiert
	exit;
}, -2000 );


function kr_feed_x( $text ) {
	$text = preg_replace( '/<[^>]+>/', ' ', html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
	return htmlspecialchars( $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

function kr_feed_kategorie( $product ) {
	$ids = $product->get_category_ids();
	if ( ! $ids ) {
		return '';
	}
	$pfad = array();
	$term = get_term( $ids[0], 'product_cat' );
	while ( $term && ! is_wp_error( $term ) ) {
		array_unshift( $pfad, $term->name );
		$term = $term->parent ? get_term( $term->parent, 'product_cat' ) : null;
	}
	return implode( ' > ', $pfad );
}

/** Marke = Hersteller: altes Kurzbeschreibungs-Muster, Zeile „Hersteller“ der Beschreibungstabelle oder „Hersteller: X“. */
function kr_feed_marke( $product ) {
	$angaben = function_exists( 'kr_reiter_angaben' ) ? kr_reiter_angaben( $product ) : array();
	if ( ! empty( $angaben['Hersteller'] ) ) {
		return $angaben['Hersteller'];
	}
	$html = $product->get_description() . ' ' . $product->get_short_description();
	if ( preg_match( '#<t[hd][^>]*>\s*Hersteller\s*:?\s*</t[hd]>\s*<td[^>]*>\s*([^<]{2,60})<#iu', $html, $m ) ) {
		return trim( $m[1] );
	}
	if ( preg_match( '#Hersteller\s*:\s*([^<|\n]{2,60})#u', wp_strip_all_tags( str_replace( '<', "\n<", $html ) ), $m ) ) {
		return trim( $m[1] );
	}
	return '';
}

function kr_feed_eintrag( $item, $parent ) {
	$basis = $parent ? $parent : $item;
	if ( '' === $item->get_price() || ! $item->is_in_stock() ) {
		return '';
	}
	$bild_id = $item->get_image_id() ? $item->get_image_id() : $basis->get_image_id();
	$bild    = $bild_id ? wp_get_attachment_image_url( $bild_id, 'full' ) : '';
	if ( ! $bild ) {
		return '';
	}
	$titel = $basis->get_name();
	$merk  = array();
	if ( $parent ) {
		foreach ( $item->get_attributes() as $name => $wert ) {
			if ( '' !== (string) $wert ) {
				$merk[ wc_attribute_label( $name, $parent ) ] = $wert;
			}
		}
		if ( $merk ) {
			$titel .= ' – ' . implode( ', ', $merk );
		}
	}
	$text = $basis->get_short_description() ? $basis->get_short_description() : $basis->get_description();
	$text = trim( preg_replace( '/\s+/u', ' ', preg_replace( '/<[^>]+>/', ' ', (string) $text ) ) );
	$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 4900 ) : substr( $text, 0, 4900 );
	$sku  = $item->get_sku();
	$id   = $sku ? $sku : 'kr-' . $item->get_id();

	$x  = "<item>\n";
	$x .= '<g:id>' . kr_feed_x( $id ) . "</g:id>\n";
	$x .= '<title>' . kr_feed_x( function_exists( 'mb_substr' ) ? mb_substr( $titel, 0, 150 ) : $titel ) . "</title>\n";
	$x .= '<description>' . kr_feed_x( $text ) . "</description>\n";
	$x .= '<link>' . kr_feed_x( $item->get_permalink() ) . "</link>\n";
	$x .= '<g:image_link>' . kr_feed_x( $bild ) . "</g:image_link>\n";
	foreach ( array_slice( $basis->get_gallery_image_ids(), 0, 5 ) as $gid ) {
		$url = wp_get_attachment_image_url( $gid, 'full' );
		if ( $url && $url !== $bild ) {
			$x .= '<g:additional_image_link>' . kr_feed_x( $url ) . "</g:additional_image_link>\n";
		}
	}
	$x .= "<g:availability>in_stock</g:availability>\n";
	$x .= '<g:price>' . number_format( (float) wc_get_price_to_display( $item ), 2, '.', '' ) . " EUR</g:price>\n";
	$x .= "<g:condition>new</g:condition>\n";
	$marke = kr_feed_marke( $basis );
	if ( '' !== $marke ) {
		$x .= '<g:brand>' . kr_feed_x( $marke ) . "</g:brand>\n";
	}
	if ( $sku ) {
		$x .= '<g:mpn>' . kr_feed_x( $sku ) . "</g:mpn>\n";
	}
	$x .= "<g:identifier_exists>no</g:identifier_exists>\n";
	$kat = kr_feed_kategorie( $basis );
	if ( $kat ) {
		$x .= '<g:product_type>' . kr_feed_x( $kat ) . "</g:product_type>\n";
	}
	if ( $parent ) {
		$x .= '<g:item_group_id>' . kr_feed_x( 'kr-' . $parent->get_id() ) . "</g:item_group_id>\n";
		foreach ( $merk as $name => $wert ) {
			if ( 'Farbe' === $name ) {
				$x .= '<g:color>' . kr_feed_x( $wert ) . "</g:color>\n";
			} elseif ( 'Größe' === $name ) {
				$x .= '<g:size>' . kr_feed_x( $wert ) . "</g:size>\n";
			}
		}
	}
	$x .= "<g:shipping><g:country>DE</g:country><g:service>Paketversand</g:service><g:price>9.90 EUR</g:price></g:shipping>\n";
	$x .= "</item>\n";
	return $x;
}

function kr_produktfeed_erzeugen() {
	$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$out .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>' . "\n";
	$out .= "<title>kreativrohlinge.de</title>\n<link>" . kr_feed_x( home_url( '/' ) ) . "</link>\n";
	$out .= "<description>Rohlinge zum Selbstgestalten – Sublimation, Plotten, Textilveredelung. Preise ohne MwSt.-Ausweis (Kleinunternehmer § 19 UStG), Versand 9,90 €, ab 99 € kostenlos.</description>\n";
	$seite = 1;
	do {
		$ids = wc_get_products( array( 'status' => 'publish', 'limit' => 25, 'page' => $seite, 'return' => 'ids', 'type' => array( 'simple', 'variable' ) ) );
		foreach ( $ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product || ! $product->is_visible() ) {
				continue;
			}
			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $vid ) {
					// Varianten einzeln laden und gleich wieder freigeben
					$v = wc_get_product( $vid );
					if ( $v && 'publish' === $v->get_status() ) {
						$out .= kr_feed_eintrag( $v, $product );
					}
					unset( $v );
				}
			} else {
				$out .= kr_feed_eintrag( $product, null );
			}
			unset( $product );
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}
		$seite++;
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	} while ( count( $ids ) === 25 );
	$out .= "</channel></rss>\n";
	return $out;
}

/** Kontrolle für Administratoren: GET /wp-json/kr/v1/produktfeed-status (Anzahl Einträge, Größe, Beispiel). */
add_action( 'rest_api_init', function () {
	register_rest_route(
		'kr/v1',
		'/produktfeed-status',
		array(
			'methods'             => 'GET',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'callback'            => function () {
				$xml = kr_produktfeed_erzeugen();
				set_transient( KR_FEED_CACHE, $xml, 6 * HOUR_IN_SECONDS );
				$teile = explode( '<item>', $xml );
				return array(
					'url'      => home_url( '/' . KR_FEED_PFAD ),
					'eintraege' => count( $teile ) - 1,
					'bytes'    => strlen( $xml ),
					'speicher_mb' => round( memory_get_peak_usage( true ) / 1048576 ),
					'beispiel' => isset( $teile[1] ) ? '<item>' . $teile[1] : '',
					'gueltig'  => false !== @simplexml_load_string( $xml ), // phpcs:ignore WordPress.PHP.NoSilencedErrors
				);
			},
		)
	);
} );

/** Stündlich im Hintergrund neu erzeugen, damit Abrufe nie selbst rechnen müssen. */
add_action( 'kr_produktfeed_cron', function () {
	set_transient( KR_FEED_CACHE, kr_produktfeed_erzeugen(), 6 * HOUR_IN_SECONDS );
} );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'kr_produktfeed_cron' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'kr_produktfeed_cron' );
	}
}, 22 );
