/**
 * Style of forms (V8): the site style under Settings → Appearance, or a form's own style in the
 * builder, where every empty property follows the site style; empty there is the default design (V13). Only fixed options, numbers and colours: the
 * server checks them again.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import {
	KWAZI_FONTS,
	SYSTEM_FONTS,
	WEIGHTS,
	contrastWarnings,
} from '../lib/style';
import config from '../lib/config';
import Icon, { ICON_NAMES } from './Icon';
import { Button, Field, Notice } from './ui';

/**
 * The groups of the editor with the properties in each, to open the group of a property with an error.
 */
const SECTIONS = [
	[ 'box', [ 'container', 'form_width', 'background' ] ],
	[ 'text', [ 'font', 'size', 'color' ] ],
	[
		'labels',
		[
			'label_size',
			'label_weight',
			'label_style',
			'label_transform',
			'label_color',
		],
	],
	[ 'headings', [ 'heading_size', 'heading_weight', 'heading_color' ] ],
	[
		'fields',
		[
			'field_background',
			'field_text',
			'field_border',
			'field_radius',
			'focus_color',
			'error_color',
		],
	],
	[
		'button',
		[
			'button_background',
			'button_text',
			'button_radius',
			'button_weight',
			'button_transform',
			'button_decoration',
			'button_width',
			'button_icon',
			'button_icon_position',
		],
	],
];
const SECTION_KEYS = Object.fromEntries( SECTIONS );

/**
 * One group of the editor as an accordion item: a button that opens it (and closes the others).
 *
 * @param {Object}             props          Props.
 * @param {string}             props.id       Group.
 * @param {string}             props.title    Title.
 * @param {string[]}           props.keys     Properties in the group.
 * @param {string}             props.open     Open group.
 * @param {(id: string)=>void} props.onToggle Opens a group ('' closes all).
 * @param {Object}             props.errors   Errors by property.
 * @param {Element}            props.children Controls.
 * @return {Element} Group.
 */
function StyleSection( { id, title, keys, open, onToggle, errors, children } ) {
	const isOpen = open === id;
	const hasError = keys.some( ( key ) => errors[ key ] );
	return (
		<section
			className={ `kw-card kw-accordion${ isOpen ? ' is-open' : '' }${
				hasError ? ' has-error' : ''
			}` }
		>
			<h3 className="kw-accordion__head">
				<button
					type="button"
					aria-expanded={ isOpen }
					aria-controls={ `kw-style-${ id }` }
					onClick={ () => onToggle( isOpen ? '' : id ) }
				>
					<span>{ title }</span>
				</button>
			</h3>
			{ isOpen && (
				<div id={ `kw-style-${ id }` } className="kw-accordion__body">
					{ children }
				</div>
			) }
		</section>
	);
}

/**
 * Style editor.
 *
 * @param {Object}   props            Props.
 * @param {Object}   props.value      Style being edited.
 * @param {Object}   props.inherited  Site style for a form, or null for the site style itself.
 * @param {Function} props.onChange   Called with the new style.
 * @param {Object}   props.errors     Errors by property.
 * @param {Array}    props.themeFonts Fonts of the theme: [ { slug, name } ].
 * @return {Element} Editor.
 */
