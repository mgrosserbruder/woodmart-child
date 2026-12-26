<?php
/**
 * Enqueue script and styles for child theme
 */
function woodmart_child_enqueue_styles() {
	wp_register_style( 'child-style', get_stylesheet_directory_uri() . '/style.css', array( 'woodmart-style' ), woodmart_get_theme_info( 'Version' ) );
	wp_style_add_data( 'child-style', 'path', get_stylesheet_directory() . '/style.css' );

	wp_enqueue_style( 'child-style' );
}
add_action( 'wp_enqueue_scripts', 'woodmart_child_enqueue_styles', 10010 );

/**
 * kreativrohlinge.de – Design-Module aus assets/css/ laden.
 * Reihenfolge: base (Tokens) zuerst, danach die Bereiche. Versionsnummer = Änderungszeit,
 * damit Browser-Caches nach dem Einspielen neuer Dateien automatisch erneuert werden.
 */
function kr_enqueue_design_assets() {
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	$modules = array( 'base', 'header', 'home', 'shop', 'product', 'footer', 'ratgeber' );
	$deps    = array( 'child-style' );

	foreach ( $modules as $module ) {
		$file = '/assets/css/' . $module . '.css';
		if ( ! file_exists( $dir . $file ) ) {
			continue;
		}
		wp_enqueue_style( 'kr-' . $module, $uri . $file, $deps, filemtime( $dir . $file ) );
		$deps = array( 'kr-base' );
	}

	foreach ( array( 'footer', 'suche', 'produkt' ) as $script ) {
		$js = '/assets/js/' . $script . '.js';
		if ( file_exists( $dir . $js ) ) {
			wp_enqueue_script( 'kr-' . $script, $uri . $js, array(), filemtime( $dir . $js ), true );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'kr_enqueue_design_assets', 10020 );

/**
 * kreativrohlinge.de – Elementor-Daten der WoodMart-HTML-Blöcke (Footer, Mega-Menüs) über die
 * REST-API lesbar und für Bearbeiter des jeweiligen Blocks schreibbar machen. Für Seiten macht
 * Elementor das selbst; ohne diese Registrierung ließe sich der Footer nur im Editor ändern.
 */
function kr_register_cms_block_elementor_meta() {
	$args = array(
		'type'          => 'string',
		'single'        => true,
		'show_in_rest'  => true,
		'auth_callback' => function ( $allowed, $meta_key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		},
	);

	// Ohne „custom-fields“ gibt die REST-API registrierte Meta-Felder dieses Typs nicht aus.
	add_post_type_support( 'cms_block', 'custom-fields' );
	register_post_meta( 'cms_block', '_elementor_data', $args );
	register_post_meta( 'cms_block', '_elementor_edit_mode', $args );
}
add_action( 'init', 'kr_register_cms_block_elementor_meta', 20 );

/**
 * kreativrohlinge.de – Mindestbestellwert und Mindermengenzuschlag (Freigabe Shopbetreiber 27.10.2026).
 * Grundlage: Gröner & Schulze berechnet je Bestellung 7,90 € netto Versand und unter 25 € netto
 * Einkaufswert 8 € netto Bearbeitungsgebühr (≈ 47,50 € Verkaufswert). Versand 9,90 € / frei ab 99 €
 * ist in WooCommerce → Versand eingestellt.
 */
const KR_MINDESTBESTELLWERT     = 30;    // darunter keine Bestellung möglich
const KR_MINDERMENGE_GRENZE     = 50;    // darunter Mindermengenzuschlag
const KR_MINDERMENGE_ZUSCHLAG   = 4.95;

// Mindestbestellwert (blockiert die Bestellung)
add_action('woocommerce_checkout_process', 'mindestbestellwert_pruefen');
add_action('woocommerce_cart_has_errors', 'mindestbestellwert_pruefen');
function mindestbestellwert_pruefen() {
    global $woocommerce;
    if ($woocommerce->cart->subtotal < KR_MINDESTBESTELLWERT) {
        wc_add_notice(
            'Mindestbestellwert ist ' . KR_MINDESTBESTELLWERT . ' €. Bitte lege noch ' .
            wc_price(KR_MINDESTBESTELLWERT - $woocommerce->cart->subtotal) .
            ' mehr in den Warenkorb.',
            'error'
        );
    }
}

// Hinweis in der Kasse
add_action('woocommerce_before_checkout_form', 'mindestbestellwert_hinweis_kasse');
function mindestbestellwert_hinweis_kasse() {
    global $woocommerce;
    $subtotal = $woocommerce->cart->subtotal;
    if ($subtotal < KR_MINDESTBESTELLWERT) {
        $rest_formatted = number_format(KR_MINDESTBESTELLWERT - $subtotal, 2, ',', '.') . ' €';
echo '<div style="background:#B3261E;color:white;padding:15px;margin-bottom:20px;border-radius:5px;font-weight:bold;">
    Mindestbestellwert ' . KR_MINDESTBESTELLWERT . ' € nicht erreicht.
    Bitte lege noch <span style="font-weight:bold;">' . $rest_formatted . '</span> mehr in den Warenkorb.
</div>';
    }
}

/**
 * Mindermengenzuschlag (Name wie in den Rechtstexten): nur ab Mindestbestellwert und unter
 * KR_MINDERMENGE_GRENZE – darunter ist ohnehin keine Bestellung möglich (Fix 1.2.67).
 * Läuft für den klassischen und den Block-Warenkorb (Store API rechnet Gebühren über diesen Hook).
 * Kleinunternehmer: ohne Steuer.
 */
function kr_mindermengenzuschlag( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$warenwert = (float) $cart->get_subtotal();
	if ( $warenwert >= KR_MINDESTBESTELLWERT && $warenwert < KR_MINDERMENGE_GRENZE ) {
		$cart->add_fee( sprintf( 'Mindermengenzuschlag (entfällt ab %d €)', KR_MINDERMENGE_GRENZE ), KR_MINDERMENGE_ZUSCHLAG, false );
	}
}
add_action( 'woocommerce_cart_calculate_fees', 'kr_mindermengenzuschlag' );

/** Grenze für kostenlosen Versand aus der passenden Versandzone (0 = keine). */
function kr_versandfrei_ab() {
	if ( ! WC()->cart ) {
		return 0;
	}
	$pakete = WC()->cart->get_shipping_packages();
	$paket  = $pakete ? reset( $pakete ) : array();
	// Noch keine Lieferadresse (erster Besuch): Zone des Shop-Landes (Deutschland) verwenden.
	if ( empty( $paket['destination']['country'] ) ) {
		$paket['destination'] = array(
			'country'  => WC()->countries->get_base_country(),
			'state'    => '',
			'postcode' => '',
		);
	}
	$zone = WC_Shipping_Zones::get_zone_matching_package( $paket );
	foreach ( $zone->get_shipping_methods( true ) as $methode ) {
		if ( 'free_shipping' === $methode->id && 'min_amount' === $methode->get_option( 'requires' ) ) {
			return (float) $methode->get_option( 'min_amount' );
		}
	}
	return 0;
}

/**
 * Fortschrittsanzeige im Warenkorb statt roter Warnungen: nächstes Ziel
 * (Mindestbestellwert → ohne Mindermengenzuschlag → kostenloser Versand) mit Balken.
 */
function kr_warenkorb_ziel() {
	if ( ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	$wert   = (float) WC()->cart->get_subtotal();
	$frei   = kr_versandfrei_ab();
	$ziele  = array(
		array( KR_MINDESTBESTELLWERT, 'Noch %s bis zum Mindestbestellwert von %s.' ),
		array( KR_MINDERMENGE_GRENZE, 'Noch %s – dann entfällt der Mindermengenzuschlag.' ),
	);
	if ( $frei > KR_MINDERMENGE_GRENZE ) {
		$ziele[] = array( $frei, 'Noch %s bis zum kostenlosen Versand.' );
	}
	$text  = '';
	$start = 0;
	$ziel  = 0;
	foreach ( $ziele as $z ) {
		if ( $wert < $z[0] ) {
			$ziel = $z[0];
			$text = sprintf( $z[1], wc_price( $z[0] - $wert ), wc_price( $z[0] ) );
			break;
		}
		$start = $z[0];
	}
	if ( ! $ziel ) {
		$text = $frei ? '&#10003; Ohne Mindermengenzuschlag und mit kostenlosem Versand.' : '&#10003; Ohne Mindermengenzuschlag.';
	}
	$prozent = $ziel ? max( 4, min( 100, round( ( $wert - $start ) / ( $ziel - $start ) * 100 ) ) ) : 100;
	echo '<tr class="kr-ziel"><td colspan="2"><div class="kr-ziel__text">' . wp_kses_post( $text ) . '</div>'
		. '<div class="kr-ziel__balken" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( $prozent ) . '">'
		. '<span style="width:' . esc_attr( $prozent ) . '%"></span></div></td></tr>';
}
add_action( 'woocommerce_cart_totals_before_order_total', 'kr_warenkorb_ziel' );

/**
 * kreativrohlinge.de – Mindestbestellwert auch für den Block-Warenkorb und die Block-Kasse.
 * Warenkorb (8) und Kasse (9) sind WooCommerce-Blöcke; diese laufen über die Store API und lösen
 * die klassischen Hooks oben (woocommerce_checkout_process, woocommerce_before_cart_contents) nicht
 * aus. Die Store API ruft aber woocommerce_check_cart_items auf und wandelt Fehlermeldungen in
 * Fehler um, die die Bestellung verhindern. Die bestehende Prüfung bleibt unverändert und wird hier
 * nur zusätzlich – ausschließlich für REST-/Store-API-Anfragen – aufgerufen.
 */
function kr_mindestbestellwert_bloecke() {
	if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return; // klassische Seiten prüft der bestehende Code
	}
	if ( ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	mindestbestellwert_pruefen();
}
add_action( 'woocommerce_check_cart_items', 'kr_mindestbestellwert_bloecke' );

/**
 * kreativrohlinge.de – Benutzernamen nicht öffentlich preisgeben.
 * Ohne Anmeldung listet /wp-json/wp/v2/users sonst Anmeldenamen (Slug) auf, und /?author=1 leitet
 * auf /author/<benutzername>/ weiter. Angemeldete Benutzer (auch per Anwendungspasswort) sind
 * nicht betroffen.
 */
function kr_rest_benutzer_schuetzen( $endpoints ) {
	if ( ! is_user_logged_in() ) {
		unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'kr_rest_benutzer_schuetzen' );

function kr_autorenarchiv_sperren() {
	if ( ! is_user_logged_in() && ( is_author() || isset( $_GET['author'] ) ) ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'kr_autorenarchiv_sperren', 1 );

/**
 * kreativrohlinge.de – XML-RPC entschärfen, ohne es abzuschalten.
 * Bleibt erreichbar, weil installierte Dienste (WooPayments/Jetpack-Verbindung) es nutzen können.
 * Entfernt werden nur die typischen Missbrauchswege: Pingbacks (DDoS-Verstärkung) und
 * system.multicall (hunderte Passwortversuche in einer Anfrage).
 */
function kr_xmlrpc_methoden_begrenzen( $methods ) {
	unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'], $methods['system.multicall'] );
	return $methods;
}
add_filter( 'xmlrpc_methods', 'kr_xmlrpc_methoden_begrenzen' );

/** Kein X-Pingback-Header, keine WordPress-Versionsangabe im Quelltext. */
function kr_pingback_header_entfernen( $headers ) {
	unset( $headers['X-Pingback'] );
	return $headers;
}
add_filter( 'wp_headers', 'kr_pingback_header_entfernen' );
remove_action( 'wp_head', 'wp_generator' );

/**
 * kreativrohlinge.de – Sicherheits-Header für Frontend-Seiten.
 * SAMEORIGIN erlaubt weiterhin Elementor-Vorschau und Customizer (gleiche Domain);
 * eingebettete Zahlungsfelder (Mollie) betrifft das nicht, da sie fremde Seiten in unsere einbetten.
 */
function kr_sicherheits_header() {
	if ( is_admin() || headers_sent() ) {
		return;
	}
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
}
add_action( 'send_headers', 'kr_sicherheits_header' );

/**
 * kreativrohlinge.de – Dauerhafte Kategoriezuordnung für Produkte aus dem n8n-Lieferantenabgleich.
 * Nur auf Staging aktiv, Standard: Trockenlauf (nur Protokoll). Details: docs/produkte/kategorie-befunde-2026-10-24.md
 */
require_once get_stylesheet_directory() . '/inc/kategorie-zuordnung.php';
require_once get_stylesheet_directory() . '/inc/einkaufspreise.php';
require_once get_stylesheet_directory() . '/inc/verkaufspreise.php';
require_once get_stylesheet_directory() . '/inc/produkt-reiter.php';
require_once get_stylesheet_directory() . '/inc/mengenrabatt.php';
require_once get_stylesheet_directory() . '/inc/wartungsseite.php';
require_once get_stylesheet_directory() . '/inc/woodmart-optionen.php';
require_once get_stylesheet_directory() . '/inc/kr-produkttexte-admin.php';
require_once get_stylesheet_directory() . '/inc/cookie-consent.php';
require_once get_stylesheet_directory() . '/inc/ratgeber.php';
require_once get_stylesheet_directory() . '/inc/produktfeed.php';
require_once get_stylesheet_directory() . '/inc/veroeffentlichen-sperre.php';
require_once get_stylesheet_directory() . '/inc/schema-produkt.php';
require_once get_stylesheet_directory() . '/inc/ga4-ecommerce.php';
require_once get_stylesheet_directory() . '/inc/seo-kategorien.php';
require_once get_stylesheet_directory() . '/inc/browser-cache.php';
require_once get_stylesheet_directory() . '/inc/cache-neue-produkte.php';
require_once get_stylesheet_directory() . '/inc/logo-groesse.php';

/**
 * kreativrohlinge.de – Produktliste und Produktbearbeitung im Backend: Darstellung der Zusatzspalten/-felder.
 * Die Liste nutzt ein festes Tabellenlayout; bei vielen eingeblendeten Spalten wurden „EK netto / Marge“
 * und Rank Maths „SEO-Details“ so schmal, dass der Text Buchstabe für Buchstabe umbrach.
 */
function kr_produktliste_spaltenbreiten() {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'edit-product', 'product' ), true ) ) {
		return;
	}
	if ( 'product' === $screen->id ) {
		// EK-Infokasten (inc/einkaufspreise.php): in Varianten stehen die Preisfelder als schwebende
		// Halbspalten – der Kasten braucht eine eigene, volle Zeile, sonst wird er dazwischengequetscht.
		echo '<style>
			#woocommerce-product-data .kr-ek-info {
				clear: both; float: none; display: block; width: auto; box-sizing: border-box;
				padding: 8px 12px !important; margin: 8px 0 !important;
				background: #f6f7f7; border-left: 3px solid #2271b1; line-height: 1.6;
			}
			#woocommerce-product-data .woocommerce_options_panel .kr-ek-info { margin: 8px 12px !important; }
			#woocommerce-product-data .kr-ek-info label {
				display: inline; float: none; width: auto; margin: 0 6px 0 0; padding: 0; font-weight: 600;
			}
		</style>';
		return;
	}
	echo '<style>
		.wp-list-table .column-kr_ek { width: 9em; }
		.wp-list-table [class*="column-rank_math"] { width: 11em; }
		.wp-list-table .column-kr_ek,
		.wp-list-table [class*="column-rank_math"] { word-break: normal; overflow-wrap: normal; }
	</style>';
}
add_action( 'admin_head', 'kr_produktliste_spaltenbreiten' );

