<?php
/**
 * kreativrohlinge.de – Anzeige im WordPress-Admin, welche Produkte der n8n-Workflow
 * „Produkttexte & Rank Math“ schon überarbeitet hat. Nur Anzeige, ändert keine Produktdaten.
 *
 * - Produktübersicht (Produkte → Alle Produkte): Spalte „KI-Text“ mit Datum, Filter „bearbeitet / noch nicht“.
 * - Produkt bearbeiten: Kasten „KI-Produkttext“ mit Datum, Version und dem gesicherten Originaltext.
 *
 * Datenquelle sind die Metafelder, die der Workflow beim Schreiben setzt:
 * kr_opt_status, kr_opt_datum, kr_opt_version, kr_opt_vorher_name, kr_opt_vorher_kurz, kr_opt_vorher_lang.
 */

defined( 'ABSPATH' ) || exit;

/** Spalte in der Produktübersicht. */
function kr_opt_spalte_anlegen( $spalten ) {
	$neu = array();
	foreach ( $spalten as $schluessel => $titel ) {
		$neu[ $schluessel ] = $titel;
		if ( 'name' === $schluessel ) {
			$neu['kr_opt'] = 'KI-Text';
		}
	}
	return $neu;
}
add_filter( 'manage_edit-product_columns', 'kr_opt_spalte_anlegen', 20 );

function kr_opt_spalte_inhalt( $spalte, $post_id ) {
	if ( 'kr_opt' !== $spalte ) {
		return;
	}
	if ( 'geschrieben' !== get_post_meta( $post_id, 'kr_opt_status', true ) ) {
		echo '<span style="color:#999" title="Noch nicht vom Workflow überarbeitet">–</span>';
		return;
	}
	$datum = get_post_meta( $post_id, 'kr_opt_datum', true );
	$zeit  = $datum ? strtotime( $datum ) : false;
	printf(
		'<span style="color:#2e7d32;font-weight:600" title="%s">✔ %s</span>',
		esc_attr( 'Überarbeitet vom Workflow (Version ' . get_post_meta( $post_id, 'kr_opt_version', true ) . ')' ),
		esc_html( $zeit ? wp_date( 'd.m.Y', $zeit ) : 'bearbeitet' )
	);
}
add_action( 'manage_product_posts_custom_column', 'kr_opt_spalte_inhalt', 10, 2 );

/** Bearbeitete Produkte in der Übersicht zusätzlich hellgrün hinterlegen. */
function kr_opt_zeilen_klasse( $klassen, $klasse, $post_id ) {
	if ( is_admin() && 'product' === get_post_type( $post_id ) && 'geschrieben' === get_post_meta( $post_id, 'kr_opt_status', true ) ) {
		$klassen[] = 'kr-opt-bearbeitet';
	}
	return $klassen;
}
add_filter( 'post_class', 'kr_opt_zeilen_klasse', 10, 3 );

function kr_opt_admin_stil() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'edit-product' === $screen->id ) {
		echo '<style>.wp-list-table tr.kr-opt-bearbeitet th,.wp-list-table tr.kr-opt-bearbeitet td{background:#edf7ed}.wp-list-table tr.kr-opt-bearbeitet th.check-column{box-shadow:inset 4px 0 0 #2e7d32}</style>';
	}
}
add_action( 'admin_head', 'kr_opt_admin_stil' );

/** Spalte sortierbar (nach Bearbeitungsdatum). */
function kr_opt_spalte_sortierbar( $spalten ) {
	$spalten['kr_opt'] = 'kr_opt';
	return $spalten;
}
add_filter( 'manage_edit-product_sortable_columns', 'kr_opt_spalte_sortierbar' );

/** Auswahlfeld „KI-Text“ über der Produktliste. */
function kr_opt_filter_anzeigen( $post_type ) {
	if ( 'product' !== $post_type ) {
		return;
	}
	$wert     = isset( $_GET['kr_opt'] ) ? sanitize_key( wp_unslash( $_GET['kr_opt'] ) ) : '';
	$optionen = array(
		''      => 'KI-Text: alle',
		'ja'    => 'KI-Text: bearbeitet',
		'nein'  => 'KI-Text: noch nicht bearbeitet',
	);
	echo '<select name="kr_opt">';
	foreach ( $optionen as $schluessel => $titel ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $schluessel ), selected( $wert, $schluessel, false ), esc_html( $titel ) );
	}
	echo '</select>';
}
add_action( 'restrict_manage_posts', 'kr_opt_filter_anzeigen' );

/** Filter und Sortierung auf die Abfrage anwenden. */
function kr_opt_abfrage( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
		return;
	}
	$wert = isset( $_GET['kr_opt'] ) ? sanitize_key( wp_unslash( $_GET['kr_opt'] ) ) : '';
	if ( 'ja' === $wert ) {
		$query->set( 'meta_query', array( array( 'key' => 'kr_opt_status', 'value' => 'geschrieben' ) ) );
	} elseif ( 'nein' === $wert ) {
		$query->set(
			'meta_query',
			array(
				'relation' => 'OR',
				array( 'key' => 'kr_opt_status', 'compare' => 'NOT EXISTS' ),
				array( 'key' => 'kr_opt_status', 'value' => 'geschrieben', 'compare' => '!=' ),
			)
		);
	}
	if ( 'kr_opt' === $query->get( 'orderby' ) ) {
		$query->set( 'meta_key', 'kr_opt_datum' );
		$query->set( 'orderby', 'meta_value' );
	}
}
add_action( 'pre_get_posts', 'kr_opt_abfrage' );

/** Kasten auf der Produkt-Bearbeitungsseite. */
function kr_opt_kasten_anlegen() {
	add_meta_box( 'kr_opt_kasten', 'KI-Produkttext', 'kr_opt_kasten_inhalt', 'product', 'side', 'default' );
}
add_action( 'add_meta_boxes', 'kr_opt_kasten_anlegen' );

function kr_opt_kasten_inhalt( $post ) {
	if ( 'geschrieben' !== get_post_meta( $post->ID, 'kr_opt_status', true ) ) {
		echo '<p>Noch nicht vom Workflow überarbeitet.</p>';
		return;
	}
	$datum = get_post_meta( $post->ID, 'kr_opt_datum', true );
	$zeit  = $datum ? strtotime( $datum ) : false;
	printf(
		'<p><strong style="color:#2e7d32">✔ Überarbeitet</strong> am %s<br><small>Version %s</small></p>',
		esc_html( $zeit ? wp_date( 'd.m.Y, H:i', $zeit ) : '–' ),
		esc_html( get_post_meta( $post->ID, 'kr_opt_version', true ) )
	);
	$name = get_post_meta( $post->ID, 'kr_opt_vorher_name', true );
	$kurz = get_post_meta( $post->ID, 'kr_opt_vorher_kurz', true );
	$lang = get_post_meta( $post->ID, 'kr_opt_vorher_lang', true );
	if ( '' === trim( (string) $name . $kurz . $lang ) ) {
		return;
	}
	echo '<details><summary style="cursor:pointer">Originaltext anzeigen (gesichert)</summary>';
	printf( '<p><strong>Titel:</strong> %s</p>', esc_html( $name ) );
	printf( '<p><strong>Kurzbeschreibung:</strong></p><div style="max-height:150px;overflow:auto;border:1px solid #ddd;padding:6px">%s</div>', wp_kses_post( $kurz ) );
	printf( '<p><strong>Beschreibung:</strong></p><div style="max-height:250px;overflow:auto;border:1px solid #ddd;padding:6px">%s</div>', wp_kses_post( $lang ) );
	echo '</details>';
}
