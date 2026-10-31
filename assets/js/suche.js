/**
 * kreativrohlinge.de – Echte Suchleiste im Desktop-Header.
 * Der Header Builder enthält nur das WoodMart-Suchsymbol mit Vollbildsuche. Dieses Skript setzt
 * daneben ein normales Suchfeld (Produktsuche), das per CSS ab 1025 px statt des Symbols erscheint.
 * Ohne JavaScript bleibt das Symbol mit der Vollbildsuche nutzbar.
 */
(function () {
	'use strict';

	function einbauen() {
		var ziel = document.querySelector('.whb-header .whb-col-center .wd-header-search.wd-style-icon');
		if (!ziel || ziel.querySelector('.kr-suche')) {
			return;
		}
		var basis = (window.location.origin || '') + '/';
		var form = document.createElement('form');
		form.className = 'kr-suche';
		form.setAttribute('role', 'search');
		form.setAttribute('method', 'get');
		form.setAttribute('action', basis);
		form.innerHTML =
			'<label class="screen-reader-text" for="kr-suche-feld">Produkte suchen</label>' +
			'<input type="search" id="kr-suche-feld" class="kr-suche__feld" name="s" autocomplete="off" ' +
			'placeholder="Rohling, Material oder Artikelnummer suchen …">' +
			'<input type="hidden" name="post_type" value="product">' +
			'<button type="submit" class="kr-suche__knopf" aria-label="Suchen">' +
			'<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" ' +
			'stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>' +
			'</button>';
		form.addEventListener('submit', function (e) {
			var feld = form.querySelector('.kr-suche__feld');
			if (!feld.value.trim()) {
				e.preventDefault();
				feld.focus();
			}
		});
		ziel.appendChild(form);
		ziel.classList.add('kr-suche-aktiv');
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', einbauen);
	} else {
		einbauen();
	}
})();
