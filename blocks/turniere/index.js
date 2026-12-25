/**
 * Editor des Blocks „Judo-Turniere“ (ohne Build-Schritt, kein JSX).
 * Die Vorschau rendert der Server (render.php) über ServerSideRender.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, RangeControl } = wp.components;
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

	registerBlockType( 'hbaes-fcs-judo/turniere', {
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
							label: __( 'Zeitraum', 'hbaes-fcs-judo' ),
							value: attributes.zeitraum,
							options: [
								{ label: __( 'Kommende Turniere', 'hbaes-fcs-judo' ), value: 'kommende' },
								{ label: __( 'Vergangene Turniere', 'hbaes-fcs-judo' ), value: 'vergangene' },
								{ label: __( 'Alle Turniere', 'hbaes-fcs-judo' ), value: 'alle' },
							],
							onChange: ( wert ) => setAttributes( { zeitraum: wert } ),
						} ),
						el( SelectControl, {
							label: __( 'Art', 'hbaes-fcs-judo' ),
							value: attributes.art,
							options: artAuswahl( attributes.art ),
							onChange: ( wert ) => setAttributes( { art: wert } ),
						} ),
						el( RangeControl, {
							label: __( 'Anzahl', 'hbaes-fcs-judo' ),
							value: attributes.anzahl,
							min: 1,
							max: 100,
							onChange: ( wert ) => setAttributes( { anzahl: wert || 10 } ),
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( ServerSideRender, {
						block: 'hbaes-fcs-judo/turniere',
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
