/**
 * Backend des Turnierkalenders: Zeilen hinzufügen/entfernen und Rückfrage beim Löschen.
 * Ohne JavaScript bleiben die leeren Zusatzzeilen der Formulare nutzbar.
 */
( function () {
	'use strict';

	let zaehler = Date.now();

	document.addEventListener( 'click', function ( ereignis ) {
		const hinzufuegen = ereignis.target.closest( '[data-hbaes-fcstk-zeile]' );
		if ( hinzufuegen ) {
			const ziel = document.getElementById( hinzufuegen.dataset.hbaesFcstkZeile );
			const vorlage = document.getElementById( hinzufuegen.dataset.hbaesFcstkZeile + '-vorlage' );
			if ( ziel && vorlage ) {
				const html = vorlage.innerHTML.replace( /__i__/g, String( ++zaehler ) );
				ziel.insertAdjacentHTML( 'beforeend', html );
				const erstes = ziel.lastElementChild && ziel.lastElementChild.querySelector( 'input, select' );
				if ( erstes ) {
					erstes.focus();
				}
			}
			return;
		}

		const entfernen = ereignis.target.closest( '.hbaes-fcstk-zeile-entfernen' );
		if ( entfernen ) {
			const zeile = entfernen.closest( 'tr' );
			if ( zeile ) {
				zeile.remove();
			}
			return;
		}

		const loeschen = ereignis.target.closest( '.hbaes-fcstk-loeschen' );
		if ( loeschen && window.hbaesFcstk && ! window.confirm( window.hbaesFcstk.loeschenFrage ) ) {
			ereignis.preventDefault();
		}
	} );
} )();
