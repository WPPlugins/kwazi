/**
 * Form styling helpers for the app (V8): the properties, their options, and a contrast check.
 */
import { __ } from '@wordpress/i18n';

export const WEIGHTS = [ 400, 500, 600, 700 ];

export const SYSTEM_FONTS = {
	'system-sans': __( 'System sans-serif', 'kwazi' ),
	'system-serif': __( 'System serif', 'kwazi' ),
	'system-mono': __( 'System monospace', 'kwazi' ),
};

export const KWAZI_FONTS = {
	'kwazi:inter': 'Inter',
	'kwazi:lora': 'Lora',
	'kwazi:merriweather': 'Merriweather',
	'kwazi:montserrat': 'Montserrat',
	'kwazi:nunito': 'Nunito',
};

/**
 * Relative luminance of a hex colour (WCAG 2).
 *
 * @param {string} hex #rgb or #rrggbb.
 * @return {number|null} Luminance, or null for no colour.
 */
function luminance( hex ) {
	const match = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec( hex || '' );
	if ( ! match ) {
		return null;
	}
	const full =
		3 === match[ 1 ].length
			? match[ 1 ].replace( /./g, ( c ) => c + c )
			: match[ 1 ];
	const [ r, g, b ] = [ 0, 2, 4 ].map( ( i ) => {
		const c = parseInt( full.slice( i, i + 2 ), 16 ) / 255;
		return c <= 0.03928
			? c / 12.92
			: Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
	} );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/**
 * WCAG contrast ratio of two colours (1–21).
 *
 * @param {string} a Colour.
 * @param {string} b Colour.
 * @return {number|null} Ratio, or null when one is missing.
 */
export function contrastRatio( a, b ) {
	const la = luminance( a );
	const lb = luminance( b );
	if ( null === la || null === lb ) {
		return null;
	}
	return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
}

/**
 * Pairs below WCAG AA in the effective style (button 3:1, field text 4.5:1): the own values over the inherited ones.
 * Pairs with a colour left to the theme are not checked (the theme decides).
 *
 * @param {Object} own       Style being edited.
 * @param {Object} inherited Site style (for a form), or {}.
 * @return {string[]} button and/or field.
 */
export function contrastWarnings( own, inherited = {} ) {
	const style = { ...inherited, ...own };
	// Button text is bold: 3:1 (WCAG for bold or large text and for controls); field text is normal text: 4.5:1.
	return [
		[ 'button', style.button_text, style.button_background, 3 ],
		[ 'field', style.field_text, style.field_background, 4.5 ],
	]
		.filter( ( [ , a, b, minimum ] ) => {
			const ratio = contrastRatio( a, b );
			return null !== ratio && ratio < minimum;
		} )
		.map( ( [ name ] ) => name );
}

/**
 * The PATCH body: every changed property, '' for one that was removed (back to the theme).
 *
 * @param {Object} before Saved style.
 * @param {Object} after  Edited style.
 * @return {Object} Body.
 */
export function stylePatch( before, after ) {
	const body = { ...after };
	Object.keys( before ).forEach( ( key ) => {
		if ( ! ( key in after ) ) {
			body[ key ] = '';
		}
	} );
	return body;
}

// ponytail: the same map as FormStyle::RULES in PHP; both tests pin the same example (test_css_variables).
const VARIABLES = [
	[ 'font', 'font', 'font' ],
	[ 'size', 'size', 'px' ],
	[ 'color', 'color' ],
	[ 'label_size', 'label-size', 'px' ],
	[ 'label_weight', 'label-weight' ],
	[ 'label_style', 'label-style' ],
	[ 'label_transform', 'label-transform' ],
	[ 'label_color', 'label-color' ],
	[ 'heading_size', 'heading-size', 'px' ],
	[ 'heading_weight', 'heading-weight' ],
	[ 'heading_color', 'heading-color' ],
	[ 'field_background', 'field-background' ],
	[ 'field_border', 'border' ],
	[ 'field_text', 'field-text' ],
	[ 'field_radius', 'radius', 'px' ],
	[ 'focus_color', 'focus' ],
	[ 'button_background', 'accent' ],
	[ 'button_text', 'accent-text' ],
	[ 'button_radius', 'button-radius', 'px' ],
	[ 'button_weight', 'button-weight' ],
	[ 'button_transform', 'button-transform' ],
	[ 'button_decoration', 'button-decoration' ],
	[ 'button_width', 'button-width', 'width' ],
	[ 'form_width', 'max-width', 'form-width' ],
	[ 'error_color', 'error' ],
	[ 'background', 'background' ],
];

/**
 * The CSS variables of a style, as on the website, for the live preview (a React style object).
 *
 * @param {Object} style      Merged style.
 * @param {Object} fontStacks CSS font-family per font value (from the page).
 * @return {Object} Variables.
 */
export function styleVariables( style, fontStacks = {} ) {
	const out = {};
	VARIABLES.forEach( ( [ key, name, kind ] ) => {
		const value = style[ key ];
		if ( undefined === value || null === value || '' === value ) {
			return;
		}
		let css = String( value );
		if ( 'px' === kind ) {
			css = `${ Number( value ) }px`;
		} else if ( 'width' === kind ) {
			css = 'full' === value ? '100%' : 'auto';
		} else if ( 'form-width' === kind ) {
			css =
				{ normal: '40rem', wide: '60rem', full: '100%' }[ value ] ||
				'40rem';
		} else if ( 'font' === kind ) {
			if ( String( value ).startsWith( 'theme:' ) ) {
				css = `var(--wp--preset--font-family--${ String( value ).slice(
					6
				) })`;
			} else {
				css = fontStacks[ value ] || 'inherit';
			}
		}
		out[ `--kwazi-form-${ name }` ] = css;
	} );
	return out;
}
