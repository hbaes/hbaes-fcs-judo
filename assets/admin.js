/**
 * Backend von FCS Judo: Zeilen hinzufügen/entfernen und Rückfrage beim Löschen.
 * Ohne JavaScript bleiben die leeren Zusatzzeilen der Formulare nutzbar.
 */
( function () {
	'use strict';

	let zaehler = Date.now();

	document.addEventListener( 'click', function ( ereignis ) {
		const hinzufuegen = ereignis.target.closest( '[data-hbaes-fcsjudo-zeile]' );
		if ( hinzufuegen ) {
			const ziel = document.getElementById( hinzufuegen.dataset.hbaesFcsjudoZeile );
			const vorlage = document.getElementById( hinzufuegen.dataset.hbaesFcsjudoZeile + '-vorlage' );
			if ( ziel && vorlage ) {
				// Verschachtelte Vorlagen (Kämpfer einer Mannschaft) haben einen eigenen Platzhalter.
				const platzhalter = hinzufuegen.dataset.hbaesFcsjudoPlatzhalter || '__i__';
				const html = vorlage.innerHTML.replaceAll( platzhalter, String( ++zaehler ) );
				ziel.insertAdjacentHTML( 'beforeend', html );
				const erstes = ziel.lastElementChild && ziel.lastElementChild.querySelector( 'input, select' );
				if ( erstes ) {
					erstes.focus();
				}
			}
			return;
		}

		const entfernen = ereignis.target.closest( '.hbaes-fcsjudo-zeile-entfernen' );
		if ( entfernen ) {
			const zeile = entfernen.closest( 'tr' );
			if ( zeile ) {
				zeile.remove();
			}
			return;
		}

		const teamWeg = ereignis.target.closest( '.hbaes-fcsjudo-mannschaft-entfernen' );
		if ( teamWeg ) {
			teamWeg.closest( '.hbaes-fcsjudo-mannschaft' ).remove();
			return;
		}

		const loeschen = ereignis.target.closest( '.hbaes-fcsjudo-loeschen' );
		if ( loeschen && window.hbaesFcsjudo && ! window.confirm( window.hbaesFcsjudo.loeschenFrage ) ) {
			ereignis.preventDefault();
		}
	} );
} )();
