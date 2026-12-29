( function ( wp ) {
	const el = wp.element.createElement;
	const { __ } = wp.i18n;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl, CheckboxControl, ToggleControl, Disabled } = wp.components;

	wp.blocks.registerBlockType( 'freesletter/signup', {
		edit( { attributes, setAttributes } ) {
			const toggle = ( id ) => ( on ) =>
				setAttributes( {
					lists: on ? [ ...attributes.lists, id ] : attributes.lists.filter( ( x ) => x !== id ),
				} );
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Form', 'freesletter' ) },
						el( TextControl, {
							label: __( 'Heading', 'freesletter' ),
							help: __( 'Leave empty to use the heading from the settings.', 'freesletter' ),
							value: attributes.heading,
							onChange: ( heading ) => setAttributes( { heading } ),
						} ),
						el( TextareaControl, {
							label: __( 'Description', 'freesletter' ),
							value: attributes.description,
							onChange: ( description ) => setAttributes( { description } ),
						} )
					),
					el(
						PanelBody,
						{ title: __( 'Lists', 'freesletter' ) },
						( window.freesletterLists || [] ).map( ( list ) =>
							el( CheckboxControl, {
								key: list.id,
								label: list.name,
								checked: attributes.lists.includes( list.id ),
								onChange: toggle( list.id ),
							} )
						),
						el( ToggleControl, {
							label: __( 'Let visitors choose', 'freesletter' ),
							help: __( 'Visitors only see public lists.', 'freesletter' ),
							checked: attributes.choose,
							onChange: ( choose ) => setAttributes( { choose } ),
						} )
					)
				),
				el( Disabled, null, el( wp.serverSideRender, { block: 'freesletter/signup', attributes, skipBlockSupportAttributes: true } ) )
			);
		},
		save: () => null,
	} );
} )( window.wp );
