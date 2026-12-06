<?php
/**
 * kreativrohlinge.de – Dauerhafte Kategoriezuordnung für importierte Produkte.
 *
 * Hintergrund: Die Produkte kommen per n8n-Abgleich über die WooCommerce-REST-API ins System.
 * Dessen Kategoriewahl ist fehlerhaft (z. B. „Deckel“ → „Decken“, Plüschtiere in „T-Shirts“,
 * Tassen ohne Kategorie) und überschreibt bei jedem Abgleich manuelle Korrekturen. Dieses Modul
 * korrigiert die Kategorien deshalb WordPress-seitig in dem Moment, in dem n8n ein Produkt anlegt
 * oder aktualisiert – unabhängig davon, was n8n schickt.
 *
 * Regeln: inc/kategorie-regeln.json (Reihenfolge = Priorität, Ziel per Slug). Dieselbe Tabelle
 * nutzt tools/elementor-rest/produkte/kategorie_plan.py für Probelauf und einmaliges Umsortieren.
 *
 * Sicherheitsregeln:
 * - Es wird ausschließlich die Taxonomie product_cat gesetzt – nie Preise, Bestände, Status,
 *   Texte, Bilder oder Meta-Daten.
 * - Produkte mit Meta `_kr_kategorie_manuell` = 'yes' werden nie automatisch geändert.
 * - Ziel-Kategorien werden NIE angelegt. Fehlt ein Slug, wird die Regel übergangen (bzw. die
 *   „ausweich“-Kategorie genutzt, falls diese existiert).
 * - Aktiv standardmäßig auf staging.kreativrohlinge.de und (nach der Domain-Umstellung) kreativrohlinge.de; sonst nur per Konstante
 *   KR_KATEGORIE_ZUORDNUNG, Option kr_kategorie_zuordnung = 'yes' oder Filter
 *   `kr_kategorie_zuordnung_aktiv`.
 * - Standard ist der Trockenlauf: es wird nur protokolliert (WooCommerce > Status > Protokolle,
 *   Quelle „kr-kategorie-zuordnung“). Schreiben erst mit Konstante
 *   KR_KATEGORIE_ZUORDNUNG_SCHREIBEN = true, Option kr_kategorie_zuordnung_schreiben = 'yes'
 *   oder Filter `kr_kategorie_zuordnung_trockenlauf` → false.
 *
 * Einbinden (functions.php): require_once get_stylesheet_directory() . '/inc/kategorie-zuordnung.php';
 *
 * @package woodmart-child
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const KR_KATEGORIE_STAGING_HOST = 'staging.kreativrohlinge.de';
// Seit der Domain-Umstellung (Go-live „Weg B“) läuft dieselbe Installation unter der Hauptdomain
const KR_KATEGORIE_HOSTS = array( 'staging.kreativrohlinge.de', 'kreativrohlinge.de', 'www.kreativrohlinge.de' );
const KR_KATEGORIE_META_MANUELL = '_kr_kategorie_manuell';
const KR_KATEGORIE_LOG_QUELLE   = 'kr-kategorie-zuordnung';

/**
 * Ist die automatische Zuordnung auf dieser Installation eingeschaltet?
 * Standard: nur auf dem Staging-Host. Konstante schlägt Option, der Filter entscheidet zuletzt.
 *
 * @return bool
 */
function kr_kategorie_zuordnung_aktiv() {
	$host  = wp_parse_url( home_url(), PHP_URL_HOST );
	$aktiv = in_array( $host, KR_KATEGORIE_HOSTS, true );

	if ( defined( 'KR_KATEGORIE_ZUORDNUNG' ) ) {
		$aktiv = (bool) KR_KATEGORIE_ZUORDNUNG;
	} else {
		$option = get_option( 'kr_kategorie_zuordnung', '' );
		if ( 'yes' === $option ) {
			$aktiv = true;
		} elseif ( 'no' === $option ) {
			$aktiv = false;
		}
	}

	return (bool) apply_filters( 'kr_kategorie_zuordnung_aktiv', $aktiv );
}

/**
 * Nur protokollieren statt ändern? Standard: ja (Trockenlauf).
 *
 * @return bool
 */
function kr_kategorie_zuordnung_trockenlauf() {
	$trockenlauf = true;

	if ( defined( 'KR_KATEGORIE_ZUORDNUNG_SCHREIBEN' ) ) {
		$trockenlauf = ! KR_KATEGORIE_ZUORDNUNG_SCHREIBEN;
	} elseif ( 'yes' === get_option( 'kr_kategorie_zuordnung_schreiben', 'no' ) ) {
		$trockenlauf = false;
	}

	return (bool) apply_filters( 'kr_kategorie_zuordnung_trockenlauf', $trockenlauf );
}

