<?php
/**
 * kreativrohlinge.de – Browser-Cache für statische Dateien (Bilder, CSS, JS, Schriften).
 *
 * Der Server lieferte diese Dateien ohne Cache-Dauer aus; Browser fragten deshalb bei jedem
 * Seitenwechsel rund 150 Dateien erneut an. Dieses Modul trägt einmalig einen eigenen, mit
 * Markierungen abgegrenzten Block „KR Browser-Cache“ in die .htaccess der Installation ein
 * (WordPress-Standardfunktion insert_with_markers, wie sie auch WP Super Cache und Rank Math nutzen).
 *
 * - Nur mod_expires/mod_headers, jeweils in <IfModule> – fehlt ein Modul, wird der Teil ignoriert.
 * - HTML, PHP, REST, Warenkorb und Kasse sind nicht betroffen (nur Dateiendungen statischer Dateien).
 * - CSS/JS tragen eine Versionsnummer (?ver=…), neue Fassungen werden daher trotzdem sofort geladen.
 * - Rückbau: KR_BROWSER_CACHE auf false setzen und neue Theme-Version einspielen → Block wird entfernt.
 *
 * Freigabe Betreiber 20.12.2026.
 */

defined( 'ABSPATH' ) || exit;

const KR_BROWSER_CACHE         = true;
const KR_BROWSER_CACHE_VERSION = '1';

function kr_browser_cache_regeln() {
	if ( ! KR_BROWSER_CACHE ) {
		return array();
	}
	return array(
		'<IfModule mod_expires.c>',
		'ExpiresActive On',
		'ExpiresByType image/webp "access plus 1 year"',
		'ExpiresByType image/avif "access plus 1 year"',
		'ExpiresByType image/jpeg "access plus 1 year"',
		'ExpiresByType image/png "access plus 1 year"',
		'ExpiresByType image/gif "access plus 1 year"',
		'ExpiresByType image/svg+xml "access plus 1 year"',
		'ExpiresByType image/x-icon "access plus 1 year"',
		'ExpiresByType text/css "access plus 1 year"',
		'ExpiresByType application/javascript "access plus 1 year"',
		'ExpiresByType text/javascript "access plus 1 year"',
		'ExpiresByType font/woff2 "access plus 1 year"',
		'ExpiresByType font/woff "access plus 1 year"',
		'ExpiresByType font/ttf "access plus 1 year"',
		'</IfModule>',
		'<IfModule mod_headers.c>',
		'<FilesMatch "\.(webp|avif|jpe?g|png|gif|svg|ico|css|js|woff2?|ttf)$">',
		'Header set Cache-Control "public, max-age=31536000"',
		'</FilesMatch>',
		'</IfModule>',
	);
}

add_action( 'init', function () {
	$soll = KR_BROWSER_CACHE ? KR_BROWSER_CACHE_VERSION : 'aus';
	if ( get_option( 'kr_browser_cache_stand' ) === $soll ) {
		return;
	}
	if ( ! function_exists( 'insert_with_markers' ) || ! function_exists( 'get_home_path' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
	}
	$datei = get_home_path() . '.htaccess';
	if ( ! file_exists( $datei ) || ! is_writable( $datei ) ) {
		update_option( 'kr_browser_cache_stand', 'nicht-beschreibbar', false );
		return;
	}
	if ( insert_with_markers( $datei, 'KR Browser-Cache', kr_browser_cache_regeln() ) ) {
		update_option( 'kr_browser_cache_stand', $soll, false );
	}
}, 99 );
