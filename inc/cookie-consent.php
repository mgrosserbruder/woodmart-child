<?php
/**
 * kreativrohlinge.de – Cookie-Consent-Tool der IT-Recht Kanzlei (Usercentrics), Einstellungs-ID KGU5QD5LRewD2p.
 *
 * - Lädt Usercentrics als erstes im <head> (vor allen anderen Skripten), damit der Smart Data Protector
 *   (uc-block.bundle.js) nicht freigegebene Dienste bis zur Einwilligung blockiert.
 * - Nicht im Admin, nicht im Elementor-Editor/-Vorschau und nicht im Customizer.
 * - Links mit href="#cookie-einstellungen" (z. B. im Footer) öffnen die Cookie-Einstellungen erneut.
 * Die Einstellungs-ID ist öffentlich (steht in jedem Seitenquelltext) und kein Zugangsdatum.
 */

defined( 'ABSPATH' ) || exit;

const KR_USERCENTRICS_ID = 'KGU5QD5LRewD2p';

function kr_cookie_consent_aktiv() {
	if ( is_admin() || is_customize_preview() || wp_doing_ajax() ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) ) {
		return false;
	}
	return (bool) apply_filters( 'kr_cookie_consent_aktiv', true );
}

function kr_cookie_consent_kopf() {
	if ( ! kr_cookie_consent_aktiv() ) {
		return;
	}
	?>
<link rel="dns-prefetch" href="//app.usercentrics.eu" />
<link rel="dns-prefetch" href="//api.usercentrics.eu" />
<link rel="preconnect" href="//privacy-proxy.usercentrics.eu">
<link rel="preload" href="//privacy-proxy.usercentrics.eu/latest/uc-block.bundle.js" as="script">
<script id="usercentrics-cmp" data-eu-mode="true" data-settings-id="<?php echo esc_attr( KR_USERCENTRICS_ID ); ?>" src="https://app.eu.usercentrics.eu/browser-ui/latest/loader.js" async></script>
<script type="application/javascript" src="https://privacy-proxy.usercentrics.eu/latest/uc-block.bundle.js"></script>
	<?php
}
add_action( 'wp_head', 'kr_cookie_consent_kopf', -1000 );

/** Footer-Link „Cookie-Einstellungen“ (href="#cookie-einstellungen") öffnet die Einstellungen. */
function kr_cookie_consent_link() {
	if ( ! kr_cookie_consent_aktiv() ) {
		return;
	}
	?>
<script>
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href="#cookie-einstellungen"]');if(!a){return;}e.preventDefault();if(window.UC_UI&&typeof window.UC_UI.showSecondLayer==='function'){window.UC_UI.showSecondLayer();}});
</script>
<script>
/* Mobil: Usercentrics-Datenschutz-Button (Shadow-DOM) über die WoodMart-Toolbar schieben und ausblenden, solange ein Seitenpanel (Menü, Warenkorb, Login) offen ist. */
(function(){
	var CSS = ':host(.kr-uc-toolbar) [data-testid="uc-privacy-button"]{bottom:calc(var(--kr-uc-unten,67px) + env(safe-area-inset-bottom,0px)) !important}'
		+ ':host(.kr-uc-panel) [data-testid="uc-privacy-button"]{display:none !important}';
	function host(){ return document.getElementById('usercentrics-root'); }
	function lage(){
		var h = host(); if (!h) { return; }
		var t = document.querySelector('.wd-toolbar');
		var sichtbar = t && t.offsetHeight > 0 && getComputedStyle(t).display !== 'none';
		h.classList.toggle('kr-uc-toolbar', !!sichtbar);
		if (sichtbar) { h.style.setProperty('--kr-uc-unten', (t.offsetHeight + 12) + 'px'); }
		h.classList.toggle('kr-uc-panel', !!document.querySelector('.wd-side-hidden.wd-opened'));
	}
	function einbauen(){
		var h = host();
		if (!h || !h.shadowRoot) { return false; }
		if (!h.shadowRoot.getElementById('kr-uc-style')) {
			var s = document.createElement('style'); s.id = 'kr-uc-style'; s.textContent = CSS; h.shadowRoot.appendChild(s);
		}
		lage();
		return true;
	}
	var n = 0, iv = setInterval(function(){ if (einbauen() || ++n > 60) { clearInterval(iv); } }, 500);
	window.addEventListener('resize', lage);
	new MutationObserver(lage).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['class'] });
})();
</script>
	<?php
}
add_action( 'wp_footer', 'kr_cookie_consent_link', 99 );

/** Diagnose für Administratoren: GET /wp-json/kr/v1/cookie-consent-status */
add_action( 'rest_api_init', function () {
	register_rest_route(
		'kr/v1',
		'/cookie-consent-status',
		array(
			'methods'             => 'GET',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'callback'            => function () {
				global $wp_filter;
				$kopf = array();
				if ( isset( $wp_filter['wp_head'] ) ) {
					foreach ( $wp_filter['wp_head']->callbacks as $prio => $cbs ) {
						foreach ( $cbs as $id => $cb ) {
							if ( $prio < 2 ) {
								$kopf[] = $prio . ': ' . ( is_string( $cb['function'] ) ? $cb['function'] : $id );
							}
						}
					}
				}
				ob_start();
				kr_cookie_consent_kopf();
				$ausgabe = ob_get_clean();
				return array(
					'hook_registriert' => has_action( 'wp_head', 'kr_cookie_consent_kopf' ),
					'aktiv_filter'     => (bool) apply_filters( 'kr_cookie_consent_aktiv', true ),
					'filter_anzahl'    => isset( $wp_filter['kr_cookie_consent_aktiv'] ) ? count( $wp_filter['kr_cookie_consent_aktiv']->callbacks ) : 0,
					'ausgabe_laenge'   => strlen( $ausgabe ),
					'wp_head_frueh'    => $kopf,
					'remove_all_wp_head' => did_action( 'kr_never' ),
				);
			},
		)
	);
} );