/**
 * kreativrohlinge.de – Theme-Datei-Editor im Backend sperren.
 * Das Child-Theme wird ausschließlich aus GitHub (geprüft, versioniert) ausgeliefert; Änderungen
 * direkt auf dem Server würden beim nächsten Deployment überschrieben und wären nicht gesichert.
 * Theme-Installation und -Aktualisierung (install_themes, update_themes) bleiben erlaubt.
 */
function kr_theme_editor_sperren( $caps, $cap ) {
	if ( 'edit_themes' === $cap ) {
		$caps[] = 'do_not_allow';
	}
	return $caps;
}
add_filter( 'map_meta_cap', 'kr_theme_editor_sperren', 10, 2 );

/**
 * kreativrohlinge.de – einheitliche Du-Ansprache: formelle Übersetzungen aus WoodMart/WooCommerce
 * an den Ton des Shops anpassen (nur Anzeige, keine Logik).
 */
function kr_du_ansprache( $translation ) {
	static $ersetzen = array(
		'Das könnte Ihnen auch gefallen&hellip;' => 'Das könnte dir auch gefallen …',
		'Das könnte Ihnen auch gefallen…'        => 'Das könnte dir auch gefallen …',
		'Das könnte Ihnen auch gefallen...'      => 'Das könnte dir auch gefallen …',
	);
	return $ersetzen[ $translation ] ?? $translation;
}
add_filter( 'gettext', 'kr_du_ansprache', 20 );

