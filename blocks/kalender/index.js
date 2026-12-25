/**
 * Editor des Blocks „FCS Judo Turnierkalender“ (ohne Build-Schritt, kein JSX).
 * Die Vorschau rendert der Server (render.php) über ServerSideRender.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, RangeControl, ToggleControl } = wp.components;
	const { __ } = wp.i18n;
	const ServerSideRender = wp.serverSideRender;

	// Arten aus Frontend::arten_fuer_editor(). Eine gelöschte, noch gewählte Art bleibt sichtbar.
	const artAuswahl = ( aktuell ) => {
		const arten = window.hbaesFcsjudoArten || [];
		const optionen = [ { label: __( 'Alle Arten', 'hbaes-fcs-judo' ), value: '' }, ...arten ];
		if ( aktuell && ! arten.some( ( art ) => art.value === aktuell ) ) {
			optionen.push( { label: aktuell + ' ' + __( '(nicht mehr vorhanden)', 'hbaes-fcs-judo' ), value: aktuell } );
		}
		return optionen;
	};

	registerBlockType( 'hbaes-fcs-judo/kalender', {
		edit( { attributes, setAttributes } ) {
			const blockProps = useBlockProps();
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Anzeige', 'hbaes-fcs-judo' ) },
						el( SelectControl, {
							label: __( 'Ansicht', 'hbaes-fcs-judo' ),
							value: attributes.ansicht,
							options: [
								{ label: __( 'Liste', 'hbaes-fcs-judo' ), value: 'liste' },
								{ label: __( 'Monatskalender', 'hbaes-fcs-judo' ), value: 'monat' },
							],
							onChange: ( wert ) => setAttributes( { ansicht: wert } ),
						} ),
						'liste' === attributes.ansicht &&
							el( SelectControl, {
								label: __( 'Zeitraum', 'hbaes-fcs-judo' ),
								value: attributes.zeitraum,
								options: [
									{ label: __( 'Kommende Turniere', 'hbaes-fcs-judo' ), value: 'kommende' },
									{ label: __( 'Vergangene Turniere', 'hbaes-fcs-judo' ), value: 'vergangene' },
									{ label: __( 'Alle Turniere', 'hbaes-fcs-judo' ), value: 'alle' },
								],
								onChange: ( wert ) => setAttributes( { zeitraum: wert } ),
							} ),
						'liste' === attributes.ansicht &&
							el( RangeControl, {
								label: __( 'Anzahl', 'hbaes-fcs-judo' ),
								value: attributes.anzahl,
								min: 1,
								max: 100,
								onChange: ( wert ) => setAttributes( { anzahl: wert || 10 } ),
							} ),
						el( SelectControl, {
							label: __( 'Art', 'hbaes-fcs-judo' ),
							value: attributes.art,
							options: artAuswahl( attributes.art ),
							onChange: ( wert ) => setAttributes( { art: wert } ),
						} ),
						el( ToggleControl, {
							label: __( 'Trainer anzeigen (nur Vorname)', 'hbaes-fcs-judo' ),
							checked: !! attributes.trainer,
							onChange: ( wert ) => setAttributes( { trainer: wert } ),
						} ),
						el( ToggleControl, {
							label: __( 'Links zum Kalender-Abo anzeigen', 'hbaes-fcs-judo' ),
							checked: !! attributes.abo,
							onChange: ( wert ) => setAttributes( { abo: wert } ),
						} ),
						'liste' === attributes.ansicht &&
							el( ToggleControl, {
								label: __( 'Ergebnisse anzeigen', 'hbaes-fcs-judo' ),
								help: __( 'Für Besucher nur, wenn in den Einstellungen freigegeben.', 'hbaes-fcs-judo' ),
								checked: !! attributes.ergebnisse,
								onChange: ( wert ) => setAttributes( { ergebnisse: wert } ),
							} )
					)
				),
				el(
					'div',
					blockProps,
					el( ServerSideRender, {
						block: 'hbaes-fcs-judo/kalender',
						attributes,
					} )
				)
			);
		},
		save() {
			return null;
		},
	} );
} )( window.wp );