export default function StyleEditor( {
	value,
	inherited = null,
	onChange,
	errors = {},
	themeFonts = config.themeFonts || [],
} ) {
	// One group open at a time (accordion); a group with an error opens by itself.
	const [ open, setOpen ] = useState( 'box' );
	const errorKeys = Object.keys( errors ).join( ',' );
	useEffect( () => {
		const first = SECTIONS.find( ( [ , keys ] ) =>
			keys.some( ( key ) => errorKeys.split( ',' ).includes( key ) )
		);
		if ( first ) {
			setOpen( first[ 0 ] );
		}
	}, [ errorKeys ] );
	const set = ( key, next ) => {
		const style = { ...value };
		if ( '' === next || null === next || undefined === next ) {
			delete style[ key ];
		} else {
			style[ key ] = next;
		}
		onChange( style );
	};
	const fallback = ( key ) =>
		inherited && undefined !== inherited[ key ]
			? sprintf(
					/* translators: %s: value of the site style */
					__( 'Your site’s style (%s)', 'kwazi' ),
					String( inherited[ key ] )
				)
			: __( 'Default', 'kwazi' );

	const select = ( key, label, options ) => (
		<Field label={ label } error={ errors[ key ] }>
			<select
				value={ value[ key ] ?? '' }
				onChange={ ( e ) => {
					const raw = e.target.value;
					set( key, /^\d+$/.test( raw ) ? Number( raw ) : raw );
				} }
			>
				<option value="">{ fallback( key ) }</option>
				{ options.map( ( [ option, text ] ) => (
					<option key={ option } value={ option }>
						{ text }
					</option>
				) ) }
			</select>
		</Field>
	);
	const number = ( key, label, min, max ) => (
		<Field label={ label } error={ errors[ key ] }>
			<input
				type="number"
				min={ min }
				max={ max }
				value={ value[ key ] ?? '' }
				placeholder={ fallback( key ) }
				onChange={ ( e ) =>
					set(
						key,
						'' === e.target.value ? '' : Number( e.target.value )
					)
				}
			/>
		</Field>
	);
	const color = ( key, label ) => (
		<Field label={ label } error={ errors[ key ] }>
			<span className="kw-color">
				<input
					type="color"
					aria-label={ label }
					className={
						value[ key ] || inherited?.[ key ] ? '' : 'is-empty'
					}
					value={ value[ key ] || inherited?.[ key ] || '#000000' }
					onChange={ ( e ) => set( key, e.target.value ) }
				/>
				<span className={ value[ key ] ? '' : 'kw-muted' }>
					{ value[ key ] || fallback( key ) }
				</span>
				{ value[ key ] && (
					<Button variant="link" onClick={ () => set( key, '' ) }>
						{ inherited
							? __( 'Use your site’s style', 'kwazi' )
							: __( 'Use default', 'kwazi' ) }
					</Button>
				) }
			</span>
		</Field>
	);
	const weights = WEIGHTS.map( ( w ) => [ w, String( w ) ] );
	const warnings = contrastWarnings( value, inherited || {} );

	return (
		<div className="kw-form kw-style-editor">
			{ warnings.length > 0 && (
				<Notice status="warning">
					{ warnings.includes( 'button' ) &&
						__(
							'The button text is hard to read on this colour. Choose a darker or lighter colour.',
							'kwazi'
						) }{ ' ' }
					{ warnings.includes( 'field' ) &&
						__(
							'The text in the fields is hard to read on this background. Choose a darker or lighter colour.',
							'kwazi'
						) }
				</Notice>
			) }
			<StyleSection
				id="box"
				title={ __( 'Box', 'kwazi' ) }
				keys={ SECTION_KEYS.box }
				open={ open }
				onToggle={ setOpen }
				errors={ errors }
			>
				<div className="kw-grid">
					{ select( 'container', __( 'Show the form', 'kwazi' ), [
						[ 'card', __( 'In a box', 'kwazi' ) ],
						[
							'plain',
							__(
								'Without a box (your theme’s colours)',
								'kwazi'
							),
						],
					] ) }
					{ select(
						'form_width',
						__( 'Width of the form', 'kwazi' ),
						[
							[ 'normal', __( 'Normal (640 px)', 'kwazi' ) ],
							[ 'wide', __( 'Wide (960 px)', 'kwazi' ) ],
							[
								'full',
								__( 'Full width of its column', 'kwazi' ),
							],
						]
					) }
					{ color( 'background', __( 'Background', 'kwazi' ) ) }
				</div>
			</StyleSection>
			<StyleSection
				id="text"
				title={ __( 'Text', 'kwazi' ) }
				keys={ SECTION_KEYS.text }
				open={ open }
				onToggle={ setOpen }
				errors={ errors }
			>
				<div className="kw-grid">
					{ select( 'font', __( 'Font', 'kwazi' ), [
						// Only for a form: back to the theme while the site style sets a font.
						...( inherited
							? [
									[
										'theme',
										__( 'Your theme’s font', 'kwazi' ),
									],
								]
							: [] ),
						...Object.entries( SYSTEM_FONTS ),
						...themeFonts.map( ( f ) => [
							`theme:${ f.slug }`,
							sprintf(
								/* translators: %s: font name */
								__( '%s (theme)', 'kwazi' ),
								f.name
							),
						] ),
						...Object.entries( KWAZI_FONTS ),
					] ) }
					{ number( 'size', __( 'Size (px)', 'kwazi' ), 12, 24 ) }
					{ color( 'color', __( 'Colour', 'kwazi' ) ) }
				</div>
			</StyleSection>
			<StyleSection
				id="labels"
				title={ __( 'Field labels', 'kwazi' ) }
				keys={ SECTION_KEYS.labels }
				open={ open }
				onToggle={ setOpen }
				errors={ errors }
			>
				<div className="kw-grid">
					{ number(
						'label_size',
						__( 'Size (px)', 'kwazi' ),
						12,
						24
					) }
					{ select(
						'label_weight',
						__( 'Boldness', 'kwazi' ),
						weights
					) }
					{ select( 'label_style', __( 'Style', 'kwazi' ), [
						[ 'normal', __( 'Normal', 'kwazi' ) ],
						[ 'italic', __( 'Italic', 'kwazi' ) ],
					] ) }
					{ select(
						'label_transform',
						__( 'Capital letters', 'kwazi' ),
						[
							[ 'none', __( 'As typed', 'kwazi' ) ],
							[ 'uppercase', __( 'All capitals', 'kwazi' ) ],
						]
					) }
					{ color( 'label_color', __( 'Colour', 'kwazi' ) ) }
				</div>
			</StyleSection>
			<StyleSection
				id="headings"
				title={ __( 'Headings', 'kwazi' ) }
				keys={ SECTION_KEYS.headings }
				open={ open }
				onToggle={ setOpen }
				errors={ errors }
			>
				<div className="kw-grid">
					{ number(
						'heading_size',
						__( 'Size (px)', 'kwazi' ),
						16,
						40
					) }
					{ select(
						'heading_weight',
						__( 'Boldness', 'kwazi' ),
						weights
					) }
					{ color( 'heading_color', __( 'Colour', 'kwazi' ) ) }
				</div>
			</StyleSection>
			<StyleSection
				id="fields"
				title={ __( 'Fields', 'kwazi' ) }
				keys={ SECTION_KEYS.fields }
				open={ open }
				onToggle={ setOpen }
				errors={ errors }
			>
				<div className="kw-grid">
					{ color( 'field_background', __( 'Background', 'kwazi' ) ) }
					{ color( 'field_text', __( 'Text', 'kwazi' ) ) }
					{ color( 'field_border', __( 'Border', 'kwazi' ) ) }
					{ number(
						'field_radius',
						__( 'Rounded corners (px)', 'kwazi' ),
						0,
						24
					) }
					{ color(
						'focus_color',
						__( 'Outline of the active field', 'kwazi' )
					) }
					{ color( 'error_color', __( 'Error messages', 'kwazi' ) ) }
				</div>
			</StyleSection>
			<StyleSection
				id="button"
				title={ __( 'Button', 'kwazi' ) }
				keys={ SECTION_KEYS.button }
				open={ open }
				onToggle={ setOpen }
				errors={ errors }
			>
				<div className="kw-grid">
					{ color(
						'button_background',
						__( 'Background', 'kwazi' )
					) }
					{ color( 'button_text', __( 'Text', 'kwazi' ) ) }
					{ number(
						'button_radius',
						__( 'Rounded corners (px)', 'kwazi' ),
						0,
						40
					) }
					{ select(
						'button_weight',
						__( 'Boldness', 'kwazi' ),
						weights
					) }
					{ select(
						'button_transform',
						__( 'Capital letters', 'kwazi' ),
						[
							[ 'none', __( 'As typed', 'kwazi' ) ],
							[ 'uppercase', __( 'All capitals', 'kwazi' ) ],
						]
					) }
					{ select( 'button_decoration', __( 'Underline', 'kwazi' ), [
						[ 'none', __( 'No', 'kwazi' ) ],
						[ 'underline', __( 'Yes', 'kwazi' ) ],
					] ) }
					{ select( 'button_width', __( 'Width', 'kwazi' ), [
						[ 'auto', __( 'As wide as its text', 'kwazi' ) ],
						[ 'full', __( 'Full width', 'kwazi' ) ],
					] ) }
					<div className="kw-icon-choice">
						{ select(
							'button_icon',
							__( 'Icon', 'kwazi' ),
							ICON_NAMES.map( ( icon ) => [
								icon,
								icon.replace( /-/g, ' ' ),
							] )
						) }
						<Icon
							name={ value.button_icon || inherited?.button_icon }
						/>
					</div>
					{ select(
						'button_icon_position',
						__( 'Icon position', 'kwazi' ),
						[
							[ 'left', __( 'Left of the text', 'kwazi' ) ],
							[ 'right', __( 'Right of the text', 'kwazi' ) ],
						]
					) }
				</div>
			</StyleSection>
		</div>
	);
}