/**
 * kreativrohlinge.de – englische Widget-Überschriften der Shop-Filter (aus WooCommerce/WoodMart-
 * Standardeinstellungen) auf Deutsch anzeigen. Nur Anzeige; die Widget-Einstellungen bleiben unverändert.
 */
function kr_widget_titel_deutsch( $title ) {
	static $titel = array(
		'Price'           => 'Preis',
		'Filter by price' => 'Preis',
		'Brand'           => 'Marke',
		'Brands'          => 'Marken',
		'Color'           => 'Farbe',
		'Colour'          => 'Farbe',
		'Size'            => 'Größe',
		'Stock status'    => 'Verfügbarkeit',
		'Categories'      => 'Kategorien',
		'Product categories' => 'Kategorien',
	);
	return $titel[ trim( (string) $title ) ] ?? $title;
}
add_filter( 'widget_title', 'kr_widget_titel_deutsch', 20 );

/**
 * kreativrohlinge.de – Vorschau: Entwürfe in Shop, Kategorien und Produktsuche für angemeldete
 * Administratoren/Shop-Manager anzeigen, damit sich Kategorien prüfen lassen, bevor die Artikel
 * veröffentlicht werden. Nur auf Staging; Besucher sehen weiterhin ausschließlich veröffentlichte
 * Artikel. Artikel mit Katalog-Sichtbarkeit „versteckt“ bleiben verborgen. Ändert keine Produktdaten.
 */
