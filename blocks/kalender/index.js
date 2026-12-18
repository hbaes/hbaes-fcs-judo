/**
 * Editor des Blocks „FCS Turnierkalender“ (ohne Build-Schritt, kein JSX).
 * Die Vorschau rendert der Server (render.php) über ServerSideRender.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, RangeControl, ToggleControl } = wp.components;
	const { __ } = wp.i18n;
	const ServerSideRender = wp.serverSideRender;

	registerBlockType( 'hbaes-fcs-turnierkalender/kalender', {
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
						{ title: __( 'Anzeige', 'hbaes-fcs-turnierkalender' ) },
						el( SelectControl, {
							label: __( 'Ansicht', 'hbaes-fcs-turnierkalender' ),
							value: attributes.ansicht,
							options: [
								{ label: __( 'Liste', 'hbaes-fcs-turnierkalender' ), value: 'liste' },
								{ label: __( 'Monatskalender', 'hbaes-fcs-turnierkalender' ), value: 'monat' },
							],
							onChange: ( wert ) => setAttributes( { ansicht: wert } ),
						} ),
						'liste' === attributes.ansicht &&
							el( SelectControl, {
								label: __( 'Zeitraum', 'hbaes-fcs-turnierkalender' ),
								value: attributes.zeitraum,
								options: [
									{ label: __( 'Kommende Turniere', 'hbaes-fcs-turnierkalender' ), value: 'kommende' },
									{ label: __( 'Vergangene Turniere', 'hbaes-fcs-turnierkalender' ), value: 'vergangene' },
									{ label: __( 'Alle Turniere', 'hbaes-fcs-turnierkalender' ), value: 'alle' },
								],
								onChange: ( wert ) => setAttributes( { zeitraum: wert } ),
							} ),
						'liste' === attributes.ansicht &&
							el( RangeControl, {
								label: __( 'Anzahl', 'hbaes-fcs-turnierkalender' ),
								value: attributes.anzahl,
								min: 1,
								max: 100,
								onChange: ( wert ) => setAttributes( { anzahl: wert || 10 } ),
							} ),
						el( ToggleControl, {
							label: __( 'Trainer anzeigen (nur Vorname)', 'hbaes-fcs-turnierkalender' ),
							checked: !! attributes.trainer,
							onChange: ( wert ) => setAttributes( { trainer: wert } ),
						} ),
						'liste' === attributes.ansicht &&
							el( ToggleControl, {
								label: __( 'Ergebnisse anzeigen', 'hbaes-fcs-turnierkalender' ),
								help: __( 'Für Besucher nur, wenn in den Einstellungen freigegeben.', 'hbaes-fcs-turnierkalender' ),
								checked: !! attributes.ergebnisse,
								onChange: ( wert ) => setAttributes( { ergebnisse: wert } ),
							} )
					)
				),
				el(
					'div',
					blockProps,
					el( ServerSideRender, {
						block: 'hbaes-fcs-turnierkalender/kalender',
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
