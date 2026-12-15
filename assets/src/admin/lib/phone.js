/**
 * Phone numbers with the country of the number (the contact form in the app). The same rules as
 * PhoneNumber::with_country() in PHP, so the app sends what a form on the website would store.
 */

/**
 * A number in international format with the country its owner chose. A typed + or 00 always wins.
 *
 * @param {string} raw       Number as typed.
 * @param {string} country   ISO code, or '' to keep the number as typed.
 * @param {Object} countries ISO => [ code, trunk 0 ].
 * @return {string} Number.
 */
export function withCountry( raw, country, countries ) {
	const value = String( raw || '' ).trim();
	if ( ! value || /[^0-9+\s().\/-]/.test( value ) ) {
		return value;
	}
	const digits = value.replace( /\D/g, '' );
	if ( value.startsWith( '+' ) ) {
		return `+${ digits }`;
	}
	if ( digits.startsWith( '00' ) ) {
		return `+${ digits.slice( 2 ) }`;
	}
	const known = countries[ country ];
	if ( ! known || ! digits ) {
		return value;
	}
	const [ code, trunk ] = known;
	return `+${ code }${
		trunk && digits.startsWith( '0' ) ? digits.slice( 1 ) : digits
	}`;
}

/**
 * The country and the rest of a stored number: the longest code that fits (the first country of a
 * shared code, e.g. US for +1). A number without + keeps the fallback country.
 *
 * @param {string} number    Stored number.
 * @param {Object} countries ISO => [ code, trunk 0 ].
 * @param {string} fallback  Default country.
 * @return {{country: string, national: string}} Parts.
 */
export function splitPhone( number, countries, fallback ) {
	const value = String( number || '' );
	if ( ! value.startsWith( '+' ) ) {
		return { country: fallback, national: value };
	}
	let best = null;
	Object.entries( countries ).forEach( ( [ iso, [ code ] ] ) => {
		if (
			value.startsWith( `+${ code }` ) &&
			( ! best || code.length > best[ 1 ].length )
		) {
			best = [ iso, code ];
		}
	} );
	return best
		? { country: best[ 0 ], national: value.slice( best[ 1 ].length + 1 ) }
		: { country: '', national: value };
}

/**
 * Name of a country in the user's language.
 *
 * @param {string} code ISO 3166-1 alpha-2 code.
 * @return {string} Name.
 */
export function countryName( code ) {
	try {
		return new Intl.DisplayNames(
			document.documentElement.lang || undefined,
			{
				type: 'region',
			}
		).of( code );
	} catch {
		return code;
	}
}