function kr_entwuerfe_vorschau( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}
	// Bis zur Shop-Eröffnung auch unter der Hauptdomain (gleiche Installation, Domain-Umstellung „Weg B“)
	if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'staging.kreativrohlinge.de', 'kreativrohlinge.de', 'www.kreativrohlinge.de' ), true ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$produktliste = $query->is_post_type_archive( 'product' )
		|| $query->is_tax( array( 'product_cat', 'product_tag', 'product_brand' ) )
		|| ( $query->is_search() && 'product' === $query->get( 'post_type' ) );
	if ( $produktliste ) {
		$query->set( 'post_status', array( 'publish', 'private', 'draft', 'pending' ) );
	}
}
add_action( 'pre_get_posts', 'kr_entwuerfe_vorschau', 20 );

/**
 * kreativrohlinge.de – Artikelnummer (SKU) im Shop nur für Administratoren/Shop-Manager anzeigen.
 * Die SKUs sind die Artikelnummern des Lieferanten (Gröner & Schulze). Backend und REST-API
 * (n8n-Abgleich über SKUs) bleiben unverändert.
 */
function kr_artikelnummer_nur_intern( $aktiv ) {
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || current_user_can( 'manage_woocommerce' ) ) {
		return $aktiv;
	}
	return false;
}
add_filter( 'wc_product_sku_enabled', 'kr_artikelnummer_nur_intern' );

