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

/**
 * Adresssuche mit Google Maps im Turnierformular. Google wird erst nach dem Klick auf den Knopf geladen.
 */
( function () {
	'use strict';

	const bereich = document.getElementById( 'hbaes-fcsjudo-maps' );
	const ort = document.getElementById( 'fcsjudo-ort' );
	const adresse = document.getElementById( 'fcsjudo-adresse' );
	if ( ! bereich || ! ort || ! adresse ) {
		return;
	}
	const texte = window.hbaesFcsjudo;
	const knopf = document.getElementById( 'hbaes-fcsjudo-maps-suchen' );
	const link = document.getElementById( 'hbaes-fcsjudo-maps-link' );
	const feld = document.getElementById( 'hbaes-fcsjudo-maps-feld' );
	const status = document.getElementById( 'hbaes-fcsjudo-maps-status' );

	function linkSetzen() {
		const suche = [ ort.value.trim(), adresse.value.trim() ].filter( Boolean ).join( ', ' );
		link.hidden = ! suche;
		link.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent( suche );
	}

	function fehler() {
		feld.replaceChildren();
		status.textContent = texte.mapsFehler;
	}

	function laden() {
		return new Promise( ( fertig, abbruch ) => {
			if ( window.google && window.google.maps && window.google.maps.importLibrary ) {
				fertig();
				return;
			}
			// Diese Funktion ruft Google bei einem ungültigen Schlüssel auf.
			window.gm_authFailure = fehler;
			window.hbaesFcsjudoMaps = fertig;
			const skript = document.createElement( 'script' );
			skript.async = true;
			skript.onerror = abbruch;
			skript.src =
				'https://maps.googleapis.com/maps/api/js?' +
				new URLSearchParams( {
					key: texte.mapsSchluessel,
					loading: 'async',
					libraries: 'places',
					language: 'de',
					region: 'DE',
					callback: 'hbaesFcsjudoMaps',
				} );
			document.head.append( skript );
		} );
	}

	function uebernehmen( place ) {
		const teil = ( art ) => {
			const treffer = ( place.addressComponents || [] ).find( ( k ) => k.types.includes( art ) );
			return treffer ? treffer.longText : '';
		};
		const strasse = [ teil( 'route' ), teil( 'street_number' ) ].filter( Boolean ).join( ' ' );
		const stadt = teil( 'locality' ) || teil( 'postal_town' ) || teil( 'administrative_area_level_3' );
		const plzStadt = [ teil( 'postal_code' ), stadt ].filter( Boolean ).join( ' ' );
		// Bei einer reinen Adresse ist der Name die Straße: dann nur eine leere Ortsangabe mit der Stadt füllen.
		const name = place.displayName || '';
		if ( name && name !== strasse ) {
			ort.value = name;
		} else if ( ! ort.value.trim() ) {
			ort.value = stadt;
		}
		adresse.value = [ strasse, plzStadt ].filter( Boolean ).join( ', ' ) || place.formattedAddress || '';
		linkSetzen();
		status.textContent = texte.mapsFertig;
	}

	// Suchfeld der „Places API (New)“.
	function neuesFeld( { PlaceAutocompleteElement } ) {
		const suche = new PlaceAutocompleteElement( {
			includedRegionCodes: [ 'de', 'at', 'ch' ],
			requestedLanguage: 'de',
			placeholder: texte.mapsSuche,
		} );
		suche.addEventListener( 'gmp-select', async ( { placePrediction } ) => {
			try {
				const place = placePrediction.toPlace();
				await place.fetchFields( { fields: [ 'displayName', 'addressComponents', 'formattedAddress' ] } );
				uebernehmen( place );
			} catch ( e ) {
				fehler();
			}
		} );
		suche.addEventListener( 'gmp-error', fehler );
		return suche;
	}

	// Suchfeld der älteren „Places API“, die auch Events Manager nutzt.
	function altesFeld( { Autocomplete } ) {
		const suche = document.createElement( 'input' );
		suche.type = 'text';
		suche.className = 'regular-text';
		suche.placeholder = texte.mapsSuche;
		// Enter wählt einen Vorschlag und darf das Turnier nicht speichern.
		suche.addEventListener( 'keydown', ( e ) => {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
			}
		} );
		const auswahl = new Autocomplete( suche, {
			componentRestrictions: { country: [ 'de', 'at', 'ch' ] },
			fields: [ 'name', 'address_components', 'formatted_address' ],
		} );
		auswahl.addListener( 'place_changed', () => {
			const place = auswahl.getPlace();
			// Enter ohne gewählten Vorschlag liefert nur den eingetippten Text.
			if ( ! place || ! place.address_components ) {
				return;
			}
			uebernehmen( {
				displayName: place.name,
				formattedAddress: place.formatted_address,
				addressComponents: place.address_components.map( ( k ) => ( { types: k.types, longText: k.long_name } ) ),
			} );
		} );
		return suche;
	}

	// Welche der beiden APIs erlaubt das Google-Projekt? Eine Probeanfrage, weil die Suchfelder das erst beim Tippen merken.
	async function neueApiErlaubt( { AutocompleteSuggestion } ) {
		try {
			await AutocompleteSuggestion.fetchAutocompleteSuggestions( { input: 'Sporthalle' } );
			return true;
		} catch ( e ) {
			return false;
		}
	}

	function alteApiErlaubt( { AutocompleteService } ) {
		return new Promise( ( fertig ) => {
			new AutocompleteService().getPlacePredictions( { input: 'Sporthalle' }, ( treffer, antwort ) =>
				fertig( 'OK' === antwort || 'ZERO_RESULTS' === antwort )
			);
		} );
	}

	async function suchen() {
		knopf.disabled = true;
		status.textContent = '';
		try {
			await laden();
			const places = await window.google.maps.importLibrary( 'places' );
			let suche;
			if ( await neueApiErlaubt( places ) ) {
				suche = neuesFeld( places );
			} else if ( await alteApiErlaubt( places ) ) {
				suche = altesFeld( places );
			} else {
				throw new Error( 'Places API' );
			}
			suche.setAttribute( 'aria-label', texte.mapsSuche );
			feld.replaceChildren( suche );
			suche.focus();
		} catch ( e ) {
			fehler();
		}
		knopf.disabled = false;
	}

	if ( knopf ) {
		knopf.addEventListener( 'click', suchen );
	}
	ort.addEventListener( 'input', linkSetzen );
	adresse.addEventListener( 'input', linkSetzen );
	linkSetzen();
	bereich.hidden = false;
} )();
