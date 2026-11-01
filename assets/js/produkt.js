/**
 * kreativrohlinge.de – Variantenauswahl: Merkmale mit nur einer Möglichkeit (z. B. Größe „OneSize“)
 * automatisch auswählen und ausblenden, damit Kunden nichts Unnötiges anklicken müssen.
 */
(function () {
	'use strict';

	function vereinfachen(form) {
		form.querySelectorAll('.variations select').forEach(function (select) {
			var optionen = Array.prototype.filter.call(select.options, function (o) {
				return o.value !== '';
			});
			if (optionen.length !== 1) {
				return;
			}
			if (select.value !== optionen[0].value) {
				select.value = optionen[0].value;
				select.dispatchEvent(new Event('change', { bubbles: true }));
				if (window.jQuery) {
					window.jQuery(select).trigger('change');
				}
			}
			var zeile = select.closest('tr') || select.closest('.wd-swatches-wrap') || select.parentElement;
			if (zeile) {
				zeile.classList.add('kr-merkmal-fest');
			}
		});
	}

	function start() {
		document.querySelectorAll('form.variations_form').forEach(vereinfachen);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
	if (window.jQuery) {
		window.jQuery(document.body).on('wc_variation_form', 'form.variations_form', function () {
			vereinfachen(this);
		});
		// „Zurücksetzen“ leert alle Auswahlen – das ausgeblendete Merkmal danach wieder setzen
		window.jQuery(document.body).on('reset_data', 'form.variations_form', function () {
			var form = this;
			window.setTimeout(function () { vereinfachen(form); }, 0);
		});
	}
})();
