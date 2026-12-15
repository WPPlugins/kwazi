/**
 * Block kwazi/booking in the editor: optionally one service and/or one staff member. The editor
 * shows a placeholder; the steps only run on the website. Plain script with the WordPress globals.
 *
 * @param {Object} wp WordPress globals.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useEffect, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { SelectControl, Placeholder, PanelBody } = wp.components;
	const { InspectorControls, useBlockProps } = wp.blockEditor;

	wp.blocks.registerBlockType( 'kwazi/booking', {
		apiVersion: 3,
		title: __( 'Kwazi booking', 'kwazi' ),
		description: __(
			'Lets visitors book an appointment: they choose a service, a day and a time, and fill in their details.',
			'kwazi'
		),
		icon: 'calendar-alt',
		category: 'widgets',
		attributes: {
			service: { type: 'string', default: '' },
			staff: { type: 'integer', default: 0 },
		},
		edit: function Edit( props ) {
			const [ services, setServices ] = useState( null );
			const [ team, setTeam ] = useState( [] );
			useEffect( () => {
				wp.apiFetch( { path: '/kwazi/v1/services' } )
					.then( setServices )
					.catch( () => setServices( [] ) );
				wp.apiFetch( { path: '/kwazi/v1/staff' } )
					.then( setTeam )
					.catch( () => setTeam( [] ) );
			}, [] );
			const { service, staff } = props.attributes;
			const chosen = ( services || [] ).find( ( s ) => s.id === service );
			const member = team.find( ( m ) => m.user_id === staff );
			const controls = [
				el( SelectControl, {
					key: 'service',
					label: __( 'Service', 'kwazi' ),
					value: service,
					options: [
						{ label: __( 'All services', 'kwazi' ), value: '' },
					].concat(
						( services || [] )
							.filter( ( s ) => s.bookable_online )
							.map( ( s ) => ( { label: s.name, value: s.id } ) )
					),
					onChange: ( value ) =>
						props.setAttributes( { service: value } ),
					__nextHasNoMarginBottom: true,
				} ),
				el( SelectControl, {
					key: 'staff',
					label: __( 'Team member', 'kwazi' ),
					value: staff,
					options: [
						{ label: __( 'Anyone', 'kwazi' ), value: 0 },
					].concat(
						team.map( ( m ) => ( {
							label: m.name,
							value: m.user_id,
						} ) )
					),
					onChange: ( value ) =>
						props.setAttributes( {
							staff: parseInt( value, 10 ) || 0,
						} ),
					__nextHasNoMarginBottom: true,
				} ),
			];
			const summary = sprintf(
				/* translators: 1: service or "All services", 2: staff member or "Anyone" */
				__( '%1$s · %2$s', 'kwazi' ),
				chosen ? chosen.name : __( 'All services', 'kwazi' ),
				member ? member.name : __( 'Anyone', 'kwazi' )
			);
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Booking', 'kwazi' ) },
						controls
					)
				),
				el(
					Placeholder,
					{
						icon: 'calendar-alt',
						label: __( 'Kwazi booking', 'kwazi' ),
						instructions: summary,
					},
					services && ! services.length
						? __(
								'No services yet. Add one in Kwazi → Services & team.',
								'kwazi'
							)
						: controls
				)
			);
		},
		save: () => null,
	} );
} )( window.wp );
