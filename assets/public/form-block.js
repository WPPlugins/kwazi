/**
 * Block kwazi/form in the editor: choose a form, preview it as the server renders it.
 * Plain script with the WordPress globals, no build step.
 *
 * @param {Object} wp WordPress globals.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useEffect, useState } = wp.element;
	const { __ } = wp.i18n;
	const { SelectControl, Placeholder, PanelBody } = wp.components;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'kwazi/form', {
		apiVersion: 3,
		title: __( 'Kwazi form', 'kwazi' ),
		description: __( 'Shows a form made in Kwazi.', 'kwazi' ),
		icon: 'feedback',
		category: 'widgets',
		attributes: { id: { type: 'integer', default: 0 } },
		edit: function Edit( props ) {
			const [ forms, setForms ] = useState( null );
			useEffect( () => {
				wp.apiFetch( { path: '/kwazi/v1/forms' } )
					.then( setForms )
					.catch( () => setForms( [] ) );
			}, [] );
			const options = [
				{ label: __( 'Choose a form…', 'kwazi' ), value: 0 },
			].concat(
				( forms || [] ).map( ( form ) => ( {
					label:
						form.name +
						( 'draft' === form.status
							? ' ' + __( '(draft)', 'kwazi' )
							: '' ),
					value: form.id,
				} ) )
			);
			const select = el( SelectControl, {
				label: __( 'Form', 'kwazi' ),
				value: props.attributes.id,
				options,
				onChange: ( value ) =>
					props.setAttributes( { id: parseInt( value, 10 ) || 0 } ),
				__nextHasNoMarginBottom: true,
			} );
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el( PanelBody, { title: __( 'Form', 'kwazi' ) }, select )
				),
				props.attributes.id
					? el( ServerSideRender, {
							block: 'kwazi/form',
							attributes: props.attributes,
						} )
					: el(
							Placeholder,
							{
								icon: 'feedback',
								label: __( 'Kwazi form', 'kwazi' ),
							},
							forms && ! forms.length
								? __(
										'No forms yet. Make one in Kwazi → Forms.',
										'kwazi'
									)
								: select
						)
			);
		},
		save: () => null,
	} );
} )( window.wp );
