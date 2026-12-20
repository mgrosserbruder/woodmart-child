<?php
/**
 * kreativrohlinge.de – eng begrenzter REST-Zugang zu WoodMart-Theme-Einstellungen.
 *
 * WoodMart speichert seine Theme-Einstellungen in der Option „xts-woodmart-options“, die die REST-API nicht
 * bereitstellt. Freigegeben sind hier AUSSCHLIESSLICH Schlüssel des Versand-Fortschrittsbalkens
 * („shipping_progress…“) und – seit 1.2.78 – die Leistungs-Schalter aus Theme Settings → Performance
 * (Lazy Load, Kombinieren, Preload u. ä., siehe kr_wd_erlaubt), nur für Administratoren (manage_options):
 *   GET  /wp-json/kr/v1/woodmart-optionen        → aktuelle Werte dieser Schlüssel
 *   POST /wp-json/kr/v1/woodmart-optionen {…}    → nur vorhandene freigegebene Schlüssel ändern
 * Vor jeder Änderung wird der alte Wert in der Option kr_woodmart_optionen_backup gesichert.
 */

defined( 'ABSPATH' ) || exit;

const KR_WD_OPTION = 'xts-woodmart-options';

function kr_wd_erlaubt( $schluessel ) {
	if ( ! is_string( $schluessel ) ) {
		return false;
	}
	if ( 0 === strpos( $schluessel, 'shipping_progress' ) ) {
		return true;
	}
	// Seit 1.2.78 zusätzlich Leistungs-Schalter (Theme Settings → Performance), Freigabe Betreiber 20.12.2026.
	return (bool) preg_match( '/(lazy|combin|preload|defer|minif|gutenberg|emoji|font_awesome|font_display|google_font|disable_owl|always_use|async|light_font)/', $schluessel );
}

function kr_wd_lesen() {
	$alle = get_option( KR_WD_OPTION, array() );
	$alle = is_array( $alle ) ? $alle : array();
	return array_filter( $alle, 'kr_wd_erlaubt', ARRAY_FILTER_USE_KEY );
}

add_action( 'rest_api_init', function () {
	register_rest_route(
		'kr/v1',
		'/woodmart-optionen',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => function () {
					return array( 'option_vorhanden' => false !== get_option( KR_WD_OPTION, false ), 'werte' => kr_wd_lesen() );
				},
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => function ( WP_REST_Request $anfrage ) {
					$alle = get_option( KR_WD_OPTION, array() );
					if ( ! is_array( $alle ) ) {
						return new WP_Error( 'kr_wd_keine_option', 'WoodMart-Einstellungen nicht gefunden.', array( 'status' => 404 ) );
					}
					$neu       = (array) $anfrage->get_json_params();
					$geaendert = array();
					$backup    = array();
					foreach ( $neu as $schluessel => $wert ) {
						if ( ! kr_wd_erlaubt( $schluessel ) || ! array_key_exists( $schluessel, $alle ) || ! is_scalar( $wert ) ) {
							return new WP_Error( 'kr_wd_nicht_erlaubt', 'Nicht erlaubter oder unbekannter Schlüssel: ' . $schluessel, array( 'status' => 400 ) );
						}
						$backup[ $schluessel ]    = $alle[ $schluessel ];
						$alle[ $schluessel ]      = sanitize_text_field( (string) $wert );
						$geaendert[ $schluessel ] = $alle[ $schluessel ];
					}
					if ( $geaendert ) {
						update_option( 'kr_woodmart_optionen_backup', array( 'zeit' => current_time( 'mysql' ), 'werte' => $backup ), false );
						update_option( KR_WD_OPTION, $alle );
					}
					return array( 'geaendert' => $geaendert, 'werte' => kr_wd_lesen() );
				},
			),
		)
	);
} );
