/**
 * kreativrohlinge.de – Footer-Akkordeon: ab Tablet sind alle Spalten geöffnet,
 * mobil (≤ 768 px) zugeklappt. Ohne JavaScript bleiben die Spalten bedienbar.
 */
( function () {
	var query = window.matchMedia( '(min-width: 769px)' );

	function sync() {
		document.querySelectorAll( '.kr-footer__col' ).forEach( function ( col ) {
			col.open = query.matches;
		} );
	}

	document.addEventListener( 'DOMContentLoaded', sync );

	if ( query.addEventListener ) {
		query.addEventListener( 'change', sync );
	}
} )();