/**
 * kreativrohlinge.de – Domain-Umstellung (Go-live „Weg B“): „Website-Adresse“ (Option home) zusätzlich zur
 * „WordPress-Adresse“ (url/siteurl) über /wp/v2/settings setzbar machen (nur mit manage_options, wie alle
 * Einstellungen dort). Nach der Umstellung kann dieser Block wieder entfallen.
 */
function kr_home_url_einstellung() {
	register_setting(
		'general',
		'home',
		array(
			'type'              => 'string',
			'description'       => 'Website-Adresse (URL)',
			'sanitize_callback' => 'esc_url_raw',
			'show_in_rest'      => array( 'name' => 'kr_home', 'schema' => array( 'format' => 'uri' ) ),
		)
	);
}
add_action( 'rest_api_init', 'kr_home_url_einstellung' );

/**
 * kreativrohlinge.de – Shop-Öffnung: „Suchmaschinen davon abhalten“ (Option blog_public, 1 = sichtbar) und
 * WooCommerce „Sichtbarkeit der Website“ (Option woocommerce_coming_soon, yes/no) über /wp/v2/settings
 * lesbar/setzbar machen – nur mit manage_options, wie alle Einstellungen dort.
 */
function kr_sichtbarkeit_einstellungen() {
	register_setting(
		'reading',
		'blog_public',
		array(
			'type'              => 'integer',
			'description'       => 'Für Suchmaschinen sichtbar (1) oder „Suchmaschinen davon abhalten“ (0).',
			'sanitize_callback' => 'absint',
			'show_in_rest'      => array( 'name' => 'kr_blog_public', 'schema' => array( 'enum' => array( 0, 1 ) ) ),
		)
	);
	register_setting(
		'general',
		'woocommerce_coming_soon',
		array(
			'type'         => 'string',
			'description'  => 'WooCommerce „Demnächst verfügbar“ (yes) oder Live (no).',
			'show_in_rest' => array( 'name' => 'kr_coming_soon', 'schema' => array( 'enum' => array( 'yes', 'no' ) ) ),
		)
	);
}
add_action( 'rest_api_init', 'kr_sichtbarkeit_einstellungen' );

/**
 * kreativrohlinge.de – Der Automatisierungs-Host staging.kreativrohlinge.de zeigt auf dieselbe Installation wie
 * kreativrohlinge.de. Damit Google dort keine doppelten Seiten indexiert, sendet er bei Frontend-Seiten
 * „X-Robots-Tag: noindex, nofollow“. REST-API (/wp-json/), Admin, AJAX und Cron bleiben unverändert.
 */
function kr_staging_host_noindex() {
	$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
	if ( 'staging.kreativrohlinge.de' !== $host || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	header( 'X-Robots-Tag: noindex, nofollow', true );
}
add_action( 'send_headers', 'kr_staging_host_noindex' );

/**
 * kreativrohlinge.de – Backend-Produktliste: höchstens 50 Produkte pro Seite. Bei sehr vielen Produkten je Seite
 * rechnen alle Spalten (Preis, EK/Marge, Rank Math SEO) für jedes Produkt – das sprengt das Speicherlimit (384 MB).
 */
function kr_produktliste_pro_seite( $anzahl ) {
	return min( (int) $anzahl, 50 );
}
add_filter( 'edit_product_per_page', 'kr_produktliste_pro_seite', 99 );
