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