/**
 * Protokolleintrag – bevorzugt im WooCommerce-Log, sonst im PHP-Fehlerprotokoll.
 *
 * @param string $nachricht Text.
 * @param string $stufe     info|warning|error.
 */
function kr_kategorie_log( $nachricht, $stufe = 'info' ) {
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->log( $stufe, $nachricht, array( 'source' => KR_KATEGORIE_LOG_QUELLE ) );
		return;
	}
	error_log( '[' . KR_KATEGORIE_LOG_QUELLE . '] ' . $nachricht ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
}

/**
 * Regeltabelle laden und Muster vorbereiten (einmal pro Anfrage).
 *
 * @param string|null $pfad Abweichende JSON-Datei (für Tests); Standard: inc/kategorie-regeln.json.
 * @return array{einstellungen: array, regeln: array}
 */
function kr_kategorie_regeln_laden( $pfad = null ) {
	static $cache = array();

	$pfad = $pfad ? $pfad : __DIR__ . '/kategorie-regeln.json';
	if ( isset( $cache[ $pfad ] ) ) {
		return $cache[ $pfad ];
	}

	$leer  = array(
		'einstellungen' => array(),
		'regeln'        => array(),
	);
	$roh   = is_readable( $pfad ) ? file_get_contents( $pfad ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$daten = $roh ? json_decode( $roh, true ) : null;
	if ( ! is_array( $daten ) || empty( $daten['regeln'] ) || ! is_array( $daten['regeln'] ) ) {
		kr_kategorie_log( 'Regeltabelle fehlt oder ist ungültig: ' . $pfad, 'error' );
		$cache[ $pfad ] = $leer;
		return $leer;
	}

	$regeln = array();
	foreach ( $daten['regeln'] as $regel ) {
		if ( empty( $regel['id'] ) || empty( $regel['ziel'] ) ) {
			continue;
		}
		$regel['_muster']     = kr_kategorie_muster_bauen( isset( $regel['muster'] ) ? $regel['muster'] : array(), $regel['id'] );
		$regel['_ausschluss'] = kr_kategorie_muster_bauen( isset( $regel['ausschluss'] ) ? $regel['ausschluss'] : array(), $regel['id'] );
		$regel['sku_praefix'] = isset( $regel['sku_praefix'] ) ? array_filter( array_map( 'strval', (array) $regel['sku_praefix'] ) ) : array();
		$regeln[]             = $regel;
	}

	$ergebnis = array(
		'einstellungen' => isset( $daten['einstellungen'] ) && is_array( $daten['einstellungen'] ) ? $daten['einstellungen'] : array(),
		'regeln'        => $regeln,
	);

	/**
	 * Regeln vor der Anwendung ändern (z. B. zusätzliche Regeln aus einem Plugin).
	 *
	 * @param array $ergebnis Einstellungen und vorbereitete Regeln.
	 */
	$cache[ $pfad ] = apply_filters( 'kr_kategorie_regeln', $ergebnis );
	return $cache[ $pfad ];
}

/**
 * Muster aus der JSON in PCRE-Ausdrücke umwandeln. Ungültige Muster werden protokolliert und
 * verworfen, damit ein Tippfehler in der Tabelle keinen Import blockiert.
 *
 * (*UCP) sorgt dafür, dass \b und \w auch Umlaute als Buchstaben werten – wie in Python.
 *
 * @param array  $muster   Liste regulärer Ausdrücke ohne Begrenzer.
 * @param string $regel_id Für das Protokoll.
 * @return string[]
 */
function kr_kategorie_muster_bauen( $muster, $regel_id ) {
	$fertig = array();
	foreach ( (array) $muster as $m ) {
		$ausdruck = '~(*UCP)' . str_replace( '~', '\~', (string) $m ) . '~iu';
		if ( false === @preg_match( $ausdruck, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			kr_kategorie_log( sprintf( 'Ungültiges Muster in Regel „%s“: %s', $regel_id, $m ), 'warning' );
			continue;
		}
		$fertig[] = $ausdruck;
	}
	return $fertig;
}

/**
 * Erste passende Regel für Produktname/SKU (gleiche Logik wie finde_regel() im Python-Werkzeug).
 *
 * @param string $name   Produktname.
 * @param string $sku    Artikelnummer.
 * @param array  $regeln Vorbereitete Regeln.
 * @return array|null
 */
function kr_kategorie_regel_finden( $name, $sku, $regeln ) {
	$name = html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$sku  = (string) $sku;

	foreach ( $regeln as $regel ) {
		$treffer = false;
		foreach ( $regel['_muster'] as $ausdruck ) {
			if ( preg_match( $ausdruck, $name ) ) {
				$treffer = true;
				break;
			}
		}
		if ( ! $treffer && '' !== $sku ) {
			foreach ( $regel['sku_praefix'] as $praefix ) {
				if ( 0 === strpos( $sku, $praefix ) ) {
					$treffer = true;
					break;
				}
			}
		}
		if ( ! $treffer ) {
			continue;
		}
		foreach ( $regel['_ausschluss'] as $ausdruck ) {
			if ( preg_match( $ausdruck, $name ) ) {
				continue 2;
			}
		}
		return $regel;
	}
	return null;
}

/**
 * Term-ID einer Produktkategorie per Slug – legt NIE etwas an.
 *
 * @param string $slug Kategorie-Slug.
 * @return int 0, wenn die Kategorie (noch) nicht existiert.
 */
function kr_kategorie_id_per_slug( $slug ) {
	static $cache = array();
	if ( ! isset( $cache[ $slug ] ) ) {
		$term           = get_term_by( 'slug', $slug, 'product_cat' );
		$cache[ $slug ] = ( $term && ! is_wp_error( $term ) ) ? (int) $term->term_id : 0;
	}
	return $cache[ $slug ];
}

/**
 * Neue Kategorie-IDs nach Regel berechnen: Zielgruppen (Herren/Damen/Unisex/Kinder) bleiben,
 * alle übrigen Kategorien werden durch das Ziel ersetzt.
 *
 * @param int[] $ist           Aktuelle Kategorie-IDs.
 * @param int   $ziel_id       Ziel-Kategorie.
 * @param array $einstellungen Einstellungen aus der JSON.
 * @return int[] Sortiert.
 */
function kr_kategorie_neue_ids( $ist, $ziel_id, $einstellungen ) {
	$behalten = isset( $einstellungen['zielgruppen_behalten'] ) ? (array) $einstellungen['zielgruppen_behalten'] : array();
	$neu      = array( (int) $ziel_id );

	foreach ( $ist as $id ) {
		$term = get_term( (int) $id, 'product_cat' );
		if ( $term && ! is_wp_error( $term ) && in_array( $term->slug, $behalten, true ) ) {
			$neu[] = (int) $id;
		}
	}

	$neu = array_values( array_unique( $neu ) );
	sort( $neu );
	return $neu;
}

/**
 * Geschützte Sortimente: Produkte, die bereits in „werkzeug-hilfsmittel“ (oder einer Unterkategorie)
 * liegen oder per Meta `kr_import_sortiment` als Werkzeug-Import markiert sind, werden nicht nach
 * Namenswörtern umsortiert (z. B. „Flasche“, „Handschuh“, „Magnet“ bei Werkzeugen).
 *
 * @param WC_Product $produkt Produktobjekt.
 * @return bool
 */
function kr_kategorie_geschuetzt( $produkt ) {
	$sortiment = (string) $produkt->get_meta( 'kr_import_sortiment', true );
	if ( 0 === strpos( $sortiment, 'werkzeuge' ) ) {
		return true;
	}
	$schutz_id = kr_kategorie_id_per_slug( 'werkzeug-hilfsmittel' );
	if ( ! $schutz_id ) {
		return false;
	}
	foreach ( $produkt->get_category_ids() as $id ) {
		$id = (int) $id;
		if ( $id === $schutz_id || term_is_ancestor_of( $schutz_id, $id, 'product_cat' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Kern: Kategorien eines Produktobjekts gemäß Regeln setzen (vor dem Speichern).
 *
 * Eingehängt in `woocommerce_rest_pre_insert_product_object` – dieser Filter läuft in
 * WC_REST_Products_Controller::prepare_object_for_database() für POST/PUT /wc/v3/products und
 * für jedes Element von /wc/v3/products/batch, NACHDEM WooCommerce die übermittelten Felder
 * (auch die von n8n geschickten Kategorien) auf das Objekt übertragen hat und BEVOR es einmalig
 * gespeichert wird. Gründe für diese Wahl statt `woocommerce_rest_insert_product_object`
 * (läuft erst nach dem Speichern):
 * - kein zweites save(), keine doppelten Speicher-Hooks, kein zusätzlicher Änderungszeitpunkt;
 * - die Korrektur landet atomar im selben Speichervorgang – es gibt keinen Moment, in dem das
 *   Produkt mit der falschen n8n-Kategorie gespeichert ist (Cache, Sitemap, Feeds);
 * - schlägt die Anfrage später fehl, wird auch keine Kategorie geschrieben;
 * - es wird nur set_category_ids() am Objekt aufgerufen – alle anderen Felder bleiben, wie
 *   n8n sie übergeben hat.
 *
 * @param WC_Product|mixed $produkt  Produktobjekt (noch nicht gespeichert).
 * @param WP_REST_Request  $anfrage  REST-Anfrage.
 * @param bool             $neu_anlage true bei POST (Anlage).
 * @return WC_Product|mixed
 */
function kr_kategorie_zuordnung_rest( $produkt, $anfrage, $neu_anlage ) {
	if ( ! $produkt instanceof WC_Product || $produkt->is_type( 'variation' ) ) {
		return $produkt;
	}
	if ( ! kr_kategorie_zuordnung_aktiv() ) {
		return $produkt;
	}

	// Nur reagieren, wenn n8n Name oder Kategorien schickt (bzw. bei Neuanlage). Reine Preis- oder
	// Bestandsabgleiche lassen die Kategorien unberührt.
	$relevant = $neu_anlage || ( $anfrage instanceof WP_REST_Request && ( isset( $anfrage['categories'] ) || isset( $anfrage['name'] ) ) );
	if ( ! apply_filters( 'kr_kategorie_zuordnung_anfrage_relevant', $relevant, $produkt, $anfrage ) ) {
		return $produkt;
	}

	$kennung = sprintf( '#%s „%s“', $produkt->get_id() ? $produkt->get_id() : 'neu', $produkt->get_name() );

	if ( 'yes' === $produkt->get_meta( KR_KATEGORIE_META_MANUELL, true ) ) {
		kr_kategorie_log( $kennung . ': manuell gepflegt (' . KR_KATEGORIE_META_MANUELL . ') – unverändert.' );
		return $produkt;
	}

	if ( kr_kategorie_geschuetzt( $produkt ) ) {
		kr_kategorie_log( $kennung . ': Werkzeug-Sortiment (Kategorie werkzeug-hilfsmittel bzw. kr_import_sortiment) – unverändert.' );
		return $produkt;
	}

	$tabelle = kr_kategorie_regeln_laden();
	$regel   = kr_kategorie_regel_finden( $produkt->get_name(), $produkt->get_sku(), $tabelle['regeln'] );
	if ( ! $regel ) {
		return $produkt; // keine Regel greift – n8n-Kategorie bleibt
	}

	$ziel    = $regel['ziel'];
	$ziel_id = kr_kategorie_id_per_slug( $ziel );
	if ( ! $ziel_id && ! empty( $regel['ausweich'] ) ) {
		$ziel    = $regel['ausweich'];
		$ziel_id = kr_kategorie_id_per_slug( $ziel );
	}
	if ( ! $ziel_id ) {
		kr_kategorie_log( sprintf( '%s: Regel „%s“ greift, Kategorie „%s“ existiert noch nicht – übergangen.', $kennung, $regel['id'], $regel['ziel'] ) );
		return $produkt;
	}

	$ist = array_map( 'intval', $produkt->get_category_ids() );
	sort( $ist );
	$neu = kr_kategorie_neue_ids( $ist, $ziel_id, $tabelle['einstellungen'] );
	if ( $neu === $ist ) {
		return $produkt;
	}

	$text = sprintf( '%s: Regel „%s“ → %s; Kategorien [%s] → [%s]', $kennung, $regel['id'], $ziel, implode( ',', $ist ), implode( ',', $neu ) );
	if ( kr_kategorie_zuordnung_trockenlauf() ) {
		kr_kategorie_log( 'TROCKENLAUF ' . $text );
		return $produkt;
	}

	$produkt->set_category_ids( $neu );
	kr_kategorie_log( $text );
	return $produkt;
}
add_filter( 'woocommerce_rest_pre_insert_product_object', 'kr_kategorie_zuordnung_rest', 20, 3 );

/**
 * Schalter „Schreiben“ über die REST-API setzbar machen (POST /wp/v2/settings, nur mit
 * manage_options). Ohne Registrierung ließe sich die Option nur per Datenbank ändern.
 * Erlaubt sind ausschließlich 'yes' und 'no'.
 */
function kr_kategorie_zuordnung_einstellung_registrieren() {
	register_setting(
		'kr_kategorie_zuordnung',
		'kr_kategorie_zuordnung_schreiben',
		array(
			'type'         => 'string',
			'description'  => 'Kategoriezuordnung schreiben (yes) oder nur protokollieren (no).',
			'default'      => 'no',
			'show_in_rest' => array(
				'schema' => array(
					'type' => 'string',
					'enum' => array( 'yes', 'no' ),
				),
			),
		)
	);
}
add_action( 'init', 'kr_kategorie_zuordnung_einstellung_registrieren' );
