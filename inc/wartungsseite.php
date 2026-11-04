<?php
/**
 * kreativrohlinge.de – eigener Wartungsmodus mit Wartungsseite im Markendesign (ersetzt „Slim Maintenance Mode“).
 * Ein/Aus: Option kr_wartungsmodus ('an' Standard | 'aus'), per /wp/v2/settings. Slim selbst gibt seine Seite
 * so früh aus, dass das Theme sie nicht ersetzen kann – Slim deshalb deaktivieren.
 * Slim hat keine Vorlagen-Option und gibt seine Meldung sehr früh per wp_die() (HTTP 503) aus – deshalb
 * übernimmt diese Datei genau diese wp_die()-Ausgabe (Filter wp_die_handler); andere Fehler bleiben unverändert.
 *
 * Wer sie sieht: alle ohne Bearbeitungsrechte (edit_posts). Admins sehen den Shop wie bisher.
 * Ausgenommen: Backend, Anmeldung, REST-API, wc-ajax/wc-api (z. B. Zahlungs-Rückmeldungen, n8n).
 * Antwort mit HTTP 503 + Retry-After, damit Suchmaschinen nichts aufnehmen.
 * Die Seite lädt keine fremden Dateien und setzt keine Cookies (Datenschutz).
 */

defined( 'ABSPATH' ) || exit;

function kr_wartung_aktiv() {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || current_user_can( 'edit_posts' ) ) {
		return false;
	}
	if ( isset( $_GET['wc-ajax'] ) || isset( $_GET['wc-api'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return false;
	}
	// Privater WooCommerce-Vorschau-Link (Einstellungen → Sichtbarkeit der Website): nur wenn eingeschaltet
	// und der Schlüssel stimmt (Parameter woo-share oder das von WooCommerce gesetzte Cookie)
	if ( 'yes' === get_option( 'woocommerce_private_link', 'no' ) ) {
		$schluessel = (string) get_option( 'woocommerce_share_key', '' );
		$gegeben    = isset( $_GET['woo-share'] ) ? (string) wp_unslash( $_GET['woo-share'] ) : (string) ( $_COOKIE['woo-share'] ?? '' ); // phpcs:ignore WordPress.Security
		if ( '' !== $schluessel && hash_equals( $schluessel, $gegeben ) ) {
			return false;
		}
	}
	// Eigener Schalter (Option kr_wartungsmodus, Standard „an“) – oder Slim aktiv
	return 'aus' !== get_option( 'kr_wartungsmodus', 'an' )
		|| in_array( 'slim-maintenance-mode/slim-maintenance-mode.php', (array) get_option( 'active_plugins', array() ), true );
}

/** Schalter per REST setzbar (/wp/v2/settings, nur Administratoren): 'an' | 'aus'. */
add_action( 'init', function () {
	register_setting(
		'kr_wartung',
		'kr_wartungsmodus',
		array(
			'type'         => 'string',
			'default'      => 'an',
			'description'  => 'Eigener Wartungsmodus (Wartungsseite für Besucher): an oder aus.',
			'show_in_rest' => array( 'schema' => array( 'type' => 'string', 'enum' => array( 'an', 'aus' ) ) ),
		)
	);
} );

function kr_wartungsseite() {
	if ( ! kr_wartung_aktiv() ) {
		return;
	}
	$logo = wp_get_attachment_image_url( 108469, 'full' );
	$css  = get_stylesheet_directory() . '/assets/css/wartung.css';

	status_header( 503 );
	nocache_headers();
	header( 'Retry-After: 3600' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Content-Type: text/html; charset=utf-8' );
	?>
<!DOCTYPE html>
<html lang="de">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title>kreativrohlinge.de – wir eröffnen in Kürze</title>
	<style><?php echo file_exists( $css ) ? file_get_contents( $css ) : ''; // phpcs:ignore ?></style>
</head>
<body>
	<main class="w-karte">
		<?php if ( $logo ) : ?>
			<img class="w-logo" src="<?php echo esc_url( $logo ); ?>" alt="kreativrohlinge.de – kreative Rohlinge für deine Ideen" width="360" height="180">
		<?php else : ?>
			<p class="w-wortmarke">kreativ<span>rohlinge</span>.de</p>
		<?php endif; ?>

		<p class="w-eyebrow">Rohlinge für Sublimation, Plotten &amp; DIY</p>
		<h1>Wir eröffnen in Kürze</h1>
		<p class="w-text">Gerade richten wir unseren Shop für dich ein: über 1.700 Rohlinge, Textilien und Zubehör zum Veredeln, Bedrucken und Gestalten – für Hobby und Gewerbe.</p>

		<ul class="w-chips" aria-label="Sortiment">
			<li>Tassen &amp; Gläser</li>
			<li>Bekleidung</li>
			<li>Caps &amp; Mützen</li>
			<li>Taschen</li>
			<li>Flaschen &amp; Thermo</li>
			<li>Wohnen &amp; Geschenke</li>
		</ul>

		<p class="w-kontakt">Fragen oder eine Anfrage für dein Gewerbe?<br>
			<a class="w-knopf" href="mailto:info@wortmelodie-moments.de">info@wortmelodie-moments.de</a>
		</p>
	</main>

	<footer class="w-impressum">
		<p><strong>Impressum</strong> · Mike Schubert · kreativrohlinge.de · Schopenhauerstr. 32 · 63150 Heusenstamm · Deutschland ·
			<a href="mailto:info@wortmelodie-moments.de">info@wortmelodie-moments.de</a></p>
		<p>Diese Seite setzt keine Cookies und lädt keine Inhalte von Drittanbietern.</p>
	</footer>
</body>
</html>
	<?php
	exit;
}
/** Übernimmt nur Slims Wartungs-wp_die() (HTTP 503), alles andere geht an den Standard-Handler. */
function kr_wartung_die_handler( $message, $title = '', $args = array() ) {
	$code = is_array( $args ) && isset( $args['response'] ) ? (int) $args['response'] : 0;
	if ( 503 === $code && kr_wartung_aktiv() ) {
		kr_wartungsseite();
	}
	_default_wp_die_handler( $message, $title, $args );
}

add_filter( 'wp_die_handler', function ( $handler ) {
	return '_default_wp_die_handler' === $handler ? 'kr_wartung_die_handler' : $handler;
} );

// Eigener Modus: nach der Auswertung der Anfrage (REST bereits beantwortet), vor template_redirect
add_action( 'wp', 'kr_wartungsseite', -1000 );
